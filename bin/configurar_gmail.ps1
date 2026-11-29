# Configura el envio de correos con Gmail en el .env local y levanta los contenedores.
# Uso (desde cualquier carpeta):
#   powershell -ExecutionPolicy Bypass -File C:\ruta\al\proyecto\bin\configurar_gmail.ps1
# Pide el correo y la contrasena de aplicacion; la contrasena no se muestra ni se imprime.
# Solo reemplaza las lineas SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS y SMTP_FROM del .env.
# Este archivo no contiene credenciales: se escriben solo en .env, que esta en .gitignore.

$ErrorActionPreference = 'Stop'
$proyecto = Split-Path -Parent $PSScriptRoot
Set-Location $proyecto

if (-not (Test-Path .env)) {
    Write-Host "No existe .env en $proyecto. Copia primero .env.example a .env." -ForegroundColor Red
    exit 1
}

do {
    $correo = (Read-Host "Escribe tu correo de Gmail").Trim()
    $valido = $correo -match '^[^@\s]+@gmail\.com$'
    if (-not $valido) { Write-Host "Debe ser una direccion @gmail.com. Intenta de nuevo." -ForegroundColor Yellow }
} until ($valido)

do {
    $segura = Read-Host "Escribe la contrasena de aplicacion de 16 letras (no se vera al escribir)" -AsSecureString
    $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
    $clave = ([Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr)) -replace '\s', ''
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
    $valido = $clave -match '^[a-zA-Z]{16}$'
    if (-not $valido) { Write-Host "Debe tener exactamente 16 letras (escribiste $($clave.Length) caracteres sin contar espacios). Intenta de nuevo." -ForegroundColor Yellow }
} until ($valido)

$nuevas = @("SMTP_HOST=smtp.gmail.com", "SMTP_PORT=587", "SMTP_USER=$correo", "SMTP_PASS=$clave", "SMTP_FROM=$correo")
$resto = @(Get-Content .env | Where-Object { $_ -notmatch '^(SMTP_HOST|SMTP_PORT|SMTP_USER|SMTP_PASS|SMTP_FROM)=' })
[IO.File]::WriteAllLines((Join-Path $proyecto '.env'), [string[]]($resto + $nuevas), (New-Object Text.UTF8Encoding $false))
Remove-Variable clave, segura
Write-Host ".env actualizado (SMTP_HOST=smtp.gmail.com, SMTP_USER=$correo)." -ForegroundColor Green

Write-Host "Recreando los contenedores para que lean el .env nuevo..."
docker compose up -d
Write-Host "Esperando 40 segundos a que el servicio 'correos' procese la cola..."
Start-Sleep -Seconds 40
docker compose logs --tail 15 correos
