<?php
declare(strict_types=1);

/** Gestiona el registro, la memoria nativa y los componentes COM de limpieza. */
final class WindowsCOM
{
    private const CLAVE = 'SOFTWARE\\Microsoft\\Windows\\CurrentVersion\\Explorer\\VolumeCaches\\';

    private FFI $registro;
    private FFI $com;
    private FFI\CData $interfaz;
    private FFI\CData $avisos;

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

        // El primer argumento está reservado. El 2 inicia COM en modo de un solo hilo.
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
                int (*initializeEx)(void*, int64_t, uint16_t*, uint16_t*, void**, void**, void**, unsigned*);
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

    /** Finaliza COM al destruir el objeto. */
    public function __destruct()
    {
        $this->com->CoUninitialize();
    }

    /**
     * Consulta un componente y, si se solicita, le pide limpiar sus archivos.
     *
     * @param string $unidad Letra de unidad.
     * @param string $nombre Nombre de la entrada del registro de Windows.
     * @param string $id Identificador COM esperado para esa entrada.
     * @param bool $eliminar Indica si se debe ejecutar la limpieza.
     * @param bool $residuo Distingue un residuo opcional de caché y temporales.
     * @return int|null Bytes estimados, cero si no se aplica o null si falla.
     */
    public function consultar(string $unidad, string $nombre, string $id, bool $eliminar, bool $residuo = false): ?int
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
        $boton = $this->com->new('void*');
        $flags = $this->com->new('unsigned');

        try {
            // Crea el componente COM.
            $controladores = $nombre === 'Device Driver Packages';
            $objeto = $this->crearComponente($clave->cdata, $id, $controladores);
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

            // PnpClean necesita el nombre de la clave en UTF-16. La llamada clásica
            // puede cerrar PHP al inicializar este componente en Windows.
            if ($controladores) {
                $nombreClave = $this->com->new('uint16_t[' . (strlen($nombre) + 1) . ']');
                foreach (str_split($nombre) as $i => $letra) {
                    $nombreClave[$i] = ord($letra);
                }
                $estado = ($api->initializeEx)($objeto, $clave->cdata, $raiz, $nombreClave,
                    FFI::addr($titulo), FFI::addr($detalle), FFI::addr($boton), FFI::addr($flags));
            } else {
                $estado = ($api->initialize)($objeto, $clave->cdata, $raiz,
                    FFI::addr($titulo), FFI::addr($detalle), FFI::addr($flags));
            }
            if ($estado === 1) {
                return 0;
            }
            // Algunos componentes clásicos rechazan unidades secundarias.
            if (!$residuo && in_array($estado, [-2147467259, -2147467263], true)) {
                return 0;
            }
            if ($estado !== 0) {
                return null;
            }

            $iniciado = true;

            $bytes = $this->com->new('int64_t');
            $avisos = FFI::addr($this->avisos);

            // Pide la estimación, el resultado de la llamada queda en $estado y los bytes en $bytes.
            // Si el estado es distinto de cero o bytes es menor de cero es que ha dado error.
            $estado = ($api->getSpaceUsed)($objeto, FFI::addr($bytes), $avisos);
            if ($estado !== 0 || $bytes->cdata < 0) {
                return null;
            }

            // Realiza la limpieza si se ha pedido.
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
            // Windows reserva los textos de la interfaz al inicializar el componente.
            $this->com->CoTaskMemFree($boton);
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
     * @param bool $extendida Solicita IEmptyVolumeCache2 para poder llamar a InitializeEx.
     * @return FFI\CData|null Puntero al componente o null si falla.
     */
    private function crearComponente(int $clave, string $id, bool $extendida): ?FFI\CData
    {
        $clase = $this->registro->new('char[80]');
        $longitud = $this->registro->new('unsigned');
        $longitud->cdata = FFI::sizeof($clase);
        $estado = $this->registro->RegGetValueA($clave, null, null, 2, null, $clase, FFI::addr($longitud));

        if ($estado !== 0 || strcasecmp(FFI::string($clase), $id) !== 0)
            return null;

        $objeto = $this->com->new('Componente*');
        $interfaz = $extendida ? $this->guid('02B7E3BA-4DB3-11D2-B2D9-00C04F8EEC8C') : $this->interfaz;
        $estado = $this->com->CoCreateInstance($this->guid($id), null, 1, $interfaz, FFI::addr($objeto));
        return $estado === 0 ? $objeto : null;
    }
}
