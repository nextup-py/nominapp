<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Producto del catálogo de retiros de mercadería. Al armar un retiro se elige de acá y el ítem guarda su propia
 * copia de código, nombre y precio: cambiar o desactivar el producto no altera lo ya retirado.
 */
class MerchandiseProduct extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** @var array<int, string> */
    protected array $auditInclude = ['code', 'name', 'description', 'price', 'is_active'];

    protected $fillable = ['code', 'name', 'description', 'price', 'is_active'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /** Red de seguridad: un producto ya retirado se desactiva, no se elimina. */
    protected static function booted(): void
    {
        static::saving(function (MerchandiseProduct $product): void {
            $product->code = trim((string) $product->code);
        });

        static::deleting(function (MerchandiseProduct $product): void {
            if ($blocker = $product->deletionBlocker()) {
                throw new \DomainException($blocker);
            }
        });
    }

    /** Ítems de retiros armados con este producto. */
    public function items(): HasMany
    {
        return $this->hasMany(MerchandiseWithdrawalItem::class, 'merchandise_product_id');
    }

    /** Motivo por el que no se puede eliminar, o null si nunca se retiró. */
    public function deletionBlocker(): ?string
    {
        $count = $this->items()->count();

        return $count > 0
            ? "El producto figura en {$count} ".($count === 1 ? 'ítem de retiro' : 'ítems de retiros').'; desactivarlo en vez de eliminarlo.'
            : null;
    }

    /** Solo los productos activos. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Texto de la opción en selectores: «código · nombre (Gs. precio)». */
    public function optionLabel(): string
    {
        return "{$this->code} · {$this->name} (Gs. ".number_format((float) $this->price, 0, ',', '.').')';
    }

    /**
     * Formatea los campos del historial de cambios.
     *
     * @param  mixed  $auditRecord
     */
    public function formatAuditFieldsForPresentation(string $column, mixed $auditRecord): HtmlString
    {
        $values = $auditRecord->{$column} ?? [];

        if (empty($values)) {
            return new HtmlString('<span class="text-gray-400 text-xs">—</span>');
        }

        $labels = ['code' => 'Código', 'name' => 'Producto', 'description' => 'Descripción', 'price' => 'Precio', 'is_active' => 'Estado'];
        $html = '<ul class="space-y-0.5 text-sm">';

        foreach ($values as $key => $value) {
            $formatted = match ($key) {
                'price' => 'Gs. '.number_format((float) $value, 0, ',', '.'),
                'is_active' => $value ? 'Activo' : 'Inactivo',
                'description' => Str::limit((string) $value, 120),
                default => (string) $value,
            };
            $html .= '<li><span class="text-gray-500">'.($labels[$key] ?? Str::headline($key)).':</span> <span class="font-medium">'.e($formatted).'</span></li>';
        }

        return new HtmlString($html.'</ul>');
    }
}
