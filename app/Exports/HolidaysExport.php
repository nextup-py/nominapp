<?php

namespace App\Exports;

use App\Models\Holiday;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Exporta a Excel los feriados del listado (pestaña, filtros y búsqueda). */
class HolidaysExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    /** @param  array<int, int>|null  $ids  Feriados a exportar (los del listado filtrado); null = todos. */
    public function __construct(private ?array $ids = null) {}

    public function query()
    {
        return Holiday::query()
            ->when($this->ids !== null, fn ($q) => $q->whereIn('holidays.id', $this->ids))
            ->orderBy('date');
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return ['Fecha', 'Día', 'Nombre', 'Tipo', 'Aplica a'];
    }

    /** @return array<int, string> */
    public function map($holiday): array
    {
        return [
            $holiday->date->format('d/m/Y'),
            ucfirst(Carbon::parse($holiday->date)->locale('es')->dayName),
            $holiday->name,
            Holiday::getTypeLabels()[$holiday->type] ?? (string) $holiday->type,
            $holiday->branchesLabel(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
