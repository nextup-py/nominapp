<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

class Liquidacion extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** @var array<int, string> Campos auditados en el historial de cambios. */
    protected array $auditInclude = [
        'status',
        'closed_at',
        'closed_by_id',
        'pdf_path',
        'signed_path',
        'signed_uploaded_by_id',
    ];

    protected $table = 'liquidaciones';

    protected $fillable = [
        'employee_id',
        'termination_date',
        'termination_type',
        'termination_reason',
        'preaviso_otorgado',
        'hire_date',
        'base_salary',
        'daily_salary',
        'salary_type',
        'years_of_service',
        'months_of_service',
        'days_of_service',
        'average_salary_6m',
        'preaviso_days',
        'preaviso_amount',
        'indemnizacion_amount',
        'indemnizacion_estabilidad_amount',
        'vacaciones_days',
        'vacaciones_amount',
        'aguinaldo_proporcional_amount',
        'salario_pendiente_days',
        'salario_pendiente_amount',
        'ips_deduction',
        'loan_deduction',
        'other_deductions',
        'total_haberes',
        'total_deductions',
        'net_amount',
        'status',
        'pdf_path',
        'signed_path',
        'signed_uploaded_by_id',
        'signed_uploaded_at',
        'calculated_at',
        'closed_at',
        'closed_by_id',
        'created_by_id',
        'notes',
    ];

    protected $casts = [
        'termination_date' => 'date',
        'hire_date' => 'date',
        'preaviso_otorgado' => 'boolean',
        'base_salary' => 'decimal:2',
        'daily_salary' => 'decimal:2',
        'years_of_service' => 'integer',
        'months_of_service' => 'integer',
        'days_of_service' => 'integer',
        'average_salary_6m' => 'decimal:2',
        'preaviso_days' => 'integer',
        'preaviso_amount' => 'decimal:2',
        'indemnizacion_amount' => 'decimal:2',
        'indemnizacion_estabilidad_amount' => 'decimal:2',
        'vacaciones_days' => 'integer',
        'vacaciones_amount' => 'decimal:2',
        'aguinaldo_proporcional_amount' => 'decimal:2',
        'salario_pendiente_days' => 'integer',
        'salario_pendiente_amount' => 'decimal:2',
        'ips_deduction' => 'decimal:2',
        'loan_deduction' => 'decimal:2',
        'other_deductions' => 'decimal:2',
        'total_haberes' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'calculated_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** Disco del PDF del finiquito (privado: tiene montos y datos personales). */
    public const PDF_DISK = 'local';

    /** Disco y carpeta del finiquito firmado por el empleado. */
    public const SIGNED_DISK = 'local';

    public const SIGNED_DIRECTORY = 'liquidaciones-firmadas';

    /** Usuario que subió el finiquito firmado. */
    public function signedUploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_uploaded_by_id');
    }

    /** Indica si el finiquito firmado ya fue adjuntado. */
    public function hasSignedVoucher(): bool
    {
        return filled($this->signed_path);
    }

    /**
     * Guarda el finiquito firmado y borra el archivo anterior si se reemplaza.
     *
     * Es el único punto que lo guarda: `signed_path` queda en el historial con quién lo subió.
     */
    public function attachSignedVoucher(string $path, ?int $userId): void
    {
        $previous = $this->signed_path;

        $this->update([
            'signed_path' => $path,
            'signed_uploaded_by_id' => $userId,
            'signed_uploaded_at' => now(),
        ]);

        if ($previous && $previous !== $path) {
            Storage::disk(self::SIGNED_DISK)->delete($previous);
        }
    }

    /** Usuario que cerró la liquidación (null en las cerradas antes de registrarlo). */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /**
     * Registra el borrado y limpia el PDF; una liquidación cerrada nunca se elimina.
     */
    protected static function booted(): void
    {
        static::deleting(function (Liquidacion $record): void {
            if ($blocker = $record->deletionBlocker()) {
                throw new \DomainException($blocker);
            }
        });

        static::deleted(function (Liquidacion $record): void {
            if ($record->pdf_path) {
                Storage::disk(self::PDF_DISK)->delete($record->pdf_path);
                Storage::disk('public')->delete($record->pdf_path);
            }

            if ($record->signed_path) {
                Storage::disk(self::SIGNED_DISK)->delete($record->signed_path);
            }
        });
    }

    /** Motivo por el que no se puede eliminar, o null si se puede. */
    public function deletionBlocker(): ?string
    {
        return $this->isClosed()
            ? 'Una liquidación cerrada se conserva como historial: el empleado ya fue dado de baja con ella.'
            : null;
    }

    public function items(): HasMany
    {
        return $this->hasMany(LiquidacionItem::class);
    }

    public static function getTerminationTypeOptions(): array
    {
        return [
            'unjustified_dismissal' => 'Despido Injustificado',
            'justified_dismissal' => 'Despido Justificado',
            'resignation' => 'Renuncia Voluntaria',
            'mutual_agreement' => 'Mutuo Acuerdo',
            'contract_end' => 'Fin de Contrato',
        ];
    }

    public static function getTerminationTypeLabel(string $type): string
    {
        return self::getTerminationTypeOptions()[$type] ?? $type;
    }

    public static function includesPreaviso(string $type): bool
    {
        return $type === 'unjustified_dismissal';
    }

    public static function includesIndemnizacion(string $type): bool
    {
        return $type === 'unjustified_dismissal';
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isCalculated(): bool
    {
        return $this->status === 'calculated';
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public static function formatCurrency(float|int|null $amount): string
    {
        if ($amount === null) {
            return 'Gs. 0';
        }

        return 'Gs. '.number_format($amount, 0, ',', '.');
    }

    public function getFormattedNetAmountAttribute(): string
    {
        return self::formatCurrency($this->net_amount);
    }

    public function getFormattedTotalHaberesAttribute(): string
    {
        return self::formatCurrency($this->total_haberes);
    }

    public function getFormattedTotalDeductionsAttribute(): string
    {
        return self::formatCurrency($this->total_deductions);
    }

    public function recalculateTotals(): void
    {
        $totalHaberes = (float) $this->items()->where('type', 'haber')->sum('amount');
        $totalDeductions = (float) $this->items()->where('type', 'deduction')->sum('amount');

        $this->update([
            'total_haberes' => $totalHaberes,
            'total_deductions' => $totalDeductions,
            'net_amount' => $totalHaberes - $totalDeductions,
            'pdf_path' => null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusOptions(): array
    {
        return [
            'draft' => 'Borrador',
            'calculated' => 'Calculado',
            'closed' => 'Cerrado',
        ];
    }

    public static function getStatusLabel(string $status): string
    {
        return static::getStatusOptions()[$status] ?? $status;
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
            'closed_by_id' => 'Cerrada por',
            'signed_path' => 'Finiquito firmado',
            'signed_uploaded_by_id' => 'Finiquito subido por',
            'pdf_path' => 'PDF generado',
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
            'status' => static::getStatusLabel($value),
            'closed_at' => Carbon::parse($value)->format('d/m/Y H:i'),
            'closed_by_id', 'signed_uploaded_by_id' => User::find($value)?->name ?? "ID {$value}",
            'signed_path' => basename((string) $value),
            'pdf_path' => basename((string) $value),
            default => (string) $value,
        };
    }
}
