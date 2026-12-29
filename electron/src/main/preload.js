const electron = require("electron");
const ipc = electron.ipcRenderer;

electron.contextBridge.exposeInMainWorld("ahelix", {
    analizar: () => ipc.invoke("analizar"),
    limpiar: seleccion => ipc.invoke("limpiar", seleccion)
});
