# Security advisory matrix

**Scan date 25 November 2026.** This matrix captures the pre-Stage A lockfiles and installed trees. The [Stage A reconciliation](evidence/stage-a/advisory-reconciliation.tsv) records the subsequent application results. The same advisory on two graphs is reported once per graph. Severity here uses the raw Composer classification. Where publisher severity differs or Composer omits it, the advisory record includes available CVSS evidence.

| Scope | Advisories | Packages | Critical | High | Medium | Low | Unknown |
|---|---:|---:|---:|---:|---:|---:|---:|
| Application, all | 24 | 10 | 1 | 7 | 5 | 2 | 9 |
| Application, production | 22 | 9 | 1 | 6 | 5 | 2 | 8 |
| Application, development only | 2 | 1 | 0 | 1 | 0 | 0 | 1 |
| Root, all and production | 14 | 6 | 1 | 2 | 3 | 2 | 6 |

Locked and installed scans agree within each graph. Advisory IDs and the compared advisory metadata are unchanged from Phase 1. The two development-only rows are Symfony YAML. Composer reports the Laravel email case twice in the app from different sources. There are 23 underlying app issues after merging that known duplicate. The separate root critical row is the same upstream CVE in a different dependency graph. See [R-01, R-06 and the other carried risks](../risk-register.md).

Remediation codes follow the checkpoint brief. A is a targeted update within current constraints, B requires a minor release, C a dependency major, D a Laravel major, E a PHP runtime upgrade, F a replacement, G a temporary mitigation, and H further investigation. The categories in the matrix describe the primary version-based action. Temporary controls and deployment conditions are in the [remediation report](security-remediation-report.md).

## Application production dependencies

| Finding ID | Advisory ID | Package | Current version (lock and installed) | Composer severity | Dependency scope | Application exposure | First fixed releases by branch | Recommended action | Status |
|---|---|---|---|---|---|---|---|---|---|
| CP2-01 | [PKSA-b41t-wbzk-9q51](#cp2-01) · CVE-2026-114509 · GHSA-f9x3-7vq9-cph6 | <code>laravel/framework</code> | <code>10.50.3</code> | Critical | Prod, direct | [Not reachable based on inspected evidence](security-exposure-analysis.md#framework-token-guard) | 10.50.4 · 11.56.1 · 12.68.0 · 13.27.0 | A · Qualify 10.50.5 in app. Root minimum 12.68.0; qualify supported 12.74.0. | Confirmed locked, local path not found |
| CP2-02 | [PKSA-yxbx-3c9s-cjt9](#cp2-02) · CVE-2026-128083 · GHSA-63hm-g96r-2m2q | <code>laravel/framework</code> | <code>10.50.3</code> | Low | Prod, direct | [Not reachable based on inspected evidence](security-exposure-analysis.md#framework-other-findings) | 12.71.0 · 13.40.0 | D · Use supported framework target; root can patch within 12.x. | Range match only in app; root use unknown |
| CP2-03 | [PKSA-d5tc-s1qs-h781](#cp2-03) · CVE-2026-102279 · GHSA-jh5r-qr3c-85q8 | <code>laravel/framework</code> | <code>10.50.3</code> | Low | Prod, direct | [Not reachable based on inspected evidence](security-exposure-analysis.md#framework-other-findings) | 12.69.0 · 13.30.0 | D · Use supported framework target and keep deployed debug off. | Range match only in app; root use unknown |
| CP2-04 | [PKSA-m5cs-t1y6-qpcs](#cp2-04) · GHSA-crmm-hgp2-wgrp | <code>laravel/framework</code> | <code>10.50.3</code> | Medium | Prod, direct | [Not reachable based on inspected evidence](security-exposure-analysis.md#framework-other-findings) | 12.61.1 · 13.12.0 | D · Use supported framework target. Regress existing signed links separately. | Range match only in app |
| CP2-05 | [PKSA-3r5d-mb8f-1qw9](#cp2-05) · CVE-2026-48019 · GHSA-5vg9-5847-vvmq | <code>laravel/framework</code> | <code>10.50.3</code> | High | Prod, direct | [Confirmed reachable](security-exposure-analysis.md#framework-email-validation) | 12.60.0 · 13.10.0 | D · Accelerate framework migration. Assess temporary mail/input controls. | Open; duplicate upstream issue |
| CP2-06 | [PKSA-mdq4-51ck-6kdq](#cp2-06) · CVE-2026-48019 · GHSA-5vg9-5847-vvmq | <code>laravel/framework</code> | <code>10.50.3</code> | Unknown | Prod, direct | [Confirmed reachable](security-exposure-analysis.md#framework-email-validation) | 12.60.0 · 13.10.0 | D · Same remediation as the paired email advisory. | Open; same GHSA as PKSA-3r5d-mb8f-1qw9 |
| CP2-08 | [PKSA-m2dq-1fhr-29b1](#cp2-08) · GHSA-97jj-33gv-5xf9 | <code>league/commonmark</code> | <code>2.10.0</code> | Medium | Prod, transitive | [Not reachable based on inspected evidence](security-exposure-analysis.md#commonmark) | 2.10.2 | A · Qualify CommonMark 2.10.2 or later patched 2.10.x. | Open; candidate resolves |
| CP2-09 | [PKSA-m4t9-vsgq-8khn](#cp2-09) · GHSA-3q6v-r5mr-hxv8 | <code>league/commonmark</code> | <code>2.10.0</code> | High | Prod, transitive | [Potentially reachable](security-exposure-analysis.md#commonmark) | 2.10.2 | A · Qualify CommonMark 2.10.2 or later patched 2.10.x. | Open; candidate resolves |
| CP2-10 | [PKSA-96jv-mtjg-g2v8](#cp2-10) · CVE-2026-108358 · GHSA-3x94-m842-937c | <code>phpoffice/phpspreadsheet</code> | <code>5.9.0</code> | High | Prod, direct | [Confirmed reachable](security-exposure-analysis.md#spreadsheet-ingress) | 5.10.0 · 3.10.8 · 2.4.8 · 2.1.19 · 1.30.7 | B · Prioritize workbook parser 5.10.0 in the compatible batch. | Open; candidate resolves |
| CP2-11 | [PKSA-dxd5-wy68-pq29](#cp2-11) · CVE-2026-108359 · GHSA-j2w7-387v-m2rq | <code>phpoffice/phpspreadsheet</code> | <code>5.9.0</code> | High | Prod, direct | [Confirmed reachable](security-exposure-analysis.md#spreadsheet-ingress) | 5.10.0 · 3.10.8 · 2.4.8 · 2.1.19 · 1.30.7 | B · Qualify 5.10.0 and prove reader selection and bounded resource use. | Open; candidate resolves |
| CP2-12 | [PKSA-r15m-kszr-8n8q](#cp2-12) · CVE-2026-108360 · GHSA-2phh-27fw-q4gc | <code>phpoffice/phpspreadsheet</code> | <code>5.9.0</code> | Medium | Prod, direct | [Not reachable based on inspected evidence](security-exposure-analysis.md#spreadsheet-ingress) | 5.10.0 · 3.10.8 · 2.4.8 · 2.1.19 · 1.30.7 | B · Qualify 5.10.0 and retain default-deny external images and egress. | Open; candidate resolves |
| CP2-13 | [PKSA-zb3c-6qhx-m249](#cp2-13) · CVE-2026-108357 · GHSA-rxj4-h86g-25gc | <code>phpoffice/phpspreadsheet</code> | <code>5.9.0</code> | High | Prod, direct | [Confirmed reachable](security-exposure-analysis.md#spreadsheet-ingress) | 5.10.0 · 3.10.8 | B · Prioritize 5.10.0 with the same fixture gate as the other XML issue. | Open; candidate resolves |
| CP2-14 | [PKSA-12sz-bcny-pk4m](#cp2-14) · CVE-2026-84308 · GHSA-q97c-8qh3-fpc6 | <code>phpseclib/phpseclib</code> | <code>3.0.56</code> | Medium | Prod, transitive | [Not reachable based on inspected evidence](security-exposure-analysis.md#phpseclib) | 3.0.57 · 4.0.1 | A · Qualify 3.0.58 or later compatible patch with the PBKDF fix. | Open; candidate resolves |
| CP2-15 | [PKSA-h7cz-q7zq-mdkt](#cp2-15) · GHSA-w3p9-g4p2-h3rr | <code>phpseclib/phpseclib</code> | <code>3.0.56</code> | Unknown | Prod, transitive | [Not reachable based on inspected evidence](security-exposure-analysis.md#phpseclib) | 1.0.31 · 2.0.56 · 3.0.58 · 4.0.3 | A · Qualify 3.0.58, the first 3.x patch with the work limit. | Open; candidate resolves |
| CP2-16 | [PKSA-455j-x2ky-s2n8](#cp2-16) · CVE-2026-135803 · GHSA-3gqv-8wv6-5qw7 | <code>symfony/filesystem</code> | <code>7.4.17</code> | Unknown | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#symfony-filesystem) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify Filesystem 7.4.23 under the app's current PHP. | Open; candidate resolves |
| CP2-17 | [PKSA-qgp8-6q73-5w6n](#cp2-17) · CVE-2026-135802 · GHSA-x625-mp64-q79h | <code>symfony/http-foundation</code> | <code>6.4.44</code> | Unknown | Prod, transitive | [Potentially reachable](security-exposure-analysis.md#symfony-http-and-routing) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify HttpFoundation 6.4.50 app / 7.4.23 root; verify origin and proxy handling. | Open; candidate resolves |
| CP2-18 | [PKSA-mfk7-7n9q-vfyt](#cp2-18) · CVE-2026-135801 · GHSA-hjm2-6vvq-c899 | <code>symfony/http-foundation</code> | <code>6.4.44</code> | Unknown | Prod, transitive | [Potentially reachable](security-exposure-analysis.md#symfony-http-and-routing) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify HttpFoundation 6.4.50 app / 7.4.23 root; verify web-tier rules. | Open; candidate resolves |
| CP2-19 | [PKSA-24ph-xkrh-y79j](#cp2-19) · CVE-2026-118514 | <code>symfony/http-foundation</code> | <code>6.4.44</code> | Unknown | Prod, transitive | [Not reachable based on inspected evidence](security-exposure-analysis.md#symfony-http-and-routing) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Patch same component bundle; regress method-specific access gates. | Open; candidate resolves |
| CP2-20 | [PKSA-xmwy-rmx5-m7h4](#cp2-20) · CVE-2026-108082 · GHSA-r925-mgvr-h9cc | <code>symfony/http-foundation</code> | <code>6.4.44</code> | High | Prod, transitive | [Confirmed reachable](security-exposure-analysis.md#symfony-http-and-routing) | 5.4.54 · 6.4.46 · 7.4.19 · 8.1.7 | A · Qualify HttpFoundation 6.4.50 app / 7.4.23 root for the whole suite. | Open; candidate resolves |
| CP2-22 | [PKSA-3gxv-7xhq-mgmz](#cp2-22) · CVE-2026-123339 · GHSA-wg5q-m2ww-f3c9 | <code>symfony/http-kernel</code> | <code>6.4.44</code> | Unknown | Prod, transitive | [Not reachable based on inspected evidence](security-exposure-analysis.md#symfony-http-and-routing) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Include HttpKernel 6.4.50 app / 7.4.23 root; regress trusted URL handling. | Open; candidate resolves |
| CP2-23 | [PKSA-wtxr-p26d-nn42](#cp2-23) · CVE-2026-45070 · GHSA-vqc8-7275-q272 | <code>symfony/mime</code> | <code>6.4.44</code> | Medium | Prod, transitive | [Not reachable based on inspected evidence](security-exposure-analysis.md#symfony-mime) | 5.4.55 · 6.4.49 · 7.4.22 · 8.1.10 | A · Qualify MIME 6.4.49 app / 7.4.22 root using publisher correction. | Open; corrected publisher fix confirmed |
| CP2-24 | [PKSA-y8c5-1b7f-r1gj](#cp2-24) · CVE-2026-118516 | <code>symfony/routing</code> | <code>6.4.44</code> | Unknown | Prod, transitive | [Not reachable based on inspected evidence](security-exposure-analysis.md#symfony-http-and-routing) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify Routing 6.4.50 app / 7.4.23 root and compare cached/uncached host routing. | Open; candidate resolves |

## Application development dependencies

| Finding ID | Advisory ID | Package | Current version (lock and installed) | Composer severity | Dependency scope | Application exposure | First fixed releases by branch | Recommended action | Status |
|---|---|---|---|---|---|---|---|---|---|
| CP2-25 | [PKSA-nktx-f1n1-b4yd](#cp2-25) · CVE-2026-123792 · GHSA-hwfg-qwvh-2wfx | <code>symfony/yaml</code> | <code>7.4.17</code> | Unknown | Dev, transitive | [Development-only exposure](security-exposure-analysis.md#symfony-yaml) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify YAML 7.4.23 for dev tooling. | Open; dev-only candidate resolves |
| CP2-26 | [PKSA-xz3r-9gp4-4m1z](#cp2-26) · CVE-2026-109413 · GHSA-2v3c-qxhr-7vpv | <code>symfony/yaml</code> | <code>7.4.17</code> | High | Dev, transitive | [Development-only exposure](security-exposure-analysis.md#symfony-yaml) | 5.4.54 · 6.4.45 · 7.4.18 · 8.1.6 | A · Qualify YAML 7.4.23 to cover both development notices. | Open; dev-only candidate resolves |

## Root Composer dependencies

| Finding ID | Advisory ID | Package | Current version (lock and installed) | Composer severity | Dependency scope | Application exposure | First fixed releases by branch | Recommended action | Status |
|---|---|---|---|---|---|---|---|---|---|
| CP2-01 | [PKSA-b41t-wbzk-9q51](#cp2-01) · CVE-2026-114509 · GHSA-f9x3-7vq9-cph6 | <code>laravel/framework</code> | <code>12.67.0</code> | Critical | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 10.50.4 · 11.56.1 · 12.68.0 · 13.27.0 | B · Retain latest patched 12.x candidate (12.74.0) if a root runtime consumer is confirmed. | Open · root usage unverified; patch simulation passed |
| CP2-02 | [PKSA-yxbx-3c9s-cjt9](#cp2-02) · CVE-2026-128083 · GHSA-63hm-g96r-2m2q | <code>laravel/framework</code> | <code>12.67.0</code> | Low | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 12.71.0 · 13.40.0 | A · Retain latest patched 12.x candidate (12.74.0) if a root runtime consumer is confirmed. | Open · root usage unverified; patch simulation passed |
| CP2-03 | [PKSA-d5tc-s1qs-h781](#cp2-03) · CVE-2026-102279 · GHSA-jh5r-qr3c-85q8 | <code>laravel/framework</code> | <code>12.67.0</code> | Low | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 12.69.0 · 13.30.0 | B · Retain latest patched 12.x candidate (12.74.0) if a root runtime consumer is confirmed. | Open · root usage unverified; patch simulation passed |
| CP2-07 | [PKSA-4hy6-m98j-dz9f](#cp2-07) · CVE-2026-114508 · GHSA-5wcm-3v2w-8362 | <code>laravel/framework</code> | <code>12.67.0</code> | Medium | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 12.68.0 · 13.27.0 | B · Retain latest patched 12.x candidate (12.74.0) if a root runtime consumer is confirmed. | Open · root usage unverified; patch simulation passed |
| CP2-08 | [PKSA-m2dq-1fhr-29b1](#cp2-08) · GHSA-97jj-33gv-5xf9 | <code>league/commonmark</code> | <code>2.10.0</code> | Medium | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 2.10.2 | A · Qualify CommonMark 2.10.2 or later patched 2.10.x. | Open · root usage unverified; patch simulation passed |
| CP2-09 | [PKSA-m4t9-vsgq-8khn](#cp2-09) · GHSA-3q6v-r5mr-hxv8 | <code>league/commonmark</code> | <code>2.10.0</code> | High | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 2.10.2 | A · Qualify CommonMark 2.10.2 or later patched 2.10.x. | Open · root usage unverified; patch simulation passed |
| CP2-17 | [PKSA-qgp8-6q73-5w6n](#cp2-17) · CVE-2026-135802 · GHSA-x625-mp64-q79h | <code>symfony/http-foundation</code> | <code>7.4.17</code> | Unknown | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify root branch patch for this component. | Open · root usage unverified; patch simulation passed |
| CP2-18 | [PKSA-mfk7-7n9q-vfyt](#cp2-18) · CVE-2026-135801 · GHSA-hjm2-6vvq-c899 | <code>symfony/http-foundation</code> | <code>7.4.17</code> | Unknown | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify root branch patch for this component. | Open · root usage unverified; patch simulation passed |
| CP2-19 | [PKSA-24ph-xkrh-y79j](#cp2-19) · CVE-2026-118514 | <code>symfony/http-foundation</code> | <code>7.4.17</code> | Unknown | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Patch same component bundle | Open · root usage unverified; patch simulation passed |
| CP2-20 | [PKSA-xmwy-rmx5-m7h4](#cp2-20) · CVE-2026-108082 · GHSA-r925-mgvr-h9cc | <code>symfony/http-foundation</code> | <code>7.4.17</code> | High | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 5.4.54 · 6.4.46 · 7.4.19 · 8.1.7 | A · Qualify root branch patch for this component. | Open · root usage unverified; patch simulation passed |
| CP2-21 | [PKSA-nxjs-s6hn-vb6m](#cp2-21) · CVE-2026-121619 · GHSA-xg2q-4rrq-657q | <code>symfony/http-foundation</code> | <code>7.4.17</code> | Unknown | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 7.4.23 · 8.1.11 | A · Root owner to qualify HttpFoundation 7.4.23 and explicit trusted proxies if used. | Open · root usage unverified; patch simulation passed |
| CP2-22 | [PKSA-3gxv-7xhq-mgmz](#cp2-22) · CVE-2026-123339 · GHSA-wg5q-m2ww-f3c9 | <code>symfony/http-kernel</code> | <code>7.4.17</code> | Unknown | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify root branch patch for this component. | Open · root usage unverified; patch simulation passed |
| CP2-23 | [PKSA-wtxr-p26d-nn42](#cp2-23) · CVE-2026-45070 · GHSA-vqc8-7275-q272 | <code>symfony/mime</code> | <code>7.4.17</code> | Medium | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 5.4.55 · 6.4.49 · 7.4.22 · 8.1.10 | A · Qualify root branch patch for this component. | Open · root usage unverified; patch simulation passed |
| CP2-24 | [PKSA-y8c5-1b7f-r1gj](#cp2-24) · CVE-2026-118516 | <code>symfony/routing</code> | <code>7.4.17</code> | Unknown | Prod, transitive | [Unknown — further verification required](security-exposure-analysis.md#root-project) | 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11 | A · Qualify root branch patch for this component. | Open · root usage unverified; patch simulation passed |

## Advisory evidence

Ranges below are the effective Composer feed ranges. The Symfony MIME row uses the publisher’s corrected fix. The cited links resolve to public maintainer or advisory database records. Test requirements are linked from the exposure and remediation tables.

Pinned version PHP requirements used by the proposed batches: Laravel 10 ^8.1, Laravel 12 ^8.2, Laravel 13 ^8.3, CommonMark ^7.4 or ^8.0, PhpSpreadsheet ^8.2, phpseclib 3.x >=5.6.1, Symfony 6.4 >=8.1 and 7.4 >=8.2. The listed patched libraries do not require Laravel unless stated. The app as a whole still needs 64-bit PHP 8.3 or later for its current graph. [Dependency blockers and solver output](dependency-blocker-analysis.md)

### CP2-01

Laravel TokenGuard authentication bypass through non-string API credentials. Built-in TokenGuard can mis-handle non-string credential input. Requires a route using that guard.

- Affected range <code><10.50.4&#124;>=11.0.0,<11.56.1&#124;>=12.0.0,<12.68.0&#124;>=13.0.0,<13.27.0</code>
- First fixed 10.50.4 · 11.56.1 · 12.68.0 · 13.27.0
- Published scoring GitHub CVSS v4 9.2, CNA CVSS 4.0 9.2
- [Local exposure and proposed regression](security-exposure-analysis.md#framework-token-guard) · [Advisory record](https://github.com/advisories/GHSA-f9x3-7vq9-cph6) · [Laravel 10 backport](https://github.com/laravel/framework/compare/v10.50.3...v10.50.4)

### CP2-02

Laravel: Task Output Injection - Concurrency Process. Requires the framework process concurrency driver and untrusted output reaching its result handling.

- Affected range <code>>=13.0.0,<13.40.0&#124;<12.71.0</code>
- First fixed 12.71.0 · 13.40.0
- Published scoring GitHub CVSS v4 2.3, CNA CVSS 4.0 2.3
- [Local exposure and proposed regression](security-exposure-analysis.md#framework-other-findings) · [Advisory record](https://github.com/advisories/GHSA-63hm-g96r-2m2q)

### CP2-03

Laravel: XSS in Debug Page Information. Requires enabled debug rendering with the affected exception tooltip data path.

- Affected range <code>>=13.0.0,<13.30.0&#124;<12.69.0</code>
- First fixed 12.69.0 · 13.30.0
- Published scoring GitHub CVSS v3 3.1, CNA CVSS 3.1 3.1
- [Local exposure and proposed regression](security-exposure-analysis.md#framework-other-findings) · [Advisory record](https://github.com/advisories/GHSA-jh5r-qr3c-85q8)

### CP2-04

Laravel Framework: Temporary Signed URL Path Confusion. Requires native framework local-disk temporary serving and a signed URL; distinct from custom auth-bridge links.

- Affected range <code><12.61.1&#124;>=13.0.0,<13.12.0</code>
- First fixed 12.61.1 · 13.12.0
- Published scoring GitHub CVSS v3 4.2
- [Local exposure and proposed regression](security-exposure-analysis.md#framework-other-findings) · [Advisory record](https://github.com/advisories/GHSA-crmm-hgp2-wgrp)

### CP2-05

Laravel Framework: CRLF injection in default email rule. Default email validation can accept malformed addresses. Harm requires a downstream mail or address consumer.

- Affected range <code><12.60.0&#124;>=13.0.0,<=13.9.0</code>
- First fixed 12.60.0 · 13.10.0
- Published scoring GitHub CVSS v3 8.9
- [Local exposure and proposed regression](security-exposure-analysis.md#framework-email-validation) · [Advisory record](https://github.com/advisories/GHSA-5vg9-5847-vvmq)

### CP2-06

Laravel CRLF injection in default email rule. The CVE record covers the same default email-validation issue and explicitly lists Laravel 10.x.

- Affected range <code>>=9.0.0,<10.0.0&#124;>=10.0.0,<11.0.0&#124;>=11.0.0,<12.0.0&#124;>=12.0.0,<12.60.0&#124;>=13.0.0,<13.10.0</code>
- First fixed 12.60.0 · 13.10.0
- Published scoring GitHub CVSS v3 8.9, CNA CVSS 3.1 8.9
- [Local exposure and proposed regression](security-exposure-analysis.md#framework-email-validation) · [Advisory record](https://github.com/advisories/GHSA-5vg9-5847-vvmq)

### CP2-07

Laravel relationship inclusion can trigger unauthorized data destruction. Requires affected relationship inclusion on an endpoint accessible to a read-authorized user.

- Affected range <code>>=13.0.0,<13.27.0&#124;>=12.45.0,<12.68.0</code>
- First fixed 12.68.0 · 13.27.0
- Published scoring GitHub CVSS v3 6.5, CNA CVSS 3.1 6.5
- [Local exposure and proposed regression](security-exposure-analysis.md#root-project) · [Advisory record](https://github.com/advisories/GHSA-5wcm-3v2w-8362)

### CP2-08

league/commonmark: DisallowedRawHtml bypassed when a disallowed tag name ends the raw-HTML literal. Requires processing untrusted Markdown with DisallowedRawHtml/GFM configuration.

- Affected range <code>>=1.3.0,<=2.10.1</code>
- First fixed 2.10.2
- Published scoring GitHub CVSS v3 6.1
- [Local exposure and proposed regression](security-exposure-analysis.md#commonmark) · [Advisory record](https://github.com/advisories/GHSA-97jj-33gv-5xf9)

### CP2-09

league/commonmark: Quadratic-time denial of service in the GitHub Flavored Markdown Table extension block-start scan. Requires enabled table parsing and a path for a sufficiently large untrusted Markdown body.

- Affected range <code>>=2.0.0,<=2.10.1</code>
- First fixed 2.10.2
- Published scoring GitHub CVSS v3 7.5
- [Local exposure and proposed regression](security-exposure-analysis.md#commonmark) · [Advisory record](https://github.com/advisories/GHSA-3q6v-r5mr-hxv8)

### CP2-10

PhpSpreadsheet: XmlScanner Bypass via ISO-2022 Escape Sequences Allows XXE and Denial of Service. A crafted XML-based workbook can evade the scanner's encoding checks; loading a workbook reaches the affected scanner.

- Affected range <code><=1.30.6&#124;>=2.0.0,<=2.1.18&#124;>=2.2.0,<=2.4.7&#124;>=3.3.0,<=3.10.7&#124;>=4.0.0,<=5.9.0</code>
- First fixed 5.10.0 · 3.10.8 · 2.4.8 · 2.1.19 · 1.30.7
- Published scoring GitHub CVSS v4 8.8, CNA CVSS 4.0 8.8
- [Local exposure and proposed regression](security-exposure-analysis.md#spreadsheet-ingress) · [Advisory record](https://github.com/advisories/GHSA-3x94-m842-937c)

### CP2-11

PhpSpreadsheet ODS Reader: Unbounded number-rows-repeated → CPU & Memory Exhaustion (DoS). The tool validates the client filename extension, then IOFactory auto-detects content with the ODS reader in its default set.

- Affected range <code><=1.30.6&#124;>=2.0.0,<=2.1.18&#124;>=2.2.0,<=2.4.7&#124;>=3.3.0,<=3.10.7&#124;>=4.0.0,<=5.9.0</code>
- First fixed 5.10.0 · 3.10.8 · 2.4.8 · 2.1.19 · 1.30.7
- Published scoring GitHub CVSS v4 8.7, CNA CVSS 4.0 8.7
- [Local exposure and proposed regression](security-exposure-analysis.md#spreadsheet-ingress) · [Advisory record](https://github.com/advisories/GHSA-j2w7-387v-m2rq)

### CP2-12

PhpSpreadsheet: SSRF whitelist bypass via unre-validated HTTP redirect in Drawing::setPath external image loading. Requires external-image loading to be explicitly enabled and a reachable redirecting origin.

- Affected range <code><=1.30.6&#124;>=2.0.0,<=2.1.18&#124;>=2.2.0,<=2.4.7&#124;>=3.3.0,<=3.10.7&#124;>=4.0.0,<=5.9.0</code>
- First fixed 5.10.0 · 3.10.8 · 2.4.8 · 2.1.19 · 1.30.7
- Published scoring GitHub CVSS v3 6.4, CNA CVSS 3.1 6.4
- [Local exposure and proposed regression](security-exposure-analysis.md#spreadsheet-ingress) · [Advisory record](https://github.com/advisories/GHSA-2phh-27fw-q4gc)

### CP2-13

PhpSpreadsheet: XmlScanner Bypass via Double-Encoded unentity() TOCTOU Allows XXE and Denial of Service. Requires loading an XML-based workbook; disagreement between scanning and parsing can permit unsafe entity processing.

- Affected range <code>>=3.3.0,<=3.10.7&#124;>=4.0.0,<=5.9.0</code>
- First fixed 5.10.0 · 3.10.8
- Published scoring GitHub CVSS v4 8.8, CNA CVSS 4.0 8.8
- [Local exposure and proposed regression](security-exposure-analysis.md#spreadsheet-ingress) · [Advisory record](https://github.com/advisories/GHSA-rxj4-h86g-25gc)

### CP2-14

phpseclib — non-constant-time X25519 scalar multiplication permits full private-key recovery. Requires repeated timing observations on a reused X25519 private key through the affected implementation.

- Affected range <code>>=4.0.0,<4.0.1&#124;<3.0.57</code>
- First fixed 3.0.57 · 4.0.1
- Published scoring GitHub CVSS v3 6.3, CNA CVSS 3.1 6.3
- [Local exposure and proposed regression](security-exposure-analysis.md#phpseclib) · [Advisory record](https://github.com/advisories/GHSA-q97c-8qh3-fpc6)

### CP2-15

phpseclib unbounded PBKDF iteration count in encrypted key/PFX/CMS parsing enables CPU-exhaustion DoS. Requires accepting untrusted encrypted key/container material for password-based decryption.

- Affected range <code>>=4.0.0,<4.0.3&#124;>=3.0.0,<3.0.58&#124;>=2.0.0,<2.0.56&#124;>=1.0.0,<1.0.31</code>
- First fixed 1.0.31 · 2.0.56 · 3.0.58 · 4.0.3
- Published scoring Maintainer CVSS 3.1 7.5 (High). Composer leaves the severity blank. The repository advisory predates the fixed releases listed by Packagist and the maintainer changelog.
- [Local exposure and proposed regression](security-exposure-analysis.md#phpseclib) · [Advisory record](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-w3p9-g4p2-h3rr) · [phpseclib 3.0.58 release](https://github.com/phpseclib/phpseclib/releases/tag/3.0.58)

### CP2-16

CVE-2026-135803: Filesystem Path Treats Any Prefix Before "://" as a Root, Letting Paths Escape Their Base Directory. Requires using affected path normalization as a containment check on an untrusted path before accessing files.

- Affected range <code>>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code>
- First fixed 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11
- Published scoring No published score verified
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-filesystem) · [Advisory record](https://github.com/advisories/GHSA-3gqv-8wv6-5qw7)

### CP2-17

CVE-2026-135802: Generated URLs Can Point to a Host Chosen by the Client. Requires affected front-controller base-URL handling plus request-derived URL generation.

- Affected range <code>>=2.0.0,<2.1.0&#124;>=2.1.0,<2.2.0&#124;>=2.2.0,<2.3.0&#124;>=2.3.0,<2.4.0&#124;>=2.4.0,<2.5.0&#124;>=2.5.0,<2.6.0&#124;>=2.6.0,<2.7.0&#124;>=2.7.0,<2.8.0&#124;>=2.8.0,<3.0.0&#124;>=3.0.0,<3.1.0&#124;>=3.1.0,<3.2.0&#124;>=3.2.0,<3.3.0&#124;>=3.3.0,<3.4.0&#124;>=3.4.0,<4.0.0&#124;>=4.0.0,<4.1.0&#124;>=4.1.0,<4.2.0&#124;>=4.2.0,<4.3.0&#124;>=4.3.0,<4.4.0&#124;>=4.4.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code>
- First fixed 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11
- Published scoring No published score verified
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-http-and-routing) · [Advisory record](https://github.com/advisories/GHSA-x625-mp64-q79h) · [Symfony maintainer advisory](https://github.com/symfony/symfony/security/advisories/GHSA-5mx8-mwrp-5693)

### CP2-18

CVE-2026-135801: Path Rules Enforced in Front of PHP Can Be Bypassed by Appending the Path to the Script Name. Requires front-controller path interpretation and a protection rule evaluated in front of PHP.

- Affected range <code>>=5.4.50,<5.4.56&#124;>=6.4.29,<6.4.50&#124;>=7.3.7,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code>
- First fixed 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11
- Published scoring No published score verified
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-http-and-routing) · [Advisory record](https://github.com/advisories/GHSA-hjm2-6vvq-c899) · [Symfony maintainer advisory](https://github.com/symfony/symfony/security/advisories/GHSA-3h27-hjv7-fqjx)

### CP2-19

CVE-2026-118514: HEAD Requests Bypass the methods Option of security.access_control Rules and Firewalls: Incomplete Fix for CVE-2026-45075. Requires Symfony method-specific RequestMatcher rules or firewalls with implicit GET/HEAD routing behavior.

- Affected range <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code>
- First fixed 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11
- Published scoring CNA CVSS 4.0 6.3
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-http-and-routing) · [Advisory record](https://symfony.com/cve-2026-118514)

### CP2-20

CVE-2026-108082: ReDoS in HeaderUtils::split() Reachable Through the Cache-Control Request Header. Affected Cache-Control parsing occurs during request header construction. Origin or upstream header limits affect exposure.

- Affected range <code>>=5.4.1,<5.4.54&#124;>=6.0.1,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.46&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.19&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.7</code>
- First fixed 5.4.54 · 6.4.46 · 7.4.19 · 8.1.7
- Published scoring GitHub CVSS v4 8.7, CNA CVSS 4.0 8.7
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-http-and-routing) · [Advisory record](https://github.com/advisories/GHSA-r925-mgvr-h9cc)

### CP2-21

The "private_ranges" Trusted Proxies Shortcut Trusts Clients Presenting an IPv4-Mapped, 6to4, Teredo or NAT64 Address as Reverse Proxies. Requires the private-ranges proxy shortcut. This advisory does not match the app's Symfony 6.4 lock.

- Affected range <code>>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code>
- First fixed 7.4.23 · 8.1.11
- Published scoring CNA CVSS 4.0 6.3
- [Local exposure and proposed regression](security-exposure-analysis.md#root-project) · [Advisory record](https://github.com/symfony/symfony/security/advisories/GHSA-xg2q-4rrq-657q)

### CP2-22

Inline Fragments Let Untrusted Forwarded Headers Set the Host, Scheme and Port of the URLs Generated for the Main Request. Requires Symfony inline fragment rendering and forwarded request context reuse.

- Affected range <code>>=2.8.44,<3.0.0&#124;>=3.4.14,<4.0.0&#124;>=4.0.14,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code>
- First fixed 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11
- Published scoring CNA CVSS 4.0 2.3
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-http-and-routing) · [Advisory record](https://github.com/symfony/symfony/security/advisories/GHSA-wg5q-m2ww-f3c9)

### CP2-23

CVE-2026-45070: Email Header Injection via Non-Token Characters in Mime Parameter Names. Requires attacker-controlled structured MIME parameter names. This is distinct from the Laravel email-address validation issue.

- Affected range <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.55&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.49&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.22&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.10</code>
- First fixed 5.4.55 · 6.4.49 · 7.4.22 · 8.1.10
- Published scoring GitHub CVSS v4 4.9, CNA CVSS 4.0 6.3
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-mime) · [Symfony corrected advisory](https://symfony.com/cve-2026-45070) · [Advisory record](https://github.com/advisories/GHSA-vqc8-7275-q272)

### CP2-24

CVE-2026-118516: Host Placeholders Can Match the Start of the Path in Compiled URL Matchers, Bypassing Path-Based Access Control. Requires a dynamic host placeholder in compiled matching and relevant access rules.

- Affected range <code>>=4.1.0,<4.2.0&#124;>=4.2.0,<4.3.0&#124;>=4.3.0,<4.4.0&#124;>=4.4.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code>
- First fixed 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11
- Published scoring CNA CVSS 4.0 6.3
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-http-and-routing) · [Advisory record](https://symfony.com/cve-2026-118516)

### CP2-25

Exponential and Quadratic Parse Times in the YAML Parser Let a Single Document Hold a Process. Requires a process that parses an untrusted YAML document using affected parser paths.

- Affected range <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.56&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.50&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.23&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.11</code>
- First fixed 5.4.56 · 6.4.50 · 7.4.23 · 8.1.11
- Published scoring CNA CVSS 4.0 8.7
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-yaml) · [Advisory record](https://github.com/symfony/symfony/security/advisories/GHSA-hwfg-qwvh-2wfx)

### CP2-26

CVE-2026-109413: Unbounded Recursion in the YAML Inline Lexer Lets a Single Document Crash the Process. Requires a YAML parse with excessive nesting through the inline lexer.

- Affected range <code>>=2.0.0,<3.0.0&#124;>=3.0.0,<4.0.0&#124;>=4.0.0,<5.0.0&#124;>=5.0.0,<5.1.0&#124;>=5.1.0,<5.2.0&#124;>=5.2.0,<5.3.0&#124;>=5.3.0,<5.4.0&#124;>=5.4.0,<5.4.54&#124;>=6.0.0,<6.1.0&#124;>=6.1.0,<6.2.0&#124;>=6.2.0,<6.3.0&#124;>=6.3.0,<6.4.0&#124;>=6.4.0,<6.4.45&#124;>=7.0.0,<7.1.0&#124;>=7.1.0,<7.2.0&#124;>=7.2.0,<7.3.0&#124;>=7.3.0,<7.4.0&#124;>=7.4.0,<7.4.18&#124;>=8.0.0,<8.1.0&#124;>=8.1.0,<8.1.6</code>
- First fixed 5.4.54 · 6.4.45 · 7.4.18 · 8.1.6
- Published scoring GitHub CVSS v4 8.7, CNA CVSS 4.0 8.7
- [Local exposure and proposed regression](security-exposure-analysis.md#symfony-yaml) · [Advisory record](https://github.com/advisories/GHSA-2v3c-qxhr-7vpv)
