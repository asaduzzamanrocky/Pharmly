# Settings for PSScriptAnalyzer (run:  Invoke-ScriptAnalyzer -Path .\deploy\demo -Recurse -Settings .\deploy\demo\PSScriptAnalyzerSettings.psd1)
# The scripts are interactive tools for a person at a console, so writing coloured text with Write-Host is intended.
@{
    Severity     = @('Error', 'Warning')
    ExcludeRules = @('PSAvoidUsingWriteHost')
}
