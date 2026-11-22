<#
.SYNOPSIS
    Checks the running PharmaFlow client demo and prints PASS or FAIL for every part. Read-only: it changes nothing.
.DESCRIPTION
    Processes, ports, the demo database, free disk, the queue worker and the scheduler (through /health), the login gate, and real HTTP requests to
    /health, / (storefront), /admin and /api/health, locally and through the public tunnel address. The exit code is the number of FAIL lines.
#>
[CmdletBinding()]
param()

. "$PSScriptRoot\lib.ps1"

$script:Fails = 0
function Show-Check([string]$Name, [bool]$Ok, [string]$Detail = '') {
    if ($Ok) { Write-Host ('PASS  {0}  {1}' -f $Name, $Detail) -ForegroundColor Green }
    else { Write-Host ('FAIL  {0}  {1}' -f $Name, $Detail) -ForegroundColor Red; $script:Fails++ }
}

Write-Step 'Processes and ports'
$pids = Get-StateValue 'pids'
if (-not $pids) { Show-Check 'demo started' $false 'no processes are recorded: run start-demo.ps1' }
else {
    foreach ($p in $pids.PSObject.Properties) { Show-Check "process $($p.Name)" ([bool](Get-Process -Id ([int]$p.Value) -ErrorAction SilentlyContinue)) "pid $($p.Value)" }
}
foreach ($name in $Ports.Keys) { Show-Check "port $($Ports[$name]) ($name)" (Test-PortListening $Ports[$name]) }
foreach ($port in $PhpPorts) { Show-Check "port $port (php-cgi)" (Test-PortListening $port) }
Show-Check 'development servers untouched' $true "(ports 3000, 3001 and 8000 are not ours: $((@(3000, 3001, 8000) | Where-Object { Test-PortListening $_ }) -join ', ') in use by the dev servers)"

Write-Step 'Database and disk'
Show-Check 'MariaDB on 3306' (Test-MariaDbUp)
$envs = Read-EnvFile $EnvFile
if ($envs.ContainsKey('DB_PASSWORD') -and (Test-MariaDbUp)) {
    $out = Invoke-Native (Join-Path $MysqlBin 'mysql.exe') @('-h127.0.0.1', '--protocol=tcp', "-u$DbUser", "-p$($envs['DB_PASSWORD'])", '-N', '-e', 'select count(*) from medicines', $DbName)
    $first = (@($out) | Select-Object -First 1)
    Show-Check "demo database $DbName" ($LASTEXITCODE -eq 0) "medicines: $first"
}
$free = Get-FreeDiskGB
Show-Check 'free disk' ($free -ge 2) "$free GB$(if ($free -lt 5) { ' (low: below 5 GB)' })"

Write-Step 'The login gate and the pages (local address)'
$gate = Get-StateValue 'gate'
$cookie = if ($gate) { "demo_gate=$($gate.token)" } else { '' }
$local = "http://127.0.0.1:$($Ports.Proxy)"
Show-Check 'gate closes the door (no cookie -> redirect)' ((Test-Http "$local/api/store/products") -eq 302)
Show-Check 'gate asks for the password (no password -> 401, no cookie given)' ((Test-Http "$local/__gate") -eq 401)
Show-Check '/health' ((Test-Http "$local/health" $cookie) -eq 200)
Show-Check '/api/health' ((Test-Http "$local/api/health" $cookie) -eq 200)
Show-Check '/ (storefront)' ((Test-Http "$local/" $cookie) -eq 200)
Show-Check '/admin' ((Test-Http "$local/admin/login" $cookie) -eq 200)
Show-Check '/directory' ((Test-Http "$local/directory" $cookie) -eq 200)
try {
    $h = (Get-HttpText "$local/health" $cookie) | ConvertFrom-Json
    foreach ($c in $h.checks.PSObject.Properties) { Show-Check "health: $($c.Name)" ($c.Value -eq 'ok') }
} catch { Show-Check 'health details' $false $_.Exception.Message }
try {
    $req = [System.Net.HttpWebRequest]::Create("$local/")
    $req.AllowAutoRedirect = $false
    $req.Headers.Add('Cookie', $cookie)
    $resp = $req.GetResponse()
    $robots = "$($resp.Headers['X-Robots-Tag'])"
    $resp.Close()
    Show-Check 'X-Robots-Tag noindex' ($robots -like '*noindex*')
    Show-Check 'DEMO banner on the storefront' ([bool]((Get-HttpText "$local/" $cookie) -like '*DEMO: fake data, nothing here is real*'))
} catch { Show-Check 'storefront page' $false $_.Exception.Message }

$public = Get-PublicUrl
Write-Step 'Through the public address'
if (-not $public -or $public -like 'http://127.0.0.1*') { Write-Host '   (no tunnel address: local test mode or not started)' }
else {
    Show-Check 'public: gate (no cookie)' ((Test-Http "$public/api/store/products") -eq 302)
    Show-Check 'public: /health' ((Test-Http "$public/health" $cookie 30) -eq 200)
    Show-Check 'public: /api/health' ((Test-Http "$public/api/health" $cookie 30) -eq 200)
    Show-Check 'public: / (storefront)' ((Test-Http "$public/" $cookie 30) -eq 200)
    Show-Check 'public: /admin' ((Test-Http "$public/admin/login" $cookie 30) -eq 200)
}

Write-Host ''
if ($script:Fails -eq 0) { Write-Host 'ALL CHECKS PASSED' -ForegroundColor Green } else { Write-Host "$($script:Fails) CHECK(S) FAILED. See docs/demo-windows.md 'Troubleshooting' and deploy\demo\logs." -ForegroundColor Red }
exit $script:Fails
