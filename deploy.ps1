<#
  Despliegue de apikaica a HostGator (backend.kaica.co) desde este PC, por FTPS.

  Uso (desde la carpeta del proyecto):
    powershell -ExecutionPolicy Bypass -File .\deploy.ps1            # sube los cambios
    powershell -ExecutionPolicy Bypass -File .\deploy.ps1 -DryRun    # solo muestra que subiria
    powershell -ExecutionPolicy Bypass -File .\deploy.ps1 -Full      # vuelve a subir todo
    powershell -ExecutionPolicy Bypass -File .\deploy.ps1 -ResetCredential  # cambiar usuario/clave FTP

  Que hace:
    1. Exporta el ultimo commit (lo que no este commiteado NO se sube).
    2. Instala vendor de produccion (composer install --no-dev).
    3. Sube por FTPS solo los archivos que cambiaron desde el ultimo despliegue.
    4. Borra la cache de config/rutas de Laravel en el servidor.

  Nunca sube: .env, storage/, public/.htaccess, tests/. Nunca borra archivos del servidor.
  La clave FTP se guarda cifrada con tu usuario de Windows en .deploy\credential.xml.
#>
[CmdletBinding()]
param(
  [switch]$DryRun,
  [switch]$Full,
  [switch]$ResetCredential,
  # Nombre propio del servidor: coincide con su certificado *.hostgator.co
  [string]$FtpHost = 'sh00008.hostgator.co',
  # Carpeta del proyecto vista desde la cuenta FTP (la cuenta ya empieza en backend.kaica.co)
  [string]$RemoteDir = '/'
)

$ErrorActionPreference = 'Stop'
$root      = $PSScriptRoot
$work      = Join-Path $root '.deploy'
$build     = Join-Path $work 'build'
$statePath = Join-Path $work 'state.json'
$credPath  = Join-Path $work 'credential.xml'
$curl      = Join-Path $env:SystemRoot 'System32\curl.exe'

# Rutas (relativas, con /) que nunca se suben
$excludePatterns = @(
  '^\.env($|\.)', '^\.git', '/\.gitignore$', '^\.github/', '^node_modules/',
  '^storage/', '^public/\.htaccess$', '^public/storage', '^tests/',
  '^phpunit\.xml$', '^README\.md$', '^deploy\.ps1$'
)

function Write-Step($msg) { Write-Host "`n==> $msg" -ForegroundColor Cyan }

New-Item -ItemType Directory -Force $work | Out-Null

# --- 1. Exportar el ultimo commit -------------------------------------------
Write-Step 'Exportando el ultimo commit'
Push-Location $root
try {
  $commit = (git rev-parse --short HEAD).Trim()
  $dirty  = git status --porcelain
  if ($dirty) {
    Write-Host 'Aviso: hay cambios sin commitear; NO se van a subir:' -ForegroundColor Yellow
    $dirty | ForEach-Object { Write-Host "  $_" -ForegroundColor Yellow }
  }
  if (Test-Path $build) { Remove-Item -Recurse -Force $build }
  New-Item -ItemType Directory -Force $build | Out-Null
  $tar = Join-Path $work 'export.tar'
  git archive --format=tar -o $tar HEAD
  if ($LASTEXITCODE -ne 0) { throw 'git archive fallo' }
  tar -xf $tar -C $build
  if ($LASTEXITCODE -ne 0) { throw 'No se pudo descomprimir el export' }
  Remove-Item $tar
} finally { Pop-Location }
Write-Host "Commit $commit"

# --- 2. Vendor de produccion -------------------------------------------------
Write-Step 'Instalando dependencias de produccion (vendor)'
Push-Location $build
try {
  # .env temporal solo para que Composer pueda correr package:discover; no se sube
  Copy-Item .env.example .env
  composer install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist
  if ($LASTEXITCODE -ne 0) { throw 'composer install fallo' }
  Remove-Item .env
} finally { Pop-Location }

# --- 3. Calcular que cambio --------------------------------------------------
Write-Step 'Calculando archivos que cambiaron'
$previous = @{}
if ((Test-Path $statePath) -and -not $Full) {
  (Get-Content $statePath -Raw | ConvertFrom-Json).files.PSObject.Properties |
    ForEach-Object { $previous[$_.Name] = $_.Value }
}

$current = @{}
$toUpload = New-Object System.Collections.Generic.List[string]
$buildPrefix = (Resolve-Path $build).Path.TrimEnd('\') + '\'
Get-ChildItem $build -Recurse -File -Force | ForEach-Object {
  $rel = $_.FullName.Substring($buildPrefix.Length).Replace('\', '/')
  foreach ($p in $excludePatterns) { if ($rel -match $p) { return } }
  $hash = (Get-FileHash $_.FullName -Algorithm MD5).Hash
  $current[$rel] = $hash
  if ($previous[$rel] -ne $hash) { $toUpload.Add($rel) }
}
$gone = @($previous.Keys | Where-Object { -not $current.ContainsKey($_) })

Write-Host "$($current.Count) archivos en total, $($toUpload.Count) para subir."
if ($gone.Count) {
  Write-Host "$($gone.Count) archivos ya no existen en el proyecto (no se borran del servidor):" -ForegroundColor Yellow
  $gone | Select-Object -First 20 | ForEach-Object { Write-Host "  $_" -ForegroundColor Yellow }
}

if ($DryRun) {
  $toUpload | Select-Object -First 50 | ForEach-Object { Write-Host "  + $_" }
  if ($toUpload.Count -gt 50) { Write-Host "  ... y $($toUpload.Count - 50) mas" }
  Write-Host "`nDryRun: no se subio nada." -ForegroundColor Green
  return
}

# --- 4. Credenciales (cifradas con tu usuario de Windows) -------------------
if ($ResetCredential -and (Test-Path $credPath)) { Remove-Item $credPath }
if (Test-Path $credPath) {
  $cred = Import-Clixml $credPath
} else {
  $cred = Get-Credential -Message "Cuenta FTP de backend.kaica.co ($FtpHost)"
  if (-not $cred) { throw 'Sin credenciales' }
  $cred | Export-Clixml $credPath
}

function Get-RemoteUrl($rel) {
  $segments = ($RemoteDir.Trim('/') + '/' + $rel).Trim('/').Split('/') |
    ForEach-Object { [Uri]::EscapeDataString($_) }
  "ftp://$FtpHost/" + ($segments -join '/')
}

# Config temporal para curl (lleva la clave): solo vive mientras corre y luego se borra.
# curl reutiliza una sola conexion para todos los archivos de la lista.
function Invoke-Curl([string[]]$lines) {
  $cfg = Join-Path $work 'curl.cfg'
  $netCred = $cred.GetNetworkCredential()
  $esc = { param($s) $s.Replace('\', '\\').Replace('"', '\"') }
  $header = @(
    "user = `"$(& $esc $netCred.UserName):$(& $esc $netCred.Password)`"",
    'ssl-reqd', 'ftp-create-dirs', 'ftp-pasv', 'fail', 'silent', 'show-error',
    'retry = 3', 'connect-timeout = 30'
  )
  try {
    [IO.File]::WriteAllLines($cfg, [string[]]($header + $lines), (New-Object Text.UTF8Encoding $false))
    & $curl --config $cfg
    return $LASTEXITCODE
  } finally {
    if (Test-Path $cfg) { Remove-Item -Force $cfg }
  }
}

# --- 5. Subir ----------------------------------------------------------------
$newState = @{}
foreach ($k in $previous.Keys) { $newState[$k] = $previous[$k] }

if ($toUpload.Count) {
  Write-Step "Subiendo $($toUpload.Count) archivos por FTPS a $FtpHost"
  $batchSize = 400
  for ($i = 0; $i -lt $toUpload.Count; $i += $batchSize) {
    $batch = $toUpload.GetRange($i, [Math]::Min($batchSize, $toUpload.Count - $i))
    $lines = foreach ($rel in $batch) {
      $local = (Join-Path $build $rel).Replace('\', '/')
      "upload-file = `"$local`""
      "url = `"$(Get-RemoteUrl $rel)`""
    }
    $code = Invoke-Curl $lines
    if ($code -ne 0) {
      # Guardar lo que ya subio para no repetirlo en el siguiente intento
      @{ commit = $commit; files = $newState } | ConvertTo-Json -Depth 3 | Set-Content $statePath -Encoding UTF8
      throw "curl fallo (codigo $code) en el lote desde el archivo $($i + 1). Vuelve a correr el script: sigue donde quedo."
    }
    foreach ($rel in $batch) { $newState[$rel] = $current[$rel] }
    Write-Host ("  {0}/{1}" -f [Math]::Min($i + $batchSize, $toUpload.Count), $toUpload.Count)
  }
} else {
  Write-Host "`nNo hay cambios que subir."
}

# --- 6. Limpiar caches de Laravel en el servidor -----------------------------
# Equivale a config:clear / route:clear / event:clear (el * ignora si no existen)
Write-Step 'Borrando caches de config y rutas en el servidor'
$cacheDir = ($RemoteDir.Trim('/') + '/bootstrap/cache').Trim('/')
$quotes = 'config.php', 'routes-v7.php', 'events.php' | ForEach-Object { "quote = `"*DELE /$cacheDir/$_`"" }
$code = Invoke-Curl (@($quotes) + 'list-only' + "url = `"ftp://$FtpHost/$cacheDir/`"" + 'output = NUL')
if ($code -ne 0) { Write-Host "Aviso: no se pudieron limpiar las caches (curl $code)." -ForegroundColor Yellow }

foreach ($k in $gone) { $newState.Remove($k) }
@{ commit = $commit; files = $newState } | ConvertTo-Json -Depth 3 | Set-Content $statePath -Encoding UTF8
Write-Host "`nListo: commit $commit desplegado en backend.kaica.co" -ForegroundColor Green
