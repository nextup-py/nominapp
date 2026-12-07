<?php

namespace App\Models\Concerns;

use App\Support\BlockerSummary;
use DomainException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Protege un catálogo de conceptos de nómina (deducciones, percepciones) que se asigna a empleados: se elimina solo si
 * nunca se usó y no se desactiva mientras haya asignaciones vigentes o futuras. Para dejar de usarlo sin perder el
 * historial, primero se quita a los empleados y después se desactiva.
 *
 * El modelo define `assignments()`, `entityLabel()` y, si hace falta, `extraDeletionBlockers()` y
 * `extraDeactivationBlockers()` (por ejemplo, las deducciones de sistema).
 */
trait GuardsCatalogUse
{
    /** Registra la red de seguridad a nivel de modelo. */
    protected static function bootGuardsCatalogUse(): void
    {
        static::updating(function ($catalog): void {
            if ($catalog->isDirty('is_active') && ! $catalog->is_active && $catalog->deactivationBlockers() !== []) {
                throw new DomainException("No se puede desactivar {$catalog->entityLabel()}: {$catalog->deactivationBlockersSummary()}.");
            }
        });

        static::deleting(function ($catalog): void {
            if ($catalog->deletionBlockers() !== []) {
                throw new DomainException("No se puede eliminar {$catalog->entityLabel()}: {$catalog->deletionBlockersSummary()}.");
            }
        });
    }

    /** Asignaciones del concepto a empleados (vigentes, futuras y finalizadas). */
    abstract public function assignments(): HasMany;

    /** Nombre con artículo para los mensajes: «la deducción», «la percepción». */
    abstract public function entityLabel(): string;

    /**
     * Motivos propios del modelo que impiden eliminarlo.
     *
     * @return array<string, int>
     */
    protected function extraDeletionBlockers(): array
    {
        return [];
    }

    /**
     * Motivos propios del modelo que impiden desactivarlo.
     *
     * @return array<string, int>
     */
    protected function extraDeactivationBlockers(): array
    {
        return [];
    }

    /** Asignaciones que siguen rigiendo hoy o empiezan más adelante (sin fin o con fin desde hoy). */
    public function currentAssignmentsCount(): int
    {
        return $this->assignments()
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', Carbon::today()->toDateString()))
            ->count();
    }

    /** Todas las asignaciones, incluido el historial ya finalizado. */
    public function totalAssignmentsCount(): int
    {
        return $this->assignments()->count();
    }

    /**
     * Motivos que impiden eliminar: cualquier asignación (el historial de nómina se perdería) o los propios del modelo.
     *
     * @return array<string, int>
     */
    public function deletionBlockers(): array
    {
        return array_filter([
            'asignación a empleados (vigente o finalizada)|asignaciones a empleados (vigentes o finalizadas)' => $this->totalAssignmentsCount(),
            ...$this->extraDeletionBlockers(),
        ]);
    }

    /**
     * Motivos que impiden desactivar: asignaciones vigentes o futuras o los propios del modelo.
     *
     * @return array<string, int>
     */
    public function deactivationBlockers(): array
    {
        return array_filter([
            'asignación a empleados vigente o futura|asignaciones a empleados vigentes o futuras' => $this->currentAssignmentsCount(),
            ...$this->extraDeactivationBlockers(),
        ]);
    }

    /** Texto legible de {@see self::deactivationBlockers()}. */
    public function deactivationBlockersSummary(): string
    {
        return 'tiene '.BlockerSummary::format($this->deactivationBlockers()).'. Quitarla primero a los empleados con «Remover de Todos»';
    }

    /** Texto legible de {@see self::deletionBlockers()}; con solo historial, sugiere desactivar. */
    public function deletionBlockersSummary(): string
    {
        $text = 'tiene '.BlockerSummary::format($this->deletionBlockers());

        return $this->deactivationBlockers() === []
            ? "{$text}. Eliminarla borraría ese historial: para dejar de usarla, desactivarla"
            : "{$text}. Quitarla primero a los empleados y, para dejar de usarla, desactivarla";
    }

    /**
     * Si el código ya no se puede cambiar: lo referencian asignaciones, recibos o la configuración de nómina.
     */
    public function isCodeLocked(): bool
    {
        return $this->exists && ($this->totalAssignmentsCount() > 0 || $this->extraCodeLockReasons() !== []);
    }

    /**
     * Motivos propios del modelo por los que el código queda fijo.
     *
     * @return array<int, string>
     */
    protected function extraCodeLockReasons(): array
    {
        return [];
    }

    /** Explicación para el campo Código cuando está bloqueado. */
    public function codeLockReason(): string
    {
        $reasons = $this->extraCodeLockReasons();

        if ($this->totalAssignmentsCount() > 0) {
            $reasons[] = 'ya está asignado a empleados';
        }

        return 'El código no se puede cambiar: '.implode(' y ', $reasons).'.';
    }
}
