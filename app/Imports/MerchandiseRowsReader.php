<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithStartRow;

/** Lector de la plantilla de retiros de mercadería: solo indica que los datos empiezan en la fila 2. */
class MerchandiseRowsReader implements WithStartRow
{
    public function startRow(): int
    {
        return 2;
    }
}
