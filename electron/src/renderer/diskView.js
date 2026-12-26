// ------------------------------ DATOS DE LA VISTA ------------------------------


// El script se carga con «defer», así que ya podemos acceder a los elementos del HTML.
const porId = document.getElementById.bind(document);
const estado = porId("estado");
const analizar = porId("analizar");
const limpiar = porId("limpiar");
const todo = porId("todo");
const categorias = ["cache", "temporal"];
const formato = new Intl.NumberFormat("es-ES", { maximumFractionDigits: 2 });

// Cada fila conserva su propia casilla, el texto del tamaño y los bytes medidos.
const filas = {};
const tramos = document.querySelectorAll("#barra span");
const cifraRecuperable = document.createElement("strong");


// ------------------------------ INICIO ------------------------------


/**
 * Conecta los controles una sola vez. Al abrir solo pedimos la capacidad y el espacio libre.
 *
 * @returns {void}
 */
function iniciar() {
    // Al abrir, recuperamos la fecha guardada. La primera vez se conserva «Sin analizar».
    actualizarFechaAnalisis();

    for (const tipo of categorias) {
        const fila = porId(tipo);
        const casilla = fila.querySelector("input");
        const peso = fila.querySelector(".peso");
        filas[tipo] = { casilla, peso, bytes: 0 };
        casilla.onchange = mostrarSeleccion;
    }

    analizar.onclick = function analizarEquipo() { return actualizar("analizar"); };
    todo.onclick = marcarTodo;
    limpiar.onclick = confirmarLimpieza;
    actualizar("unidad");
}

iniciar();

/**
 * Recupera la fecha al iniciar o la sustituye al terminar un análisis correcto.
 *
 * @param {Temporal.Instant} [fecha] Momento en que terminó el nuevo análisis.
 * @returns {void}
 */
function actualizarFechaAnalisis(fecha) {
    try {
        if (fecha) {
            localStorage.setItem("ultimoAnalisis", fecha.toString());
        } else {
            const guardada = localStorage.getItem("ultimoAnalisis");

            if (!guardada) { return; }

            fecha = Temporal.Instant.from(guardada);
        }
    } catch {
        if (!fecha) { return; }
    }

    porId("hora").textContent = fecha.toLocaleString("es-ES", { dateStyle: "short", timeStyle: "short" });
}


// ------------------------------ CONSULTA A WINDOWS ------------------------------


/**
 * Espera la respuesta de Windows y actualiza la pantalla.
 * Tras limpiar solo se consulta el espacio libre, sin repetir el análisis.
 *
 * @param {"unidad"|"analizar"|"limpiar"} accion Operación solicitada.
 * @param {string[]} [seleccion] Categorías confirmadas por el usuario.
 * @returns {Promise<void>} Termina al mostrar el resultado o el error.
 */
async function actualizar(accion, seleccion) {
    // Impide que cambie la selección durante la operación y activa los puntos animados.
    estado.setAttribute("aria-busy", "true");
    if (accion === "analizar") { estado.textContent = "Consultando Windows, espere"; }
    if (accion === "limpiar") { estado.textContent = "Revisando la selección"; }
    for (const control of document.querySelectorAll("#limpieza button, #limpieza input")) {
        control.disabled = true;
    }

    let informe = null;
    let disco = null;

    try {
        if (accion === "limpiar") { informe = await window.ahelix.limpiar(seleccion) }
        disco = (accion === "analizar") ? await window.ahelix.analizar() : await window.ahelix.unidad();
    } catch {
        estado.textContent = "No se pudo consultar la unidad de Windows. Vuelve a intentarlo.";
        if (accion === "analizar") { estado.textContent = "No se pudo analizar la unidad. Vuelve a intentarlo."; }
        if (accion === "limpiar" && informe === null) { estado.textContent = "No se pudo completar la limpieza. Vuelve a analizar."; }
    }

    mostrarDisco(disco);
    analizar.disabled = false;
    estado.setAttribute("aria-busy", "false");

    if (informe !== null) {
        porId("mensaje").textContent = informe ? "Se ha completado la limpieza" : "Limpieza parcial. Windows no pudo limpiar todos los componentes seleccionados.";
        porId("informe").showModal();
    }
}


// ------------------------------ ALMACENAMIENTO ------------------------------


/**
 * Actualiza la capacidad, los tamaños y la fecha de la medición.
 *
 * @param {Object|null} disco Datos de la unidad de Windows o null si falló la consulta.
 * @returns {void}
 */
function mostrarDisco(disco) {
    const analizado = disco?.cache !== undefined;

    porId("nombreUnidad").textContent = disco ? "Tu equipo · Windows (" + disco.unidad + ")" : "Tu equipo · Unidad de Windows";
    porId("ocupacion").textContent = disco ? formatearGB(disco.libre) + " libres de " + formatearGB(disco.capacidad) : "Sin datos";

    if (analizado) { actualizarFechaAnalisis(Temporal.Now.instant()); }

    for (const tipo of categorias) {
        const fila = filas[tipo];
        fila.bytes = disco?.[tipo] ?? 0;
        fila.casilla.checked = false;
        fila.casilla.disabled = fila.bytes === 0;
    }

    const recuperable = filas.cache.bytes + filas.temporal.bytes;
    todo.disabled = recuperable === 0;
    mostrarBarra(disco, recuperable);
    mostrarSeleccion();

    if (!disco) { return; }

    if (!analizado) {
        estado.textContent = "Pulsa «Analizar equipo» para buscar caché y temporales.";
    } else if (recuperable) {
        cifraRecuperable.textContent = formatearGB(recuperable);
        estado.replaceChildren("Se pueden recuperar ", cifraRecuperable, " en la unidad de Windows");
    } else {
        estado.textContent = "Sin espacio recuperable detectado en la unidad de Windows";
    }
}

/**
 * Reparte el espacio entre los cuatro tramos fijos de la barra y actualiza la leyenda.
 *
 * @param {Object|null} disco Capacidad, espacio libre y estimaciones de Windows.
 * @param {number} recuperable Suma de caché y temporales en bytes.
 * @returns {void}
 */
function mostrarBarra(disco, recuperable) {
    const usado = disco ? Math.max(0, disco.capacidad - disco.libre - recuperable) : null;

    for (const tramo of tramos) {
        const tipo = tramo.dataset.color;
        const bytes = tipo === "usado" ? usado : disco?.[tipo];
        const texto = bytes == null ? "—" : formatearGB(bytes);

        tramo.hidden = !disco?.capacidad || !bytes;
        if (!tramo.hidden) tramo.style.width = bytes / disco.capacidad * 100 + "%";
        document.querySelector('#leyenda [data-color="' + tipo + '"] strong').textContent = texto;
        if (filas[tipo]) filas[tipo].peso.textContent = texto;
    }
}


// ------------------------------ SELECCIÓN Y LIMPIEZA ------------------------------


/**
 * Marca las categorías disponibles o las desmarca si ya estaban todas elegidas.
 *
 * @returns {void}
 */
function marcarTodo() {
    const incluir = categorias.some(tipo => !filas[tipo].casilla.disabled && !filas[tipo].casilla.checked);
    for (const tipo of categorias) {
        const casilla = filas[tipo].casilla;
        casilla.checked = incluir && !casilla.disabled;
    }
    mostrarSeleccion();
}

/**
 * Suma las casillas marcadas sin consultar Windows ni redibujar el almacenamiento.
 *
 * @returns {void}
 */
function mostrarSeleccion() {
    let bytes = 0;
    for (const tipo of categorias) {
        const fila = filas[tipo];
        if (fila.casilla.checked) bytes += fila.bytes;
    }

    const completo = bytes > 0 && bytes === filas.cache.bytes + filas.temporal.bytes;
    todo.textContent = completo ? "Desmarcar todo" : "Seleccionar todo";
    porId("seleccion").textContent = formatearGB(bytes) + " seleccionados";
    limpiar.disabled = bytes === 0;
}

/**
 * Pide confirmación antes de enviar a PHP la lista de categorías elegidas.
 *
 * @returns {Promise<void>} Termina al cancelar o al finalizar la limpieza.
 */
async function confirmarLimpieza() {
    const detalle = porId("seleccion").textContent;
    const aviso = "¿Eliminar definitivamente los datos seleccionados?\n" + detalle + " en la unidad de Windows.\nEsta acción no se puede deshacer.";

    if (!window.confirm(aviso)) return;

    // Por ejemplo, al marcar las dos casillas enviamos ["cache", "temporal"].
    const seleccion = categorias.filter(tipo => filas[tipo].casilla.checked);
    await actualizar("limpiar", seleccion);
}

/**
 * Convierte los bytes a GB y evita que una cantidad pequeña aparezca como cero.
 *
 * @param {number} bytes Tamaño que se va a mostrar.
 * @returns {string} Cantidad en GB con coma decimal y hasta dos decimales.
 */
function formatearGB(bytes) {
    const valor = bytes / 1024 ** 3;
    return valor > 0 && valor < 0.01 ? "<0,01 GB" : formato.format(valor) + " GB";
}
