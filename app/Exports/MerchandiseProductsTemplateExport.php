<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** Plantilla Excel para importar el catálogo de productos de mercadería. */
class MerchandiseProductsTemplateExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['Código', 'Producto', 'Descripción', 'Precio (Gs.)'];
    }

    /**
     * @return array<int, array<int, string|int>>
     */
    public function array(): array
    {
        return [
            ['A-01', 'Crema facial', 'Crema hidratante 50 ml', 85000],
            ['A-02', 'Shampoo', '', 45000],
        ];
    }
}
