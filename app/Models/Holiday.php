<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/** Feriado: fecha en que no se trabaja, para todas las sucursales o solo para algunas. */
class Holiday extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** @var array<int, string> Campos auditados en el historial de cambios. */
    protected array $auditInclude = ['date', 'name', 'type', 'branch_ids'];

    // Campos asignables
    protected $fillable = [
        'date',
        'name',
        'type',
        'branch_ids',
    ];

    public const TYPE_FIXED = 'national_fixed';

    public const TYPE_MOVING = 'national_moving';

    public const TYPE_NON_WORKING = 'non_working';

    /**
     * Tipos de feriado para formularios.
     *
     * @return array<string, string>
     */
    public static function getTypeOptions(): array
    {
        return [
            self::TYPE_FIXED => 'Nacional fijo (misma fecha cada año)',
            self::TYPE_MOVING => 'Nacional móvil (cambia cada año)',
            self::TYPE_NON_WORKING => 'Día no laborable o puente',
        ];
    }

    /**
     * Etiquetas cortas de los tipos para badges.
     *
     * @return array<string, string>
     */
    public static function getTypeLabels(): array
    {
        return [self::TYPE_FIXED => 'Fijo', self::TYPE_MOVING => 'Móvil', self::TYPE_NON_WORKING => 'No laborable'];
    }

    /**
     * Colores de los tipos para badges.
     *
     * @return array<string, string>
     */
    public static function getTypeColors(): array
    {
        return [self::TYPE_FIXED => 'primary', self::TYPE_MOVING => 'warning', self::TYPE_NON_WORKING => 'info'];
    }

    // Casts para atributos
    protected $casts = [
        'date' => 'date',
        'branch_ids' => 'array',
    ];

    /** Normaliza las sucursales: ids enteros únicos; vacío = aplica a todas (null). */
    public function setBranchIdsAttribute(mixed $value): void
    {
        $ids = collect(is_string($value) ? json_decode($value, true) : $value)
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->attributes['branch_ids'] = $ids === [] ? null : json_encode($ids);
    }

    /** Limita a los feriados que aplican a la sucursal (sin sucursales = todas); sin sucursal no filtra. */
    public function scopeAppliesToBranch(Builder $query, ?int $branchId): Builder
    {
        if ($branchId === null) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('branch_ids')->orWhereJsonContains('branch_ids', $branchId));
    }

    /** Indica si el feriado aplica a la sucursal (sin sucursales elegidas aplica a todas). */
    public function appliesToBranch(?int $branchId): bool
    {
        return empty($this->branch_ids) || $branchId === null || in_array($branchId, array_map('intval', $this->branch_ids), true);
    }

    /** Texto de las sucursales a las que aplica («Todas las sucursales» si no se eligió ninguna). */
    public function branchesLabel(): string
    {
        if (empty($this->branch_ids)) {
            return 'Todas las sucursales';
        }

        return Branch::query()->whereIn('id', $this->branch_ids)->orderBy('name')->pluck('name')->implode(', ');
    }

    /**
     * Fechas (Y-m-d) con feriado dentro de un rango, para la sucursal indicada.
     *
     * @return array<int, string>
     */
    public static function datesBetween(\DateTimeInterface|string $from, \DateTimeInterface|string $to, ?int $branchId = null): array
    {
        return static::query()
            ->whereBetween('date', [$from, $to])
            ->appliesToBranch($branchId)
            ->pluck('date')
            ->map(fn ($date) => $date->format('Y-m-d'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Verificar si una fecha es feriado
     */
    public static function isHoliday(\DateTimeInterface|string $date, ?int $branchId = null): bool
    {
        return static::where('date', $date)->appliesToBranch($branchId)->exists();
    }

    /**
     * Obtener feriado por fecha
     *
     * @return Holiday|null
     */
    public static function forDate(\DateTimeInterface|string $date, ?int $branchId = null)
    {
        return static::where('date', $date)->appliesToBranch($branchId)->first();
    }

    /**
     * Feriado de esa fecha que ya cubre alguna de las sucursales indicadas (`null`/vacío = todas). Una sucursal tiene a
     * lo sumo un feriado por día: dos feriados el mismo día chocan si alguno rige en todas las sucursales o si
     * comparten alguna.
     *
     * @param  array<int, int|string>|null  $branchIds
     */
    public static function conflictFor(\DateTimeInterface|string $date, ?array $branchIds, ?int $ignoreId = null): ?self
    {
        $ids = collect($branchIds)->filter(fn ($id) => filled($id))->map(fn ($id) => (int) $id)->all();

        return static::query()
            ->whereDate('date', $date)
            ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->get()
            ->first(fn (self $other): bool => $ids === [] || empty($other->branch_ids) || array_intersect($ids, array_map('intval', $other->branch_ids)) !== []);
    }

    /** Etiquetas de los campos auditados. */
    public static function auditFieldLabels(): array
    {
        return ['date' => 'Fecha', 'name' => 'Nombre', 'type' => 'Tipo', 'branch_ids' => 'Sucursales'];
    }

    /**
     * Describe en texto los valores de un evento de auditoría (fecha, nombre, tipo y sucursales).
     *
     * @param  array<string, mixed>  $values
     */
    public static function describeAuditValues(array $values): string
    {
        $parts = [];

        foreach (self::auditFieldLabels() as $field => $label) {
            if (! array_key_exists($field, $values)) {
                continue;
            }

            $value = $values[$field];

            $text = match ($field) {
                'type' => self::getTypeLabels()[$value] ?? (string) $value,
                'branch_ids' => empty($value) ? 'Todas las sucursales' : Branch::query()->whereIn('id', is_string($value) ? (json_decode($value, true) ?? []) : $value)->orderBy('name')->pluck('name')->implode(', '),
                'date' => substr((string) $value, 0, 10),
                default => (string) $value,
            };

            $parts[] = "{$label}: {$text}";
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }
}
