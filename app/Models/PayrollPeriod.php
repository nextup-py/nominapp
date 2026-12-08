<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Events\AuditCustom;

class PayrollPeriod extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** @var array<int, string> Campos auditados en el historial de cambios. */
    protected array $auditInclude = [
        'status',
        'closed_at',
    ];

    protected $fillable = [
        'company_id',
        'name',
        'start_date',
        'end_date',
        'frequency',
        'status',
        'closed_at',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'closed_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    /** Resumen agrupado de percepciones para el infolist del período. */
    protected function perceptionSummary(): Attribute
    {
        return Attribute::make(
            get: fn () => PayrollItem::whereHas('payroll', fn ($q) => $q->where('payroll_period_id', $this->id))
                ->where('type', 'perception')
                ->selectRaw('description, count(*) as employees_count, sum(amount) as total_amount')
                ->groupBy('description')
                ->orderByDesc('employees_count')
                ->get()
                ->map(fn ($i) => [
                    'description' => $i->description,
                    'employees_count' => (int) $i->employees_count,
                    'total_amount' => (float) $i->total_amount,
                ])
                ->toArray()
        );
    }

    /** Resumen agrupado de deducciones para el infolist del período. */
    protected function deductionSummary(): Attribute
    {
        return Attribute::make(
            get: fn () => PayrollItem::whereHas('payroll', fn ($q) => $q->where('payroll_period_id', $this->id))
                ->where('type', 'deduction')
                ->selectRaw('description, count(*) as employees_count, sum(amount) as total_amount')
                ->groupBy('description')
                ->orderByDesc('employees_count')
                ->get()
                ->map(fn ($i) => [
                    'description' => $i->description,
                    'employees_count' => (int) $i->employees_count,
                    'total_amount' => (float) $i->total_amount,
                ])
                ->toArray()
        );
    }

    /**
     * Busca otra planilla de la misma empresa y frecuencia cuyas fechas se pisen con el rango dado.
     *
     * Dos planillas que cubren un mismo día generarían dos recibos por el mismo trabajo.
     */
    public static function findOverlapping(?int $companyId, ?string $frequency, ?string $start, ?string $end, ?int $ignoreId = null): ?self
    {
        if (blank($companyId) || blank($frequency) || blank($start) || blank($end)) {
            return null;
        }

        return static::query()
            ->where('company_id', $companyId)
            ->where('frequency', $frequency)
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->orderBy('start_date')
            ->first();
    }

    public static function frequencyOptions(): array
    {
        return [
            'monthly' => 'Mensual',
            'biweekly' => 'Quincenal',
            'weekly' => 'Semanal',
        ];
    }

    public static function statusOptions(): array
    {
        return [
            'draft' => 'Borrador',
            'processing' => 'En Proceso',
            'closed' => 'Cerrado',
        ];
    }

    public static function statusColors(): array
    {
        return [
            'draft' => 'gray',
            'processing' => 'warning',
            'closed' => 'success',
        ];
    }

    public function scopeOfFrequency($query, string $freq)
    {
        return $query->where('frequency', $freq);
    }

    // Genera el nombre del período según la frecuencia y el rango de fechas.
    // Centralizado aquí para garantizar consistencia en todos los puntos de creación.
    public static function generateName(string $frequency, Carbon $start, Carbon $end): string
    {
        return match ($frequency) {
            'monthly' => ucfirst($start->locale('es')->isoFormat('MMMM YYYY')),
            'biweekly' => 'Quincena '.$start->format('d/m/Y').' - '.$end->format('d/m/Y'),
            'weekly' => 'Semana del '.$start->format('d/m/Y').' al '.$end->format('d/m/Y'),
            default => $start->format('d/m/Y').' - '.$end->format('d/m/Y'),
        };
    }

    /**
     * Deja en el historial que se siguió adelante con avisos de «resolver antes» sin resolver (generador de salarios).
     *
     * @param  list<string>  $warnings  Los avisos con su cantidad, tal como se mostraron.
     */
    public function recordWarningsAcknowledged(array $warnings): void
    {
        $this->auditEvent = 'updated';
        $this->isCustomEvent = true;
        $this->auditCustomOld = [];
        $this->auditCustomNew = ['warnings_acknowledged' => implode('; ', $warnings)];

        Event::dispatch(new AuditCustom($this));

        $this->isCustomEvent = false;
        $this->auditCustomOld = null;
        $this->auditCustomNew = null;
    }

    /**
     * Renderiza los valores de un registro de auditoría como HTML legible para el RelationManager.
     *
     * @param  string  $column  'old_values' o 'new_values'
     * @param  mixed  $auditRecord  Instancia del audit
     */
    public function formatAuditFieldsForPresentation(string $column, mixed $auditRecord): HtmlString
    {
        $values = $auditRecord->{$column} ?? [];
        if (empty($values)) {
            return new HtmlString('<span class="text-gray-400 text-xs">—</span>');
        }

        $fieldLabels = [
            'status' => 'Estado',
            'closed_at' => 'Fecha de cierre',
            'warnings_acknowledged' => 'Se siguió con avisos sin resolver',
        ];

        $html = '<ul class="space-y-0.5 text-sm">';
        foreach ($values as $key => $value) {
            $label = $fieldLabels[$key] ?? Str::headline($key);
            $formatted = $this->formatAuditValue($key, $value);
            $html .= "<li><span class=\"text-gray-500\">{$label}:</span> <span class=\"font-medium\">{$formatted}</span></li>";
        }
        $html .= '</ul>';

        return new HtmlString($html);
    }

    /** Formatea un valor individual del audit a texto legible. */
    private function formatAuditValue(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($key) {
            'status' => static::statusOptions()[$value] ?? $value,
            'closed_at' => Carbon::parse($value)->format('d/m/Y H:i'),
            default => (string) $value,
        };
    }
}
