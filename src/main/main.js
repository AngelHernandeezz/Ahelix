const electron = require("electron");
const app = electron.app;
const ipcMain = electron.ipcMain;
const path = require("node:path");

const ejecutar = require("node:util").promisify(require("node:child_process").execFile);

const carpetaPhp = app.isPackaged ? path.join(process.resourcesPath, "php") : path.join(__dirname, "../../../tools/php");
const rutaPhp = path.join(carpetaPhp, "php.exe");
const rutaFfi = path.join(carpetaPhp, "ext", "php_ffi.dll");
const script = path.join(__dirname, "../backend/WindowsData.php");
const argumentosPhp = ["-n", "-d", "extension=" + rutaFfi, "-d", "ffi.enable=true", script];

let phpActivo = null;
let operacionEnCurso = false;
let ventana;

/**
 * Crea la ventana, registra las operaciones y muestra la interfaz cargada.
 *
 * @returns {Promise<void>} Termina cuando la ventana ya se ha mostrado.
 */
app.whenReady().then(async function iniciarAhelix() {
  ventana = new electron.BrowserWindow({
    title: "Ahelix", width: 900, height: 600, show: false, opacity: 0,
    icon: path.join(__dirname, "../renderer/images/ahelix.ico"),
    titleBarStyle: "hidden",
    titleBarOverlay: { color: "#121117", symbolColor: "#f7f4f6", height: 40 },
    backgroundColor: "#121117",
    autoHideMenuBar: true,
    webPreferences: { preload: path.join(__dirname, "preload.js") }
  });

  ventana.removeMenu();
  registrarOperacion("limpiar");
  registrarOperacion("analizar");
  registrarOperacion("unidad");

  await ventana.loadFile(path.join(__dirname, "../renderer/index.html"));

  ventana.maximize();

  await new Promise(resolve => setTimeout(resolve, 500));
  ventana.setOpacity(1);
  ventana.show();
}).catch(function falloDeCarga(error) {
  electron.dialog.showErrorBox("Ahelix", error.message);
  app.quit();
});

/**
 * Detiene el proceso PHP activo y cierra Electron al cerrarse todas las ventanas.
 *
 * @returns {void}
 */
app.on("window-all-closed", function cerrarAplicacion() {
  if (phpActivo) phpActivo.kill();
  app.quit();
});

/**
 * Registra un canal IPC de Electron que ejecuta una operación sobre Windows.
 * Comprueba el origen de la llamada y impide que dos operaciones se
 * ejecuten a la vez.
 *
 * @param {"limpiar"|"analizar"|"unidad"} accion Canal IPC y acción que ejecutará PHP.
 * @returns {void}
 */
function registrarOperacion(accion) {
  ipcMain.handle(accion, async function ejecutarOperacion(evento, seleccion) {
    if (evento.senderFrame !== ventana.webContents.mainFrame) throw Error("Origen inválido.");
    if (operacionEnCurso) throw Error("Ya hay una operación en curso.");

    operacionEnCurso = true;

    try {
      return await consultarWindows(accion, seleccion);
    } finally {
      operacionEnCurso = false;
    }
  });
}

/**
 * Ejecuta WindowsData.php con la acción y la selección solicitada.
 *
 * @param {"limpiar"|"analizar"|"unidad"} accion Acción que ejecutará PHP.
 * @param {string[]|null} [seleccion=null] Categorías elegidas en la unidad de Windows.
 * @returns {Promise<Object|boolean>} Datos devueltos por PHP tras analizar su respuesta JSON.
 */
async function consultarWindows(accion, seleccion = null) {
  const tarea = ejecutar(rutaPhp, [...argumentosPhp, accion, JSON.stringify(seleccion)], { windowsHide: true });

  registrarPhp(tarea.child);

  const salida = await tarea;
  return JSON.parse(salida.stdout);
}

/**
 * Registra el proceso hijo de PHP que se acaba de lanzar para poder
 * localizarlo mientras siga en ejecución (por ejemplo, para cancelarlo
 * o matarlo al cerrar la aplicación).
 *
 * @param {import("node:child_process").ChildProcess} php Proceso iniciado.
 * @returns {void}
 */
function registrarPhp(php) {
  phpActivo = php;

  php.once("close", function liberarPhp() {
    if (phpActivo === php) phpActivo = null;
  });
}
