<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** Plantilla Excel para importar retiros de mercadería: una fila por producto. */
class MerchandiseWithdrawalsTemplateExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['Nº de retiro', 'CI', 'Código', 'Producto', 'Precio (Gs.)', 'Cantidad', 'Cuotas', 'Primera cuota (dd/mm/aaaa)', 'Notas'];
    }

    /**
     * Dos filas de ejemplo: un retiro de dos productos y otro de uno.
     *
     * @return array<int, array<int, string|int>>
     */
    public function array(): array
    {
        return [
            [1, '1234567', 'A-01', 'Crema facial', 85000, 2, 3, '15/01/2027', 'Ejemplo: retiro con dos productos'],
            [1, '1234567', 'A-02', 'Shampoo', 45000, 1, 3, '15/01/2027', ''],
            [2, '7654321', '', 'Perfume', 150000, 1, 1, '', 'Sin fecha: cuota a los días configurados'],
        ];
    }
}
