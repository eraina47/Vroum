param(
    [switch]$Seed
)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot

$entryPoint = Join-Path $PSScriptRoot 'public\index.php'
if (-not (Test-Path -LiteralPath $entryPoint -PathType Leaf)) {
    [Console]::Error.WriteLine("Impossible de demarrer : le point d'entree public\index.php est absent.")
    [Console]::Error.WriteLine('Ce depot ne contient pas encore le dossier public ni le bootstrap web requis.')
    exit 1
}

if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    throw 'PHP 8.2 ou superieur est requis et doit etre disponible dans PATH.'
}
if (-not (Get-Command composer -ErrorAction SilentlyContinue)) {
    throw 'Composer est requis et doit etre disponible dans PATH.'
}

$phpVersionId = [int](& php -r 'echo PHP_VERSION_ID;')
if ($LASTEXITCODE -ne 0 -or $phpVersionId -lt 80200) {
    throw 'PHP 8.2 ou superieur est requis.'
}
& php -r "if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, 'pdo_sqlite is required.' . PHP_EOL); exit(1); }"
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

if (-not (Test-Path -LiteralPath '.env')) {
    Copy-Item -LiteralPath '.env.example' -Destination '.env'
    Write-Host 'Fichier .env cree. Configurez-le avant de lancer le seed ou le service e-mail.'
}

& composer install --no-interaction
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

& php database\migrate.php
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

if ($Seed) {
    & php database\seed.php
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }
}

Write-Host 'Application disponible sur http://127.0.0.1:8000'
& php -d "session.save_path=$env:TEMP" -S 127.0.0.1:8000 -t public public\index.php
exit $LASTEXITCODE
