<#
.SYNOPSIS
    Resets the PharmaFlow client demo: wipes the demo database and the demo uploads and builds the fake pharmacy again (demo logins stay the same).
.DESCRIPTION
    Runs "php artisan demo:reset" in the demo's own copy of the API. The command refuses to run unless DEMO_MODE is on and the database is called
    *_demo, so it can never touch the development database. Everyone logged in is signed out. A nightly reset also runs by itself (DEMO_RESET_HOUR).
#>
[CmdletBinding()]
param()

. "$PSScriptRoot\lib.ps1"

Write-Step 'Resetting the demo (about a minute)'
if (Get-StateValue 'pids') { Write-Warn 'The demo is running: everyone will be signed out.' }
Start-MariaDb
Invoke-DemoArtisan @('demo:reset')
Write-Ok 'The demo was reset. Logins are in deploy\demo\demo-logins.txt (unchanged).'
