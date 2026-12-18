#!/usr/bin/env python3
"""PineScriptLab source-only integration. No PHP, Composer, Git or service commands."""
import argparse
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import shutil
import stat
import sys
import tempfile

KIT = Path(__file__).resolve().parent
MANIFEST = KIT / 'patch-manifest.json'
DEFAULT_PROJECT = r'C:\ProgramData\envkit\projects\pscriptlab'


def digest(data):
    return hashlib.sha256(data).hexdigest()


def hash_file(path):
    return digest(path.read_bytes())


def no_link(path):
    """Refuse symlinks and Windows reparse points, including junctions."""
    try:
        s = path.lstat()
    except FileNotFoundError:
        return
    if stat.S_ISLNK(s.st_mode) or getattr(s, 'st_file_attributes', 0) & 0x400:
        raise ValueError(f'Linked/reparse path not allowed: {path}')


def checked_path(root, name):
    p = PurePosixPath(name)
    if not name or p.is_absolute() or '\\' in name or ':' in name or any(x in ('', '.', '..') for x in name.split('/')):
        raise ValueError(f'Invalid relative path: {name}')
    dest = root
    no_link(root)
    for part in p.parts:
        if part.endswith((' ', '.')):
            raise ValueError(f'Unsafe Windows path: {name}')
        dest = dest / part
        no_link(dest)
    return dest


def absolute_path(value):
    p = Path(os.path.abspath(os.path.expanduser(str(value))))
    for a in reversed(p.parents):
        no_link(a)
    no_link(p)
    return p


def outside(path, project):
    try:
        path.relative_to(project)
    except ValueError:
        return
    raise ValueError(f'Keep reports and backups OUTSIDE the working project: {path}')


def state(path):
    no_link(path)
    if not path.exists():
        return None
    if not path.is_file():
        raise ValueError(f'Expected regular file: {path}')
    return hash_file(path)


def read_json(path):
    return json.loads(path.read_text(encoding='utf-8-sig'))


def write_new_json(path, obj):
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open('x', encoding='utf-8') as f:
        json.dump(obj, f, indent=2)
        f.write('\n')
        f.flush()
        os.fsync(f.fileno())


def replace_file(dest, data, expected, mode_source=None):
    if state(dest) != expected:
        raise ValueError(f'File changed since verification: {dest}')
    dest.parent.mkdir(parents=True, exist_ok=True)
    fd, tmp = tempfile.mkstemp(prefix='.pslab-upgrade-', dir=dest.parent)
    try:
        with os.fdopen(fd, 'wb') as f:
            f.write(data)
            f.flush()
            os.fsync(f.fileno())
        if mode_source and mode_source.exists():
            shutil.copymode(mode_source, tmp)
        if state(dest) != expected:
            raise ValueError(f'File changed during write: {dest}')
        os.replace(tmp, dest)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)


def manifest():
    m = read_json(MANIFEST)
    if m['format'] != 1:
        raise ValueError('Unknown manifest format')
    seen = set()
    for e in m['entries']:
        p = e['path']
        if p.casefold() in seen:
            raise ValueError(f'Duplicate manifest path: {p}')
        seen.add(p.casefold())
        # This package is intentionally scoped to source, selected config, tests and public assets.
        if not (p.startswith('Application/') or p.startswith('assets/') or p in ('.htaccess', 'web.config', 'manifest.json')):
            raise ValueError(f'Unexpected patch path: {p}')
        if p in m['preserved_sanitized_seeders'] or any(p.lower().startswith(x) for x in ('application/vendor/', 'application/storage/', 'application/bootstrap/cache/', 'application/node_modules/', 'application/.env')) and p != 'Application/.env.example':
            raise ValueError(f'Protected path: {p}')
        if hash_file(checked_path(KIT / 'payload', p)) != e['target_sha256']:
            raise ValueError(f'Patch payload hash mismatch: {p}')
    return m


def check_project(project):
    for p in ('index.php', 'Application/app', 'Application/routes', 'Application/bootstrap/app.php'):
        if not checked_path(project, p).exists():
            raise ValueError(f'Not the expected PineScriptLab project root; missing {p}')
    outside(KIT, project)


def make_plan(m, project, approval=None):
    approved = {}
    if approval:
        doc = read_json(absolute_path(approval))
        if doc['manifest_sha256'] != hash_file(MANIFEST) or os.path.normcase(doc['project']) != os.path.normcase(str(project)):
            raise ValueError('Approval belongs to a different patch or project')
        approved = {r['path']: r['local_sha256'] for r in doc['entries'] if r.get('status') == 'CONFLICT' and r.get('approve_overwrite') is True}
    rows = []
    for e in m['entries']:
        p = e['path']
        local = state(checked_path(project, p))
        baseline, target = e['baseline_sha256'], e['target_sha256']
        if local == target:
            status = 'ALREADY_TARGET'
        elif e['policy'] == 'missing-only' and local is not None:
            status = 'PRESERVE_LOCAL_OPTIONAL'
        elif local == baseline:
            status = 'ADD' if local is None else 'REPLACE'
        elif p in approved and approved[p] == local:
            status = 'APPROVED_ADD' if local is None else 'APPROVED_REPLACE'
        else:
            status = 'CONFLICT'
        rows.append({**e, 'local_sha256': local, 'status': status, 'approve_overwrite': False})
    return {'project': str(project), 'manifest_sha256': hash_file(MANIFEST), 'entries': rows}


def summarize(plan):
    from collections import Counter
    counts = Counter(r['status'] for r in plan['entries'])
    print('Plan:', ', '.join(f'{k}={v}' for k,v in sorted(counts.items())))
    for r in plan['entries']:
        if r['status'] in ('CONFLICT', 'PRESERVE_LOCAL_OPTIONAL'):
            print(r['status'], r['path'])
    return counts


def apply(m, project, plan, backup):
    outside(backup, project)
    outside(backup, KIT)
    if backup.exists():
        raise ValueError('Backup directory must not already exist')
    if any(r['status'] == 'CONFLICT' for r in plan['entries']):
        raise ValueError('Conflicts remain. No files changed. Review the plan first.')
    todo = [r for r in plan['entries'] if r['status'] in ('ADD','REPLACE','APPROVED_ADD','APPROVED_REPLACE')]
    backup.mkdir(parents=True, exist_ok=False)
    # Complete backup and validate every original before touching source.
    for r in todo:
        src = checked_path(project, r['path'])
        if state(src) != r['local_sha256']:
            raise ValueError(f'Local file changed: {r["path"]}')
        if r['local_sha256'] is not None:
            dst = checked_path(backup / 'originals', r['path'])
            dst.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(src, dst)
            if hash_file(dst) != r['local_sha256']:
                raise ValueError(f'Backup failed verification: {r["path"]}')
    journal = {'project': str(project), 'manifest_sha256': hash_file(MANIFEST), 'entries': todo}
    write_new_json(backup / 'journal.json', journal)
    print('Verified backup and recovery journal:', backup, flush=True)
    try:
        for r in todo:
            dst = checked_path(project, r['path'])
            data = checked_path(KIT / 'payload', r['path']).read_bytes()
            if digest(data) != r['target_sha256']:
                raise ValueError(f'Payload changed: {r["path"]}')
            replace_file(dst, data, r['local_sha256'], dst)
            if state(dst) != r['target_sha256']:
                raise ValueError(f'Post-write mismatch: {r["path"]}')
        final = make_plan(m, project)
        if any(r['policy']=='required' and r['status']!='ALREADY_TARGET' for r in final['entries']):
            raise ValueError('Post-apply required file verification failed')
        write_new_json(backup / 'applied.json', final)
    except Exception:
        print(f'PARTIAL APPLY POSSIBLE. Keep services stopped. Use rollback with {backup}', file=sys.stderr)
        raise
    print(f'Applied {len(todo)} files; all required payload hashes match. No dependencies or runtime changed.')


def rollback(m, project, backup):
    outside(backup, project)
    j = read_json(checked_path(backup, 'journal.json'))
    if j['manifest_sha256'] != hash_file(MANIFEST) or os.path.normcase(j['project']) != os.path.normcase(str(project)):
        raise ValueError('Backup does not belong to this project and patch')
    known = {e['path']:e['target_sha256'] for e in m['entries']}
    todo = []
    for r in j['entries']:
        p = r['path']; dest = checked_path(project, p)
        if known.get(p) != r['target_sha256']:
            raise ValueError(f'Unexpected journal entry: {p}')
        current = state(dest)
        if current == r['local_sha256']:
            continue
        if current != r['target_sha256']:
            raise ValueError(f'Rollback conflict; later local changes preserved: {p}')
        orig = checked_path(backup / 'originals', p)
        if r['local_sha256'] is not None and state(orig) != r['local_sha256']:
            raise ValueError(f'Backup missing or modified: {p}')
        todo.append((r, dest, orig))
    for r,dest,orig in reversed(todo):
        if r['local_sha256'] is None:
            if state(dest) != r['target_sha256']:
                raise ValueError(f'Rollback conflict: {dest}')
            dest.unlink()  # only files created by this patch, never directories
        else:
            replace_file(dest, orig.read_bytes(), r['target_sha256'], orig)
        if state(dest) != r['local_sha256']:
            raise ValueError(f'Rollback verification failed: {dest}')
    print(f'Restored {len(todo)} source files. Vendor, runtime and database must be recovered separately if changed.')


def main():
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument('mode', choices=('plan','apply','verify','rollback'))
    ap.add_argument('--project', default=DEFAULT_PROJECT)
    ap.add_argument('--report', help='New JSON file outside project for plan/verify results')
    ap.add_argument('--approval', help='Reviewed plan JSON, only exact approved conflicting hashes accepted')
    ap.add_argument('--backup', help='New external backup directory for apply; existing journal directory for rollback')
    ap.add_argument('--maintenance-confirmed', action='store_true', help='Operator confirms app/worker/scheduler safe state and backups; not an automatic check')
    a = ap.parse_args()
    project = absolute_path(a.project)
    check_project(project)
    m = manifest()
    if a.mode in ('apply','rollback'):
        if not a.maintenance_confirmed or not a.backup:
            raise ValueError('Requires --maintenance-confirmed and --backup. Confirm safe state manually first.')
        backup = absolute_path(a.backup)
        if a.mode == 'rollback':
            rollback(m, project, backup)
        else:
            plan = make_plan(m, project, a.approval); summarize(plan)
            apply(m, project, plan, backup)
        return 0
    plan = make_plan(m, project, a.approval if a.mode=='plan' else None)
    counts = summarize(plan)
    if a.report:
        report = absolute_path(a.report); outside(report, project)
        write_new_json(report, plan)
        print('Report:', report)
    if a.mode == 'verify':
        return 0 if all(r['policy'] != 'required' or r['status']=='ALREADY_TARGET' for r in plan['entries']) else 2
    return 2 if counts['CONFLICT'] else 0


if __name__ == '__main__':
    try:
        sys.exit(main())
    except Exception as ex:
        print('STOP:', ex, file=sys.stderr)
        sys.exit(1)
