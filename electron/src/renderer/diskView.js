// ------------------------------ DATOS DE LA VISTA ------------------------------


// El script se carga con «defer», así que ya podemos acceder a los elementos del HTML.
const porId = document.getElementById.bind(document);
const estado = porId("estado");
const analizar = porId("analizar");
const limpiar = porId("limpiar");
const todo = porId("todo");
const categorias = ["cache", "temporal", "papelera"];
const formato = new Intl.NumberFormat("es-ES", { maximumFractionDigits: 2 });

// Cada fila conserva su propia casilla, el texto del tamaño y los bytes medidos.
const filas = {};
const tramos = document.querySelectorAll("#barra span");
const cifraRecuperable = document.createElement("strong");


// ------------------------------ INICIO ------------------------------


/**
 * Conecta los controles una sola vez. Windows se consulta al pulsar Analizar.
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

    analizar.onclick = () => actualizar("analizar");
    todo.onclick = marcarTodo;
    limpiar.onclick = confirmarLimpieza;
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
 * Bloquea los controles mientras Windows analiza o limpia el equipo.
 * Tras limpiar se descartan las estimaciones del análisis anterior.
 *
 * @param {"analizar"|"limpiar"} accion Operación solicitada.
 * @param {string[]} [seleccion] Categorías confirmadas por el usuario.
 * @returns {Promise<void>}
 */
async function actualizar(accion, seleccion) {
    const esAnalisis = accion === "analizar";
    estado.setAttribute("aria-busy", "true");
    estado.textContent = esAnalisis ? "Analizando el equipo, espere un momento..." : "Limpiando la selección, espere un momento...";
    for (const control of document.querySelectorAll("#limpieza button, #limpieza input")) {
        control.disabled = true;
    }

    try {
        if (esAnalisis) {
            const datos = await window.ahelix.analizar();
            mostrarResultados(datos);
            actualizarFechaAnalisis(Temporal.Now.instant());
        } else {
            const completo = await window.ahelix.limpiar(seleccion);
            mostrarResultados(null);
            estado.textContent = "Pulsa «Analizar equipo» para actualizar los resultados.";
            porId("mensaje").textContent = completo ? "Se ha completado la limpieza" :
                "Limpieza parcial, Windows no pudo limpiar todos los componentes seleccionados.";
            porId("informe").showModal();
        }
    } catch {
        mostrarResultados(null);
        estado.textContent = esAnalisis ? "No se pudo analizar el equipo, vuelve a intentarlo." :
            "No se pudo completar la limpieza, vuelve a analizar.";
    } finally {
        analizar.disabled = false;
        estado.setAttribute("aria-busy", "false");
    }
}

/**
 * Cada tramo representa la proporción de esa categoría sobre el total recuperable.
 *
 * @param {Object|null} datos Bytes por categoría o null para reiniciar la vista.
 * @returns {void}
 */
function mostrarResultados(datos) {
    let total = 0;
    for (const tipo of categorias) {
        const fila = filas[tipo];
        fila.bytes = datos?.[tipo] ?? 0;
        fila.casilla.checked = false;
        fila.casilla.disabled = fila.bytes === 0;
        total += fila.bytes;
    }

    // Con cero bytes ocultamos todos los tramos y evitamos dividir entre cero.
    for (const tramo of tramos) {
        const tipo = tramo.dataset.color;
        const fila = filas[tipo];
        tramo.hidden = fila.bytes === 0;
        if (!tramo.hidden) tramo.style.width = fila.bytes / total * 100 + "%";
        fila.peso.textContent = datos ? formatearGB(fila.bytes) : "—";
        document.querySelector('#leyenda [data-color="' + tipo + '"] strong').textContent = fila.peso.textContent;
    }

    porId("total").textContent = datos ? formatearGB(total) : "Sin analizar";
    todo.disabled = total === 0;
    mostrarSeleccion();

    if (datos && total) {
        cifraRecuperable.textContent = formatearGB(total);
        estado.replaceChildren("Puedes liberar ", cifraRecuperable, " en este equipo.");
    } else if (datos) {
        estado.textContent = "Sin espacio recuperable detectado en este equipo.";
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

    const completo = bytes > 0 && categorias.every(tipo => filas[tipo].casilla.disabled || filas[tipo].casilla.checked);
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
    const seleccion = categorias.filter(tipo => filas[tipo].casilla.checked);
    const detalle = porId("seleccion").textContent;
    const aviso = "¿Deseas eliminar definitivamente los datos seleccionados?\n" +
        "Son " + detalle + " en todas las unidades del equipo.\nEsta acción no se puede deshacer.";

    if (!window.confirm(aviso)) return;

    // Por ejemplo, al marcar Caché y Papelera enviamos ["cache", "papelera"].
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
