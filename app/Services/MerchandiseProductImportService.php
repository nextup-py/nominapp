<?php

namespace App\Services;

use App\Imports\MerchandiseRowsReader;
use App\Models\MerchandiseProduct;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Importación del catálogo de productos desde Excel (código, producto, descripción, precio).
 *
 * `preview()` lee y clasifica cada fila (alta, cambio, sin cambios o error) sin guardar; `import()` vuelve a leer el
 * archivo y aplica solo lo válido: nunca confía en lo que viajó por el navegador. El producto se identifica por código.
 */
class MerchandiseProductImportService
{
    public const ACTION_CREATE = 'create';

    public const ACTION_UPDATE = 'update';

    public const ACTION_SAME = 'same';

    public const ACTION_ERROR = 'error';

    /**
     * Clasifica las filas del archivo.
     *
     * @return list<array{row: int, code: string, name: string, description: string|null, price: float|null, action: string, changes: list<string>, errors: list<string>}>
     */
    public function preview(string $path): array
    {
        $sheet = Excel::toCollection(new MerchandiseRowsReader, $path)->first() ?? collect();
        $numbers = app(MerchandiseImportService::class);

        $rows = [];
        $seen = [];

        foreach ($sheet as $index => $cells) {
            $code = trim((string) ($cells[0] ?? ''));
            $name = trim((string) ($cells[1] ?? ''));
            $description = trim((string) ($cells[2] ?? ''));
            $rawPrice = $cells[3] ?? null;

            if ($code === '' && $name === '' && ($rawPrice === null || $rawPrice === '')) {
                continue;
            }

            $price = $numbers->number($rawPrice);
            $errors = [];

            if ($code === '') {
                $errors[] = 'Falta el código.';
            } elseif (mb_strlen($code) > 50) {
                $errors[] = 'El código supera los 50 caracteres.';
            } elseif (isset($seen[mb_strtolower($code)])) {
                $errors[] = "El código se repite en la fila {$seen[mb_strtolower($code)]}.";
            }

            if ($code !== '') {
                $seen[mb_strtolower($code)] ??= $index + 2;
            }

            if ($name === '') {
                $errors[] = 'Falta el nombre del producto.';
            } elseif (mb_strlen($name) > 255) {
                $errors[] = 'El nombre supera los 255 caracteres.';
            }

            if ($price === null || $price <= 0) {
                $errors[] = 'El precio debe ser mayor a cero.';
            }

            $rows[] = [
                'row' => $index + 2,
                'code' => $code,
                'name' => $name,
                'description' => $description !== '' ? $description : null,
                'price' => $price,
                'action' => self::ACTION_ERROR,
                'changes' => [],
                'errors' => $errors,
            ];
        }

        return $this->classify($rows);
    }

    /**
     * Aplica altas y cambios válidos en una transacción.
     *
     * @return array{created: int, updated: int, unchanged: int, errors: int}
     */
    public function import(string $path): array
    {
        $rows = $this->preview($path);
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => 0];

        DB::transaction(function () use ($rows, &$result): void {
            foreach ($rows as $row) {
                match ($row['action']) {
                    self::ACTION_CREATE => $this->create($row, $result),
                    self::ACTION_UPDATE => $this->update($row, $result),
                    self::ACTION_SAME => $result['unchanged']++,
                    default => $result['errors']++,
                };
            }
        });

        return $result;
    }

    /**
     * Marca cada fila válida como alta, cambio o sin cambios comparando con el catálogo (una consulta).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function classify(array $rows): array
    {
        $codes = array_values(array_filter(array_column($rows, 'code')));
        $existing = MerchandiseProduct::query()->whereIn('code', $codes)->get()->keyBy(fn ($p) => mb_strtolower($p->code));

        foreach ($rows as &$row) {
            if ($row['errors'] !== []) {
                continue;
            }

            $product = $existing->get(mb_strtolower($row['code']));

            if (! $product) {
                $row['action'] = self::ACTION_CREATE;

                continue;
            }

            $changes = [];

            if ($product->name !== $row['name']) {
                $changes[] = "Nombre: {$product->name} → {$row['name']}";
            }

            if ((float) $product->price !== (float) $row['price']) {
                $changes[] = 'Precio: Gs. '.number_format((float) $product->price, 0, ',', '.').' → Gs. '.number_format((float) $row['price'], 0, ',', '.');
            }

            if ($row['description'] !== null && $product->description !== $row['description']) {
                $changes[] = 'Descripción actualizada';
            }

            if (! $product->is_active) {
                $changes[] = 'Se reactiva';
            }

            $row['changes'] = $changes;
            $row['action'] = $changes === [] ? self::ACTION_SAME : self::ACTION_UPDATE;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $result
     */
    private function create(array $row, array &$result): void
    {
        MerchandiseProduct::create([
            'code' => $row['code'],
            'name' => $row['name'],
            'description' => $row['description'],
            'price' => $row['price'],
            'is_active' => true,
        ]);

        $result['created']++;
    }

    /**
     * Actualiza por código; una descripción vacía en el archivo no borra la existente.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $result
     */
    private function update(array $row, array &$result): void
    {
        $product = MerchandiseProduct::query()->where('code', $row['code'])->first();

        if (! $product) {
            return;
        }

        $product->fill([
            'name' => $row['name'],
            'price' => $row['price'],
            'description' => $row['description'] ?? $product->description,
            'is_active' => true,
        ])->save();

        $result['updated']++;
    }
}
