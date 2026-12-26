$ErrorActionPreference = 'Stop'

$proyecto = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$carpetaElectron = Join-Path $proyecto 'electron'
$electron = Join-Path $carpetaElectron 'node_modules/electron/dist'
$php = Join-Path $proyecto 'tools/php'
$salida = Join-Path $proyecto 'dist'
$version = (Get-Content -LiteralPath (Join-Path $carpetaElectron 'package.json') -Raw | ConvertFrom-Json).version
$nombre = "Ahelix-$version-win-x64.exe"
$compilador = Join-Path $PSScriptRoot 'nsis/makensis.exe'
$lanzador = Join-Path $PSScriptRoot 'portable.nsi'

New-Item -ItemType Directory -Path $salida -Force | Out-Null
$temporal = Join-Path $salida ('.paquete-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $temporal | Out-Null

try {
    $aplicacion = Join-Path $temporal 'Ahelix'
    Copy-Item -LiteralPath $electron -Destination $aplicacion -Recurse
    Rename-Item -LiteralPath (Join-Path $aplicacion 'electron.exe') -NewName 'Ahelix.exe'
    Rename-Item -LiteralPath (Join-Path $aplicacion 'electron_wer.dll') -NewName 'Ahelix_wer.dll'

    # Personaliza solo la copia distribuida. Windows muestra estos datos en Propiedades.
    $editor = Join-Path $PSScriptRoot 'rcedit/rcedit-x64.exe'
    $icono = Join-Path $carpetaElectron 'src/renderer/images/ahelix.ico'
    $ejecutable = Join-Path $aplicacion 'Ahelix.exe'
    & $editor $ejecutable --set-icon $icono --set-file-version $version --set-product-version $version `
        --set-version-string ProductName Ahelix --set-version-string FileDescription Ahelix `
        --set-version-string InternalName Ahelix --set-version-string OriginalFilename Ahelix.exe `
        --set-version-string CompanyName Ahelix
    if ($LASTEXITCODE -ne 0) { throw 'No se pudieron aplicar la versión y el icono de Ahelix.' }

    $recursos = Join-Path $aplicacion 'resources'
    $codigo = Join-Path $recursos 'app'
    $runtimePhp = Join-Path $recursos 'php'
    New-Item -ItemType Directory -Path $codigo, $runtimePhp | Out-Null
    Copy-Item -LiteralPath (Join-Path $carpetaElectron 'package.json') -Destination $codigo
    Copy-Item -LiteralPath (Join-Path $carpetaElectron 'src') -Destination $codigo -Recurse

    foreach ($archivo in @('php.exe', 'php8.dll', 'license.txt', 'readme-redist-bins.txt')) {
        Copy-Item -LiteralPath (Join-Path $php $archivo) -Destination $runtimePhp
    }

    $extensiones = Join-Path $runtimePhp 'ext'
    New-Item -ItemType Directory -Path $extensiones | Out-Null
    Copy-Item -LiteralPath (Join-Path $php 'ext/php_ffi.dll') -Destination $extensiones

    # NSIS reúne la aplicación y sus dependencias en un único ejecutable portátil.
    # Solo sustituimos el archivo de distribución si termina la compilación.
    $portable = Join-Path $temporal $nombre
    & $compilador /V2 "/DVERSION=$version" "/DAPP=$aplicacion" "/DICONO=$icono" "/DSALIDA=$portable" $lanzador
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo crear el ejecutable portátil.' }

    $destino = Join-Path $salida $nombre
    Move-Item -LiteralPath $portable -Destination $destino -Force
    Get-Item -LiteralPath $destino
} finally {
    $rutaTemporal = (Resolve-Path -LiteralPath $temporal).Path
    $rutaSalida = (Resolve-Path -LiteralPath $salida).Path
    $esTemporal = [IO.Path]::GetDirectoryName($rutaTemporal) -eq $rutaSalida -and
        [IO.Path]::GetFileName($rutaTemporal) -match '^\.paquete-[0-9a-f]{32}$'
    if (!$esTemporal) {
        throw "No se pudo verificar la carpeta temporal: $rutaTemporal"
    }
    Remove-Item -LiteralPath $rutaTemporal -Recurse -Force
}
