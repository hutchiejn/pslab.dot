"""Build the local, disposable CP3B.1 payload. Print paths only on scan failures."""

import hashlib
import json
import os
from pathlib import Path
import re
import stat
import sys
import zipfile


repo, php, node, system, output = map(Path, sys.argv[1:6])
profile = sys.argv[6]
if profile not in {'sqlite', 'mariadb', 'queue'}:
    raise SystemExit('Unexpected payload profile')
app = repo / 'Application'
maria = php.parent.parent / 'mysql/11.8.2'
browser = app / 'node_modules/playwright-core/.local-browsers/chromium_headless_shell-1260/chrome-headless-shell-win64'
source_extensions = set('.php .js .mjs .css .json .xml .html .svg .png .jpg .jpeg .gif .ico .webp .woff .woff2 .ttf .eot .md .ps1 .py .pem'.split())
text_extensions = set('.php .js .mjs .cjs .json .xml .html .css .md .txt .sql .yml .yaml .ps1 .py .svg'.split())
credential_pattern = re.compile(rb'''-----BEGIN (?:RSA |EC |OPENSSH |ENCRYPTED )?PRIVATE KEY-----(?:\r?\n|\\n)[A-Za-z0-9+/]{24,}|\b[psr]k_live_[A-Za-z0-9]{16,}|\b[psr]k_test_[A-Za-z0-9]{24,}|\bAKIA[A-Z0-9]{16}\b|\bgh[pousr]_[A-Za-z0-9]{30,}|\b[0-9]{8,10}:[A-Za-z0-9_-]{30,}|\b(?:https?|mysql|postgres(?:ql)?|redis)://[A-Za-z0-9_.%+-]{1,128}:[A-Za-z0-9_.%+!$&*=-]{1,256}@[A-Za-z0-9]''')
extensions = 'curl fileinfo gd intl mbstring openssl pdo_sqlite sqlite3 zip exif'.split()
if profile == 'mariadb':
    extensions.append('pdo_mysql')
files = {}
sanitized = []
findings = []
synthetic_matches = {
    'Application/tests/Feature/Admin/TelegramSettingsControllerTest.php': {
        '0128d1f462a1e5fd4c32ba0ed7df3899174b7df9749e753d3375dfa4bc3b1c7f',
        'db9613cc592115253b8363c296acf3b6e63fc2bc5df8192156c4819d4628f624',
    },
    'Application/tests/Feature/TradingBots/ManualMultiCoinDemoEndpointGuardsTest.php': {
        '232d4487a28cf23df5938a116100ac81894dd0a52994ca50156003c0b558e000',
    },
}


def is_reparse(path):
    return path.lstat().st_file_attributes & stat.FILE_ATTRIBUTE_REPARSE_POINT


def add(archive_path, source):
    if not source.is_file() or is_reparse(source):
        raise SystemExit(f'Missing or redirected payload member: {archive_path}')
    files[archive_path] = source


def add_tree(source, destination, suffixes=None):
    if not source.is_dir() or is_reparse(source):
        raise SystemExit(f'Missing or redirected payload tree: {destination}')
    for root, directories, names in os.walk(source):
        current = Path(root)
        directories[:] = [name for name in directories if name not in {'.git', '.local-browsers', '__pycache__'}
                          and current / name != app / 'bootstrap/cache'
                          and (not name.startswith('.') or name == '.vite') and not is_reparse(current / name)]
        for name in names:
            path = current / name
            if (name.startswith(('.env', '.npmrc', '.git')) or name.lower() in {'auth.json', 'debug.log'}
                    or path.suffix.lower() in {'.bak', '.log', '.tmp', '.pfx', '.key', '.sqlite', '.sqlite3', '.db'}
                    or (suffixes is None and path.suffix.lower() == '.md')
                    or (suffixes is not None and path.suffix.lower() not in suffixes)):
                continue
            add(f'{destination}/{path.relative_to(source).as_posix()}', path)


for name in ('artisan', 'composer.json', 'composer.lock', 'phpunit.xml', 'package.json', 'package-lock.json', 'playwright-workflow.mjs', 'public/index.php', 'public/.htaccess', '.env.example'):
    add(f'Application/{name}', app / name)
for name in ('index.php', '.htaccess', 'web.config'):
    add(name, repo / name)
for name in ('app', 'bootstrap', 'config', 'database', 'lang', 'resources', 'routes', 'tests', 'vironeer', 'public/assets'):
    add_tree(app / name, f'Application/{name}', source_extensions)
for name in ('vendor', 'node_modules/playwright', 'node_modules/playwright-core'):
    add_tree(app / name, f'Application/{name}')
add_tree(repo / 'assets', 'assets', source_extensions)
add_tree(repo / 'assets/build', 'Application/public/build', source_extensions)
for name in ('php.exe', 'php8.dll', 'libsqlite3.dll', 'libcrypto-3-x64.dll', 'libssl-3-x64.dll', 'libssh2.dll', 'nghttp2.dll', 'brotlicommon.dll', 'brotlidec.dll', 'icuuc77.dll', 'icuin77.dll', 'icuio77.dll', 'icudt77.dll'):
    add(f'php/{name}', php / name)
for name in extensions:
    add(f'php/ext/php_{name}.dll', php / 'ext' / f'php_{name}.dll')
for name in ('vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll'):
    add(f'php/{name}', system / name)
add('node/node.exe', node)
add_tree(browser, 'browser')
if profile == 'mariadb':
    for name in ('mariadbd.exe', 'mariadb-install-db.exe', 'mysqld.exe'):
        add(f'mariadb/bin/{name}', maria / 'bin' / name)
    add_tree(maria / 'bin', 'mariadb/bin', {'.dll'})
    add_tree(maria / 'lib/plugin', 'mariadb/lib/plugin', {'.dll'})
    add_tree(maria / 'share', 'mariadb/share', {'.sql', '.sys'})
elif profile == 'queue':
    add('php/ext/php_redis.dll', php / 'ext/php_redis.dll')
    redis_root = php.parent.parent / 'redis/8.8.0'
    add('redis/redis-server.exe', redis_root / 'redis-server.exe')
    add_tree(redis_root, 'redis', {'.dll'})
    extensions.append('redis')

fingerprints = {}
archive = output / 'application.zip'
with zipfile.ZipFile(archive, 'x', zipfile.ZIP_DEFLATED, compresslevel=1) as payload:
    for name, source in sorted(files.items()):
        data = source.read_bytes()
        if name == 'Application/database/seeders/PaymentGatewaysTableSeeder.php':
            # The host seeder contains third-party test-mode keys. Both are replaced in the guest copy.
            data, replaced = re.subn(rb'\b([ps]k_test_)[A-Za-z0-9]{24,}', rb'\1synthetic_cp3b1', data)
            if replaced != 2:
                findings.append(f'{name}: unexpected payment seeder credential count')
            sanitized.append(name)
        if name == 'Application/database/seeders/AdminsTableSeeder.php':
            for field, values in {
                b'firstname': [b'Synthetic', b'Synthetic'],
                b'lastname': [b'Admin One', b'Admin Two'],
                b'email': [b'admin-one@example.invalid', b'admin-two@example.invalid'],
            }.items():
                replacements = iter(values)
                data, replaced = re.subn(rb"('" + field + rb"'\s*=>\s*')[^']+'", lambda match: match[1] + next(replacements) + b"'", data)
                if replaced != 2:
                    findings.append(f'{name}: unexpected seed field count')
            data, replaced = re.subn(rb"'password'\s*=>\s*[^\r\n]+,", b"'password' => bcrypt('cp3b1-synthetic-only'),", data)
            if replaced != 2:
                findings.append(f'{name}: unexpected password field count')
            sanitized.append(name)
        if not name.endswith('/stage-payload.py') and (source.suffix.lower() in text_extensions or name in {'Application/artisan', 'Application/.env.example'}):
            for match in credential_pattern.finditer(data):
                line = data.count(b'\n', 0, match.start()) + 1
                if hashlib.sha256(match[0]).hexdigest() not in synthetic_matches.get(name, ()):
                    findings.append(f'{name}:{line}')
        fingerprints[name] = hashlib.sha256(data).hexdigest()
        payload.writestr(name, data)
if findings:
    archive.unlink()
    raise SystemExit('Payload credential review required (paths only):\n' + '\n'.join(findings[:80]))

with archive.open('rb') as contents:
    archive_hash = hashlib.file_digest(contents, 'sha256').hexdigest()
(output / 'application-manifest.json').write_text(json.dumps({
    'archive_sha256': archive_hash,
    'file_count': len(files),
    'files': fingerprints,
    'sanitized_guest_files': sanitized,
    'php_extensions': extensions,
}, indent=2), encoding='utf-8')
