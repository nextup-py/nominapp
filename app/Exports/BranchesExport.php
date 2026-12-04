<?php

namespace App\Exports;

use App\Models\Branch;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BranchesExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    /**
     * @param  int|null  $companyId  Limita a una empresa (y oculta la columna Empresa).
     * @param  array<int, int>|null  $ids  Limita a estas sucursales (las del listado filtrado); null = todas.
     */
    public function __construct(private ?int $companyId = null, private ?array $ids = null) {}

    public function query()
    {
        return Branch::withCount('activeEmployees')
            ->with('company')
            ->when($this->companyId, fn ($q) => $q->where('company_id', $this->companyId))
            ->when($this->ids !== null, fn ($q) => $q->whereIn('branches.id', $this->ids))
            ->orderBy('name');
    }

    /** Con sucursales fuera de Paraguay se agrega la columna País. */
    private function showsCountry(): bool
    {
        return $this->showsCountry ??= Branch::anyForeign();
    }

    private ?bool $showsCountry = null;

    public function headings(): array
    {
        $headings = ['Nombre', 'Ciudad', 'País', 'Dirección', 'Teléfono', 'Correo', 'Empleados Activos', 'Estado'];

        if (! $this->showsCountry()) {
            $headings = array_values(array_diff($headings, ['País']));
        }

        return $this->companyId ? $headings : array_merge(['Empresa'], $headings);
    }

    public function map($branch): array
    {
        $row = $this->companyId ? [] : [$branch->company?->trade_name ?? $branch->company?->name ?? '—'];

        $country = $this->showsCountry() ? [$branch->country ?: Branch::DEFAULT_COUNTRY] : [];

        return array_merge($row, [
            $branch->name,
            $branch->city ?? '—',
        ], $country, [
            $branch->address ?? '—',
            $branch->phone ?? '—',
            $branch->email ?? '—',
            $branch->active_employees_count,
            $branch->is_active ? 'Activa' : 'Inactiva',
        ]);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
