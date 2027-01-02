<?php
declare(strict_types=1);

/** Lista de componentes de limpieza autorizados y sus identificadores COM. */
final class CleanupCategories
{
    public const CATEGORIAS = [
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

    // Cada opción del desplegable corresponde a un único componente de Windows.
    // Solo admitimos estos nombres y sus identificadores COM conocidos.
    public const RESIDUOS = [
        'actualizaciones' => ['Update Cleanup', '{606B3777-3051-401F-974A-E66ACA82A3A3}'],
        'controladores' => ['Device Driver Packages', '{DEF03231-9688-11E2-BE7F-B4B52FD966FF}'],
        'anteriores' => ['Previous Installations', '{84E04A55-2D42-4909-86E3-62FD11483E8B}'],
        'instalacion' => ['Windows ESD installation files', '{84E04A55-2D42-4909-86E3-62FD11483E8B}'],
        'demostracion' => ['RetailDemo Offline Content', '{C0E13E61-0CC6-11D1-BBB6-0060978B2AE6}'],
        'fragmentos' => ['Old ChkDsk Files', '{C0E13E61-0CC6-11D1-BBB6-0060978B2AE6}'],
    ];
}
