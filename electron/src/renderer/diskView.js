// ------------------------------ DATOS DE LA VISTA ------------------------------


// El script se carga con «defer», así que ya podemos acceder a los elementos del HTML.
const porId = document.getElementById.bind(document);
const estado = porId("estado");
const analizar = porId("analizar");
const limpiar = porId("limpiar");
const todo = porId("todo");
// El grupo Windows solo resume las opciones. PHP recibe las claves individuales.
const residuos = Array.from(document.querySelectorAll("#residuos label"), fila => fila.id);
const categorias = ["cache", "temporal", "papelera", ...residuos];
const grupo = porId("windows").querySelector("input");
const abrir = porId("windows").querySelector("button");
const todoWindows = porId("todoWindows");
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
    todo.onclick = () => marcarTodo(categorias);
    todoWindows.onclick = () => marcarTodo(residuos);
    grupo.onchange = () => marcarTodo(residuos);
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
    estado.textContent = esAnalisis ? "Analizando el equipo, espere un momento" : "Limpiando la selección, espere un momento";
    const activos = document.querySelectorAll('#limpieza button:enabled:not([command="close"]), #limpieza input:enabled');
    for (const control of activos) {
        control.disabled = true;
    }

    try {
        const resultado = esAnalisis ? await window.ahelix.analizar() : await window.ahelix.limpiar(seleccion);
        if (esAnalisis) {
            mostrarResultados(resultado);
            actualizarFechaAnalisis(Temporal.Now.instant());
        } else {
            mostrarResultados(null);
            estado.textContent = "Pulsa «Analizar equipo» para actualizar los resultados.";
            porId("mensaje").textContent = resultado ? "Se ha completado la limpieza" :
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
    let windows = 0;
    for (const tipo of categorias) {
        const fila = filas[tipo];
        fila.bytes = datos?.[tipo] ?? 0;
        fila.casilla.checked = false;
        fila.casilla.disabled = fila.bytes === 0;
        fila.peso.textContent = datos ? formatearGB(fila.bytes) : "—";
        if (residuos.includes(tipo)) {
            // Cero es una medición válida. Solo ocultamos errores de consulta.
            porId(tipo).hidden = datos?.[tipo] === null;
            windows += fila.bytes;
        }
        total += fila.bytes;
    }

    // El subtotal ya está incluido en el total. Solo se usa para la barra y su leyenda.
    abrir.disabled = !datos || residuos.every(tipo => porId(tipo).hidden);
    grupo.disabled = todoWindows.disabled = windows === 0;
    mostrarTotalWindows(datos, windows);

    // Con cero bytes ocultamos todos los tramos y evitamos dividir entre cero.
    for (const tramo of tramos) {
        const tipo = tramo.dataset.color;
        const bytes = tipo === "windows" ? windows : filas[tipo].bytes;
        tramo.hidden = bytes === 0;
        if (!tramo.hidden) tramo.style.width = bytes / total * 100 + "%";
        if (tipo === "windows") continue;
        document.querySelector('#leyenda [data-color="' + tipo + '"] strong').textContent = filas[tipo].peso.textContent;
    }

    porId("total").textContent = datos ? formatearGB(total) : "Sin analizar";
    todo.disabled = total === 0;
    mostrarSeleccion();

    if (datos && total) {
        cifraRecuperable.textContent = formatearGB(total);
        estado.replaceChildren("Puedes liberar ", cifraRecuperable, " en este equipo.");
    } else if (datos) {
        estado.textContent = "Sin espacio recuperable en las categorías medidas.";
    }
}

/**
 * Muestra el subtotal y señala si faltan estimaciones de Windows.
 *
 * @param {Object|null} datos Estimaciones del análisis.
 * @param {number} windows Subtotal en bytes.
 * @returns {void}
 */
function mostrarTotalWindows(datos, windows) {
    let texto = datos ? formatearGB(windows) : "—";
    if (datos && residuos.some(tipo => datos[tipo] === null)) {
        texto = abrir.disabled ? "No disponible" : texto + " (parcial)";
    }
    porId("windows").querySelector(".peso").textContent = texto;
    document.querySelector('#leyenda [data-color="windows"] strong').textContent = texto;
}

// ------------------------------ SELECCIÓN Y LIMPIEZA ------------------------------


/**
 * Marca las opciones disponibles o las desmarca si ya estaban todas elegidas.
 *
 * @param {string[]} tipos Todas las categorías o solo los residuos de Windows.
 *
 * @returns {void}
 */
function marcarTodo(tipos) {
    const incluir = tipos.some(tipo => !filas[tipo].casilla.disabled && !filas[tipo].casilla.checked);
    for (const tipo of tipos) {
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

    // Una marca intermedia indica que solo se eligió parte del grupo.
    const elegidos = residuos.filter(tipo => filas[tipo].casilla.checked);
    grupo.checked = elegidos.length > 0 && residuos.every(tipo => filas[tipo].casilla.disabled || filas[tipo].casilla.checked);
    grupo.indeterminate = elegidos.length > 0 && !grupo.checked;
    todoWindows.textContent = grupo.checked ? "Desmarcar todo" : "Seleccionar todo";
    const visibles = residuos.filter(tipo => !porId(tipo).hidden);
    porId("subtotal").textContent = elegidos.length + " de " + visibles.length + " opciones seleccionadas";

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
    // Incluso al marcar el grupo cerrado, se muestran las consecuencias antes de borrar.
    const avisos = residuos.filter(tipo => filas[tipo].casilla.checked).map(function describir(tipo) {
        const fila = porId(tipo);
        return "• " + fila.querySelector("b").textContent + ". " + fila.querySelector("small").textContent;
    });
    const aviso = "¿Deseas eliminar definitivamente los datos seleccionados?\n" +
        "Son " + detalle + " en el equipo. Esta acción no se puede deshacer." +
        (avisos.length ? "\n\nResiduos de Windows\n" + avisos.join("\n") : "");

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
