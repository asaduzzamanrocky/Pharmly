# Shared helpers for the PharmaFlow client demo kit (docs/demo-windows.md). Dot-sourced by every script in this folder:  . "$PSScriptRoot\lib.ps1"
# Works in Windows PowerShell 5.1 and PowerShell 7. Needs NO Administrator rights. Never deletes anything outside deploy\demo\ and the demo database.

Set-StrictMode -Version 2
$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$script:DemoDir = $PSScriptRoot
$script:Root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$script:DataDir = Join-Path $DemoDir 'data'
$script:Release = Join-Path $DataDir 'release'            # the demo's OWN copy of api, admin and storefront (the development folders are never built in)
$script:BinDir = Join-Path $DemoDir 'bin'
$script:LogDir = Join-Path $DemoDir 'logs'
$script:StateFile = Join-Path $DemoDir 'state.json'
$script:EnvFile = Join-Path $DemoDir '.env.demo'
$script:CredentialsFile = Join-Path $DemoDir 'demo-logins.txt'
$script:GatePasswordFile = Join-Path $DemoDir 'gate-password.txt'
$script:UrlFile = Join-Path $DemoDir 'current-url.txt'

$script:Xampp = if ($env:DEMO_XAMPP) { $env:DEMO_XAMPP } else { 'C:\xampp' }
$script:Php = Join-Path $Xampp 'php\php.exe'
$script:PhpCgi = Join-Path $Xampp 'php\php-cgi.exe'
$script:MysqlBin = Join-Path $Xampp 'mysql\bin'

# Own ports, all on 127.0.0.1. The development servers keep 3000, 3001 and 8000 and are never touched.
$script:Ports = [ordered]@{ Proxy = 8080; Internal = 8081; Admin = 3200; Storefront = 3201 }
$script:PhpPorts = @(9101, 9102, 9103, 9104)

$script:DbName = 'pharmaflow_demo'
$script:DbUser = 'pharmaflow_demo'

# Pinned downloads (version and checksum). A file that does not match its checksum is deleted and the script stops.
$script:CaddyVersion = '2.11.9'
$script:CaddyUrl = "https://github.com/caddyserver/caddy/releases/download/v$CaddyVersion/caddy_${CaddyVersion}_windows_amd64.zip"
$script:CaddySha512 = '98753d5d42650383d00619ac70917a217141f9e92314185bf6c1b8b439cfcfdf8393da0ebb4675c8cb3b23d29a19aabe99dc5aca64fa1bfc3a1ba22509b06871'
$script:CloudflaredVersion = '2026.11.1'
$script:CloudflaredUrl = "https://github.com/cloudflare/cloudflared/releases/download/$CloudflaredVersion/cloudflared-windows-amd64.exe"
$script:CloudflaredSha256 = '341deda3db5ec498a0482254d6c38c0b7cf01a30c37bb5dd95d2216d08955e35'

# ---------------------------------------------------------------------------------------------------------------------------------------- output

function Write-Step([string]$Message) { Write-Host ''; Write-Host "== $Message" -ForegroundColor Cyan }
function Write-Ok([string]$Message) { Write-Host "   OK    $Message" -ForegroundColor Green }
function Write-Warn([string]$Message) { Write-Host "   WARN  $Message" -ForegroundColor Yellow }
function Write-Bad([string]$Message) { Write-Host "   FAIL  $Message" -ForegroundColor Red }
function Stop-Demo([string]$Message) { Write-Host ''; Write-Host "STOPPED: $Message" -ForegroundColor Red; exit 1 }

# ---------------------------------------------------------------------------------------------------------------------------------------- small tools

function New-RandomBase64([int]$Bytes = 32) {
    $b = New-Object byte[] $Bytes
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($b)
    $rng.Dispose()
    [Convert]::ToBase64String($b)
}

function New-RandomString([int]$Length = 24) {
    $chars = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'
    $bytes = New-Object byte[] $Length
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($bytes)
    $rng.Dispose()
    -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })
}

function Get-FreeDiskGB([string]$Path = $DemoDir) {
    $drive = (Get-Item $Path).PSDrive
    [math]::Round($drive.Free / 1GB, 1)
}

function Get-FreeRamGB {
    $os = Get-CimInstance Win32_OperatingSystem
    [math]::Round($os.FreePhysicalMemory / 1MB, 1)
}

function Test-PortListening([int]$Port) {
    [bool](Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue)
}

function Get-PortOwner([int]$Port) {
    $c = Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($c) { Get-Process -Id $c.OwningProcess -ErrorAction SilentlyContinue }
}

function Test-Http([string]$Url, [string]$Cookie = '', [int]$TimeoutSec = 20) {
    # Returns the HTTP status code (a redirect is NOT followed, so 302 is seen as 302), or 0 when nothing answered.
    try {
        $req = [System.Net.HttpWebRequest]::Create($Url)
        $req.Method = 'GET'
        $req.AllowAutoRedirect = $false
        $req.Timeout = $TimeoutSec * 1000
        if ($Cookie) { $req.Headers.Add('Cookie', $Cookie) }
        $resp = $req.GetResponse()
        $code = [int]$resp.StatusCode
        $resp.Close()
        return $code
    } catch [System.Net.WebException] {
        $response = $_.Exception.Response
        if ($response) { $code = [int]$response.StatusCode; $response.Close(); return $code }
        return 0
    } catch { return 0 }
}

function Get-HttpText([string]$Url, [string]$Cookie = '', [int]$TimeoutSec = 20) {
    # The body of a page as text (empty string when it cannot be read).
    try {
        $req = [System.Net.HttpWebRequest]::Create($Url)
        $req.AllowAutoRedirect = $false
        $req.Timeout = $TimeoutSec * 1000
        if ($Cookie) { $req.Headers.Add('Cookie', $Cookie) }
        $resp = $req.GetResponse()
        $reader = New-Object System.IO.StreamReader($resp.GetResponseStream(), [System.Text.Encoding]::UTF8)
        $text = $reader.ReadToEnd()
        $reader.Close(); $resp.Close()
        return $text
    } catch { return '' }
}

# ---------------------------------------------------------------------------------------------------------------------------------------- env file and state

function Read-EnvFile([string]$Path) {
    $h = @{}
    if (Test-Path $Path) {
        foreach ($line in Get-Content $Path) {
            if ($line -match '^\s*([A-Za-z0-9_]+)\s*=\s*(.*)$') { $h[$Matches[1]] = $Matches[2].Trim('"') }
        }
    }
    $h
}

function Set-EnvValue([string]$Path, [string]$Key, [string]$Value) {
    $lines = @(Get-Content $Path)
    $found = $false
    for ($i = 0; $i -lt $lines.Count; $i++) {
        if ($lines[$i] -match "^\s*$([regex]::Escape($Key))\s*=") { $lines[$i] = "$Key=$Value"; $found = $true }
    }
    if (-not $found) { $lines += "$Key=$Value" }
    Set-Content -Path $Path -Value $lines -Encoding ASCII
}

function Get-State {
    if (Test-Path $StateFile) { return (Get-Content $StateFile -Raw | ConvertFrom-Json) }
    [pscustomobject]@{}
}

function Save-State($State) { $State | ConvertTo-Json -Depth 6 | Set-Content -Path $StateFile -Encoding ASCII }

function Test-StateKey($State, [string]$Name) { $null -ne $State.PSObject.Properties[$Name] }

function Set-StateValue([string]$Name, $Value) {
    $s = Get-State
    if (Test-StateKey $s $Name) { $s.$Name = $Value } else { $s | Add-Member -NotePropertyName $Name -NotePropertyValue $Value }
    Save-State $s
}

function Get-StateValue([string]$Name, $Default = $null) {
    $s = Get-State
    if (Test-StateKey $s $Name) { return $s.$Name }
    $Default
}

# ---------------------------------------------------------------------------------------------------------------------------------------- downloads

function Confirm-FileHash([string]$Path, [string]$Algorithm, [string]$Expected) {
    (Get-FileHash -Path $Path -Algorithm $Algorithm).Hash.ToLower() -eq $Expected.ToLower()
}

function Install-Download([string]$Url, [string]$Target, [string]$Algorithm, [string]$Expected) {
    if ((Test-Path $Target) -and (Confirm-FileHash $Target $Algorithm $Expected)) { return $false }
    $tmp = "$Target.download"
    Write-Host "   downloading $Url"
    Invoke-WebRequest -Uri $Url -OutFile $tmp -UseBasicParsing -TimeoutSec 900
    if (-not (Confirm-FileHash $tmp $Algorithm $Expected)) {
        Remove-Item $tmp -Force -ErrorAction SilentlyContinue
        Stop-Demo "The download of $Url does not match its pinned $Algorithm checksum. It was deleted. Do not continue."
    }
    Move-Item -Path $tmp -Destination $Target -Force
    $true
}

# ---------------------------------------------------------------------------------------------------------------------------------------- MariaDB (XAMPP)

function Test-MariaDbUp { Test-PortListening 3306 }

function Start-MariaDb {
    if (Test-MariaDbUp) { return }
    $mysqld = Join-Path $MysqlBin 'mysqld.exe'
    if (-not (Test-Path $mysqld)) { Stop-Demo "XAMPP MariaDB was not found at $mysqld. Install XAMPP or set DEMO_XAMPP." }
    Write-Host '   starting XAMPP MariaDB (documented command in docs/setup.md)'
    $ini = Join-Path $MysqlBin 'my.ini'
    Start-Process -FilePath $mysqld -ArgumentList @("--defaults-file=$ini", '--standalone') -WindowStyle Hidden | Out-Null
    for ($i = 0; $i -lt 30; $i++) { if (Test-MariaDbUp) { return }; Start-Sleep -Seconds 1 }
    Stop-Demo 'MariaDB did not start. See docs/demo-windows.md "MariaDB is not running" and C:\xampp\mysql\data\mysql_error.log.'
}

# ---------------------------------------------------------------------------------------------------------------------------------------- processes

function Start-DemoProcess([string]$Name, [string]$File, [string]$Arguments, [string]$WorkDir, [hashtable]$EnvVars = @{}) {
    # Runs "file args" hidden, with output appended to logs\<name>.log. The window can be closed: the process keeps running.
    $log = Join-Path $LogDir "$Name.log"
    $psi = New-Object System.Diagnostics.ProcessStartInfo
    $psi.FileName = $env:ComSpec
    $psi.Arguments = "/d /c `"`"$File`" $Arguments >> `"$log`" 2>&1`""
    $psi.WorkingDirectory = $WorkDir
    $psi.UseShellExecute = $false
    $psi.CreateNoWindow = $true
    foreach ($k in $EnvVars.Keys) { $psi.EnvironmentVariables[$k] = [string]$EnvVars[$k] }
    $p = [System.Diagnostics.Process]::Start($psi)
    $p.Id
}

function Start-DemoLoop([string]$Name, [string]$File, [string]$Arguments, [string]$WorkDir) {
    # Like Start-DemoProcess, but the program is started again five seconds after it ends, for any reason (a crash, or the table rebuild of a reset).
    # Used for the queue worker and the scheduler, which must always be running.
    $log = Join-Path $LogDir "$Name.log"
    $psi = New-Object System.Diagnostics.ProcessStartInfo
    $psi.FileName = $env:ComSpec
    $psi.Arguments = "/d /c `"for /l %i in (1,1,1000000) do (`"$File`" $Arguments >> `"$log`" 2>&1 & ping -n 6 127.0.0.1 >nul)`""
    $psi.WorkingDirectory = $WorkDir
    $psi.UseShellExecute = $false
    $psi.CreateNoWindow = $true
    $p = [System.Diagnostics.Process]::Start($psi)
    $p.Id
}

function Stop-DemoTree([int]$ProcessId) {
    if ($ProcessId -gt 0 -and (Get-Process -Id $ProcessId -ErrorAction SilentlyContinue)) {
        & taskkill.exe /PID $ProcessId /T /F 2>&1 | Out-Null
    }
}

function Invoke-LogRotation {
    if (-not (Test-Path $LogDir)) { New-Item -ItemType Directory -Path $LogDir | Out-Null }
    foreach ($f in Get-ChildItem $LogDir -Filter '*.log' -File) {
        if ($f.Length -gt 5MB) {
            foreach ($n in 2, 1) { $old = "$($f.FullName).$n"; if (Test-Path $old) { Move-Item $old "$($f.FullName).$($n + 1)" -Force } }
            Move-Item $f.FullName "$($f.FullName).1" -Force
        }
    }
    foreach ($f in Get-ChildItem $LogDir -File | Where-Object { $_.Name -match '\.log\.[3-9]$' }) { Remove-Item $f.FullName -Force }
}

# ---------------------------------------------------------------------------------------------------------------------------------------- the demo's own copy of the code

function Sync-Release {
    # robocopy mirrors the source into deploy\demo\data\release\<app>. node_modules, vendor, build output, storage and env files are never copied and
    # never deleted, so a second run is fast. Exit codes below 8 are success for robocopy.
    foreach ($app in 'api', 'admin', 'storefront') {
        $src = Join-Path $Root $app
        $dst = Join-Path $Release $app
        New-Item -ItemType Directory -Force -Path $dst | Out-Null
        $xd = @('vendor', 'node_modules', 'storage', '.next', '.next-e2e', '.next-lh', 'e2e-demo', 'tests', 'test-results', 'playwright-report', 'e2e', '.git')
        $xf = @('.env', '.env.*', '*.sqlite', '*.log')
        & robocopy.exe $src $dst /MIR /XD @xd /XF @xf /NFL /NDL /NJH /NJS /NP | Out-Null
        if ($LASTEXITCODE -ge 8) { Stop-Demo "robocopy failed for $app (exit code $LASTEXITCODE)." }
    }
    $global:LASTEXITCODE = 0
}

function Get-DemoNode { (Get-Command node -ErrorAction Stop).Source }
function Get-DemoNpm { (Get-Command npm.cmd -ErrorAction Stop).Source }
function Get-DemoComposer {
    $c = Get-Command composer -ErrorAction SilentlyContinue
    if (-not $c) { $c = Get-Command composer.bat -ErrorAction SilentlyContinue }
    if (-not $c) { Stop-Demo 'Composer was not found on this PC (https://getcomposer.org).' }
    $c.Source
}

function Invoke-DemoArtisan([string[]]$Arguments) {
    # Runs artisan inside the demo's own copy of the API. That copy has only the demo .env, so it can never reach the development database.
    $api = Join-Path $Release 'api'
    if (-not (Test-Path (Join-Path $api '.env'))) { Stop-Demo 'The demo env file is missing. Run setup-demo.ps1 first.' }
    Push-Location $api
    try {
        & $Php artisan @Arguments
        if ($LASTEXITCODE -ne 0) { Stop-Demo "php artisan $($Arguments -join ' ') failed (exit code $LASTEXITCODE)." }
    } finally { Pop-Location }
}

function Invoke-Native([string]$File, [string[]]$Arguments) {
    # Runs a program and returns its output lines; the exit code is left in $LASTEXITCODE. Windows PowerShell 5.1 turns a program's stderr text into a
    # terminating error under $ErrorActionPreference='Stop', so that is relaxed just for this call.
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { & $File @Arguments 2>&1 | ForEach-Object { "$_" } } finally { $ErrorActionPreference = $old }
}

function Get-PublicUrl { if (Test-Path $UrlFile) { (Get-Content $UrlFile -Raw).Trim() } else { '' } }
