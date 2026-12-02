# Export of the AI usage traces (Windows). ASCII only: Windows PowerShell 5 reads scripts without BOM as ANSI.
# Usage (from the project folder):  powershell -ExecutionPolicy Bypass -File scripts\export-ai-traces.ps1
$ErrorActionPreference = 'Stop'
$script = Join-Path $PSScriptRoot 'export_ai_traces.py'
$python = Get-Command python -ErrorAction SilentlyContinue
if (-not $python) { $python = Get-Command py -ErrorAction SilentlyContinue }
if (-not $python) { Write-Error 'Python 3 is required (https://www.python.org/downloads/).'; exit 1 }
$env:PYTHONIOENCODING = 'utf-8'
& $python.Source -I $script @args
exit $LASTEXITCODE
