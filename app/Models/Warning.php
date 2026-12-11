<?php

namespace App\Models;

use App\Services\SuspensionService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Amonestación laboral emitida a un empleado.
 *
 * Sin ciclo de vida. Puede llevar una suspensión disciplinaria sin goce de sueldo
 * (máx. {@see self::MAX_SUSPENSION_DAYS} días laborables) que SuspensionService traduce en
 * deducciones SUS-DIS por día; fuera de eso es un registro documental.
 */
class Warning extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** Máximo legal de días de suspensión disciplinaria. */
    public const MAX_SUSPENSION_DAYS = 8;

    /** Desde esta cantidad de días la ley exige sumario administrativo previo. */
    public const SUMMARY_REQUIRED_FROM_DAYS = 4;

    /** @var array<int, string> Campos auditados en el historial de cambios. */
    protected array $auditInclude = [
        'type',
        'reason',
        'description',
        'issued_at',
        'suspension_start_date',
        'suspension_days',
        'suspension_summary_done',
        'notes',
        'document_path',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $fillable = [
        'employee_id',
        'type',
        'reason',
        'description',
        'issued_at',
        'issued_by_id',
        'suspension_start_date',
        'suspension_days',
        'suspension_summary_done',
        'notes',
        'document_path',
        'cancel_reason',
        'cancelled_by_id',
        'cancelled_at',
    ];

    protected $casts = [
        'issued_at' => 'date',
        'suspension_start_date' => 'date',
        'suspension_days' => 'integer',
        'suspension_summary_done' => 'boolean',
        'cancelled_at' => 'datetime',
    ];

    /** Ventana (en meses) de los antecedentes que se muestran al emitir una amonestación. */
    public const HISTORY_MONTHS = 12;

    /**
     * Impide eliminar lo que ya tuvo efecto: se anula, no se elimina.
     */
    protected static function booted(): void
    {
        static::deleting(function (Warning $warning): void {
            if ($blocker = $warning->deletionBlocker()) {
                throw new \DomainException($blocker);
            }
        });
    }

    // =========================================================================
    // DOCUMENTO FIRMADO
    // =========================================================================

    /** Disco privado donde se guarda el documento firmado. */
    public const SIGNED_DISK = 'local';

    /** Carpeta del documento firmado dentro del disco. */
    public const SIGNED_DIRECTORY = 'warnings';

    /** Tipos que requieren documento firmado (la verbal no lo exige). */
    public const SIGNATURE_REQUIRED_TYPES = ['written', 'severe'];

    /** Vigentes (no anuladas) con suspensión disciplinaria. */
    public function scopeWithSuspension(Builder $query): Builder
    {
        return $query->active()->where('suspension_days', '>', 0);
    }

    /** Vigentes escritas o graves que todavía no tienen el documento firmado adjunto. */
    public function scopeMissingSignedDocument(Builder $query): Builder
    {
        return $query->active()
            ->whereIn('type', self::SIGNATURE_REQUIRED_TYPES)
            ->where(fn (Builder $q) => $q->whereNull('document_path')->orWhere('document_path', ''));
    }

    /** Solo las anuladas. */
    public function scopeCancelled(Builder $query): Builder
    {
        return $query->whereNotNull('cancelled_at');
    }

    // =========================================================================
    // RELACIONES
    // =========================================================================

    /** Empleado amonestado. */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Usuario que emitió la amonestación. */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_id');
    }

    /** Días laborables efectivamente suspendidos (uno por deducción SUS-DIS). */
    public function suspensionDays(): HasMany
    {
        return $this->hasMany(WarningSuspensionDay::class)->orderBy('date');
    }

    /** Usuario que anuló la amonestación. */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    /** Indica si la amonestación fue anulada. */
    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Solo las vigentes (no anuladas).
     *
     * @param  Builder<Warning>  $query
     * @return Builder<Warning>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    /**
     * Motivo por el que no se puede eliminar, o null si se puede: lo que tuvo efecto (suspensión, documento
     * firmado) o ya está anulado se conserva como historial y se anula en vez de eliminarse.
     */
    public function deletionBlocker(): ?string
    {
        if ($this->isCancelled()) {
            return 'Está anulada: la anulación queda como historial.';
        }

        if ($this->hasSuspension()) {
            return 'Tiene una suspensión disciplinaria registrada: anularla en lugar de eliminarla.';
        }

        if (filled($this->document_path)) {
            return 'Tiene el documento firmado adjunto: anularla en lugar de eliminarla.';
        }

        return null;
    }

    /**
     * Anula la amonestación: exige el motivo, revierte la suspensión (deducciones y días) si no hay nómina de esas
     * fechas y guarda quién la anuló y cuándo. La amonestación se conserva como historial.
     *
     * @return array{success: bool, message: string}
     */
    public function cancel(string $reason, ?int $cancelledById = null): array
    {
        if ($this->isCancelled()) {
            return ['success' => false, 'message' => 'La amonestación ya está anulada.'];
        }

        if (blank(trim($reason))) {
            return ['success' => false, 'message' => 'Indicar el motivo de la anulación.'];
        }

        try {
            app(SuspensionService::class)->revert($this);
        } catch (ValidationException $e) {
            return ['success' => false, 'message' => collect($e->errors())->flatten()->implode(' ')];
        }

        $this->forceFill([
            'cancelled_at' => now(),
            'cancelled_by_id' => $cancelledById,
            'cancel_reason' => trim($reason),
        ])->save();

        return ['success' => true, 'message' => 'Amonestación anulada.'];
    }

    /**
     * Resumen de las amonestaciones vigentes del empleado en los últimos {@see self::HISTORY_MONTHS} meses,
     * para decidir la gravedad al emitir una nueva.
     *
     * @return array{total: int, by_type: array<string, int>, with_suspension: int, last_date: Carbon|null}
     */
    public static function recentSummaryFor(int $employeeId, ?int $ignoreId = null): array
    {
        $rows = static::query()
            ->active()
            ->where('employee_id', $employeeId)
            ->when($ignoreId, fn (Builder $q, int $id) => $q->whereKeyNot($id))
            ->where('issued_at', '>=', Carbon::today()->subMonths(self::HISTORY_MONTHS)->toDateString())
            ->get(['id', 'type', 'issued_at', 'suspension_days', 'suspension_start_date']);

        return [
            'total' => $rows->count(),
            'by_type' => $rows->countBy('type')->all(),
            'with_suspension' => $rows->filter(fn (Warning $w) => $w->hasSuspension())->count(),
            'last_date' => $rows->max('issued_at'),
        ];
    }

    /**
     * Texto de los antecedentes del empleado (para el formulario), o null si no tiene.
     */
    public static function describeRecentSummary(int $employeeId, ?int $ignoreId = null): ?string
    {
        $summary = static::recentSummaryFor($employeeId, $ignoreId);

        if ($summary['total'] === 0) {
            return null;
        }

        $parts = collect(static::getTypeOptions())
            ->filter(fn ($label, $type) => ($summary['by_type'][$type] ?? 0) > 0)
            ->map(fn ($label, $type) => $summary['by_type'][$type].' '.mb_strtolower($label))
            ->implode(', ');

        $text = $summary['total'].($summary['total'] === 1 ? ' amonestación' : ' amonestaciones')
            .' vigente'.($summary['total'] === 1 ? '' : 's').' en los últimos '.self::HISTORY_MONTHS." meses ({$parts})";

        if ($summary['with_suspension'] > 0) {
            $text .= ', '.$summary['with_suspension'].' con suspensión';
        }

        return $text.'. La última, el '.Carbon::parse($summary['last_date'])->format('d/m/Y').'.';
    }

    /** Indica si la amonestación lleva una suspensión disciplinaria. */
    public function hasSuspension(): bool
    {
        return $this->suspension_days > 0 && $this->suspension_start_date !== null;
    }

    /** Último día laborable suspendido (null si no hay suspensión aplicada). */
    public function getSuspensionEndDateAttribute(): ?Carbon
    {
        return $this->suspensionDays->last()?->date;
    }

    // =========================================================================
    // HELPERS ESTÁTICOS — TIPOS
    // =========================================================================

    /**
     * Retorna las opciones de tipo para selects.
     *
     * @return array<string, string>
     */
    public static function getTypeOptions(): array
    {
        return [
            'verbal' => 'Verbal',
            'written' => 'Escrita',
            'severe' => 'Grave',
        ];
    }

    /**
     * Retorna el label legible de un tipo.
     */
    public static function getTypeLabel(string $type): string
    {
        return self::getTypeOptions()[$type] ?? 'Desconocido';
    }

    /**
     * Retorna el color semántico Filament para un tipo.
     */
    public static function getTypeColor(string $type): string
    {
        return match ($type) {
            'verbal' => 'warning',
            'written' => 'danger',
            'severe' => 'danger',
            default => 'gray',
        };
    }

    /**
     * Retorna el icono heroicon para un tipo.
     */
    public static function getTypeIcon(string $type): string
    {
        return match ($type) {
            'verbal' => 'heroicon-o-chat-bubble-left-ellipsis',
            'written' => 'heroicon-o-document-text',
            'severe' => 'heroicon-o-exclamation-triangle',
            default => 'heroicon-o-question-mark-circle',
        };
    }

    // =========================================================================
    // HELPERS ESTÁTICOS — MOTIVOS
    // =========================================================================

    /**
     * Retorna las opciones de motivo predefinidas para selects.
     *
     * @return array<string, string>
     */
    public static function getReasonOptions(): array
    {
        return [
            'tardanza' => 'Tardanza reiterada',
            'ausencia' => 'Ausencia injustificada',
            'incumplimiento' => 'Incumplimiento de normas',
            'conducta' => 'Conducta inapropiada',
            'negligencia' => 'Negligencia en el trabajo',
            'uso_indebido' => 'Uso indebido de recursos',
            'desobediencia' => 'Desobediencia a superiores',
            'conflicto' => 'Conflicto con compañeros',
            'rendimiento' => 'Bajo rendimiento',
            'otro' => 'Otro',
        ];
    }

    /**
     * Retorna el label legible de un motivo.
     */
    public static function getReasonLabel(string $reason): string
    {
        return self::getReasonOptions()[$reason] ?? $reason;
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
            'type' => 'Tipo',
            'reason' => 'Motivo',
            'description' => 'Descripción',
            'issued_at' => 'Fecha de emisión',
            'suspension_start_date' => 'Inicio de suspensión',
            'suspension_days' => 'Días de suspensión',
            'suspension_summary_done' => 'Sumario instruido',
            'notes' => 'Notas',
            'document_path' => 'Documento firmado',
            'cancel_reason' => 'Motivo de la anulación',
            'cancelled_by_id' => 'Anulada por',
            'cancelled_at' => 'Anulada el',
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
            'type' => static::getTypeLabel($value),
            'reason' => static::getReasonLabel($value),
            'issued_at',
            'suspension_start_date' => Carbon::parse($value)->format('d/m/Y'),
            'cancelled_at' => Carbon::parse($value)->format('d/m/Y H:i'),
            'cancelled_by_id' => User::find($value)?->name ?? "ID {$value}",
            'suspension_summary_done' => $value ? 'Sí' : 'No',
            'document_path' => basename((string) $value),
            'description',
            'notes' => Str::limit((string) $value, 120),
            default => (string) $value,
        };
    }
}
