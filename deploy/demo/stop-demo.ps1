<#
.SYNOPSIS
    Stops the PharmaFlow client demo (every process it started). The development servers on ports 3000, 3001 and 8000 are never touched.
.DESCRIPTION
    Stops the tunnel, Caddy, the php-cgi workers, the queue worker, the scheduler, the admin and the storefront. XAMPP MariaDB is left running (the
    development database may be using it). The demo data stays in the database pharmaflow_demo until the next reset.
#>
[CmdletBinding()]
param()

. "$PSScriptRoot\lib.ps1"

Write-Step 'Stopping the demo'
$pids = Get-StateValue 'pids'
$stopped = 0
if ($pids) {
    foreach ($p in $pids.PSObject.Properties) {
        $id = [int]$p.Value
        if (Get-Process -Id $id -ErrorAction SilentlyContinue) { Stop-DemoTree $id; $stopped++; Write-Ok "stopped $($p.Name)" }
    }
}

# A sweep for leftovers on the demo's own ports. Only a process that clearly belongs to the demo is stopped: a program that lives in deploy\demo, a
# php-cgi started with -b 127.0.0.1:910x, or a node process running from deploy\demo\data\release.
$wmi = @{}
foreach ($proc in Get-CimInstance Win32_Process -ErrorAction SilentlyContinue) { $wmi[[int]$proc.ProcessId] = $proc }
foreach ($port in (@($Ports.Values) + $PhpPorts)) {
    $owner = Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue | Select-Object -First 1
    if (-not $owner) { continue }
    $w = $wmi[[int]$owner.OwningProcess]
    if (-not $w) { continue }
    $cmd = "$($w.ExecutablePath) $($w.CommandLine)"
    $isDemo = $cmd -like '*\deploy\demo\*' -or ($cmd -like '*php-cgi*' -and $cmd -like '*-b 127.0.0.1:910*')
    if ($isDemo) { Stop-DemoTree ([int]$owner.OwningProcess); $stopped++; Write-Ok "stopped a leftover on port $port" }
    else { Write-Warn "port $port is used by $($w.Name), which is not part of the demo: left alone" }
}

Set-StateValue 'pids' $null
Remove-Item $UrlFile -Force -ErrorAction SilentlyContinue
if ($stopped -eq 0) { Write-Host '   Nothing was running.' } else { Write-Ok "$stopped process(es) stopped" }
Write-Host '   XAMPP MariaDB was left running. The development servers were not touched.'
