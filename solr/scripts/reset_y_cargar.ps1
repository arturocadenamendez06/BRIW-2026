# Reinicia el core "proyecto" desde cero (configset de solr/conf/) y, opcionalmente, carga un JSON.
# Uso:
#   .\reset_y_cargar.ps1
#   .\reset_y_cargar.ps1 -Cargar ruta\al\archivo.json
param(
    [string]$Cargar = ""
)

$ErrorActionPreference = "Stop"

$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$SolrDir = Split-Path -Parent $ScriptDir
$Core = "proyecto"
$BaseUrl = "http://localhost:8983/solr"

Push-Location $SolrDir
try {
    Write-Host "==> Deteniendo y eliminando contenedor + volumen de Solr..."
    docker compose down -v
    if ($LASTEXITCODE -ne 0) { throw "docker compose down -v falló" }

    Write-Host "==> Levantando Solr con el configset de solr/conf/..."
    docker compose up -d
    if ($LASTEXITCODE -ne 0) { throw "docker compose up -d falló" }

    Write-Host "==> Esperando a que el core '$Core' responda..."
    $maxIntentos = 60
    $intento = 0
    $listo = $false
    while (-not $listo) {
        try {
            $resp = Invoke-WebRequest -Uri "$BaseUrl/$Core/admin/ping" -UseBasicParsing -TimeoutSec 5
            if ($resp.StatusCode -eq 200) { $listo = $true }
        } catch {
            $listo = $false
        }
        if (-not $listo) {
            $intento++
            if ($intento -ge $maxIntentos) {
                Write-Error "El core '$Core' no respondió tras $($maxIntentos * 2) segundos."
                docker compose logs solr --tail=100
                exit 1
            }
            Start-Sleep -Seconds 2
        }
    }
    Write-Host "==> Core '$Core' disponible."

    if ($Cargar -ne "") {
        if (-not (Test-Path $Cargar)) {
            Write-Error "No existe el archivo a cargar: $Cargar"
            exit 1
        }
        Write-Host "==> Cargando documentos desde '$Cargar'..."
        $body = Get-Content -Raw -Path $Cargar
        Invoke-WebRequest -Uri "$BaseUrl/$Core/update?commit=true" -Method Post `
            -ContentType "application/json" -Body $body -UseBasicParsing | Out-Null
        Write-Host "==> Carga completada."
    } else {
        Write-Host "==> Sin -Cargar: el core queda vacío."
    }

    Write-Host "==> Listo."
} finally {
    Pop-Location
}
