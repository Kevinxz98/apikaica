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
  [switch]$Probe,
  [switch]$ProbeFailed,
  # Reusa .deploy\build del intento anterior (no vuelve a exportar ni a instalar vendor)
  [switch]$SkipBuild,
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

if (-not ($Probe -or $ProbeFailed)) {  # las pruebas se saltan la preparacion y va directo a la prueba de subida
if ($SkipBuild -and (Test-Path (Join-Path $build 'vendor'))) {
  Write-Step 'Reusando el build anterior (-SkipBuild)'
  $commit = (git -C $root rev-parse --short HEAD).Trim()
} else {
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
}  # fin del build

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
}  # fin de la preparacion (no aplica a -Probe)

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
function Invoke-Curl([string[]]$lines, [string[]]$extraArgs = @()) {
  $cfg = Join-Path $work 'curl.cfg'
  $netCred = $cred.GetNetworkCredential()
  $esc = { param($s) $s.Replace('\', '\\').Replace('"', '\"') }
  $header = @(
    "user = `"$(& $esc $netCred.UserName):$(& $esc $netCred.Password)`"",
    'ssl-reqd', 'ftp-create-dirs', 'ftp-pasv', 'fail', 'silent', 'show-error',
    'retry = 3', 'connect-timeout = 30',
    # Con TLS 1.3, el cierre de Schannel hace que Pure-FTPd responda "451 Error during read
    # from data connection" en muchos archivos; con TLS 1.2 suben bien.
    'tls-max = 1.2'
  )
  try {
    [IO.File]::WriteAllLines($cfg, [string[]]($header + $lines), (New-Object Text.UTF8Encoding $false))
    & $curl --config $cfg @extraArgs
    return $LASTEXITCODE
  } finally {
    if (Test-Path $cfg) { Remove-Item -Force $cfg }
  }
}

# --- Prueba con archivos reales que fallaron: los sube a su destino real mostrando la
#     respuesta completa del servidor, con TLS por defecto y con TLS 1.2
if ($ProbeFailed) {
  $failedPath = Join-Path $work 'failed.txt'
  if (-not (Test-Path $failedPath)) { throw 'No hay .deploy\failed.txt' }
  $sample = Get-Content $failedPath | ForEach-Object { ($_ -split '  ->')[0].Trim([char]0xFEFF).Trim() } |
    Where-Object { Test-Path (Join-Path $build $_) } | Select-Object -First 3
  foreach ($tls in @('', 'tls-max = 1.2')) {
    Write-Step ("Reintento de 3 archivos que fallaron " + $(if ($tls) { '(TLS 1.2)' } else { '(TLS por defecto)' }))
    $lines = foreach ($rel in $sample) {
      "upload-file = `"$((Join-Path $build $rel).Replace('\', '/'))`""
      "url = `"$(Get-RemoteUrl $rel)`""
    }
    if ($tls) { $lines += $tls }
    $ErrorActionPreference = 'Continue'
    $out = Invoke-Curl $lines @('--verbose') 2>&1
    $code = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    $out | ForEach-Object { "$_" } | Where-Object { $_ -notmatch '^> (PASS|USER)' -and $_ -match '^(< [0-9]|> (STOR|EPSV|CWD)|\* (schannel|Re-using|Connection|We are completely)|curl:)' -and $_ -notmatch '^< 220' } |
      ForEach-Object { Write-Host "  $_" }
    Write-Host ("  Resultado: " + $(if ($code -eq 0) { 'OK' } else { "fallo (curl $code)" })) -ForegroundColor $(if ($code -eq 0) { 'Green' } else { 'Red' })
  }
  return
}

# --- Modo prueba: sube un archivo pequeno, muestra la conversacion con el servidor y lo borra
if ($Probe) {
  $probeLocal = Join-Path $work 'probe.txt'
  # Archivo de ~3 MB: los archivos pequenos suben bien, asi se prueba uno grande
  $bytes = New-Object byte[] (3MB); (New-Object Random).NextBytes($bytes)
  [IO.File]::WriteAllBytes($probeLocal, $bytes)
  $probeRemote = Get-RemoteUrl 'deploy-probe.txt'
  foreach ($tls in @('', 'tls-max = 1.2')) {
    Write-Step ("Prueba de subida " + $(if ($tls) { '(TLS 1.2)' } else { '(TLS por defecto)' }))
    $probePath = '/' + ($RemoteDir.Trim('/') + '/deploy-probe.txt').Trim('/')
    $lines = @("upload-file = `"$($probeLocal.Replace('\', '/'))`"", "url = `"$probeRemote`"", "quote = `"-DELE $probePath`"")
    if ($tls) { $lines += $tls }
    # En PowerShell 5.1, 2>&1 sobre un programa con 'Stop' corta en la primera linea de stderr
    $ErrorActionPreference = 'Continue'
    $out = Invoke-Curl $lines @('--verbose') 2>&1
    $code = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    # Nunca mostrar la clave
    $out | ForEach-Object { "$_" } | Where-Object { $_ -notmatch '^> (PASS|USER)' -and $_ -match '^(<|>|\* (SSL|TLS|schannel)|curl:)' } |
      ForEach-Object { Write-Host "  $_" }
    Write-Host ("  Resultado: " + $(if ($code -eq 0) { 'OK' } else { "fallo (curl $code)" })) -ForegroundColor $(if ($code -eq 0) { 'Green' } else { 'Red' })
  }
  # Varios archivos en subcarpetas con una sola conexion (como el despliegue real)
  Write-Step 'Prueba de subida de 3 archivos en subcarpetas'
  $base = ($RemoteDir.Trim('/') + '/deploy-probe').Trim('/')
  $remotes = 'a.txt', 'sub/b.txt', 'sub/c.txt'
  $lines = foreach ($r in $remotes) {
    "upload-file = `"$($probeLocal.Replace('\', '/'))`""
    "url = `"ftp://$FtpHost/$base/$r`""
  }
  $ErrorActionPreference = 'Continue'
  $out = Invoke-Curl $lines @('--verbose') 2>&1
  $code = $LASTEXITCODE
  $ErrorActionPreference = 'Stop'
  $out | ForEach-Object { "$_" } | Where-Object { $_ -notmatch '^> (PASS|USER)' -and $_ -match '^(< [0-9]|> [A-Z]|\* (schannel: shutting|Re-using|Connection)|curl:)' -and $_ -notmatch '^< 220' } |
    ForEach-Object { Write-Host "  $_" }
  Write-Host ("  Resultado: " + $(if ($code -eq 0) { 'OK' } else { "fallo (curl $code)" })) -ForegroundColor $(if ($code -eq 0) { 'Green' } else { 'Red' })

  # Limpieza de la prueba
  $quotes = @("/$base/a.txt", "/$base/sub/b.txt", "/$base/sub/c.txt") | ForEach-Object { "quote = `"*DELE $_`"" }
  $quotes += "quote = `"*RMD /$base/sub`"", "quote = `"*RMD /$base`""
  $null = Invoke-Curl ($quotes + 'list-only' + "url = `"ftp://$FtpHost/`"" + 'output = NUL')

  Remove-Item $probeLocal
  return
}

# --- 5. Subir ----------------------------------------------------------------
$newState = @{}
foreach ($k in $previous.Keys) { $newState[$k] = $previous[$k] }

if ($toUpload.Count) {
  Write-Step "Subiendo $($toUpload.Count) archivos por FTPS a $FtpHost"
  $batchSize = 400
  $failed = New-Object System.Collections.Generic.List[string]
  for ($i = 0; $i -lt $toUpload.Count; $i += $batchSize) {
    $batch = $toUpload.GetRange($i, [Math]::Min($batchSize, $toUpload.Count - $i))
    $byUrl = @{}
    $lines = foreach ($rel in $batch) {
      $url = Get-RemoteUrl $rel
      $byUrl[$url] = $rel
      "upload-file = `"$((Join-Path $build $rel).Replace('\', '/'))`""
      "url = `"$url`""
    }
    # curl escribe una linea por archivo: codigo<TAB>url<TAB>error
    $out = Invoke-Curl ($lines + 'write-out = "%{exitcode}\t%{url}\t%{errormsg}\n"')
    foreach ($line in $out) {
      $parts = "$line" -split "`t"
      if ($parts.Count -lt 2 -or -not $byUrl.ContainsKey($parts[1])) { continue }
      $rel = $byUrl[$parts[1]]
      if ($parts[0] -eq '0') { $newState[$rel] = $current[$rel] }
      else { $failed.Add("$rel  ->  $($parts[2])") }
    }
    # Guardar el avance de cada lote para que, si se corta, siga donde quedo
    @{ commit = $commit; files = $newState } | ConvertTo-Json -Depth 3 | Set-Content $statePath -Encoding UTF8
    $failed | Set-Content (Join-Path $work 'failed.txt') -Encoding UTF8
    Write-Host ("  {0}/{1} ({2} con error)" -f [Math]::Min($i + $batchSize, $toUpload.Count), $toUpload.Count, $failed.Count)
  }
  if ($failed.Count) {
    Write-Host "`n$($failed.Count) archivos no se pudieron subir:" -ForegroundColor Red
    $failed | Select-Object -First 30 | ForEach-Object { Write-Host "  $_" -ForegroundColor Red }
    Write-Host "Lista completa en .deploy\failed.txt. Vuelve a correr el script para reintentarlos." -ForegroundColor Red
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
if ($failed -and $failed.Count) {
  Write-Host "`nDespliegue INCOMPLETO del commit $commit ($($failed.Count) archivos pendientes)." -ForegroundColor Red
  exit 1
}
Write-Host "`nListo: commit $commit desplegado en backend.kaica.co" -ForegroundColor Green
