# Reinicia el core "proyecto" desde cero (configset de solr/conf/) y, opcionalmente, carga un JSON.
# Uso:
#   .\reset_y_cargar.ps1
#   .\reset_y_cargar.ps1 -Cargar ruta\al\archivo.json
#   .\reset_y_cargar.ps1 --cargar ruta\al\archivo.json   (alias estilo bash, para consistencia con .sh)
param(
    [Parameter(ValueFromRemainingArguments = $true)]
    [string[]]$Resto
)

$ErrorActionPreference = "Stop"

# Sin -Cargar declarado como parámetro nombrado: así "-Cargar" y "--cargar" caen ambos aquí
# como texto plano, y el comando se puede copiar igual en bash y PowerShell.
$Cargar = ""
if ($Resto) {
    for ($i = 0; $i -lt $Resto.Length; $i++) {
        if (($Resto[$i] -eq "-Cargar" -or $Resto[$i] -eq "--cargar") -and ($i + 1) -lt $Resto.Length) {
            $Cargar = $Resto[$i + 1]
            break
        }
    }
}

$ScriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$SolrDir = Split-Path -Parent $ScriptDir
$Core = "proyecto"
$BaseUrl = "http://localhost:8983/solr"

# Resolver antes de cambiar de directorio: la ruta de -Cargar es relativa al directorio
# desde el que se invocó el script, no a solr/.
if ($Cargar -ne "" -and -not [System.IO.Path]::IsPathRooted($Cargar)) {
    $Cargar = [System.IO.Path]::GetFullPath((Join-Path -Path (Get-Location) -ChildPath $Cargar))
}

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
        # Bytes crudos, no texto: Get-Content -Raw decodifica con la codificación por
        # defecto de PowerShell 5.1 (ANSI, no UTF-8) y corrompe tildes/ñ/comillas al
        # reenviarlas, rompiendo el JSON ("Cannot parse provided JSON" en un caracter
        # multibyte). Leer bytes y mandarlos tal cual evita cualquier re-codificación.
        $bytes = [System.IO.File]::ReadAllBytes((Resolve-Path $Cargar))
        Invoke-WebRequest -Uri "$BaseUrl/$Core/update?commit=true" -Method Post `
            -ContentType "application/json; charset=utf-8" -Body $bytes -UseBasicParsing | Out-Null
        Write-Host "==> Carga completada."

        # buildOnCommit está en false (ver solrconfig.xml): el diccionario de autocompletado
        # ya no se reconstruye solo, hay que pedirlo una vez aquí.
        Write-Host "==> Construyendo diccionario de autocompletado..."
        Invoke-WebRequest -Uri "$BaseUrl/$Core/suggest?suggest=true&suggest.build=true&wt=json" `
            -Method Get -UseBasicParsing -TimeoutSec 60 | Out-Null
        Write-Host "==> Diccionario de autocompletado construido."
    } else {
        Write-Host "==> Sin -Cargar: el core queda vacío."
    }

    Write-Host "==> Listo."
} finally {
    Pop-Location
}
