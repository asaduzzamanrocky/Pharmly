<#
.SYNOPSIS
    Updates the demo to the current project code (after a git pull), rebuilds it and starts it again if it was running.
.DESCRIPTION
    Copies the current api, admin and storefront into the demo's own copy, installs PHP packages (no dev packages), reinstalls node packages only when
    the lock files changed, rebuilds the two apps into the demo's own build folders, migrates the demo database. The data stays (use reset-demo.ps1
    for a fresh start). The development folders and servers are not touched.
.PARAMETER SkipBuild
    Copy and migrate only; do not rebuild the admin and the storefront.
#>
[CmdletBinding()]
param([switch]$SkipBuild)

. "$PSScriptRoot\lib.ps1"

$wasRunning = [bool](Get-StateValue 'pids')
if ($wasRunning) { Write-Step 'Stopping the demo for the update'; & "$PSScriptRoot\stop-demo.ps1" }

Write-Step 'Copying the current code'
Sync-Release
$apiDir = Join-Path $Release 'api'
Copy-Item -Path $EnvFile -Destination (Join-Path $apiDir '.env') -Force
Write-Ok 'code copied'

Write-Step 'PHP packages'
$env:PATH = "$(Split-Path $Php);$env:PATH"
Push-Location $apiDir
try {
    & (Get-DemoComposer) install --no-dev --optimize-autoloader --no-interaction --no-progress
    if ($LASTEXITCODE -ne 0) { Stop-Demo 'composer install failed.' }
} finally { Pop-Location }

if (-not $SkipBuild) {
    Write-Step 'Rebuilding the admin and the storefront'
    $env:NODE_OPTIONS = '--max-old-space-size=3072'
    $npm = Get-DemoNpm
    $builds = @(
        @{ App = 'admin'; Vars = @{ NEXT_PUBLIC_BASE_PATH = '/admin'; NEXT_PUBLIC_DEMO_MODE = 'true'; NEXT_PUBLIC_STOREFRONT_URL = '/'; API_PROXY_TARGET = "http://127.0.0.1:$($Ports.Internal)" } },
        @{ App = 'storefront'; Vars = @{ NEXT_PUBLIC_DEMO_MODE = 'true'; NEXT_PUBLIC_SITE_URL = "http://127.0.0.1:$($Ports.Proxy)"; API_PROXY_TARGET = "http://127.0.0.1:$($Ports.Internal)"; API_URL = "http://127.0.0.1:$($Ports.Internal)"; FRAME_ANCESTORS = "'self'" } }
    )
    foreach ($b in $builds) {
        $dir = Join-Path $Release $b.App
        $lockHash = (Get-FileHash (Join-Path $dir 'package-lock.json') -Algorithm SHA256).Hash
        $needInstall = (Get-StateValue "lock_$($b.App)") -ne $lockHash -or -not (Test-Path (Join-Path $dir 'node_modules'))
        Push-Location $dir
        try {
            foreach ($k in $b.Vars.Keys) { Set-Item -Path "Env:$k" -Value $b.Vars[$k] }
            if ($needInstall) {
                & $npm ci --no-audit --no-fund
                if ($LASTEXITCODE -ne 0) { Stop-Demo "npm ci failed for $($b.App)." }
                Set-StateValue "lock_$($b.App)" $lockHash
            }
            & $npm run build
            if ($LASTEXITCODE -ne 0) { Stop-Demo "The $($b.App) build failed." }
        } finally {
            foreach ($k in $b.Vars.Keys) { Remove-Item -Path "Env:$k" -ErrorAction SilentlyContinue }
            Pop-Location
        }
        Remove-Item (Join-Path $dir '.next\cache') -Recurse -Force -ErrorAction SilentlyContinue   # the build cache is not needed to run the app
        Write-Ok "$($b.App) rebuilt"
    }
}

Write-Step 'Database'
Start-MariaDb
Invoke-DemoArtisan @('migrate', '--force')
Invoke-DemoArtisan @('demo:seed')
Write-Ok 'migrated'

if ($wasRunning) { Write-Step 'Starting the demo again'; & "$PSScriptRoot\start-demo.ps1" } else { Write-Host 'Done. Start it with .\deploy\demo\start-demo.ps1' }
