# Setup del backend Sichat en Windows / Laragon.
# Ejecutar dentro de la carpeta Backend:  .\setup.ps1
$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

Write-Host "==> Instalando dependencias PHP (composer)"
composer install --no-dev --optimize-autoloader

if (-not (Test-Path .env)) {
    Copy-Item .env.example .env
    Write-Host ""
    Write-Host "  Se creo .env desde la plantilla."
    Write-Host "  EDITA .env (DB_*, APP_URL, JWT_KEY, WHATSAPP_*, URL_MICROSIP/TOKEN_MICROSIP,"
    Write-Host "  licencia/clave_producto/hardware_id y ADMIN_SEED_*) y vuelve a correr .\setup.ps1"
    exit 0
}

if (-not (Select-String -Path .env -Pattern '^APP_KEY=base64:' -Quiet)) {
    Write-Host "==> Generando APP_KEY"
    php artisan key:generate --force
}

Write-Host "==> Corriendo migraciones (crea el esquema y el admin ID 1)"
php artisan migrate --force

Write-Host "==> Sembrando datos base (horarios, etc.)"
php artisan db:seed --force

Write-Host ""
Write-Host "==> Backend listo."
Write-Host "    IMPORTANTE: NO ejecutes 'php artisan config:cache' (rompe la lectura de .env)."
Write-Host "    Configura el cron/tarea del scheduler y un queue:work (ver DEPLOY.md)."
