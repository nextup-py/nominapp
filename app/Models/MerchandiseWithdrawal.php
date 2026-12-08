<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Retiro de mercadería a crédito otorgado a un empleado.
 *
 * Ciclo de vida: pending → approve()  → approved → [todas las cuotas pagadas] → paid (auto, terminal)
 *               pending → reject()   → rejected (terminal)
 *               approved → cancel()  → cancelled (solo si ninguna cuota fue pagada)
 *
 * Múltiples retiros activos por empleado están permitidos.
 */
class MerchandiseWithdrawal extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** @var array<int, string> Campos auditados en el historial de cambios. */
    protected array $auditInclude = [
        'status',
        'approved_by_id',
        'approved_at',
        'rejected_at',
        'rejected_by_id',
        'notes',
        'cancel_reason',
        'cancelled_by_id',
        'cancelled_at',
        'signed_path',
        'signed_uploaded_by_id',
        'signed_uploaded_at',
        'first_due_date',
        'installment_interval',
    ];

    protected $fillable = [
        'signed_path',
        'signed_uploaded_by_id',
        'signed_uploaded_at',
        'cancel_reason',
        'cancelled_by_id',
        'cancelled_at',
        'employee_id',
        'total_amount',
        'installments_count',
        'installment_amount',
        'first_installment_days',
        'first_due_date',
        'installment_interval',
        'outstanding_balance',
        'status',
        'notes',
        'approved_at',
        'approved_by_id',
        'rejected_at',
        'rejected_by_id',
    ];

    protected function casts(): array
    {
        return [
            'cancelled_at' => 'datetime',
            'signed_uploaded_at' => 'datetime',
            'total_amount' => 'decimal:2',
            'installment_amount' => 'decimal:2',
            'outstanding_balance' => 'decimal:2',
            'approved_at' => 'date',
            'rejected_at' => 'date',
            'first_due_date' => 'date',
        ];
    }

    // =========================================================================
    // RELACIONES
    // =========================================================================

    /** Empleado al que se otorgó el retiro. */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Usuario que canceló el registro. */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    /** Usuario que aprobó el retiro. */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    /** Usuario que rechazó el retiro. */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by_id');
    }

    /** Ítems (productos) del retiro. */
    public function items(): HasMany
    {
        return $this->hasMany(MerchandiseWithdrawalItem::class)->orderBy('id');
    }

    /** Cuotas del retiro ordenadas por número. */
    public function installments(): HasMany
    {
        return $this->hasMany(MerchandiseWithdrawalInstallment::class)->orderBy('installment_number');
    }

    // =========================================================================
    // HELPERS ESTÁTICOS — ESTADOS
    // =========================================================================

    /**
     * Retorna el label legible de un estado.
     */
    public static function getStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'Pendiente',
            'approved' => 'Aprobado',
            'paid' => 'Pagado',
            'cancelled' => 'Cancelado',
            'rejected' => 'Rechazado',
            default => 'Desconocido',
        };
    }

    /**
     * Retorna el color semántico Filament para un estado.
     */
    public static function getStatusColor(string $status): string
    {
        return match ($status) {
            'pending' => 'warning',
            'approved' => 'info',
            'paid' => 'success',
            'cancelled' => 'gray',
            'rejected' => 'danger',
            default => 'gray',
        };
    }

    /**
     * Retorna el icono heroicon para un estado.
     */
    public static function getStatusIcon(string $status): string
    {
        return match ($status) {
            'pending' => 'heroicon-o-clock',
            'approved' => 'heroicon-o-check-badge',
            'paid' => 'heroicon-o-check-circle',
            'cancelled' => 'heroicon-o-minus-circle',
            'rejected' => 'heroicon-o-x-circle',
            default => 'heroicon-o-question-mark-circle',
        };
    }

    /**
     * Retorna las opciones de estado para selects Filament.
     *
     * @return array<string, string>
     */
    public static function getStatusOptions(): array
    {
        return [
            'pending' => 'Pendiente',
            'approved' => 'Aprobado',
            'paid' => 'Pagado',
            'cancelled' => 'Cancelado',
            'rejected' => 'Rechazado',
        ];
    }

    // =========================================================================
    // VERIFICADORES DE ESTADO
    // =========================================================================

    /** Red de seguridad: un registro que ya tuvo efecto financiero no se elimina. */
    protected static function booted(): void
    {
        static::deleting(function (MerchandiseWithdrawal $record): void {
            if ($blocker = $record->deletionBlocker()) {
                throw new \DomainException($blocker);
            }
        });

        static::deleted(function (MerchandiseWithdrawal $record): void {
            if ($record->signed_path) {
                Storage::disk(self::SIGNED_DISK)->delete($record->signed_path);
            }
        });
    }

    /** Cuotas el mismo día de cada mes (el día 31 pasa al último día de los meses cortos). */
    public const INTERVAL_MONTHLY = 'monthly';

    /** Una cuota cada 30 días corridos. */
    public const INTERVAL_THIRTY_DAYS = 'thirty_days';

    /** Una cuota cada 15 días corridos. */
    public const INTERVAL_BIWEEKLY = 'biweekly';

    /**
     * Opciones de separación entre cuotas.
     *
     * @return array<string, string>
     */
    public static function getIntervalOptions(): array
    {
        return [
            self::INTERVAL_MONTHLY => 'Mensual (mismo día de cada mes)',
            self::INTERVAL_THIRTY_DAYS => 'Cada 30 días',
            self::INTERVAL_BIWEEKLY => 'Quincenal (cada 15 días)',
        ];
    }

    /** Vencimiento de la cuota número `$number` (1 = la primera) según la separación elegida. */
    public static function dueDateFor(Carbon $first, int $number, string $interval): Carbon
    {
        $steps = max($number - 1, 0);

        return match ($interval) {
            self::INTERVAL_THIRTY_DAYS => $first->copy()->addDays(30 * $steps),
            self::INTERVAL_BIWEEKLY => $first->copy()->addDays(15 * $steps),
            default => $first->copy()->addMonthsNoOverflow($steps),
        };
    }

    /** Texto del primer vencimiento: la fecha elegida o los días desde la aprobación. */
    public function firstDueDescription(): string
    {
        if ($this->first_due_date) {
            return $this->first_due_date->format('d/m/Y');
        }

        return "{$this->first_installment_days} días desde la aprobación";
    }

    /** Disco privado donde se guarda el comprobante firmado. */
    public const SIGNED_DISK = 'local';

    /** Carpeta del comprobante firmado dentro del disco. */
    public const SIGNED_DIRECTORY = 'merchandise-signed';

    /** Indica si el retiro tiene el comprobante firmado adjunto. */
    public function hasSignedVoucher(): bool
    {
        return filled($this->signed_path);
    }

    /**
     * Guarda el comprobante firmado y borra el archivo anterior si lo reemplaza.
     *
     * Con la auditoría, `signed_path` registra cada reemplazo y quién lo hizo.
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

    /** Usuario que subió el comprobante firmado. */
    public function signedUploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_uploaded_by_id');
    }

    /**
     * Motivo por el que no se puede eliminar, o null si se puede.
     *
     * Solo pendiente, rechazado o cancelado sin cuotas descontadas. Aprobado o pagado se cancela o se conserva.
     */
    public function deletionBlocker(): ?string
    {
        if (! in_array($this->status, ['pending', 'rejected', 'cancelled'], true)) {
            return 'Solo se elimina un retiro pendiente, rechazado o cancelado; uno aprobado se cancela y uno pagado se conserva.';
        }

        if ((int) $this->paid_installments_count > 0) {
            return "Tiene {$this->paid_installments_count} cuota(s) ya descontada(s): se conserva como historial.";
        }

        return null;
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    // =========================================================================
    // ATRIBUTOS COMPUTADOS
    // =========================================================================

    /** Cantidad de cuotas pagadas. */
    public function getPaidInstallmentsCountAttribute(): int
    {
        return $this->installments()->where('status', 'paid')->count();
    }

    /** Cantidad de cuotas pendientes. */
    public function getPendingInstallmentsCountAttribute(): int
    {
        return $this->installments()->where('status', 'pending')->count();
    }

    /** Descripción del progreso: "X/Y cuotas". */
    public function getProgressDescriptionAttribute(): string
    {
        return "{$this->paid_installments_count}/{$this->installments_count} cuotas";
    }

    /** Porcentaje de avance del pago (0–100). */
    public function getProgressPercentageAttribute(): int
    {
        if ($this->installments_count === 0) {
            return 0;
        }

        return (int) round(($this->paid_installments_count / $this->installments_count) * 100);
    }

    /** Retorna el label del estado actual. */
    public function getStatusLabelAttribute(): string
    {
        return self::getStatusLabel($this->status);
    }

    // =========================================================================
    // ACCIONES PRINCIPALES
    // =========================================================================

    /**
     * Aprueba el retiro y genera el plan de cuotas.
     *
     * Valida:
     *  - Estado pending
     *  - Contrato activo del empleado
     *
     * @param  int  $approvedById  ID del usuario que aprueba.
     * @return array{success: bool, message: string}
     */
    public function approve(int $approvedById): array
    {
        if (! $this->isPending()) {
            return [
                'success' => false,
                'message' => 'Solo se pueden aprobar retiros en estado Pendiente.',
            ];
        }

        if (! $this->employee->activeContract) {
            return [
                'success' => false,
                'message' => 'El empleado no tiene un contrato activo.',
            ];
        }

        if ((float) $this->total_amount <= 0) {
            return [
                'success' => false,
                'message' => 'El monto total del retiro debe ser mayor a cero. Agregue productos primero.',
            ];
        }

        $installmentAmount = round((float) $this->total_amount / $this->installments_count, 2);
        $startDate = $this->first_due_date
            ? Carbon::parse($this->first_due_date)->max(now()->startOfDay())
            : now()->addDays($this->first_installment_days);

        DB::transaction(function () use ($approvedById, $installmentAmount, $startDate) {
            $this->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by_id' => $approvedById,
                'installment_amount' => $installmentAmount,
                'outstanding_balance' => $this->total_amount,
            ]);

            $this->generateInstallments($startDate, $installmentAmount);
        });

        $formattedDate = $startDate->format('d/m/Y');

        return [
            'success' => true,
            'message' => 'Retiro aprobado. Primera cuota de Gs. '.number_format($installmentAmount, 0, ',', '.')." programada para {$formattedDate}.",
        ];
    }

    /**
     * Rechaza la solicitud de retiro (solo desde estado pending).
     *
     * @param  int  $rejectedById  ID del usuario que rechaza.
     * @param  string|null  $reason  Motivo del rechazo.
     * @return array{success: bool, message: string}
     */
    public function reject(int $rejectedById, ?string $reason = null): array
    {
        if (! $this->isPending()) {
            return [
                'success' => false,
                'message' => 'Solo se pueden rechazar retiros en estado Pendiente.',
            ];
        }

        $notes = $this->notes;
        if ($reason) {
            $notes = $notes ? "{$notes}\n\nRechazo: {$reason}" : "Rechazo: {$reason}";
        }

        $this->update([
            'status' => 'rejected',
            'rejected_at' => now(),
            'rejected_by_id' => $rejectedById,
            'notes' => $notes,
        ]);

        return [
            'success' => true,
            'message' => 'El retiro ha sido rechazado.',
        ];
    }

    /**
     * Cancela un retiro aprobado. Solo posible si ninguna cuota fue pagada en nómina.
     *
     * @param  string|null  $reason  Motivo de cancelación (obligatorio).
     * @param  int|null  $cancelledById  Usuario que cancela.
     * @return array{success: bool, message: string}
     */
    public function cancel(?string $reason = null, ?int $cancelledById = null): array
    {
        if (! $this->isApproved()) {
            return [
                'success' => false,
                'message' => 'Solo se pueden cancelar retiros en estado Aprobado.',
            ];
        }

        $paidCount = $this->paid_installments_count;
        if ($paidCount > 0) {
            return [
                'success' => false,
                'message' => "No se puede cancelar: {$paidCount} cuota(s) ya fueron descontadas en nómina.",
            ];
        }

        $reason = trim((string) $reason);
        if ($reason === '') {
            return [
                'success' => false,
                'message' => 'Indicar el motivo de la cancelación.',
            ];
        }

        DB::transaction(function () use ($reason, $cancelledById) {
            $this->installments()->where('status', 'pending')->update(['status' => 'cancelled']);

            $this->update([
                'status' => 'cancelled',
                'outstanding_balance' => 0,
                'cancel_reason' => $reason,
                'cancelled_by_id' => $cancelledById,
                'cancelled_at' => now(),
            ]);
        });

        return [
            'success' => true,
            'message' => 'El retiro ha sido cancelado.',
        ];
    }

    /**
     * Verifica si todas las cuotas están pagadas y cierra el retiro.
     *
     * Llamado por MerchandiseInstallmentCalculator::markInstallmentsAsPaid().
     */
    public function checkIfPaid(): void
    {
        if ($this->isApproved() && $this->pending_installments_count === 0) {
            $this->update([
                'status' => 'paid',
                'outstanding_balance' => 0,
            ]);
        }
    }

    // =========================================================================
    // MÉTODOS DE PERÍODO Y FECHAS
    // =========================================================================

    /**
     * Calcula la fecha de inicio de la primera cuota según el tipo de nómina del empleado.
     */
    protected function calculateNextPayrollDate(): Carbon
    {
        $now = Carbon::now();
        $payrollType = $this->employee->activeContract?->payroll_type ?? 'monthly';

        return match ($payrollType) {
            'weekly' => $this->getNextMonday($now),
            'biweekly' => $this->getNextBiweeklyDate($now),
            default => $now->copy()->addMonth()->endOfMonth(),
        };
    }

    /** Retorna el próximo lunes desde una fecha dada. */
    protected function getNextMonday(Carbon $from): Carbon
    {
        $next = $from->copy();

        return $next->isMonday()
            ? $next->addWeek()->startOfDay()
            : $next->next(Carbon::MONDAY)->startOfDay();
    }

    /** Retorna la próxima fecha quincenal (día 16 o 1° del mes siguiente). */
    protected function getNextBiweeklyDate(Carbon $from): Carbon
    {
        $next = $from->copy();

        return $next->day < 16
            ? $next->day(16)->startOfDay()
            : $next->addMonth()->startOfMonth();
    }

    /**
     * Genera el plan de cuotas en partes iguales.
     *
     * La última cuota absorbe diferencias de redondeo.
     *
     * @param  Carbon  $startDate  Fecha de vencimiento de la primera cuota.
     * @param  float  $installmentAmount  Cuota base calculada.
     */
    protected function generateInstallments(Carbon $startDate, float $installmentAmount): void
    {
        $this->installments()->delete();

        $n = (int) $this->installments_count;
        $total = (float) $this->total_amount;
        $interval = $this->installment_interval ?: self::INTERVAL_MONTHLY;
        $paid = 0.0;

        for ($i = 1; $i <= $n; $i++) {
            $amount = ($i === $n)
                ? round($total - $paid, 2)  // Última cuota: absorbe redondeo
                : $installmentAmount;

            $paid += $amount;

            MerchandiseWithdrawalInstallment::create([
                'merchandise_withdrawal_id' => $this->id,
                'installment_number' => $i,
                'amount' => $amount,
                'due_date' => self::dueDateFor($startDate, $i, $interval),
                'status' => 'pending',
            ]);
        }
    }

    // =========================================================================
    // SCOPES
    // =========================================================================

    /**
     * Filtra retiros aprobados (en curso de cobro).
     *
     * @param  Builder  $query
     */
    public function scopeApproved($query): Builder
    {
        return $query->where('status', 'approved');
    }

    /**
     * Filtra retiros pendientes.
     *
     * @param  Builder  $query
     */
    public function scopePending($query): Builder
    {
        return $query->where('status', 'pending');
    }

    /**
     * Cantidad de retiros pendientes de aprobación (para badge de navegación).
     */
    public static function getPendingCount(): int
    {
        return static::where('status', 'pending')->count();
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
            'approved_by_id' => 'Aprobado por',
            'approved_at' => 'Fecha de aprobación',
            'rejected_at' => 'Fecha de rechazo',
            'rejected_by_id' => 'Rechazado por',
            'cancel_reason' => 'Motivo de cancelación',
            'cancelled_by_id' => 'Cancelado por',
            'cancelled_at' => 'Fecha de cancelación',
            'notes' => 'Notas',
            'signed_path' => 'Comprobante firmado',
            'signed_uploaded_by_id' => 'Comprobante subido por',
            'signed_uploaded_at' => 'Comprobante subido el',
            'first_due_date' => 'Primer vencimiento',
            'installment_interval' => 'Separación entre cuotas',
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
            'approved_by_id', 'rejected_by_id' => User::find($value)?->name ?? "ID {$value}",
            'approved_at', 'rejected_at' => Carbon::parse($value)->format('d/m/Y'),
            'notes' => Str::limit((string) $value, 120),
            'cancelled_by_id', 'signed_uploaded_by_id' => User::find($value)?->name ?? "ID {$value}",
            'signed_path' => basename((string) $value),
            'signed_uploaded_at' => Carbon::parse($value)->format('d/m/Y H:i'),
            'first_due_date' => Carbon::parse($value)->format('d/m/Y'),
            'installment_interval' => static::getIntervalOptions()[$value] ?? (string) $value,
            'cancelled_at' => Carbon::parse($value)->format('d/m/Y H:i'),
            'cancel_reason' => Str::limit((string) $value, 120),
            default => (string) $value,
        };
    }
}
