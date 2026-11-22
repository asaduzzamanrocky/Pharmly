<#
.SYNOPSIS
    Starts the PharmaFlow client demo and prints the public address, the gate password and the demo logins.
.DESCRIPTION
    Starts (all hidden, so closing this window does NOT stop the demo): a free Cloudflare quick tunnel, four php-cgi workers, Caddy (the one local
    reverse proxy and login gate), the queue worker, the scheduler, the admin and the storefront. Everything listens on 127.0.0.1 only; the tunnel makes
    an OUTBOUND connection, so no router port and no Windows Firewall rule is needed. Run stop-demo.ps1 to stop it.
    The PC must stay on and awake while the client uses the demo.
.PARAMETER NoTunnel
    Local test only: serve on http://127.0.0.1:8080 and do not start the tunnel.
.PARAMETER PublicUrl
    A fixed address from a NAMED Cloudflare tunnel (docs/demo-windows.md "a fixed address"). The quick tunnel is not started; run
    "cloudflared tunnel run <name>" yourself in a second window.
#>
[CmdletBinding()]
param([switch]$NoTunnel, [string]$PublicUrl = '')

. "$PSScriptRoot\lib.ps1"

$apiDir = Join-Path $Release 'api'
if (-not (Test-Path (Join-Path $apiDir 'vendor\autoload.php')) -or -not (Test-Path $EnvFile)) { Stop-Demo 'The demo is not set up yet. Run .\deploy\demo\setup-demo.ps1 first.' }
$state = Get-State
$gate = Get-StateValue 'gate'
if (-not $gate) { Stop-Demo 'The gate password is missing. Run .\deploy\demo\setup-demo.ps1 again.' }
$gatePassword = (Get-Content $GatePasswordFile -Raw).Trim()

Write-Step '1. Is it already running?'
$pids = Get-StateValue 'pids'
if ($pids) {
    $alive = @($pids.PSObject.Properties | Where-Object { Get-Process -Id ([int]$_.Value) -ErrorAction SilentlyContinue })
    if ($alive.Count -gt 0) {
        Write-Ok 'The demo is already running.'
        Write-Host "   Address : $(Get-PublicUrl)"
        Write-Host "   Gate    : user 'demo', password in deploy\demo\gate-password.txt"
        Write-Host '   Check it with .\deploy\demo\demo-doctor.ps1, stop it with .\deploy\demo\stop-demo.ps1'
        exit 0
    }
}

Write-Step '2. Disk, ports and the database'
$free = Get-FreeDiskGB
if ($free -lt 2) { Stop-Demo "Only $free GB free: below the 2 GB limit." }
foreach ($p in (@($Ports.Values) + $PhpPorts)) {
    if (Test-PortListening $p) { Stop-Demo "Port $p is already in use by $((Get-PortOwner $p).ProcessName). Run .\deploy\demo\stop-demo.ps1, or see docs/demo-windows.md 'Ports in use'." }
}
Start-MariaDb
Write-Ok "$free GB free, ports free, MariaDB running"
Invoke-LogRotation
$caddy = Join-Path $BinDir 'caddy.exe'
$cloudflared = Join-Path $BinDir 'cloudflared.exe'
if (-not (Test-Path $caddy) -or -not (Test-Path $cloudflared)) { Stop-Demo 'Caddy or cloudflared is missing. Run .\deploy\demo\setup-demo.ps1.' }
$newPids = [ordered]@{}

Write-Step '3. The public address'
if ($PublicUrl) {
    if ($PublicUrl -notmatch '^https://[A-Za-z0-9.-]+/?$') { Stop-Demo 'PublicUrl must look like https://demo.yourdomain.com' }
    $publicUrl = $PublicUrl.TrimEnd('/')
    Write-Warn 'Named tunnel mode: start "cloudflared tunnel run" yourself (docs/demo-windows.md).'
} elseif ($NoTunnel) {
    $publicUrl = "http://127.0.0.1:$($Ports.Proxy)"
    Write-Warn 'Local test mode: no tunnel. Only this PC can open it.'
} else {
    $tunnelLog = Join-Path $LogDir 'cloudflared.log'
    Remove-Item $tunnelLog -Force -ErrorAction SilentlyContinue
    $newPids['cloudflared'] = Start-DemoProcess 'cloudflared' $cloudflared "tunnel --url http://127.0.0.1:$($Ports.Proxy) --no-autoupdate" $DemoDir
    $publicUrl = ''
    for ($i = 0; $i -lt 60 -and -not $publicUrl; $i++) {
        Start-Sleep -Seconds 2
        if (Test-Path $tunnelLog) {
            $m = [regex]::Match((Get-Content $tunnelLog -Raw), 'https://[a-z0-9-]+\.trycloudflare\.com')
            if ($m.Success) { $publicUrl = $m.Value }
        }
    }
    if (-not $publicUrl) {
        Stop-DemoTree $newPids['cloudflared']
        Stop-Demo 'The tunnel did not give an address within two minutes. See logs\cloudflared.log and docs/demo-windows.md "Tunnel not starting". Use -NoTunnel to test locally.'
    }
}
Set-Content -Path $UrlFile -Value $publicUrl -Encoding ASCII
$uri = [uri]$publicUrl
$hostPort = if ($uri.IsDefaultPort) { $uri.Host } else { "$($uri.Host):$($uri.Port)" }
# The local address is always allowed too (only this PC can reach it): it lets you test from this PC while the tunnel is up.
$localHosts = "127.0.0.1:$($Ports.Proxy),localhost:$($Ports.Proxy)"
$statefulHosts = if ($NoTunnel -and -not $PublicUrl) { $localHosts } else { "$hostPort,$localHosts" }
# One address serves both apps, so "stateful" (cookie login with CSRF) must be limited to the ADMIN's pages: Sanctum matches the page address, and "host/admin"
# matches only pages under /admin. The storefront's own API calls (bearer tokens, no CSRF token) then stay stateless.
$statefulHosts = (($statefulHosts -split ',') | ForEach-Object { "$_/admin" }) -join ','

Write-Ok $publicUrl

Write-Step '4. Point the demo at its address (cookies, Sanctum, CORS, links) and warm the caches'
Set-EnvValue $EnvFile 'APP_URL' $publicUrl
Set-EnvValue $EnvFile 'STOREFRONT_URL' $publicUrl
Set-EnvValue $EnvFile 'SANCTUM_STATEFUL_DOMAINS' $statefulHosts
Set-EnvValue $EnvFile 'CORS_ALLOWED_ORIGINS' $(if ($NoTunnel -and -not $PublicUrl) { $publicUrl } else { "$publicUrl,http://127.0.0.1:$($Ports.Proxy)" })
Set-EnvValue $EnvFile 'SESSION_SECURE_COOKIE' $(if ($uri.Scheme -eq 'https') { 'true' } else { 'false' })
Copy-Item -Path $EnvFile -Destination (Join-Path $apiDir '.env') -Force
Push-Location $apiDir
try {
    $null = Invoke-Native $Php @('artisan', 'optimize:clear')
    $null = Invoke-Native $Php @('artisan', 'optimize')
    if ($LASTEXITCODE -ne 0) { $null = Invoke-Native $Php @('artisan', 'config:cache') }
} finally { Pop-Location }
Invoke-DemoArtisan @('migrate', '--force')
Write-Ok 'configuration written and cached; database is up to date'

Write-Step '5. Start the demo (hidden processes)'
$envFileValues = Read-EnvFile $EnvFile
$phpUpstreams = ($PhpPorts | ForEach-Object { "127.0.0.1:$_" }) -join ' '
$caddyText = Get-Content (Join-Path $DemoDir 'Caddyfile.template') -Raw
$map = @{
    '@@LOG_DIR@@' = ($LogDir -replace '\\', '/'); '@@PROXY_PORT@@' = "$($Ports.Proxy)"; '@@INTERNAL_PORT@@' = "$($Ports.Internal)"; '@@ADMIN_PORT@@' = "$($Ports.Admin)"
    '@@STOREFRONT_PORT@@' = "$($Ports.Storefront)"; '@@PHP_PUBLIC@@' = ((Join-Path $apiDir 'public') -replace '\\', '/'); '@@PHP_UPSTREAMS@@' = $phpUpstreams
    '@@STORAGE_PUBLIC@@' = ((Join-Path $apiDir 'storage\app\public') -replace '\\', '/'); '@@GATE_USER@@' = $gate.user; '@@GATE_HASH@@' = $gate.hash; '@@GATE_TOKEN@@' = $gate.token
}
foreach ($k in $map.Keys) { $caddyText = $caddyText.Replace($k, $map[$k]) }
$caddyfile = Join-Path $DemoDir 'Caddyfile'
Set-Content -Path $caddyfile -Value $caddyText -Encoding ASCII
$validate = Invoke-Native $caddy @('validate', '--config', $caddyfile, '--adapter', 'caddyfile')
if ($LASTEXITCODE -ne 0) { Stop-Demo "The generated Caddyfile is not valid: $($validate -join ' '). See docs/demo-windows.md '502 from the proxy'." }

foreach ($port in $PhpPorts) {
    $newPids["php-cgi-$port"] = Start-DemoProcess "php-cgi-$port" $PhpCgi "-b 127.0.0.1:$port" (Join-Path $apiDir 'public') @{ PHP_FCGI_MAX_REQUESTS = '0' }
}
$caddyData = Join-Path $DataDir 'caddy'
New-Item -ItemType Directory -Force -Path $caddyData | Out-Null
$newPids['caddy'] = Start-DemoProcess 'caddy' $caddy "run --config `"$caddyfile`" --adapter caddyfile" $DemoDir @{ XDG_DATA_HOME = $caddyData; XDG_CONFIG_HOME = $caddyData }
$newPids['queue'] = Start-DemoLoop 'queue' $Php 'artisan queue:work --sleep=3 --tries=3 --max-time=3600' $apiDir
$newPids['scheduler'] = Start-DemoLoop 'scheduler' $Php 'artisan schedule:work' $apiDir
$node = Get-DemoNode
$nextCli = 'node_modules\next\dist\bin\next'
$newPids['admin'] = Start-DemoProcess 'admin' $node "$nextCli start -p $($Ports.Admin) -H 127.0.0.1" (Join-Path $Release 'admin') @{ NODE_ENV = 'production'; NEXT_PUBLIC_BASE_PATH = '/admin'; NEXT_PUBLIC_DEMO_MODE = 'true'; NEXT_PUBLIC_STOREFRONT_URL = '/'; API_PROXY_TARGET = "http://127.0.0.1:$($Ports.Internal)" }
$newPids['storefront'] = Start-DemoProcess 'storefront' $node "$nextCli start -p $($Ports.Storefront) -H 127.0.0.1" (Join-Path $Release 'storefront') @{
    NODE_ENV = 'production'; NEXT_PUBLIC_DEMO_MODE = 'true'; API_URL = "http://127.0.0.1:$($Ports.Internal)"; API_PROXY_TARGET = "http://127.0.0.1:$($Ports.Internal)"; SITE_URL = $publicUrl
    REVALIDATE_SECRET = $envFileValues['STOREFRONT_REVALIDATE_SECRET']; FRAME_ANCESTORS = "'self'"
}
Set-StateValue 'pids' ([pscustomobject]$newPids)
Set-StateValue 'startedAt' ((Get-Date).ToString('s'))

Write-Step '6. Wait until it answers'
$cookie = "demo_gate=$($gate.token)"
$checks = @(
    @{ N = 'API (internal)'; U = "http://127.0.0.1:$($Ports.Internal)/health"; C = '' },
    @{ N = 'storefront'; U = "http://127.0.0.1:$($Ports.Proxy)/"; C = $cookie },
    @{ N = 'admin'; U = "http://127.0.0.1:$($Ports.Proxy)/admin/login"; C = $cookie }
)
$allUp = $true
foreach ($c in $checks) {
    $code = 0
    for ($i = 0; $i -lt 45 -and $code -ne 200; $i++) { $code = Test-Http $c.U $c.C 10; if ($code -ne 200) { Start-Sleep -Seconds 2 } }
    if ($code -eq 200) { Write-Ok "$($c.N) answers" } else { Write-Bad "$($c.N) did not answer 200 (got $code)"; $allUp = $false }
}
if (-not $allUp) { Write-Warn 'Something is not up. Run .\deploy\demo\demo-doctor.ps1 and see the logs in deploy\demo\logs.' }

Write-Host ''
Write-Host '=============================================================================' -ForegroundColor Green
Write-Host " PUBLIC ADDRESS : $publicUrl" -ForegroundColor Green
Write-Host " GATE LOGIN     : user  demo     password  $gatePassword" -ForegroundColor Green
Write-Host '                  (the browser asks for it once; send both to the client)'
Write-Host " Storefront     : $publicUrl/"
Write-Host " Admin          : $publicUrl/admin"
Write-Host '=============================================================================' -ForegroundColor Green
if (Test-Path $CredentialsFile) { Write-Host ''; Get-Content $CredentialsFile }
Write-Host ''
Write-Host 'Keep this PC ON, plugged in and AWAKE while the client uses the demo (docs/demo-windows.md).'
Write-Host 'A free tunnel address changes every time the demo restarts. Stop it with .\deploy\demo\stop-demo.ps1.'
Write-Host 'Closing this window does NOT stop the demo.'
