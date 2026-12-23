param(
    [Parameter(Mandatory)]
    [ValidateSet('migrate','assignments','seed','check')]
    [string]$Action
)
$ErrorActionPreference = 'Stop'
$settings = Get-Content -Raw -LiteralPath "$env:TEMP/uc-attendance-runtime/mysql8-test.json" | ConvertFrom-Json
if ($settings.APP_ENV -ne 'test' -or $settings.DB_DATABASE -ne 'attendance_test' -or $settings.DB_HOST -ne '127.0.0.1') {
    throw 'Expected the local attendance_test database.'
}
$files = @{
    migrate = 'database/migrate_timetable.php'
    assignments = 'database/migrate_assignments.php'
    seed = 'database/seeders/timetable.php'
    check = 'tests/timetable.php'
}
$projectPath = Split-Path -Parent $PSScriptRoot
$scriptPath = Join-Path $projectPath $files[$Action]
$previous = @{}
try {
    foreach ($key in 'APP_ENV','DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD') {
        $previous[$key] = [Environment]::GetEnvironmentVariable($key)
        [Environment]::SetEnvironmentVariable($key, [string]$settings.$key)
    }
    & 'C:/xampp/php/php.exe' -n -d extension_dir=C:/xampp/php/ext -d extension=mbstring -d extension=pdo_mysql $scriptPath
    if ($LASTEXITCODE -ne 0) {
        throw "Timetable $Action failed"
    }
} finally {
    foreach ($key in $previous.Keys) {
        [Environment]::SetEnvironmentVariable($key, $previous[$key])
    }
}
