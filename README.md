# Ahelix — Limpieza de disco para Windows

![Versión 0.3.0](https://img.shields.io/badge/versión-0.3.0-ff9a86)
![Windows x64](https://img.shields.io/badge/Windows-x64-0078D4)
![Electron 45](https://img.shields.io/badge/Electron-45-47848F?logo=electron)
![PHP 8.6](https://img.shields.io/badge/PHP-8.6-777BB4?logo=php)

Ahelix es una aplicación de escritorio desarrollada como Trabajo de Fin de Grado (TFG). Analiza la caché y los archivos temporales que Windows reconoce en las unidades del equipo. También permite vaciar la Papelera y revisar seis tipos de residuos de Windows. Esta documentación describe el código en desarrollo. Consulta las notas de cada descarga para conocer su versión publicada.

## Descargas de Ahelix

| Edición | Descarga | Contenido |
| --- | --- | --- |
| Ejecutable | [Windows x64 · EXE](https://github.com/AngelHernandeezz/Ahelix/releases/download/Ahelix-Executable/Ahelix-win-x64.exe) | Aplicación portátil con Electron y PHP. |
| Desarrollo | [Entorno completo · ZIP](https://github.com/AngelHernandeezz/Ahelix/releases/download/Ahelix-Development/Ahelix-Development.zip) | Código, dependencias, Node.js, PHP y herramientas de empaquetado. |

Las publicaciones **Ahelix - Executable** y **Ahelix - Development** mantienen enlaces fijos. Consulta la versión en las notas de cada publicación. Para ejecutar la aplicación directamente, descarga el EXE. Para modificarla o generar tu propio ejecutable, extrae el ZIP de desarrollo.

La aplicación funciona en español. La interfaz se ejecuta en Electron y las consultas se realizan en el equipo mediante PHP y las interfaces nativas de Windows.

[Uso](#uso) · [Qué incluye el análisis](#qué-incluye-el-análisis) · [Arquitectura](#arquitectura) · [Desarrollo](#desarrollo) · [Distribución](#distribución) · [Pruebas](#pruebas) · [Solución de problemas](#solución-de-problemas)

## Uso

### Ejecutar la versión portátil

1. Abre [Releases](https://github.com/AngelHernandeezz/Ahelix/releases) y busca la etiqueta `Ahelix-Executable`. Si tienes una compilación local, encontrarás el ejecutable en `dist`.
2. Guarda `Ahelix-win-x64.exe` en una carpeta con permiso de ejecución. Es el único archivo que tienes que entregar a otra persona.
3. Ábrelo con doble clic y acepta el aviso de administrador de Windows. Durante unos segundos el lanzador prepara Electron, PHP y la interfaz en una carpeta temporal del usuario.
4. Al cerrar la ventana, el lanzador espera a que termine Electron y retira esa carpeta. La fecha del último análisis queda guardada en el perfil local.

Se necesita Windows de 64 bits, una cuenta con permisos de administrador, permiso para escribir y ejecutar en la carpeta temporal y espacio para la copia descomprimida. El lanzador solicita elevación una vez por apertura. Electron y PHP heredan esos permisos. Node.js, npm, NSIS y rcedit solo intervienen en el desarrollo o en la construcción del paquete.

La compilación del TFG se distribuye sin firma digital. Windows puede mostrar un aviso de editor desconocido. Comprueba el origen del archivo y, si quien lo distribuye facilita un SHA-256, compáralo con el que obtienes mediante PowerShell.

```powershell
Get-FileHash -LiteralPath '.\Ahelix-win-x64.exe' -Algorithm SHA256
```

### Analizar y limpiar

1. **Abre Ahelix.** Puedes consultar la fecha del último análisis guardado en este equipo.
2. **Pulsa «Analizar equipo».** Windows reúne los datos con los permisos concedidos al abrir Ahelix.
3. **Revisa las cantidades.** Pulsa «Residuos de Windows» para revisar las opciones y «Aceptar» para cerrar el diálogo. La casilla de la fila marca el grupo completo. El botón global «Seleccionar todo» incluye tanto la Papelera como todos los residuos disponibles.
4. **Pulsa «Limpiar selección».** Confirma la selección antes de eliminar archivos.
5. **Consulta el resultado.** El mensaje indica si la limpieza fue completa o parcial. Para obtener cifras actualizadas, vuelve a analizar.

> [!WARNING]
> La eliminación es definitiva. Si seleccionas la Papelera, Windows vaciará su contenido en todas las unidades, incluidos los elementos añadidos después del análisis. Revisa antes si necesitas restaurar algún archivo.

### Interpretar las cifras

| Indicador | Qué significa |
| --- | --- |
| — | Falta una medición de la categoría. |
| 0 GB | La consulta no aportó bytes recuperables para esa categoría. |
| <0,01 GB | Hay una cantidad positiva inferior a una centésima de la unidad mostrada. |
| Caché y Temporales | Estimaciones de los componentes consultados. |
| Papelera | Tamaño total de los elementos de la Papelera del usuario en todas las unidades. |
| Residuos de Windows | Actualizaciones, controladores antiguos, instalaciones anteriores, archivos ESD, demostración y fragmentos de CHKDSK. |
| Espacio recuperable | Suma de las cuatro categorías, contando cada opción una sola vez. |
| Último análisis | Fecha y hora locales del último análisis correcto de este perfil. |

Ahelix excluye los registros de instalación y actualización y los informes de errores para conservar información de diagnóstico.

Los residuos se consultan en la unidad de Windows, salvo los fragmentos de CHKDSK, que se buscan mediante los componentes de cada unidad compatible. Si una consulta falla, su opción se oculta y el subtotal se marca como parcial. Si fallan todas, el grupo indica «No disponible». Una medición de cero bytes sigue visible con la casilla desactivada.

Para las actualizaciones antiguas, Ahelix usa el componente `Update Cleanup` de Windows. Solo suma y permite seleccionar el espacio que ese componente identifica como recuperable. La detección depende de los permisos y no enumera paquetes individuales.

**Antes de marcar todo**, revisa las advertencias. Eliminar instalaciones anteriores puede borrar archivos de Windows.old e impedir volver a la versión anterior. Los paquetes antiguos y los archivos ESD pueden servir para recuperar el sistema. Los fragmentos de CHKDSK pueden contener datos personales recuperables.

La interfaz usa la etiqueta «GB» y divide los bytes entre 1.073.741.824 (2³⁰, técnicamente GiB). Redondea a dos decimales. Si hay 1 GB de caché, 1 GB de temporales y 2 GB en la Papelera, el total es 4 GB. Los tramos de la barra ocupan el 25 %, el 25 % y el 50 %, respectivamente.

## Qué incluye el análisis

Ahelix consulta los discos locales, extraíbles y de memoria con letra de unidad. Suma las estimaciones de cada disco y consulta la Papelera del usuario una sola vez para todo el equipo.

Caché y Temporales reúnen diez componentes definidos en [CleanupCategories.php](electron/src/backend/cleanup/CleanupCategories.php). Su disponibilidad depende de los servicios, la configuración, los permisos y la versión de Windows.

| Categoría | Componente de Windows | Contenido asociado |
| --- | --- | --- |
| Caché | BranchCache | Datos compartidos mediante BranchCache. |
| Caché | D3D Shader Cache | Sombreadores compilados de Direct3D. |
| Caché | Delivery Optimization Files | Archivos de optimización de distribución. |
| Caché | Downloaded Program Files | Componentes descargados que gestiona Windows. Esta categoría no representa la carpeta personal Descargas. |
| Caché | Thumbnail Cache | Miniaturas del Explorador. |
| Caché | Internet Cache Files | Caché de Internet gestionada por el componente de Windows. |
| Temporales | Active Setup Temp Folders | Carpetas temporales de Active Setup. |
| Temporales | Temporary Files | Archivos reconocidos por el componente de temporales. |
| Temporales | Temporary Setup Files | Archivos temporales de instalación. |
| Temporales | Temporary Sync Files | Archivos temporales de sincronización. |

### Alcance del análisis

- La caché privada de aplicaciones como Brave o Discord puede quedar fuera de estas categorías.
- La decisión sobre los archivos corresponde a cada componente. Ahelix no impone un filtro general de 24 horas ni utiliza inteligencia artificial.
- No se incluyen Descargas personales, duplicados, archivos huérfanos ni archivos o carpetas vacíos como categorías independientes.
- La estimación puede variar. Antes de limpiar, PHP vuelve a medir cada componente seleccionado. Entre ambos momentos se pueden crear, modificar o eliminar archivos. El análisis no guarda una lista congelada de rutas.
- El resultado indica cómo terminaron las llamadas a Windows. El espacio realmente liberado puede variar por archivos en uso, regeneración de caché o actividad de otras aplicaciones.
- Si falta una entrada esperada del registro o no se puede medir, el análisis puede fallar. Algunos estados de inicialización se contabilizan como cero. Un cero no demuestra que la unidad carezca de residuos.

## Arquitectura

La interfaz HTML envía solicitudes al proceso principal de Electron mediante un puente de comunicación. Electron ejecuta PHP en un proceso local y espera una respuesta JSON. PHP usa FFI para llamar a las bibliotecas de Windows. La aplicación funciona sin servidor web.

```mermaid
sequenceDiagram
    actor U as Usuario
    participant V as diskView.js
    participant P as preload.js
    participant M as main.js
    participant B as WindowsData.php
    participant W as Windows
    U->>V: Abrir Ahelix
    V->>V: Recuperar fecha del último análisis
    U->>V: Analizar equipo
    V->>P: analizar()
    P->>M: IPC analizar
    M->>B: Ejecutar PHP
    B->>W: Medir caché, temporales, residuos de Windows y Papelera global
    W-->>B: Estimaciones
    B-->>M: JSON con totales
    M-->>P: Resultado
    P-->>V: Actualizar barra y guardar fecha
    U->>V: Seleccionar y pulsar Limpiar
    alt Confirma
        V->>P: limpiar(categorías)
        P->>M: IPC limpiar
        M->>B: Ejecutar PHP con la selección
        B->>B: Validar todas las categorías
        B->>W: Limpiar las categorías elegidas en el equipo
        W-->>B: Resultado por componente
        B-->>M: Resultado global
        M-->>P: Resultado
        P-->>V: Mostrar informe y descartar estimaciones
    else Cancela
        V-->>U: Conservar la selección
    end
```

### Dónde está cada responsabilidad

| Archivo | Función |
| --- | --- |
| [package.json](electron/package.json) | Declara la versión, la entrada principal y el comando de inicio. |
| [main.js](electron/src/main/main.js) | Crea la ventana, registra los canales IPC, limita las operaciones simultáneas y ejecuta PHP. |
| [preload.js](electron/src/main/preload.js) | Expone `window.ahelix.analizar()` y `window.ahelix.limpiar()` a la interfaz mediante `contextBridge`. |
| [WindowsData.php](electron/src/backend/WindowsData.php) | Recibe la acción de Electron y devuelve el resultado en JSON. |
| [DiskCleanup.php](electron/src/backend/cleanup/DiskCleanup.php) | Coordina el análisis, valida la selección y solicita la limpieza. |
| [CleanupCategories.php](electron/src/backend/cleanup/CleanupCategories.php) | Define las categorías permitidas y sus identificadores COM. |
| [WindowsDrives.php](electron/src/backend/windows/WindowsDrives.php) | Enumera las unidades compatibles. |
| [WindowsCOM.php](electron/src/backend/windows/WindowsCOM.php) | Consulta el registro y gestiona los componentes de limpieza mediante FFI y COM. |
| [RecycleBin.php](electron/src/backend/windows/RecycleBin.php) | Consulta o vacía la Papelera global. |
| [index.html](electron/src/renderer/index.html) | Define el menú, el panel de almacenamiento, las casillas y el diálogo de resultado. |
| [diskView.js](electron/src/renderer/diskView.js) | Gestiona la selección, el estado de los botones, la confirmación y la fecha. |
| [styles.css](electron/src/renderer/styles.css) | Define los colores, la cabecera integrada y el diseño adaptable. |
| [bootstrap.css](electron/src/renderer/vendor/bootstrap.css) | Contiene las utilidades de distribución y estilo utilizadas en el proyecto. |

### Comunicación entre procesos

| Llamada de JavaScript | Resultado esperado |
| --- | --- |
| `window.ahelix.analizar()` | Totales de `cache`, `temporal` y `papelera`, además de cada residuo de Windows en bytes o `null` si falla su consulta. |
| `window.ahelix.limpiar(seleccion)` | `true` si todos los componentes terminan correctamente o `false` si el resultado es parcial. |

Ejemplo abreviado de respuesta a un análisis, con todos los tamaños expresados en bytes.

```json
{
  "cache": 2147483648,
  "temporal": 1073741824,
  "papelera": 1073741824,
  "demostracion": 0,
  "actualizaciones": 0
}
```

La selección es una lista como `["cache", "actualizaciones"]`. PHP determina las unidades y comprueba la lista antes de eliminar nada. El proceso principal verifica el origen de la solicitud, evita ejecutar dos operaciones al mismo tiempo y conserva una referencia al proceso PHP activo para detenerlo al cerrar la aplicación.

PHP entrega el JSON por la salida estándar. Si se produce una excepción, escribe el error en la salida de errores y termina con código 1. La interfaz permite volver a intentarlo.

### Integración con Windows

- **kernel32.dll** enumera y clasifica las unidades con `GetLogicalDrives` y `GetDriveTypeA`.
- **shell32.dll** consulta la Papelera mediante `SHQueryRecycleBinW` y la vacía con `SHEmptyRecycleBinW` si se confirma esa categoría.
- **advapi32.dll** permite leer las entradas de `HKEY_LOCAL_MACHINE\SOFTWARE\Microsoft\Windows\CurrentVersion\Explorer\VolumeCaches`. Se comprueba el identificador de cada componente antes de crearlo.
- **ole32.dll** gestiona COM. El componente se inicializa para cada unidad compatible. `GetSpaceUsed` solicita la estimación y `Purge` pide la eliminación cuando existe una selección confirmada con bytes recuperables.
- **PHP FFI** declara los tipos de memoria, punteros y funciones que utiliza el código. Los avisos de progreso permiten que el componente continúe.

### Datos locales

La clave `ultimoAnalisis` de `localStorage` guarda una única fecha ISO. `Temporal.Now.instant()` obtiene el instante, `Temporal.Instant.from()` recupera el valor y la interfaz lo muestra en hora local. Cada análisis correcto reemplaza la fecha anterior, incluso si detecta cero bytes.

El inicio, la limpieza y los análisis fallidos conservan el valor previo. Los resultados y las casillas se mantienen en memoria. Electron puede guardar sus propios datos de perfil en Windows. Eliminar el ejecutable portátil no elimina automáticamente esos datos.

## Desarrollo

Para trabajar con la versión publicada y sus dependencias, extrae `Ahelix-Development.zip` y abre la carpeta que contiene `electron` y `tools`. Puedes pasar directamente a [Abrir la aplicación en desarrollo](#abrir-la-aplicación-en-desarrollo). Si has clonado el repositorio o descargado el código fuente de GitHub, sigue los pasos de preparación que aparecen a continuación.

### Entorno usado para la versión 0.3.0

| Herramienta | Versión o configuración |
| --- | --- |
| Windows | x64 |
| Electron | 45.7.0 |
| Node.js | 24.24.0 |
| PHP CLI | 8.6.0 NTS x64, con `php_ffi.dll` de la misma distribución |
| Interfaz | HTML, JavaScript, CSS y utilidades locales de Bootstrap |
| Empaquetado | PowerShell, rcedit x64 y NSIS |

Los comandos de esta guía se ejecutan en PowerShell desde la raíz del proyecto. Sustituye `D:\Ahelix` si guardaste la carpeta en otra ubicación.

```text
Ahelix/
├── README.md
├── electron/
│   ├── package.json
│   ├── node_modules/               Dependencias instaladas con npm
│   └── src/
│       ├── backend/
│       │   ├── WindowsData.php
│       │   ├── cleanup/
│       │   │   ├── CleanupCategories.php
│       │   │   └── DiskCleanup.php
│       │   └── windows/
│       │       ├── WindowsDrives.php
│       │       ├── WindowsCOM.php
│       │       └── RecycleBin.php
│       ├── main/
│       │   ├── main.js
│       │   └── preload.js
│       └── renderer/
│           ├── index.html
│           ├── diskView.js
│           ├── styles.css
│           ├── images/
│           └── vendor/bootstrap.css
├── tools/
│   ├── node/
│   ├── php/
│   └── development/
│       ├── packageAhelix.ps1
│       ├── portable.nsi
│       ├── rcedit/
│       └── nsis/
└── dist/                           Archivos generados para distribución
```

### Preparar una copia del código fuente

1. Coloca la distribución de [Node.js para Windows](https://nodejs.org/en/download) en `tools\node`, con `node.exe` y `npm.cmd` directamente dentro. Si ya tienes Node.js y npm en el PATH, puedes usar esa instalación.
2. Extrae [PHP para Windows](https://windows.php.net/download/) x64 NTS en `tools\php`. Comprueba que existen `php.exe`, `php8.dll` y `ext\php_ffi.dll`. Conserva también los archivos de licencia del paquete.
3. Instala las dependencias de Electron si el proyecto todavía no contiene `electron\node_modules`.

```powershell
Set-Location 'D:\Ahelix'
$env:Path = "$PWD\tools\node;$env:Path"
Set-Location '.\electron'
npm.cmd install
```

La dependencia de Electron está declarada con `^45.7.0`. Para reproducir la versión utilizada en estas pruebas, puedes instalar explícitamente `npm.cmd install --no-save electron@45.7.0`. Conserva el archivo de bloqueo al preparar versiones reproducibles.

### Abrir la aplicación en desarrollo

```powershell
Set-Location 'D:\Ahelix'
$env:Path = "$PWD\tools\node;$env:Path"
Set-Location '.\electron'
npm.cmd start
```

Para probar el mismo acceso que tendrá el ejecutable portátil, abre PowerShell como administrador antes de ejecutar estos comandos. El comando `start` ejecuta `electron .`. Electron lee el campo `main` de `package.json` y abre `src/main/main.js`. Las variables definidas de esta manera solo afectan a la sesión actual de PowerShell.

### Comprobar PHP sin abrir Electron

El siguiente comando ejecuta un análisis de solo lectura y muestra los totales en bytes.

```powershell
Set-Location 'D:\Ahelix'
$php = Join-Path $PWD 'tools\php\php.exe'
$ffi = Join-Path $PWD 'tools\php\ext\php_ffi.dll'
$script = Join-Path $PWD 'electron\src\backend\WindowsData.php'
$opciones = @('-n', '-d', "extension=$ffi", '-d', 'ffi.enable=true', $script)

& $php @opciones analizar
```

La opción `-n` omite el archivo de configuración global de PHP. Cada `-d` activa una opción para esa ejecución. La extensión FFI debe proceder de la misma compilación que el ejecutable.

## Distribución

### Construir el ejecutable

El empaquetado requiere los scripts y las herramientas locales de `tools/development`. Esta carpeta está excluida de Git. Si partes del ZIP de desarrollo, utiliza el código de `electron` de la rama que quieras empaquetar.

```powershell
Set-Location 'D:\Ahelix'
.\tools\development\packageAhelix.ps1
```

El resultado de esta versión es `dist\Ahelix-0.3.0-win-x64.exe`. El script toma la versión de [electron/package.json](electron/package.json). Al preparar otra entrega, actualiza el campo `version` con tres números separados por puntos y vuelve a ejecutar el comando. La compilación reemplaza el ejecutable de igual versión cuando finaliza correctamente.

### Qué hacen rcedit y NSIS

| Herramienta | Función | Ubicación esperada |
| --- | --- | --- |
| rcedit | Aplica el icono, el nombre y la versión de Ahelix a la copia de Electron. | `tools\development\rcedit\rcedit-x64.exe` |
| NSIS | Compila el lanzador con todos los recursos de la aplicación en su interior. | `tools\development\nsis\makensis.exe` |

Si faltan las herramientas al clonar el repositorio, el binario de rcedit utilizado se encuentra en `bin/rcedit-x64.exe` del [paquete rcedit 4.0.1](https://www.npmjs.com/package/rcedit/v/4.0.1). Conserva su archivo LICENSE. Para el compilador, extrae el contenido de [NSIS 3.0.4.1 de electron-builder](https://github.com/electron-userland/electron-builder-binaries/releases/tag/nsis-3.0.4.1) directamente en `tools\development\nsis`, manteniendo su estructura de carpetas. El script utiliza los ejecutables locales de ambas herramientas.

### Qué ocurre al compilar y al abrir

1. PowerShell crea una carpeta temporal dentro de `dist` y copia la distribución de Electron.
2. Renombra el ejecutable y su biblioteca de informes de errores. rcedit personaliza la copia.
3. Copia el código en `resources\app` y el entorno de PHP en `resources\php`, incluida la extensión FFI.
4. NSIS lee `portable.nsi`, incorpora esos archivos, añade el icono y escribe las propiedades del ejecutable exterior.
5. PowerShell entrega el archivo en `dist` y retira la carpeta de construcción.
6. Al abrir el portátil, el lanzador extrae la aplicación en una carpeta temporal exclusiva, ejecuta Ahelix y espera a que se cierre. Una interrupción brusca puede dejar restos en la carpeta temporal.

El archivo único facilita la distribución y requiere extracción temporal en cada inicio. El tamaño del paquete se debe principalmente a que incluye Chromium, Electron y PHP. El código de la interfaz y del backend viaja dentro del paquete y se puede inspeccionar tras la extracción.

### Publicar una entrega en GitHub

- Versiona el código fuente, las imágenes y la documentación. Evita subir `node_modules`, los entornos locales, las cachés y `dist` como código fuente.
- Comprueba que la versión del ejecutable y del ZIP coincide con `electron/package.json`. Actualiza ambas etiquetas al mismo commit y anota la versión en las dos publicaciones.
- Publica el ejecutable en `Ahelix-Executable` y el ZIP completo en `Ahelix-Development`. Los archivos de código fuente que genera GitHub omiten las dependencias locales.
- Incluye los requisitos, las limitaciones conocidas y el SHA-256 calculado sobre el ejecutable que realmente publiques. Una nueva compilación puede producir un hash distinto.

## Pruebas

### Comprobaciones de sintaxis

```powershell
Set-Location 'D:\Ahelix'
.\tools\node\node.exe --check .\electron\src\main\main.js
.\tools\node\node.exe --check .\electron\src\main\preload.js
.\tools\node\node.exe --check .\electron\src\renderer\diskView.js
Get-ChildItem .\electron\src\backend -Recurse -Filter *.php | ForEach-Object {
    .\tools\php\php.exe -n -l $_.FullName
}
```

### Guía de revisión manual

| Prueba | Resultado esperado |
| --- | --- |
| Abrir en un perfil nuevo | El botón «Analizar equipo» está disponible y el último análisis indica «Sin analizar». |
| Esperar durante el análisis | Los tres puntos se animan sin mover el botón. Con movimiento reducido se muestran fijos. |
| Revisar residuos de Windows | Un clic fuera o Escape mantienen el diálogo abierto. «Aceptar» lo cierra y conserva la selección. |
| Analizar con residuos | Las categorías con bytes recuperables se habilitan y se actualiza la fecha. |
| Analizar sin residuos | La interfaz indica que no se detectó espacio recuperable. La limpieza queda deshabilitada. |
| Seleccionar una categoría | El total solo incluye la categoría marcada. |
| Seleccionar todo y desmarcar | Se marcan las opciones disponibles y después se recupera el total cero. |
| Cancelar la confirmación | Se conservan las marcas y no se solicita la eliminación. |
| Cerrar y volver a abrir | Se conserva la última fecha y hace falta analizar para obtener nuevas estimaciones. |
| Restaurar y maximizar | Los controles de ventana y los botones de la aplicación siguen accesibles. |
| Abrir el portátil desde otra carpeta | Carga los recursos empaquetados y se abre sin depender de la carpeta de desarrollo. |
| Cerrar el portátil normalmente | Terminan Electron y el lanzador. Se elimina la copia temporal de ejecución. |

Para probar el borrado definitivo, utiliza una máquina virtual o un entorno de prueba con copia recuperable. Comprueba el resultado de cada categoría y el espacio libre antes y después. Una prueba de cancelación solo verifica que se respeta la decisión del usuario.

## Solución de problemas

| Síntoma | Qué revisar |
| --- | --- |
| npm no encuentra `package.json` | Ejecuta `npm.cmd start` dentro de `electron`. |
| No se reconoce `node` o `npm.cmd` | Revisa la ubicación de `tools\node` y el PATH de la terminal actual. |
| Falta `php_ffi.dll` | Utiliza la carpeta `ext` de la misma distribución PHP x64 y comprueba su ruta. |
| PHP no inicia y falta una biblioteca de Visual C++ | Comprueba los requisitos de la compilación de PHP y el redistribuible x64 de Microsoft correspondiente. |
| El análisis falla | Ejecuta `analizar` en PowerShell para identificar si falla la consulta de unidades, un componente COM o la Papelera. |
| Una aplicación ocupa espacio pero aparece 0 GB recuperable | Su caché puede estar fuera de los componentes consultados. |
| El portátil no se abre | Comprueba el espacio disponible, los permisos de la carpeta temporal y los avisos de Windows. |
| La fecha no persiste | Comprueba si el perfil permite almacenamiento local o si se borraron los datos de la aplicación. |
| El empaquetado no encuentra una herramienta | Revisa las rutas de rcedit, NSIS, PHP y la carpeta `electron\node_modules\electron\dist`. |

## Evolución prevista

1. Detección de duplicados y archivos huérfanos con revisión previa.
2. Análisis de almacenamiento y traslado de archivos entre unidades.

## Créditos y licencias

Proyecto académico **Ahelix**. Los componentes de terceros mantienen sus propias condiciones de uso y distribución.

- [Electron](https://www.electronjs.org/) y Chromium. La distribución incluye los archivos `LICENSE` y `LICENSES.chromium.html` del entorno.
- [PHP](https://www.php.net/) y [FFI](https://www.php.net/manual/es/book.ffi.php). Los avisos incluidos con el entorno PHP se copian en `resources\php`.
- [Bootstrap](https://getbootstrap.com/) aporta las utilidades CSS adaptadas para la interfaz.
- [rcedit](https://github.com/electron/rcedit) y [NSIS](https://nsis.sourceforge.io/) intervienen en el empaquetado. Sus avisos locales se encuentran en `tools/development/rcedit/LICENSE` y `tools/development/nsis/COPYING`.

El proyecto todavía no declara una licencia propia para el código de Ahelix.
