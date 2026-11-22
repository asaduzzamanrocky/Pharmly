<#
.SYNOPSIS
    Proves the deployable package in dist\ works: starts it on SPARE ports against a throwaway demo database, runs the smoke tests, stops it and
    removes everything it made. Build the package first with tools\package\build-dist.ps1 -ApiProxyTarget http://127.0.0.1:8921 -SiteUrl http://localhost:3922
.DESCRIPTION
    Ports: API 8921, admin 3921, storefront 3922 (the development servers on 3000, 3001 and 8000 and the demo on 8080 are not touched).
    The database is a NEW one called pharmaflow_pkg_demo with its own user; the development database pharmaflow is never opened. The throwaway env
    file, database, user and temporary files are deleted at the end, also when a test fails.
#>
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$Root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$Dist = Join-Path $Root 'dist'
$Xampp = if ($env:DEMO_XAMPP) { $env:DEMO_XAMPP } else { 'C:\xampp' }
$Php = Join-Path $Xampp 'php\php.exe'
$Mysql = Join-Path $Xampp 'mysql\bin\mysql.exe'
$Node = (Get-Command node -ErrorAction Stop).Source
$ApiPort = 8921; $AdminPort = 3921; $StorePort = 3922
$DbName = 'pharmaflow_pkg_demo'; $DbUser = 'pharmaflow_pkg'
$Temp = Join-Path ([IO.Path]::GetTempPath()) "pharmaflow-pkg-$([guid]::NewGuid().ToString('N').Substring(0, 8))"
$logins = Join-Path $Temp 'logins.txt'

foreach ($d in 'api', 'admin', 'storefront') { if (-not (Test-Path (Join-Path $Dist $d))) { throw "dist\$d is missing: run tools\package\build-dist.ps1 first." } }
foreach ($p in $ApiPort, $AdminPort, $StorePort) { if (Get-NetTCPConnection -State Listen -LocalPort $p -ErrorAction SilentlyContinue) { throw "Port $p is in use." } }
if (-not (Get-NetTCPConnection -State Listen -LocalPort 3306 -ErrorAction SilentlyContinue)) { throw 'MariaDB is not running (start XAMPP MySQL).' }

function Invoke-Quiet([scriptblock]$Block) {
    $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try { $out = & $Block 2>&1 | ForEach-Object { "$_" } } finally { $ErrorActionPreference = $old }
    $script:LastCode = $LASTEXITCODE
    $out
}
function New-Secret([int]$n) { $c = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; -join (1..$n | ForEach-Object { $c[(Get-Random -Maximum $c.Length)] }) }

$pids = @()
$apiEnv = Join-Path $Dist 'api\.env'
$exit = 1
try {
    New-Item -ItemType Directory -Path $Temp | Out-Null
    $dbPass = New-Secret 24
    Write-Host '== Throwaway database' -ForegroundColor Cyan
    $sql = "CREATE DATABASE ``$DbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER '$DbUser'@'127.0.0.1' IDENTIFIED BY '$dbPass'; CREATE USER '$DbUser'@'localhost' IDENTIFIED BY '$dbPass'; GRANT ALL PRIVILEGES ON ``$DbName``.* TO '$DbUser'@'127.0.0.1'; GRANT ALL PRIVILEGES ON ``$DbName``.* TO '$DbUser'@'localhost'; FLUSH PRIVILEGES;"
    $null = Invoke-Quiet { $sql | & $Mysql '--host=127.0.0.1' --protocol=tcp '--user=root' }
    if ($script:LastCode -ne 0) { throw 'Could not create the throwaway database.' }

    $key = 'base64:' + [Convert]::ToBase64String((1..32 | ForEach-Object { Get-Random -Maximum 256 }) -as [byte[]])
    @"
APP_NAME=PharmaFlowPkg
APP_ENV=local
APP_KEY=$key
APP_DEBUG=false
APP_URL=http://localhost:$ApiPort
DEMO_MODE=true
DEMO_CREDENTIALS_FILE=$logins
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=$DbName
DB_USERNAME=$DbUser
DB_PASSWORD=$dbPass
SESSION_DRIVER=database
SESSION_DOMAIN=null
SANCTUM_STATEFUL_DOMAINS=localhost:$AdminPort,127.0.0.1:$AdminPort
CORS_ALLOWED_ORIGINS=http://localhost:$AdminPort
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=log
MESSAGE_DRIVER=fake
AGENTS_DRIVER=fake
STOREFRONT_URL=http://localhost:$StorePort
STORE_RATE_PER_MINUTE=2000
BACKUP_ENABLED=false
PRIVACY_HASH_KEY=$(New-Secret 48)
"@ | Set-Content -Path $apiEnv -Encoding ASCII

    Push-Location (Join-Path $Dist 'api')
    try {
        Write-Host '== Migrate and seed (from dist\api)' -ForegroundColor Cyan
        $o = Invoke-Quiet { & $Php artisan migrate --force }
        if ($script:LastCode -ne 0) { throw "migrate failed: $($o -join ' ')" }
        $o = Invoke-Quiet { & $Php artisan demo:seed }
        if ($script:LastCode -ne 0) { throw "demo:seed failed: $($o -join ' ')" }
    } finally { Pop-Location }

    Write-Host '== Start the package (API, admin, storefront)' -ForegroundColor Cyan
    $start = {
        param($file, $arguments, $dir, $vars)
        $psi = New-Object System.Diagnostics.ProcessStartInfo
        $psi.FileName = $file; $psi.Arguments = $arguments; $psi.WorkingDirectory = $dir
        $psi.UseShellExecute = $false; $psi.CreateNoWindow = $true
        foreach ($k in $vars.Keys) { $psi.EnvironmentVariables[$k] = [string]$vars[$k] }
        [System.Diagnostics.Process]::Start($psi).Id
    }
    $pids += & $start $Php "artisan serve --host=127.0.0.1 --port=$ApiPort --no-reload" (Join-Path $Dist 'api') @{}
    $pids += & $start $Node 'server.js' (Join-Path $Dist 'admin') @{ PORT = $AdminPort; HOSTNAME = '127.0.0.1'; NODE_ENV = 'production' }
    $pids += & $start $Node 'server.js' (Join-Path $Dist 'storefront') @{ PORT = $StorePort; HOSTNAME = '127.0.0.1'; NODE_ENV = 'production'; API_URL = "http://127.0.0.1:$ApiPort" }
    foreach ($u in "http://127.0.0.1:$ApiPort/health", "http://localhost:$AdminPort/login", "http://localhost:$StorePort/") {
        $ok = $false
        for ($i = 0; $i -lt 60 -and -not $ok; $i++) {
            try { $r = Invoke-WebRequest -Uri $u -UseBasicParsing -TimeoutSec 5; $ok = $r.StatusCode -eq 200 } catch { Start-Sleep -Seconds 2 }
        }
        if (-not $ok) { throw "$u did not answer" }
        Write-Host "   up: $u"
    }

    Write-Host '== Smoke tests against the package' -ForegroundColor Cyan
    Push-Location (Join-Path $Root 'storefront')
    try {
        $env:PKG_STORE_URL = "http://localhost:$StorePort"; $env:PKG_ADMIN_URL = "http://localhost:$AdminPort"; $env:PKG_API_URL = "http://127.0.0.1:$ApiPort"; $env:PKG_LOGINS = $logins
        $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
        & npx playwright test -c playwright.pkg.config.ts 2>&1 | ForEach-Object { Write-Host $_ }
        $exit = $LASTEXITCODE
        $ErrorActionPreference = $old
    } finally {
        foreach ($k in 'PKG_STORE_URL', 'PKG_ADMIN_URL', 'PKG_API_URL', 'PKG_LOGINS') { Remove-Item "Env:$k" -ErrorAction SilentlyContinue }
        Pop-Location
    }
}
finally {
    Write-Host '== Stopping and removing the throwaway' -ForegroundColor Cyan
    foreach ($p in $pids) { & taskkill.exe /PID $p /T /F 2>&1 | Out-Null }
    Remove-Item $apiEnv -Force -ErrorAction SilentlyContinue
    $drop = "DROP DATABASE IF EXISTS ``$DbName``; DROP USER IF EXISTS '$DbUser'@'127.0.0.1'; DROP USER IF EXISTS '$DbUser'@'localhost';"
    $null = Invoke-Quiet { $drop | & $Mysql '--host=127.0.0.1' --protocol=tcp '--user=root' }
    Remove-Item $Temp -Recurse -Force -ErrorAction SilentlyContinue
    Write-Host '   throwaway env, database, user and temp files removed'
}
exit $exit
