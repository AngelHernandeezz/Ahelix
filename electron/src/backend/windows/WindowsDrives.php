<?php
declare(strict_types=1);

/** Detecta las unidades que Ahelix puede consultar. */
final class WindowsDrives
{
    /**
     * Obtiene las letras de los discos locales, extraíbles y de memoria.
     * Windows marca un bit por letra, empezando por A en el bit cero.
     *
     * @return list<string> Unidades como C: y D:.
     */
    public static function obtenerUnidades(): array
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
}
