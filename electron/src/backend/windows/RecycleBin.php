<?php
declare(strict_types=1);

/** Consulta y vacía la Papelera global del usuario mediante shell32.dll. */
final class RecycleBin
{
    /**
     * Consulta la Papelera del usuario en todas las unidades.
     *
     * @return int Tamaño de la Papelera en bytes.
     * @throws RuntimeException Si Windows no puede consultar esa Papelera.
     */
    public static function obtenerPapelera(): int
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

    /**
     * Vacía la Papelera del usuario después de la confirmación de Ahelix.
     *
     * @return bool True si Windows completó el vaciado.
     */
    public static function vaciarPapelera(): bool
    {
        $shell = FFI::cdef('
            int SHEmptyRecycleBinW(void*, const uint16_t*, unsigned);
        ', 'shell32.dll');

        // La ruta nula abarca todas las unidades. Los indicadores omiten
        // la segunda confirmación, la ventana de progreso y el sonido.
        return $shell->SHEmptyRecycleBinW(null, null, 1 | 2 | 4) === 0;
    }
}
