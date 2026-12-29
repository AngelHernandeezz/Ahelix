<?php
declare(strict_types=1);

final class WindowsData
{


    // ------------------------------ ATRIBUTOS -------------------------------


    private const CATEGORIAS = [
        'cache' => [
            'BranchCache' => '{DE661907-527D-4D6A-B6A6-EBC7F88D9B95}',
            'D3D Shader Cache' => '{D8D133CD-3F26-402F-86DA-90B710751C2C}',
            'Delivery Optimization Files' => '{4057C1AD-A51F-40BB-B960-22888CEB9812}',
            'Downloaded Program Files' => '{8369AB20-56C9-11D0-94E8-00AA0059CE02}',
            'Thumbnail Cache' => '{889900C3-59F3-4C2F-AE21-A409EA01E605}',
            'Internet Cache Files' => '{9B0EFD60-F7B0-11D0-BAEF-00C04FC308C9}',
        ],
        'temporal' => [
            'Active Setup Temp Folders' => '{C0E13E61-0CC6-11D1-BBB6-0060978B2AE6}',
            'Temporary Files' => '{0B2C35D2-C8BC-4470-BFC0-D6BB1235E5CE}',
            'Temporary Setup Files' => '{84E04A55-2D42-4909-86E3-62FD11483E8B}',
            'Temporary Sync Files' => '{E96F5460-09CE-4F46-88B1-F4B6B4A8E252}',
        ],
    ];
    private const CLAVE = 'SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\Explorer\\VolumeCaches\\';

    private FFI $registro;
    private FFI $com;
    private FFI\CData $interfaz;
    private FFI\CData $avisos;


    // ------------------------------ CONSTRUCTOR -------------------------------


    /**
     * Prepara el acceso al registro y a los componentes de limpieza de Windows.
     *
     * @throws RuntimeException Si no se puede iniciar COM.
     */
    public function __construct()
    {
        $this->registro = $this->cargarRegistro();
        $this->com = $this->cargarCom();
        $this->interfaz = $this->guid('8FCE5227-04DA-11D1-A004-00805F8ABE06');
        $this->avisos = $this->prepararAvisos();

        // Reserva con null y el 2 inicia COM en modo de un solo hilo.
        if ($this->com->CoInitializeEx(null, 2) < 0) {
            throw new RuntimeException('No se pudo iniciar COM.');
        }
    }

    /**
     * Declara las funciones de advapi32.dll para consultar el registro.
     *
     * @return FFI Acceso a las funciones declaradas.
     */
    private function cargarRegistro(): FFI
    {
        return FFI::cdef('
            int RegOpenKeyExA(int64_t, const char*, unsigned, unsigned, int64_t*);
            int RegGetValueA(int64_t, const char*, const char*, unsigned, void*, void*, unsigned*);
            int RegCloseKey(int64_t);
        ', 'advapi32.dll');
    }

    /**
     * Declara las funciones COM y sus tablas en el orden fijado por EmptyVC.h.
     *
     * @return FFI Acceso a ole32.dll y a los tipos COM declarados.
     */
    private function cargarCom(): FFI
    {
        return FFI::cdef('
            typedef struct {
                void *query, *addRef;
                unsigned (*release)(void*);
                int (*initialize)(void*, int64_t, uint16_t*, void**, void**, unsigned*);
                int (*getSpaceUsed)(void*, int64_t*, void*);
                int (*purge)(void*, int64_t, void*);
                void *showProperties;
                int (*deactivate)(void*, unsigned*);
            } Metodos;
            typedef struct { Metodos *metodos; } Componente;

            typedef struct {
                int (*queryInterface)(void*, void*, void**);
                unsigned (*addRef)(void*);
                unsigned (*release)(void*);
                int (*scanProgress)(void*, int64_t, unsigned, void*);
                int (*purgeProgress)(void*, int64_t, int64_t, unsigned, void*);
            } Avisos;
            typedef struct { Avisos *metodos; Avisos tabla; } Receptor;

            int CoInitializeEx(void*, unsigned);
            void CoUninitialize(void);
            void CoTaskMemFree(void*);
            int CoCreateInstance(void*, void*, unsigned, void*, Componente**);
        ', 'ole32.dll');
    }

    /**
     * Convierte un GUID escrito como texto a los 16 bytes que espera COM.
     *
     * @param string $texto Identificador como {8FCE5227-04DA-11D1-A004-00805F8ABE06}.
     * @return FFI\CData Memoria de 16 bytes con el identificador convertido.
     */
    private function guid(string $texto): FFI\CData
    {
        // Quita las llaves exteriores y separa los cinco grupos del identificador.
        $partes = explode('-', trim($texto, '{}'));

        // Convierte el texto hexadecimal al orden de bytes que usa un GUID de Windows.
        // V representa 4 bytes, cada v representa 2 y H* convierte los grupos restantes.
        $binario = pack('VvvH*', hexdec($partes[0]), hexdec($partes[1]), hexdec($partes[2]), $partes[3] . $partes[4]);

        // Reserva 16 bytes en memoria nativa y copia allí el identificador convertido.
        $id = $this->com->new('uint32_t[4]');
        FFI::memcpy($id, $binario, 16);

        return $id;
    }

    /**
     * Prepara el receptor de avisos de análisis y limpieza para COM.
     *
     * @return FFI\CData Receptor que se entrega a los componentes de Windows.
     */
    private function prepararAvisos(): FFI\CData
    {
        $receptor = $this->com->new('Receptor');
        $tabla = $receptor->tabla;
        $receptor->metodos = FFI::addr($tabla);

        // COM puede pedir la interfaz básica (IUnknown) o la de avisos (IEmptyVolumeCacheCallBack).
        $base = $this->guid('00000000-0000-0000-C000-000000000046');
        $avisos = $this->guid('6E793361-73C6-11D0-8469-00AA00442901');
        $referencias = 1; // Ahelix conserva el receptor hasta que termina la operación.
        $tabla->queryInterface = static function ($objeto, $id, $salida) use ($base, $avisos, &$referencias): int {
            if (FFI::memcmp($id, $base, 16) !== 0 && FFI::memcmp($id, $avisos, 16) !== 0) {
                $salida[0] = null;
                // E_NOINTERFACE
                return -2147467262;
            }
            $salida[0] = $objeto;
            ++$referencias;
            return 0;
        };
        $tabla->addRef = static function () use (&$referencias): int {
            return ++$referencias;
        };
        $tabla->release = static function () use (&$referencias): int {
            return --$referencias;
        };

        // Un cero indica a Windows que puede seguir analizando o limpiando.
        $tabla->scanProgress = static fn(): int => 0;
        $tabla->purgeProgress = static fn(): int => 0;
        return $receptor;
    }


    // -------------------------------- DESTRUCTOR ----------------------------------


    /** Finaliza COM al destruir el objeto. */
    public function __destruct()
    {
        $this->com->CoUninitialize();
    }


    /**
     * Obtiene las letras de los discos locales, extraíbles y de memoria.
     * Windows marca un bit por letra, empezando por A en el bit cero.
     *
     * @return list<string> Unidades como C: y D:.
     */
    private static function obtenerUnidades(): array
    {
        $discos = FFI::cdef('
            unsigned GetLogicalDrives(void);
            unsigned GetDriveTypeA(const char*);
        ', 'kernel32.dll');

        $mascara = $discos->GetLogicalDrives();
        if (!$mascara) {
            throw new RuntimeException('No se pudieron consultar las unidades.');
        }

        $unidades = [];
        for ($i = 0; $i < 26; $i++) {
            if (!($mascara & (1 << $i))) {
                continue;
            }

            $unidad = chr(65 + $i) . ':';
            if (in_array($discos->GetDriveTypeA($unidad . '\\'), [2, 3, 6], true)) {
                $unidades[] = $unidad;
            }
        }
        return $unidades;
    }

    /**
     * Suma las estimaciones por disco y consulta la Papelera global una sola vez.
     *
     * @return array{cache: int, temporal: int, papelera: int} Totales en bytes.
     */
    public function analizarEquipo(): array
    {
        $totales = array_fill_keys(array_keys(self::CATEGORIAS), 0);
        foreach (self::obtenerUnidades() as $unidad) {
            foreach (array_keys($totales) as $categoria) {
                $totales[$categoria] += $this->obtenerEspacio($unidad, $categoria);
            }
        }
        $totales['papelera'] = self::obtenerPapelera();
        return $totales;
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
        foreach (self::CATEGORIAS[$categoria] as $nombre => $id) {
            $bytes = $this->consultar($unidad, $nombre, $id, eliminar: false);
            if ($bytes === null) {
                throw new RuntimeException("No se pudo medir $nombre en $unidad");
            }
            $total += $bytes;
        }
        return $total;
    }

    /**
     * Consulta la Papelera del usuario en todas las unidades.
     *
     * @return int Tamaño de la Papelera en bytes.
     * @throws RuntimeException Si Windows no puede consultar esa Papelera.
     */
    private static function obtenerPapelera(): int
    {
        $shell = FFI::cdef('
        typedef struct {
            unsigned cbSize;
            int64_t i64Size;
            int64_t i64NumItems;
        } SHQUERYRBINFO;

        int SHQueryRecycleBinW(const uint16_t*, SHQUERYRBINFO*);
    ', 'shell32.dll');

        // Windows exige indicar el tamaño de esta estructura antes de rellenarla.
        $datos = $shell->new('SHQUERYRBINFO');
        $datos->cbSize = FFI::sizeof($datos);

        if ($shell->SHQueryRecycleBinW(null, FFI::addr($datos)) !== 0) {
            throw new RuntimeException("No se pudo consultar la Papelera.");
        }

        return $datos->i64Size;
    }


    // ------------------------------- LIMPIAR EQUIPO ---------------------------------


    /**
     * Limpia las categorías elegidas en las unidades del equipo.
     *
     * @param list<string> $seleccion Categorías marcadas en la interfaz.
     * @return bool Devuelve false si falla algún componente.
     * @throws RuntimeException Si la selección está vacía o contiene categorías desconocidas.
     */
    public function limpiarEquipo(array $seleccion): bool
    {
        // Validamos toda la petición antes de borrar nada. La vista solo envía nombres.
        if (!$seleccion || !array_is_list($seleccion)) {
            throw new RuntimeException('Selección inválida.');
        }
        foreach ($seleccion as $categoria) {
            if (!is_string($categoria) || ($categoria !== 'papelera' && !isset(self::CATEGORIAS[$categoria]))) {
                throw new RuntimeException('Categoría desconocida.');
            }
        }

        // La Papelera es común a todas las unidades. Solo se vacía una vez.
        $categorias = array_intersect(array_keys(self::CATEGORIAS), $seleccion);
        $completo = true;
        if ($categorias) {
            foreach (self::obtenerUnidades() as $unidad) {
                foreach ($categorias as $categoria) {
                    foreach (self::CATEGORIAS[$categoria] as $nombre => $id) {
                        if ($this->consultar($unidad, $nombre, $id, eliminar: true) === null) {
                            $completo = false;
                        }
                    }
                }
            }
        }

        if (in_array('papelera', $seleccion, true) && !self::vaciarPapelera()) {
            $completo = false;
        }
        return $completo;
    }

    /**
     * Vacía la Papelera del usuario después de la confirmación de Ahelix.
     *
     * @return bool True si Windows completó el vaciado.
     */
    private static function vaciarPapelera(): bool
    {
        $shell = FFI::cdef('
            int SHEmptyRecycleBinW(void*, const uint16_t*, unsigned);
        ', 'shell32.dll');

        // La ruta nula abarca todas las unidades. Los indicadores omiten
        // la segunda confirmación, la ventana de progreso y el sonido.
        return $shell->SHEmptyRecycleBinW(null, null, 1 | 2 | 4) === 0;
    }

    // ------------------------------ FUNCIONES AUXILIARES -----------------------------


    /**
     * Consulta un componente y, si se solicita, le pide limpiar sus archivos.
     *
     * @param string $unidad Letra de unidad.
     * @param string $nombre Nombre de la entrada del registro de Windows.
     * @param string $id Identificador COM esperado para esa entrada.
     * @param bool $eliminar Indica si se debe ejecutar la limpieza.
     * @return int|null Bytes estimados, cero si no se aplica o null si falla.
     */
    private function consultar(string $unidad, string $nombre, string $id, bool $eliminar): ?int
    {
        // Prepara la variable para guardar la clave
        $clave = $this->registro->new('int64_t');

        // Abre la entrada del registro y devuelve 0 si está bien.
        $estado = $this->registro->RegOpenKeyExA(-2147483646, self::CLAVE . $nombre, 0, 0x20019, FFI::addr($clave));
        if ($estado !== 0) {
            return null;
        }

        // Prepara las variables que usará el componente.
        $objeto = null;
        $iniciado = false;
        $titulo = $this->com->new('void*');
        $detalle = $this->com->new('void*');
        $flags = $this->com->new('unsigned');

        try {
            // Crea el componente COM.
            $objeto = $this->crearComponente($clave->cdata, $id);
            if ($objeto === null) {
                return null;
            }

            // Prepara la variable para la unidad y la completa.
            $raiz = $this->com->new('uint16_t[4]');
            $raiz[0] = ord($unidad[0]);
            $raiz[1] = ord(':');
            $raiz[2] = ord('\\');

            // Obtenemos los métodos del COM.
            $api = $objeto->metodos;

            // Prepara windows para trabajar con la unidad y devuelve el resultado de la preparación.
            // Si devuelve 1 significa que no hay nada que limpiar, si devuelve 0 es que es correcto.
            $estado = ($api->initialize)($objeto, $clave->cdata, $raiz, FFI::addr($titulo), FFI::addr($detalle), FFI::addr($flags));
            if (in_array($estado, [1, -2147467259, -2147467263], true)) {
                return 0;
            }
            if ($estado !== 0) {
                return null;
            }

            $iniciado = true;

            $bytes = $this->com->new('int64_t');
            $avisos = FFI::addr($this->avisos);

            // Pide la estimación, el resultado de la llamada queda en $estado y los bytes en $bytes.
            // Si el estado es disitinto de cero o bytes es menor de cero es que ha dado error.
            $estado = ($api->getSpaceUsed)($objeto, FFI::addr($bytes), $avisos);
            if ($estado !== 0 || $bytes->cdata < 0) {
                return null;
            }

            // Reliza la limpieza si se ha pedido.
            if ($eliminar && $bytes->cdata > 0) {
                if (($api->purge)($objeto, $bytes->cdata, $avisos) !== 0) {
                    return null;
                }
            }

            return $bytes->cdata;
        } finally {
            // Desactiva el componente antes de liberar su referencia.
            if ($iniciado) {
                ($api->deactivate)($objeto, FFI::addr($flags));
            }
            if ($objeto !== null) {
                ($objeto->metodos->release)($objeto);
            }
            // Windows reserva ambos textos al inicializar el componente.
            $this->com->CoTaskMemFree($titulo);
            $this->com->CoTaskMemFree($detalle);
            $this->registro->RegCloseKey($clave->cdata);
        }
    }

    /**
     * Crea el componente si su identificador coincide con el del registro.
     *
     * @param int $clave Identificador de la entrada abierta del registro.
     * @param string $id Identificador COM esperado.
     * @return FFI\CData|null Puntero al componente o null si falla.
     */
    private function crearComponente(int $clave, string $id): ?FFI\CData
    {
        $clase = $this->registro->new('char[80]');
        $longitud = $this->registro->new('unsigned');
        $longitud->cdata = FFI::sizeof($clase);
        $estado = $this->registro->RegGetValueA($clave, null, null, 2, null, $clase, FFI::addr($longitud));

        if ($estado !== 0 || strcasecmp(FFI::string($clase), $id) !== 0)
            return null;

        $objeto = $this->com->new('Componente*');
        $estado = $this->com->CoCreateInstance($this->guid($id), null, 1, $this->interfaz, FFI::addr($objeto));
        return $estado === 0 ? $objeto : null;
    }
}


// ----------------------------------- CÓDIGO DE EJECUCIÓN ------------------------------


// Recibe la acción de Electron y devuelve su resultado como JSON.
if (realpath($argv[0]) !== __FILE__) {
    return;
}

try {
    $accion = $argv[1] ?? '';
    $datos = match ($accion) {
        'analizar' => (new WindowsData())->analizarEquipo(),
        'limpiar' => (new WindowsData())->limpiarEquipo(json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR)),
        default => throw new RuntimeException('Operación desconocida.'),
    };
    echo json_encode($datos, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage());
    exit(1);
}
