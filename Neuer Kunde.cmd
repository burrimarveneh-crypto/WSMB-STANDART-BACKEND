@echo off
rem Legt per Doppelklick ein Projekt fuer einen neuen Kunden an. Die Arbeit macht werkzeuge/neuer-kunde.sh.
chcp 65001 >nul
title WSMB-Digital: Neuer Kunde
cd /d "%~dp0"
powershell -NoProfile -Command "$g = Join-Path $env:ProgramFiles 'Git\bin\bash.exe'; if (-not (Test-Path $g)) { Write-Host 'Git fuer Windows fehlt: https://git-scm.com'; exit 1 }; $env:KUNDE = Read-Host 'Name des Kunden'; & $g werkzeuge/neuer-kunde.sh; exit $LASTEXITCODE"
echo.
pause
