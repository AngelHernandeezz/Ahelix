<?php
declare(strict_types=1);

require_once __DIR__ . '/cleanup/DiskCleanup.php';

// Recibe la acción de Electron y devuelve su resultado como JSON.
if (realpath($argv[0]) !== __FILE__) {
    return;
}

try {
    $accion = $argv[1] ?? '';
    $seleccion = $argv[2] ?? '[]';
    $datos = match ($accion) {
        'analizar' => (new DiskCleanup())->analizarEquipo(),
        'limpiar' => (new DiskCleanup())->limpiarEquipo(json_decode($seleccion, true, flags: JSON_THROW_ON_ERROR)),
        default => throw new RuntimeException('Operación desconocida.'),
    };
    echo json_encode($datos, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage());
    exit(1);
}
