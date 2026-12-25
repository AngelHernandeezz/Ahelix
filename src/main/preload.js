const electron = require("electron");
const ipc = electron.ipcRenderer;

electron.contextBridge.exposeInMainWorld("ahelix", {
    unidad: () => ipc.invoke("unidad"),
    analizar: () => ipc.invoke("analizar"),
    limpiar: seleccion => ipc.invoke("limpiar", seleccion)
});
