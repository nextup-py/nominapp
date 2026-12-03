<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Día especial (temporal, lluvia, corte de ruta): las llegadas tarde de ese día no cuentan como atraso. Rige para
 * toda la empresa o solo para las sucursales de `branch_ids`.
 */
class SpecialDay extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** @var array<int, string> Campos auditados en el historial de cambios. */
    protected array $auditInclude = ['company_id', 'date', 'reason', 'notes', 'branch_ids'];

    protected $fillable = ['company_id', 'date', 'reason', 'notes', 'branch_ids', 'created_by_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['date' => 'date', 'branch_ids' => 'array'];
    }

    /** Una lista vacía de sucursales significa «toda la empresa» y se guarda como null. */
    public function setBranchIdsAttribute(mixed $value): void
    {
        $ids = collect((array) $value)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $this->attributes['branch_ids'] = $ids === [] ? null : json_encode($ids);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Días especiales de una fecha que alcanzan a un empleado: los de su empresa que valen para toda ella o
     * incluyen su sucursal.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeCoveringEmployee(Builder $query, Employee $employee, Carbon|string $date): Builder
    {
        $companyId = $employee->branch?->company_id;
        $branchId = (int) $employee->branch_id;

        return $query
            ->where('company_id', $companyId)
            ->where('date', Carbon::parse($date)->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('branch_ids')->orWhereJsonContains('branch_ids', $branchId)->orWhereJsonContains('branch_ids', (string) $branchId));
    }

    /** Indica si el día especial vale para toda la empresa. */
    public function appliesToWholeCompany(): bool
    {
        return empty($this->branch_ids);
    }

    /** Texto del alcance para listados y avisos: «Toda la empresa» o los nombres de las sucursales. */
    public function scopeLabel(): string
    {
        if ($this->appliesToWholeCompany()) {
            return 'Toda la empresa';
        }

        return Branch::query()->whereIn('id', $this->branch_ids)->orderBy('name')->pluck('name')->implode(', ');
    }

    /** Presenta los valores del historial con etiquetas en español. */
    public function formatAuditFieldsForPresentation(string $column, mixed $auditRecord): HtmlString
    {
        $values = $auditRecord->{$column} ?? [];
        if (empty($values)) {
            return new HtmlString('<span class="text-gray-400 text-xs">—</span>');
        }

        $labels = ['company_id' => 'Empresa', 'date' => 'Fecha', 'reason' => 'Motivo', 'notes' => 'Notas', 'branch_ids' => 'Sucursales'];

        $html = '<ul class="space-y-0.5 text-sm">';
        foreach ($values as $key => $value) {
            $text = match (true) {
                $value === null || $value === '' || $value === [] => $key === 'branch_ids' ? 'Toda la empresa' : '—',
                $key === 'company_id' => Company::find($value)?->name ?? (string) $value,
                $key === 'branch_ids' => Branch::query()->whereIn('id', (array) $value)->pluck('name')->implode(', '),
                default => (string) (is_array($value) ? json_encode($value) : $value),
            };
            $html .= '<li><span class="text-gray-500">'.e($labels[$key] ?? $key).':</span> '.e($text).'</li>';
        }

        return new HtmlString($html.'</ul>');
    }
}
