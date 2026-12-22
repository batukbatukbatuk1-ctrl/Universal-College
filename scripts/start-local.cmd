@echo off
setlocal
set "ATTENDANCE_RUNTIME=%TEMP%\uc-attendance-runtime"
set "ATTENDANCE_NODE="
for /f "delims=" %%N in ('where.exe node.exe 2^>nul') do if not defined ATTENDANCE_NODE set "ATTENDANCE_NODE=%%N"
if not defined ATTENDANCE_NODE if exist "%ATTENDANCE_RUNTIME%\node-path.txt" set /p ATTENDANCE_NODE=<"%ATTENDANCE_RUNTIME%\node-path.txt"
if defined ATTENDANCE_NODE if not exist "%ATTENDANCE_NODE%" set "ATTENDANCE_NODE="
if not defined ATTENDANCE_NODE (
    for /f "delims=" %%N in ('powershell.exe -NoProfile -Command "Get-AppxPackage -Name 'OpenAI.CodexPrimaryRuntime.*' | Sort-Object Version -Descending | ForEach-Object { Join-Path $_.InstallLocation 'dependencies\node\bin\node.exe' } | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1"') do set "ATTENDANCE_NODE=%%N"
)
if not defined ATTENDANCE_NODE (
    echo Node.js was not found. See README.md for the local setup.
    exit /b 1
)
if /i "%~1"=="--check-node" (
    "%ATTENDANCE_NODE%" --version
    exit /b
)
"%ATTENDANCE_NODE%" "%~dp0local-preview.mjs" "%~dp0.." "%ATTENDANCE_RUNTIME%" %*
exit /b %errorlevel%

