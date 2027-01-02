<?php
declare(strict_types=1);

require_once __DIR__ . '/CleanupCategories.php';
require_once __DIR__ . '/../windows/WindowsDrives.php';
require_once __DIR__ . '/../windows/RecycleBin.php';
require_once __DIR__ . '/../windows/WindowsCOM.php';

/** Coordina el análisis y la limpieza de las categorías seleccionadas. */
final class DiskCleanup
{
    /** Una sola sesión COM para todos los componentes de la operación. */
    public function __construct(private readonly WindowsCOM $com = new WindowsCOM())
    {
    }

    /**
     * Suma las estimaciones por disco y consulta la Papelera global una sola vez.
     *
     * @return array<string, int|null> Bytes por opción. Null si no se pudo medir un residuo.
     */
    public function analizarEquipo(): array
    {
        $totales = array_fill_keys(array_keys(CleanupCategories::CATEGORIAS), 0);
        $unidades = WindowsDrives::obtenerUnidades();
        foreach ($unidades as $unidad) {
            foreach (array_keys($totales) as $categoria) {
                $totales[$categoria] += $this->obtenerEspacio($unidad, $categoria);
            }
        }
        $totales['papelera'] = RecycleBin::obtenerPapelera();
        foreach (array_keys(CleanupCategories::RESIDUOS) as $tipo) {
            $totales[$tipo] = $this->consultarResiduo($tipo, $unidades, eliminar: false);
        }
        return $totales;
    }

    /**
     * Consulta los componentes del sistema una vez en la unidad de Windows.
     * CHKDSK puede dejar fragmentos en cualquiera de las unidades.
     *
     * @param string $tipo Clave del desplegable validada en RESIDUOS.
     * @param list<string> $unidades Discos detectados en esta operación.
     * @param bool $eliminar Solicita la limpieza tras medir el componente.
     * @return int|null Bytes estimados o null si Windows no pudo completar la operación.
     */
    private function consultarResiduo(string $tipo, array $unidades, bool $eliminar): ?int
    {
        [$nombre, $id] = CleanupCategories::RESIDUOS[$tipo];
        if ($tipo !== 'fragmentos') {
            $sistema = strtoupper(substr((string) getenv('SystemRoot'), 0, 2));
            if (!in_array($sistema, $unidades, true)) {
                return null;
            }
            $unidades = [$sistema];
        }

        $total = 0;
        foreach ($unidades as $unidad) {
            $bytes = $this->com->consultar($unidad, $nombre, $id, $eliminar, residuo: true);
            if ($bytes === null) {
                return null;
            }
            $total += $bytes;
        }
        return $total;
    }

    /**
     * Suma las estimaciones de Windows para una categoría de una unidad.
     *
     * @param string $unidad Letra de unidad, por ejemplo C:.
     * @param string $categoria Nombre interno, cache o temporal.
     * @return int Bytes recuperables.
     * @throws RuntimeException Si un componente no puede medirse.
     */
    private function obtenerEspacio(string $unidad, string $categoria): int
    {
        $total = 0;
        foreach (CleanupCategories::CATEGORIAS[$categoria] as $nombre => $id) {
            $bytes = $this->com->consultar($unidad, $nombre, $id, eliminar: false);
            if ($bytes === null) {
                throw new RuntimeException("No se pudo medir $nombre en $unidad");
            }
            $total += $bytes;
        }
        return $total;
    }

    /**
     * Limpia las categorías elegidas en las unidades del equipo.
     *
     * @param list<string> $seleccion Categorías marcadas en la interfaz.
     * @return bool Devuelve false si falla algún componente.
     * @throws RuntimeException Si la selección está vacía o contiene categorías desconocidas.
     */
    public function limpiarEquipo(array $seleccion): bool
    {
        $this->validarSeleccion($seleccion);

        // Al cruzar las claves permitidas se procesa cada opción una sola vez.
        $categorias = array_intersect(array_keys(CleanupCategories::CATEGORIAS), $seleccion);
        $residuos = array_intersect(array_keys(CleanupCategories::RESIDUOS), $seleccion);
        $unidades = ($categorias || $residuos) ? WindowsDrives::obtenerUnidades() : [];
        $completo = true;

        if ($categorias) {
            foreach ($unidades as $unidad) {
                foreach ($categorias as $categoria) {
                    foreach (CleanupCategories::CATEGORIAS[$categoria] as $nombre => $id) {
                        if ($this->com->consultar($unidad, $nombre, $id, eliminar: true) === null) {
                            $completo = false;
                        }
                    }
                }
            }
        }

        // Nunca se acepta el grupo entero como orden de borrado, solo sus opciones.
        foreach ($residuos as $tipo) {
            if ($this->consultarResiduo($tipo, $unidades, eliminar: true) === null) {
                $completo = false;
            }
        }
        if (in_array('papelera', $seleccion, true) && !RecycleBin::vaciarPapelera()) {
            $completo = false;
        }
        return $completo;
    }

    /**
     * Valida la lista completa antes de permitir cualquier eliminación.
     *
     * @param list<string> $seleccion Claves enviadas por la vista.
     * @throws RuntimeException Si la lista está vacía o incluye opciones no permitidas.
     */
    private function validarSeleccion(array $seleccion): void
    {
        if (!$seleccion || !array_is_list($seleccion)) {
            throw new RuntimeException('Selección inválida.');
        }

        $permitidas = CleanupCategories::CATEGORIAS + CleanupCategories::RESIDUOS;
        foreach ($seleccion as $tipo) {
            if ($tipo === 'papelera') {
                continue;
            }
            if (!is_string($tipo) || !isset($permitidas[$tipo])) {
                throw new RuntimeException('Categoría desconocida.');
            }
        }
    }
}
