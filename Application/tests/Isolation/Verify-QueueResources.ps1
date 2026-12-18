$probeArguments = "$phpFlags vendor/bin/phpunit --do-not-cache-result tests/Isolation/QueueBoundaryProbeTest.php"
$sqlQueueProbe = Invoke-ApplicationProbe $php $probeArguments
Add-ApplicationCheck 'CP3B.4 real SQL and sync queues, cache and scheduler mutex' ($sqlQueueProbe.exit -eq 0 -and !$sqlQueueProbe.errors -and $sqlQueueProbe.output -match 'OK \(1 test,') $sqlQueueProbe

$missingRedis = Invoke-ApplicationProbe $php $probeArguments @{ PSLAB_QUEUE_PROBE = 'redis' }
Add-ApplicationCheck 'CP3B.4 refuses Redis without guest provisioning' ($missingRedis.exit -ne 0 -and $missingRedis.output -match 'requires a guest-provisioned Redis profile') $missingRedis
$lease = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
$lease.Start()
try { $port = $lease.LocalEndpoint.Port } finally { $lease.Stop() }
if ($port -lt 49152 -or $port -gt 65535) { throw 'Redis requires a guest-local ephemeral port.' }
$password = [Guid]::NewGuid().ToString('N')
$redisDir = "$root\tmp\redis"
$null = New-Item -ItemType Directory -Path $redisDir
@('bind 127.0.0.1', "port $port", 'protected-mode yes', 'save ""', 'appendonly no', 'dir .', "requirepass $password") |
    Set-Content -LiteralPath "$redisDir\redis.conf" -Encoding ASCII
$server = Start-Process -FilePath "$root\redis\redis-server.exe" -ArgumentList 'redis.conf' -WorkingDirectory $redisDir -WindowStyle Hidden -PassThru -RedirectStandardOutput "$redisDir\redis.out" -RedirectStandardError "$redisDir\redis.err"
$profilePath = "$root\redis-profile.json"
try {
    $net = [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties()
    for ($attempt = 0; $attempt -lt 25 -and !$server.HasExited; $attempt++) {
        if ($net.GetActiveTcpListeners() | Where-Object Port -eq $port) { break }
        Start-Sleep -Milliseconds 400
    }
    $bindings = Invoke-ApplicationProbe "$env:windir\System32\netstat.exe" '-ano -p tcp'
    $rows = @($bindings.output -split '\r?\n' | Where-Object { $_ -match ('(?m)^\s*TCP\s+\S+:{0}\s+\S+\s+LISTENING\s+\d+\s*$' -f $port) })
    $expected = '^\s*TCP\s+127\.0\.0\.1:{0}\s+\S+\s+LISTENING\s+{1}\s*$' -f $port, $server.Id
    Add-ApplicationCheck 'CP3B.4 dedicated Redis listener owns only guest loopback' ($bindings.exit -eq 0 -and $rows.Count -eq 1 -and $rows[0] -match $expected) @{ rows = $rows.Count; server_exited = $server.HasExited }
    [ordered]@{ run_id = $manifest.run_id; port = $port; password = $password } | ConvertTo-Json -Compress |
        Set-Content -LiteralPath $profilePath -Encoding ASCII
    $redisProbe = Invoke-ApplicationProbe $php $probeArguments @{ PSLAB_QUEUE_PROBE = 'redis' }
    Add-ApplicationCheck 'CP3B.4 real Redis queue, database selection, flush and scheduler mutex' ($redisProbe.exit -eq 0 -and !$redisProbe.errors -and $redisProbe.output -match 'OK \(1 test,') $redisProbe
} finally {
    if (!$server.HasExited) { $server.Kill() }
    if (!$server.WaitForExit(10000)) { throw 'The guest Redis process did not stop.' }
    $server.Dispose()
    if ([IO.File]::Exists($profilePath)) { [IO.File]::Delete($profilePath) }
}
