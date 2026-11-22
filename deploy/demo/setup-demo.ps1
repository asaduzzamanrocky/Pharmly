<#
.SYNOPSIS
    One-time setup of the PharmaFlow client demo on this Windows PC (docs/demo-windows.md). Safe to run again.
.DESCRIPTION
    Checks disk and memory, makes sure XAMPP MariaDB is running, creates the demo's OWN database (pharmaflow_demo) and OWN non-root user, writes the
    demo env file with fresh secrets, downloads Caddy and cloudflared (pinned versions, checksums verified), makes the demo's own copy of the code in
    deploy\demo\data\release, installs and builds it (the .next folders of the development servers are never used), migrates and seeds the fake data
    into the demo database only, and runs the preflight.
    No Administrator rights are needed. Nothing outside deploy\demo\ and the database pharmaflow_demo is created, changed or deleted.
.PARAMETER SkipBuild
    Do not run npm ci and next build again (for a second run when only the PHP side changed).
#>
[CmdletBinding()]
param([switch]$SkipBuild)

. "$PSScriptRoot\lib.ps1"

Write-Step '1. Checks'
$free = Get-FreeDiskGB
if ($free -lt 5) { Stop-Demo "Only $free GB free on this drive. The demo setup needs at least 5 GB (node_modules and builds). Free some space and run again." }
Write-Ok "$free GB free disk"
$ram = Get-FreeRamGB
if ($ram -lt 2) { Write-Warn "Only $ram GB of RAM is free. The builds need about 3 GB: close other programs if the build runs out of memory." } else { Write-Ok "$ram GB free RAM" }
foreach ($tool in @(@{ N = 'PHP (XAMPP)'; P = $Php }, @{ N = 'php-cgi (XAMPP)'; P = $PhpCgi })) {
    if (-not (Test-Path $tool.P)) { Stop-Demo "$($tool.N) was not found at $($tool.P). Install XAMPP (https://www.apachefriends.org) or set DEMO_XAMPP." }
}
$null = Get-DemoNode
$null = Get-DemoNpm
$composer = Get-DemoComposer
$env:PATH = "$(Split-Path $Php);$env:PATH"      # composer must use the XAMPP PHP
Write-Ok 'PHP, node, npm and composer found'
foreach ($p in (@($Ports.Values) + $PhpPorts)) {
    if (Test-PortListening $p) {
        $state = Get-State
        $mine = [bool](Get-StateValue 'pids')
        if (-not $mine) { Stop-Demo "Port $p is already in use by $((Get-PortOwner $p).ProcessName). Stop that program, or see docs/demo-windows.md 'Ports in use'." }
    }
}
foreach ($d in $DataDir, $BinDir, $LogDir) { New-Item -ItemType Directory -Force -Path $d | Out-Null }

Write-Step '2. MariaDB and the demo database'
Start-MariaDb
Write-Ok 'MariaDB is running on 127.0.0.1:3306'
$envs = Read-EnvFile $EnvFile
$dbPassword = if ($envs.ContainsKey('DB_PASSWORD') -and $envs['DB_PASSWORD'] -and $envs['DB_PASSWORD'] -notlike '@@*') { $envs['DB_PASSWORD'] } else { New-RandomString 28 }
$mysql = Join-Path $MysqlBin 'mysql.exe'
$rootArgs = @('-h127.0.0.1', '--protocol=tcp', '-uroot')
if ($env:DEMO_DB_ROOT_PASSWORD) { $rootArgs += "-p$($env:DEMO_DB_ROOT_PASSWORD)" }
$sql = @"
CREATE DATABASE IF NOT EXISTS ``$DbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DbUser'@'127.0.0.1' IDENTIFIED BY '$dbPassword';
CREATE USER IF NOT EXISTS '$DbUser'@'localhost' IDENTIFIED BY '$dbPassword';
ALTER USER '$DbUser'@'127.0.0.1' IDENTIFIED BY '$dbPassword';
ALTER USER '$DbUser'@'localhost' IDENTIFIED BY '$dbPassword';
GRANT ALL PRIVILEGES ON ``$DbName``.* TO '$DbUser'@'127.0.0.1';
GRANT ALL PRIVILEGES ON ``$DbName``.* TO '$DbUser'@'localhost';
FLUSH PRIVILEGES;
"@
$out = $sql | & $mysql @rootArgs 2>&1
if ($LASTEXITCODE -ne 0) { Stop-Demo "Could not create the demo database. MariaDB said: $out`nIf MariaDB root has a password, set the environment variable DEMO_DB_ROOT_PASSWORD and run again." }
Write-Ok "database $DbName and user $DbUser (not root; rights on this one database only)"

Write-Step '3. The demo env file and the gate password (new secrets, kept only in untracked files)'
if (-not (Test-Path $EnvFile)) {
    $key = 'base64:' + (New-RandomBase64 32)
    $text = Get-Content (Join-Path $DemoDir '.env.demo.example') -Raw
    $map = @{
        '@@APP_KEY@@' = $key; '@@PUBLIC_URL@@' = "http://127.0.0.1:$($Ports.Proxy)"; '@@PUBLIC_HOST@@' = "127.0.0.1:$($Ports.Proxy)/admin,localhost:$($Ports.Proxy)/admin"
        '@@SECURE_COOKIE@@' = 'false'; '@@CREDENTIALS_FILE@@' = $CredentialsFile; '@@DB_PASSWORD@@' = $dbPassword; '@@STOREFRONT_PORT@@' = "$($Ports.Storefront)"
        '@@REVALIDATE_SECRET@@' = (New-RandomString 32); '@@PRIVACY_HASH_KEY@@' = (New-RandomString 48)
    }
    foreach ($k in $map.Keys) { $text = $text.Replace($k, $map[$k]) }
    Set-Content -Path $EnvFile -Value $text -Encoding ASCII
    Write-Ok 'wrote deploy\demo\.env.demo (git-ignored)'
} else {
    Set-EnvValue $EnvFile 'DB_PASSWORD' $dbPassword
    Write-Ok 'deploy\demo\.env.demo already exists: kept (database password re-applied)'
}
if (-not (Test-Path (Join-Path $BinDir 'caddy.exe'))) { Write-Host '   (Caddy comes first: it makes the gate password hash)' }

Write-Step '4. Caddy and cloudflared (pinned versions, checksums verified)'
$caddyExe = Join-Path $BinDir 'caddy.exe'
$haveCaddy = $false
if (Test-Path $caddyExe) { $haveCaddy = ((Invoke-Native $caddyExe @('version')) -join ' ') -like "v$CaddyVersion*" }
if (-not $haveCaddy) {
    # the zip is only needed for the unpacking: it is checksum-verified, unpacked and deleted again (18 MB saved)
    $zip = Join-Path $BinDir 'caddy.zip'
    $null = Install-Download $CaddyUrl $zip 'SHA512' $CaddySha512
    Expand-Archive -Path $zip -DestinationPath $BinDir -Force
    Remove-Item $zip -Force
}
Write-Ok "Caddy $CaddyVersion"
$null = Install-Download $CloudflaredUrl (Join-Path $BinDir 'cloudflared.exe') 'SHA256' $CloudflaredSha256
Write-Ok "cloudflared $CloudflaredVersion"

$state = Get-State
if (-not (Test-StateKey $state 'gate')) {
    $gatePassword = New-RandomString 24
    $hash = (& (Join-Path $BinDir 'caddy.exe') hash-password --plaintext $gatePassword).Trim()
    Set-StateValue 'gate' ([pscustomobject]@{ user = 'demo'; hash = $hash; token = (New-RandomString 40) })
    Set-Content -Path $GatePasswordFile -Value $gatePassword -Encoding ASCII
    Write-Ok 'generated the gate password (deploy\demo\gate-password.txt, git-ignored)'
} else { Write-Ok 'gate password already exists: kept' }

Write-Step "5. The demo's own copy of the code (deploy\demo\data\release)"
Sync-Release
Write-Ok 'api, admin and storefront copied (development folders are not built in)'
$apiDir = Join-Path $Release 'api'
foreach ($d in 'storage\app\public', 'storage\app\private', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs', 'bootstrap\cache') {
    New-Item -ItemType Directory -Force -Path (Join-Path $apiDir $d) | Out-Null
}
Copy-Item -Path $EnvFile -Destination (Join-Path $apiDir '.env') -Force

Write-Step '6. PHP packages (composer install --no-dev, in the demo copy only)'
Push-Location $apiDir
try {
    & $composer install --no-dev --optimize-autoloader --no-interaction --no-progress
    if ($LASTEXITCODE -ne 0) { Stop-Demo 'composer install failed.' }
} finally { Pop-Location }
Write-Ok 'vendor installed'

if (-not $SkipBuild) {
    Write-Step '7. Build the admin and the storefront (production builds, separate output folders; this takes several minutes)'
    $env:NODE_OPTIONS = '--max-old-space-size=3072'
    $npm = Get-DemoNpm
    $builds = @(
        @{ App = 'admin'; Vars = @{ NEXT_PUBLIC_BASE_PATH = '/admin'; NEXT_PUBLIC_DEMO_MODE = 'true'; NEXT_PUBLIC_STOREFRONT_URL = '/'; API_PROXY_TARGET = "http://127.0.0.1:$($Ports.Internal)" } },
        @{ App = 'storefront'; Vars = @{ NEXT_PUBLIC_DEMO_MODE = 'true'; NEXT_PUBLIC_SITE_URL = "http://127.0.0.1:$($Ports.Proxy)"; API_PROXY_TARGET = "http://127.0.0.1:$($Ports.Internal)"; API_URL = "http://127.0.0.1:$($Ports.Internal)"; FRAME_ANCESTORS = "'self'" } }
    )
    foreach ($b in $builds) {
        $dir = Join-Path $Release $b.App
        Write-Host "   $($b.App): npm ci"
        Push-Location $dir
        try {
            foreach ($k in $b.Vars.Keys) { Set-Item -Path "Env:$k" -Value $b.Vars[$k] }
            & $npm ci --no-audit --no-fund
            if ($LASTEXITCODE -ne 0) { Stop-Demo "npm ci failed for $($b.App)." }
            Write-Host "   $($b.App): next build"
            & $npm run build
            if ($LASTEXITCODE -ne 0) { Stop-Demo "The $($b.App) build failed. If it ran out of memory, close other programs and run setup-demo.ps1 again (see docs/demo-windows.md 'Build out of memory')." }
        } finally {
            foreach ($k in $b.Vars.Keys) { Remove-Item -Path "Env:$k" -ErrorAction SilentlyContinue }
            Pop-Location
        }
        Set-StateValue "lock_$($b.App)" (Get-FileHash (Join-Path $dir 'package-lock.json') -Algorithm SHA256).Hash
        Remove-Item (Join-Path $dir '.next\cache') -Recurse -Force -ErrorAction SilentlyContinue   # the build cache is not needed to run the app (about 70 MB)
        Write-Ok "$($b.App) built"
    }
} else { Write-Warn 'Build skipped (-SkipBuild).' }

Write-Step '8. Migrate and seed the fake data into pharmaflow_demo'
Invoke-DemoArtisan @('migrate', '--force')
Invoke-DemoArtisan @('demo:seed')
Write-Ok 'the demo database is ready'

Write-Step '9. Preflight (in demo mode; FAIL lines about HTTPS and the like are expected for a demo)'
Push-Location $apiDir
try { Invoke-Native $Php @('artisan', 'pharmaflow:preflight') | Write-Host } finally { Pop-Location }
$global:LASTEXITCODE = 0

Write-Host ''
Write-Host 'Setup is done. Next:  .\deploy\demo\start-demo.ps1' -ForegroundColor Green
