; PowerShell proporciona las rutas y la version de package.json al compilar.
Unicode true
Name "Ahelix"
OutFile "${SALIDA}"
Icon "${ICONO}"
RequestExecutionLevel user
SilentInstall silent
SetCompressor zlib

; Propiedades del archivo que recibe el usuario.
VIProductVersion "${VERSION}.0"
VIAddVersionKey "ProductName" "Ahelix"
VIAddVersionKey "FileDescription" "Ahelix"
VIAddVersionKey "FileVersion" "${VERSION}"
VIAddVersionKey "ProductVersion" "${VERSION}"
VIAddVersionKey "LegalCopyright" "Ahelix"

Section
    ; NSIS crea una carpeta temporal propia para cada inicio y la retira al salir.
    InitPluginsDir
    SetOutPath "$PLUGINSDIR\Ahelix"
    File /r "${APP}\*"

    ; Mantenemos los recursos disponibles hasta que se cierre Electron.
    ExecWait '"$OUTDIR\Ahelix.exe"' $0
    IfErrors fallo
    SetErrorLevel $0
    Goto fin
    fallo:
        MessageBox MB_ICONSTOP "No se pudo abrir Ahelix."
        SetErrorLevel 1
    fin:
    SetOutPath "$TEMP"
SectionEnd
