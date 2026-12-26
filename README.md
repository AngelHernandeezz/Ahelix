# Ahelix — Limpieza de disco para Windows

![Versión 0.1.0](https://img.shields.io/badge/versión-0.1.0-ff9a86)
![Windows x64](https://img.shields.io/badge/Windows-x64-0078D4)
![Electron 45](https://img.shields.io/badge/Electron-45-47848F?logo=electron)
![PHP 8.6](https://img.shields.io/badge/PHP-8.6-777BB4?logo=php)

Ahelix es una aplicación de escritorio desarrollada como Trabajo de Fin de Grado (TFG). Permite consultar la capacidad de la unidad donde está instalado Windows, estimar cuánto espacio ocupan determinadas cachés y archivos temporales y pedir a Windows que elimine las categorías elegidas.

La aplicación funciona en español. La interfaz se ejecuta en Electron y las consultas se realizan en el equipo mediante PHP y las interfaces nativas de Windows.

![Ahelix tras analizar la unidad de Windows, con la barra de almacenamiento y la selección de caché y temporales](docs/ahelix.png)

[Uso](#uso) · [Qué incluye el análisis](#qué-incluye-el-análisis) · [Arquitectura](#arquitectura) · [Desarrollo](#desarrollo) · [Distribución](#distribución) · [Pruebas](#pruebas) · [Solución de problemas](#solución-de-problemas)

## Uso

### Ejecutar la versión portátil

1. Abre [Releases](https://github.com/AngelHernandeezz/Ahelix/releases) y busca la versión `v0.1.0`. Si tienes una compilación local, encontrarás el ejecutable en `dist`.
2. Guarda `Ahelix-0.1.0-win-x64.exe` en una carpeta con permiso de ejecución. Es el único archivo que tienes que entregar a otra persona.
3. Ábrelo con doble clic. Durante unos segundos el lanzador prepara Electron, PHP y la interfaz en una carpeta temporal del usuario.
4. Al cerrar la ventana, el lanzador espera a que termine Electron y retira esa carpeta. La fecha del último análisis queda guardada en el perfil local.

Se necesita Windows de 64 bits, permiso para escribir y ejecutar en la carpeta temporal y espacio para la copia descomprimida. El lanzador se ejecuta con los permisos del usuario. Electron y PHP se incluyen en el paquete. Node.js, npm, NSIS y rcedit solo intervienen en el desarrollo o en la construcción del paquete.

La compilación del TFG se distribuye sin firma digital. Windows puede mostrar un aviso de editor desconocido. Comprueba el origen del archivo y, si quien lo distribuye facilita un SHA-256, compáralo con el que obtienes mediante PowerShell.

```powershell
Get-FileHash -LiteralPath '.\Ahelix-0.1.0-win-x64.exe' -Algorithm SHA256
```

### Analizar y limpiar

1. **Abre Ahelix.** En «Tu equipo» aparecen la letra de Windows, la capacidad y el espacio libre. El análisis de residuos solo empieza cuando lo solicitas.
2. **Pulsa «Analizar equipo».** Mientras Windows trabaja, los controles se desactivan para evitar solicitudes simultáneas.
3. **Revisa las cantidades.** Marca «Caché», «Temporales» o ambas. «Seleccionar todo» incluye las categorías disponibles. Puedes desmarcarlas antes de continuar.
4. **Pulsa «Limpiar selección».** Lee la cantidad estimada y confirma solo si quieres continuar. Cancelar conserva la selección.
5. **Consulta el resultado.** El mensaje distingue entre limpieza completada y parcial. La aplicación actualiza el espacio libre y deja las casillas desactivadas hasta el siguiente análisis.

> [!WARNING]
> La limpieza es definitiva. Ahelix delega la eliminación en Windows y no ofrece restauración desde la papelera. La confirmación se refiere a categorías completas. No hay una selección individual por archivo.

### Interpretar las cifras

| Indicador | Qué significa |
| --- | --- |
| — | Falta una medición de la categoría. |
| 0 GB | La consulta no aportó bytes recuperables para esa categoría. |
| <0,01 GB | Hay una cantidad positiva inferior a una centésima de la unidad mostrada. |
| Caché y Temporales | Estimaciones de los componentes consultados. |
| Ocupado | Capacidad menos espacio libre y menos las estimaciones, con un mínimo de cero. |
| Libre | Espacio libre comunicado por Windows al consultar la unidad. |
| Último análisis | Fecha y hora locales del último análisis correcto de este perfil. |

La interfaz usa la etiqueta «GB» y divide los bytes entre 1.073.741.824 (2³⁰, técnicamente GiB). Redondea a dos decimales. Por ejemplo, si la capacidad es 100, quedan 30 libres y Windows estima 2 de caché y 1 de temporales, la barra reparte 67 en ocupado, 2 en caché, 1 en temporales y 30 en libre.

## Qué incluye el análisis

Ahelix obtiene la carpeta de instalación de Windows y usa la letra de esa unidad. Si Windows está en `D:\Windows`, esa será la unidad consultada. El programa no enumera los demás discos ni recorre el árbol completo de archivos.

Las dos categorías reúnen diez componentes definidos en [WindowsData.php](electron/src/backend/WindowsData.php). Su disponibilidad depende de los servicios, la configuración, los permisos y la versión de Windows.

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

### Límites de la versión 0.1.0

- La caché privada de aplicaciones como Brave o Discord puede quedar fuera de estas categorías. El resultado no representa toda la caché del equipo pero lo hace más seguro.
- La decisión sobre los archivos corresponde a cada componente. Ahelix no impone un filtro general de 24 horas ni utiliza inteligencia artificial.
- No se incluyen la papelera, Descargas personales, instalaciones anteriores de Windows, duplicados, archivos huérfanos ni archivos o carpetas vacíos como categorías independientes.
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
    V->>P: unidad()
    P->>M: IPC unidad
    M->>B: Ejecutar PHP
    B->>W: Consultar unidad, capacidad y espacio libre
    W-->>B: Datos del disco
    B-->>M: JSON
    M-->>P: Datos
    P-->>V: Mostrar almacenamiento
    U->>V: Analizar equipo
    V->>P: analizar()
    P->>M: IPC analizar
    M->>B: Ejecutar PHP
    B->>W: Medir los componentes de cada categoría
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
        B->>W: Medir y limpiar las categorías elegidas
        W-->>B: Resultado por componente
        B-->>M: Resultado global
        M-->>P: Resultado
        P-->>V: Mostrar informe tras consultar de nuevo la unidad
    else Cancela
        V-->>U: Conservar la selección
    end
```

### Dónde está cada responsabilidad

| Archivo | Función |
| --- | --- |
| [package.json](electron/package.json) | Declara la versión, la entrada principal y el comando de inicio. |
| [main.js](electron/src/main/main.js) | Crea la ventana, registra los canales IPC, limita las operaciones simultáneas y ejecuta PHP. |
| [preload.js](electron/src/main/preload.js) | Expone las tres operaciones de `window.ahelix` a la interfaz mediante `contextBridge`. |
| [WindowsData.php](electron/src/backend/WindowsData.php) | Identifica la unidad, lee el registro, consulta las estimaciones y solicita la limpieza. |
| [index.html](electron/src/renderer/index.html) | Define el menú, el panel de almacenamiento, las casillas y el diálogo de resultado. |
| [diskView.js](electron/src/renderer/diskView.js) | Gestiona la selección, el estado de los botones, la confirmación y la fecha. |
| [styles.css](electron/src/renderer/styles.css) | Define los colores, la cabecera integrada y el diseño adaptable. |
| [bootstrap.css](electron/src/renderer/vendor/bootstrap.css) | Contiene las utilidades de distribución y estilo utilizadas en el proyecto. |
| [packageAhelix.ps1](tools/development/packageAhelix.ps1) | Prepara la copia de distribución y ejecuta las herramientas de empaquetado. |
| [portable.nsi](tools/development/portable.nsi) | Define el ejecutable portátil y el ciclo de extracción, apertura y cierre. |

### Comunicación entre procesos

| Llamada de JavaScript | Resultado esperado |
| --- | --- |
| `window.ahelix.unidad()` | Objeto con `unidad`, `capacidad` y `libre`. |
| `window.ahelix.analizar()` | Los datos anteriores más `cache` y `temporal` en bytes. |
| `window.ahelix.limpiar(seleccion)` | `true` si todos los componentes terminan correctamente o `false` si el resultado es parcial. |

Ejemplo ilustrativo de respuesta a un análisis, con todos los tamaños expresados en bytes.

```json
{
  "unidad": "C:",
  "capacidad": 107374182400,
  "libre": 32212254720,
  "cache": 2147483648,
  "temporal": 1073741824
}
```

La selección es una lista como `["cache", "temporal"]`. PHP determina la unidad y comprueba la lista antes de eliminar nada. El proceso principal verifica el origen de la solicitud, evita ejecutar dos operaciones al mismo tiempo y conserva una referencia al proceso PHP activo para detenerlo al cerrar la aplicación.

PHP entrega el JSON por la salida estándar. Si se produce una excepción, escribe el error en la salida de errores y termina con código 1. La interfaz permite volver a intentarlo.

### Integración con Windows

- **kernel32.dll** proporciona la carpeta del sistema y la capacidad del volumen mediante `GetSystemWindowsDirectoryW` y `GetDiskFreeSpaceExA`.
- **advapi32.dll** permite leer las entradas de `HKEY_LOCAL_MACHINE\SOFTWARE\Microsoft\Windows\CurrentVersion\Explorer\VolumeCaches`. Se comprueba el identificador de cada componente antes de crearlo.
- **ole32.dll** gestiona COM. El componente se inicializa para la unidad de Windows. `GetSpaceUsed` solicita la estimación y `Purge` pide la eliminación cuando existe una selección confirmada con bytes recuperables.
- **PHP FFI** declara los tipos de memoria, punteros y funciones que utiliza el código. Los avisos de progreso permiten que el componente continúe. La animación de puntos indica actividad y no calcula un porcentaje.

### Datos locales

La clave `ultimoAnalisis` de `localStorage` guarda una única fecha ISO. `Temporal.Now.instant()` obtiene el instante, `Temporal.Instant.from()` recupera el valor y la interfaz lo muestra en hora local. Cada análisis correcto reemplaza la fecha anterior, incluso si detecta cero bytes.

El inicio, la limpieza y los análisis fallidos conservan el valor previo. Los resultados y las casillas se mantienen en memoria. Electron puede guardar sus propios datos de perfil en Windows. Eliminar el ejecutable portátil no elimina automáticamente esos datos.

## Desarrollo

Para trabajar con las dependencias incluidas, extrae `Ahelix-0.1.0-Development.zip` y abre la carpeta que contiene `electron` y `tools`. Puedes pasar directamente a [Abrir la aplicación en desarrollo](#abrir-la-aplicación-en-desarrollo). Si has clonado el repositorio o descargado el código fuente de GitHub, sigue los pasos de preparación que aparecen a continuación.

### Entorno usado para la versión 0.1.0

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
├── docs/ahelix.png                 Captura de la interfaz
├── electron/
│   ├── package.json
│   ├── node_modules/               Dependencias instaladas con npm
│   └── src/
│       ├── backend/WindowsData.php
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

El comando `start` ejecuta `electron .`. Electron lee el campo `main` de `package.json` y abre `src/main/main.js`. Las variables definidas de esta manera solo afectan a la sesión actual de PowerShell.

### Comprobar PHP sin abrir Electron

Estas dos consultas son de lectura. La primera obtiene el espacio del disco y la segunda ejecuta el análisis.

```powershell
Set-Location 'D:\Ahelix'
$php = Join-Path $PWD 'tools\php\php.exe'
$ffi = Join-Path $PWD 'tools\php\ext\php_ffi.dll'
$script = Join-Path $PWD 'electron\src\backend\WindowsData.php'
$opciones = @('-n', '-d', "extension=$ffi", '-d', 'ffi.enable=true', $script)

& $php @opciones unidad
& $php @opciones analizar
```

La opción `-n` omite el archivo de configuración global de PHP. Cada `-d` activa una opción para esa ejecución. La extensión FFI debe proceder de la misma compilación que el ejecutable.

## Distribución

### Construir el ejecutable

```powershell
Set-Location 'D:\Ahelix'
.\tools\development\packageAhelix.ps1
```

El resultado de esta versión es `dist\Ahelix-0.1.0-win-x64.exe`. El script toma la versión de [electron/package.json](electron/package.json). Al preparar otra entrega, actualiza el campo `version` con tres números separados por puntos y vuelve a ejecutar el comando. La compilación reemplaza el ejecutable de igual versión cuando finaliza correctamente.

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

- Versiona el código fuente, las imágenes, los scripts de compilación y la documentación. Evita subir `node_modules`, los entornos locales, las cachés y `dist` como código fuente.
- Comprueba que la etiqueta de la entrega coincide con la versión del proyecto, por ejemplo `v0.1.0`.
- Crea una publicación en **GitHub Releases** y adjunta el archivo `.exe` como recurso descargable. El ZIP de código fuente que genera GitHub tiene otra finalidad.
- Incluye los requisitos, las limitaciones conocidas y el SHA-256 calculado sobre el ejecutable que realmente publiques. Una nueva compilación puede producir un hash distinto.

## Pruebas

### Comprobaciones de sintaxis

```powershell
Set-Location 'D:\Ahelix'
.\tools\node\node.exe --check .\electron\src\main\main.js
.\tools\node\node.exe --check .\electron\src\main\preload.js
.\tools\node\node.exe --check .\electron\src\renderer\diskView.js
.\tools\php\php.exe -n -l .\electron\src\backend\WindowsData.php
```

### Guía de revisión manual

| Prueba | Resultado esperado |
| --- | --- |
| Abrir en un perfil nuevo | Aparecen la unidad y la capacidad. El último análisis indica «Sin analizar». |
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
| No se puede consultar la unidad | Ejecuta la consulta `unidad` de la guía y revisa el mensaje devuelto por PHP. |
| La capacidad aparece, pero el análisis falla | Ejecuta `analizar` en PowerShell para identificar si falla un componente del registro o COM. |
| Una aplicación ocupa espacio pero aparece 0 GB recuperable | Su caché puede estar fuera de los componentes consultados. |
| El portátil no se abre | Comprueba el espacio disponible, los permisos de la carpeta temporal y los avisos de Windows. |
| La fecha no persiste | Comprueba si el perfil permite almacenamiento local o si se borraron los datos de la aplicación. |
| El empaquetado no encuentra una herramienta | Revisa las rutas de rcedit, NSIS, PHP y la carpeta `electron\node_modules\electron\dist`. |

## Evolución prevista

La versión 0.1.0 se centra en la unidad de Windows, la caché y los temporales. Las siguientes funciones se plantean como trabajo futuro, sin fechas de entrega comprometidas.

1. Papelera de reciclaje con confirmación independiente.
2. Residuos de Windows con categorías desplegables y una explicación de cada opción.
3. Detección de duplicados y archivos huérfanos con revisión previa.
4. Análisis de almacenamiento y traslado de archivos entre unidades.

## Créditos y licencias

Proyecto académico **Ahelix**. Los componentes de terceros mantienen sus propias condiciones de uso y distribución.

- [Electron](https://www.electronjs.org/) y Chromium. La distribución incluye los archivos `LICENSE` y `LICENSES.chromium.html` del entorno.
- [PHP](https://www.php.net/) y [FFI](https://www.php.net/manual/es/book.ffi.php). Los avisos incluidos con el entorno PHP se copian en `resources\php`.
- [Bootstrap](https://getbootstrap.com/) aporta las utilidades CSS adaptadas para la interfaz.
- [rcedit](https://github.com/electron/rcedit) y [NSIS](https://nsis.sourceforge.io/) intervienen en el empaquetado. Sus avisos locales se encuentran en `tools/development/rcedit/LICENSE` y `tools/development/nsis/COPYING`.

El proyecto todavía no declara una licencia propia para el código de Ahelix.
