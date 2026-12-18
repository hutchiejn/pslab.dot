# Checkpoint 3B network isolation report

## Verified offline guest

Windows 11 Pro had the Windows Sandbox optional feature enabled. The current shell was not elevated. No Docker or Podman executable was found and WSL listed no registered distributions. The installed Sandbox ran the synthetic probe without any host network setting changes. [Windows Sandbox installation and requirements](https://learn.microsoft.com/en-us/windows/security/application-security/application-isolation/windows-sandbox/windows-sandbox-install)

The temporary `Probe.wsb` set `<Networking>Disable</Networking>` and disabled clipboard, audio, video, printer and vGPU sharing. It mapped a read-only directory containing the probe script and a separate writable directory for the JSON result. The guest received no repository, PHP runtime, credential, host DB socket or app files. [Windows Sandbox configuration](https://learn.microsoft.com/en-us/windows/security/application-security/application-isolation/windows-sandbox/windows-sandbox-configure-using-wsb-file)

| Probe | Observation |
|---|---|
| Guest network adapters | 0 active |
| Guest IPv4 and IPv6 default routes | 0 |
| Preferred non-loopback guest addresses | 0 |
| Local synthetic TCP | IPv4 loopback connection to a temporary guest listener succeeded |
| Child process | Unprofiled PowerShell child repeated default-route assertion and exited 0 |

Elapsed wall time from writing the WSB configuration to the mapped evidence file was approximately **87.1 seconds**. The first 38-second polling window ended while the guest was starting. Following a read-only check, the result was available. The JSON SHA-256 was `FF0FBD5B52484BAEF8057AAECB71E2BCB59F9D622E2AD462D8C98194776510FF`. The temporary probe client was closed after collecting evidence.

## Qualification scope

### CP3B.6 application process evidence

The application guest retained the same networking-disabled Windows Sandbox and mapping policy. The extended probe verified local loopback and outbound refusal through native cURL and Guzzle, Chromium navigation, and a PHP child launched by a real Laravel database queue worker. That child exercised stream loopback, reserved IPv4 and IPv6 destinations, a loopback redirect to the reserved destination, an explicit external proxy to the reserved address, and an unresolved synthetic DNS name. A Chromium worker completed a same-origin loopback request and could not reach the reserved external address. The guest inherited no proxy settings into the tested children. No live service was contacted.

The initial worker probe ran on Chromium's error document after the navigation failure. The corrected probe reloads the loopback page before launching the worker and verifies a positive path within that worker. The host validated the replay with exit 0 in 41.7 seconds. Receipt `%TEMP%\pslab-safety-e288a9bda4ed4c5f80e58dd58a4ce153\evidence\result.json`, SHA-256 `FC99A164D052602C34F4D3F996E26EF823E673FE67269F5705A89E27A5849854`. The DNS case used a reserved `.invalid` name. The inactive guest adapters and routes provide the external boundary independently of that case.

This proves network interface/route isolation and a local canary on one disposable Windows guest. A sandboxing primitive is available for the future runner. The application launcher, child PHP/Artisan, browser, independent SDK, cURL, external DNS/IPv6 canary, proxy/redirect and unrestricted host invocation protections remain unqualified. No network request was made to an external test or production destination to obtain this result.

The first checkpoint remains blocked by the direct host Artisan path. A CLI invocation outside the guest is not subject to the guest's networking restrictions. [Implementation status and gate](isolation-implementation-report.md)

