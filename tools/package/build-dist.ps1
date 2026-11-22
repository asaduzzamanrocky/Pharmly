<#
.SYNOPSIS
    Builds the deployable PharmaFlow package into dist\ (git-ignored): what a server, or the future Windows desktop app, ships. Production only.
.DESCRIPTION
    dist\api        Laravel without dev packages, tests, stubs, docs, env files and uploads (composer install --no-dev, classmap-authoritative,
                    package tests and docs stripped from vendor; licence files are kept). An empty storage skeleton is created.
    dist\admin      The admin as a Next.js STANDALONE server (only the node packages it needs), static files and public\ copied in.
    dist\storefront The storefront, the same way.
    No source maps, no node_modules except what standalone traces. The development folders, .next, node_modules, vendor, storage and the database
    are only READ. The Next.js builds write to .next-dist (git-ignored, removed at the end).

    The web apps bake their API address in at build time (rewrites), so build the package for its target: -ApiProxyTarget http://127.0.0.1:8000 for the
    normal server layout (docs/deploy.md).
.PARAMETER SkipBuild
    Reuse the .next-dist folders of an earlier run instead of building the two web apps again.
.PARAMETER ApiProxyTarget
    Where the web apps forward /api (default http://127.0.0.1:8000).
.PARAMETER StripCjkFonts
    ALSO delete the large Chinese, Japanese and Korean fonts of mPDF (about 50 MB). Off by default: a PDF containing such text would change. Needs the
    owner's decision (docs/slim-report.md).
#>
[CmdletBinding()]
param([switch]$SkipBuild, [string]$ApiProxyTarget = 'http://127.0.0.1:8000', [string]$SiteUrl = 'http://localhost:3001', [switch]$StripCjkFonts)

$ErrorActionPreference = 'Stop'
$Root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$Dist = Join-Path $Root 'dist'
if ((Split-Path $Dist -Leaf) -ne 'dist' -or -not $Dist.StartsWith($Root)) { throw "Refusing: $Dist is not the dist folder of this project." }

function Get-FolderMB([string]$Path) { if (Test-Path $Path) { [math]::Round(((Get-ChildItem $Path -Recurse -File -Force -ErrorAction SilentlyContinue | Measure-Object Length -Sum).Sum) / 1MB, 1) } else { 0 } }
function Invoke-Quiet([scriptblock]$Block) {
    # Runs a native program, hides its output, and returns its exit code. (Windows PowerShell 5.1 turns a program's stderr text into a terminating
    # error under $ErrorActionPreference='Stop', so that is relaxed for the call.)
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { & $Block 2>&1 | Out-Null } finally { $ErrorActionPreference = $old }
    $LASTEXITCODE
}
function Invoke-Robocopy([string]$From, [string[]]$Arguments) {
    & robocopy.exe $From @Arguments /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE) for $From" }
    $global:LASTEXITCODE = 0
}

Write-Host '== Cleaning dist\' -ForegroundColor Cyan
if (Test-Path $Dist) { Remove-Item $Dist -Recurse -Force }
New-Item -ItemType Directory -Path $Dist | Out-Null

# ------------------------------------------------------------------------------------------------------------------------------- API
Write-Host '== API (no dev packages, no tests)' -ForegroundColor Cyan
$api = Join-Path $Dist 'api'
Invoke-Robocopy (Join-Path $Root 'api') @($api, '/E', '/XD', 'vendor', 'node_modules', 'storage', 'tests', '.git', '.idea', 'cache', '/XF', '.env', '.env.*', '*.sqlite', 'phpunit.xml', '.phpunit.*', 'pint.json', 'README.md', '*.log')
foreach ($d in 'storage\app\public', 'storage\app\private', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs', 'bootstrap\cache') {
    New-Item -ItemType Directory -Force -Path (Join-Path $api $d) | Out-Null
}
Push-Location $api
try {
    if ((Invoke-Quiet { & composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction --no-progress }) -ne 0) { throw 'composer install failed' }
} finally { Pop-Location }

# Strip what a running server never reads from vendor: package tests, docs, examples, and readmes (licence files are kept).
$vendor = Join-Path $api 'vendor'
$before = Get-FolderMB $vendor
foreach ($name in 'tests', 'Tests', 'test', 'docs', 'doc', 'examples', '.github', '.idea') {
    Get-ChildItem $vendor -Recurse -Directory -Force -Filter $name -ErrorAction SilentlyContinue | Where-Object { $_.FullName -notmatch '\\vendor\\composer\\' } | ForEach-Object { Remove-Item $_.FullName -Recurse -Force -ErrorAction SilentlyContinue }
}
Get-ChildItem $vendor -Recurse -File -Force -ErrorAction SilentlyContinue | Where-Object { $_.Name -match '^(README|CHANGELOG|CHANGES|UPGRADE|CONTRIBUTING|SECURITY|\.gitattributes|\.gitignore|phpunit\.xml.*|\.php-cs-fixer.*|psalm.*|phpstan.*)(\..*)?$' -and $_.Name -notmatch '^LICEN' } | Remove-Item -Force -ErrorAction SilentlyContinue
if ($StripCjkFonts) {
    foreach ($f in 'Sun-ExtA.ttf', 'Sun-ExtB.ttf', 'UnBatang_0613.ttf') { Get-ChildItem $vendor -Recurse -File -Filter $f -ErrorAction SilentlyContinue | Remove-Item -Force }
}
Write-Host ("   vendor: {0} MB -> {1} MB" -f $before, (Get-FolderMB $vendor))

# ------------------------------------------------------------------------------------------------------------------------------- web apps
$apps = @(
    @{ Name = 'admin'; Env = @{ API_PROXY_TARGET = $ApiProxyTarget } },
    @{ Name = 'storefront'; Env = @{ API_PROXY_TARGET = $ApiProxyTarget; API_URL = $ApiProxyTarget; NEXT_PUBLIC_SITE_URL = $SiteUrl } }
)
foreach ($app in $apps) {
    $name = $app.Name
    $src = Join-Path $Root $name
    $out = Join-Path $src '.next-dist'
    if (-not $SkipBuild) {
        Write-Host "== Building $name (standalone)" -ForegroundColor Cyan
        Push-Location $src
        try {
            $env:NEXT_OUTPUT = 'standalone'
            $env:NEXT_DIST_DIR = '.next-dist'
            foreach ($k in $app.Env.Keys) { Set-Item -Path "Env:$k" -Value $app.Env[$k] }
            if ((Invoke-Quiet { & npm run build }) -ne 0) { throw "$name build failed" }
        } finally {
            foreach ($k in @('NEXT_OUTPUT', 'NEXT_DIST_DIR') + @($app.Env.Keys)) { Remove-Item -Path "Env:$k" -ErrorAction SilentlyContinue }
            Pop-Location
        }
    }
    Write-Host "== Assembling dist\$name" -ForegroundColor Cyan
    $dst = Join-Path $Dist $name
    Invoke-Robocopy (Join-Path $out 'standalone') @($dst, '/E', '/XF', '*.map')
    Invoke-Robocopy (Join-Path $out 'static') @((Join-Path $dst '.next-dist\static'), '/E', '/XF', '*.map')
    if (Test-Path (Join-Path $src 'public')) { Invoke-Robocopy (Join-Path $src 'public') @((Join-Path $dst 'public'), '/E') }
    if (Test-Path $out) { Remove-Item $out -Recurse -Force }          # the temporary build output of the source folder
}

# ------------------------------------------------------------------------------------------------------------------------------- report
Write-Host ''
Write-Host 'dist\ sizes (MB):' -ForegroundColor Green
foreach ($n in 'api', 'admin', 'storefront') { Write-Host ('   {0,-11} {1,8}' -f $n, (Get-FolderMB (Join-Path $Dist $n))) }
Write-Host ('   {0,-11} {1,8}' -f 'TOTAL', (Get-FolderMB $Dist)) -ForegroundColor Green
Write-Host '   (api: vendor + app code; admin and storefront: standalone server, static files and public\)'
