function Get-ResultTestCounts([string] $path) {
    [xml] $xml = [IO.File]::ReadAllText($path)
    $suite = $xml.SelectSingleNode('/testsuites/testsuite')
    if ($null -eq $suite) { throw 'Missing PHPUnit suite in JUnit evidence.' }
    $counts = [ordered]@{}
    foreach ($field in 'tests', 'assertions', 'failures', 'errors') {
        $value = 0
        if (![int]::TryParse($suite.GetAttribute($field), [ref] $value) -or $value -lt 0) {
            throw "Invalid PHPUnit count in JUnit evidence: $field."
        }
        $counts[$field] = $value
    }
    return $counts
}

function Publish-ResultReceipt($receipt, [string] $directory) {
    $temporary = Join-Path $directory 'result.tmp'
    $final = Join-Path $directory 'result.json'
    $json = ConvertTo-Json -InputObject $receipt -Depth 10 -ErrorAction Stop
    [IO.File]::WriteAllText($temporary, $json)
    [IO.File]::Move($temporary, $final)
    if (([IO.FileInfo]::new($final)).Length -ne [Text.Encoding]::UTF8.GetByteCount($json)) {
        throw 'Published evidence has an unexpected size.'
    }
}

function Wait-ResultReceipt([string] $directory, [string] $runId, [string] $profile, [int] $timeoutSeconds = 360) {
    $path = Join-Path $directory 'result.json'
    $timer = [Diagnostics.Stopwatch]::StartNew()
    while (![IO.File]::Exists($path) -and $timer.Elapsed.TotalSeconds -lt $timeoutSeconds) {
        Start-Sleep -Milliseconds 250
    }
    if (![IO.File]::Exists($path)) { throw 'No Windows Sandbox result arrived before the timeout.' }

    $result = ConvertFrom-Json -InputObject ([IO.File]::ReadAllText($path)) -ErrorAction Stop
    $checkpoint = switch ($profile) {
        'admin-forms' { 'AdminForms' }
        'mariadb' { 'CP3B.3' }
        'queue' { 'CP3B.4' }
        'external' { 'CP3B.5' }
        'network' { 'CP3B.6' }
        'storage' { 'CP3B.7' }
        'sqlite' { 'CP3B.2' }
        default { throw 'Unknown result receipt profile.' }
    }
    $databaseProfile = if ($profile -eq 'mariadb') { 'mariadb' } else { 'sqlite' }
    if ($result.schema_version -ne 1 -or $result.run_id -cne $runId -or $result.database_profile -cne $databaseProfile -or
        $result.checkpoint -cne $checkpoint -or $result.php_version -ne '8.5.13' -or
        ($result.exit_code -isnot [int] -and $result.exit_code -isnot [long]) -or $result.exit_code -lt 0 -or
        $result.status -cne $(if ($result.exit_code -eq 0) { 'completed' } else { 'failed' })) {
        throw 'Windows Sandbox returned mismatched or incomplete evidence.'
    }

    $started = [DateTimeOffset]::MinValue
    $finished = [DateTimeOffset]::MinValue
    if (![DateTimeOffset]::TryParse([string] $result.started_at, [ref] $started) -or
        ![DateTimeOffset]::TryParse([string] $result.completed_at, [ref] $finished) -or $finished -lt $started) {
        throw 'Windows Sandbox returned invalid execution timestamps.'
    }

    if ($result.status -eq 'completed' -and (!$result.network -or !$result.runtime -or
        !@($result.checks).Count -or !@($result.application_checks).Count -or
        @(@($result.checks) + @($result.application_checks) | Where-Object { $_.passed -ne $true }).Count)) {
        throw 'Windows Sandbox success receipt lacks passing safety checks.'
    }
    if ($profile -eq 'admin-forms' -and $result.exit_code -eq 0 -and
        !($result.application_checks | Where-Object { $_.id -ceq 'Admin plan visibility persists and controls public plan cards' -and $_.passed -eq $true })) {
        throw 'Windows Sandbox success receipt lacks the admin plan visibility check.'
    }
    if ($profile -eq 'mariadb' -and ($null -ne $result.phpunit -or $result.exit_code -eq 0)) {
        $test = $result.phpunit
        if (!$test -or @(@($test.exit_code, $test.tests, $test.assertions, $test.failures, $test.errors) |
            Where-Object { ($_ -isnot [int] -and $_ -isnot [long]) -or $_ -lt 0 }).Count -or
            ($test.exit_code -ne 0 -and $test.exit_code -ne $result.exit_code) -or
            ($test.exit_code -eq 0 -and ($test.tests -lt 1 -or $test.assertions -lt 1 -or $test.failures -ne 0 -or $test.errors -ne 0)) -or
            $result.cleanup_status -notin @('completed', 'failed') -or
            ($result.exit_code -eq 0 -and $result.cleanup_status -ne 'completed')) {
            throw 'Windows Sandbox returned inconsistent PHPUnit or cleanup evidence.'
        }
        foreach ($name in @('maria-phpunit.log', 'maria-junit.xml', 'maria-events.txt', 'database-stage.txt')) {
            $artifact = Join-Path $directory $name
            $digest = $result.artifacts.$name
            if (!$digest -or ![IO.File]::Exists($artifact) -or (Get-FileHash -LiteralPath $artifact).Hash -cne $digest) {
                throw "Windows Sandbox returned a missing or mismatched artifact: $name."
            }
        }
        $counts = Get-ResultTestCounts (Join-Path $directory 'maria-junit.xml')
        foreach ($field in $counts.Keys) {
            if ($counts[$field] -ne $test.$field) { throw "Receipt does not match the PHPUnit JUnit count: $field." }
        }
        $events = [IO.File]::ReadAllText((Join-Path $directory 'maria-events.txt'))
        if ($events -notmatch ('(?m)^PHPUnit Finished \(Shell Exit Code: {0}\)\r?$' -f $test.exit_code)) {
            throw 'Receipt does not match the PHPUnit event exit code.'
        }
    }
    return $result
}
