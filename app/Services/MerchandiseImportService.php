<?php

namespace App\Services;

use App\Imports\MerchandiseRowsReader;
use App\Models\Employee;
use App\Models\MerchandiseWithdrawal;
use App\Models\MerchandiseWithdrawalItem;
use App\Settings\PayrollSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Importación de retiros de mercadería desde Excel: una fila por producto, agrupadas por «Nº de retiro» y CI.
 *
 * `preview()` lee y valida sin guardar nada; `import()` vuelve a leer el archivo (nunca confía en lo que viajó por
 * el navegador) y crea en estado Pendiente solo los grupos sin errores. Las cuotas se generan al aprobar.
 */
class MerchandiseImportService
{
    /**
     * Lee el archivo y arma los retiros con sus errores y avisos.
     *
     * @return list<array{key: string, number: string, ci: string, employee_id: int|null, employee: string, rows: list<int>, items: list<array{code: string, name: string, price: float, quantity: int, subtotal: float}>, total: float, installments: int, first_due_date: string|null, notes: string, errors: list<string>, warnings: list<string>}>
     */
    public function preview(string $path): array
    {
        $settings = app(PayrollSettings::class);
        $sheet = Excel::toCollection(new MerchandiseRowsReader, $path)->first() ?? collect();

        $groups = [];

        foreach ($sheet as $index => $row) {
            $rowNumber = $index + 2;
            $number = trim((string) ($row[0] ?? ''));
            $ci = preg_replace('/\D/', '', (string) ($row[1] ?? ''));
            $name = trim((string) ($row[3] ?? ''));

            if ($number === '' && $ci === '' && $name === '') {
                continue;
            }

            $key = $number.'|'.$ci;
            $groups[$key] ??= ['key' => $key, 'number' => $number, 'ci' => $ci, 'rows' => [], 'raw' => []];
            $groups[$key]['rows'][] = $rowNumber;
            $groups[$key]['raw'][] = ['row' => $rowNumber, 'cells' => $row];
        }

        return array_values(array_map(fn (array $group) => $this->build($group, $settings), $groups));
    }

    /**
     * Crea los retiros válidos en estado Pendiente.
     *
     * @param  list<string>  $includeDuplicates  Claves de grupos con posible duplicado que se quieren importar igual.
     * @return array{created: int, skipped: int, items: int}
     */
    public function import(string $path, array $includeDuplicates = []): array
    {
        $created = 0;
        $skipped = 0;
        $items = 0;

        DB::transaction(function () use ($path, $includeDuplicates, &$created, &$skipped, &$items) {
            foreach ($this->preview($path) as $group) {
                if ($group['errors'] !== [] || ($group['warnings'] !== [] && ! in_array($group['key'], $includeDuplicates, true))) {
                    $skipped++;

                    continue;
                }

                $withdrawal = MerchandiseWithdrawal::create([
                    'employee_id' => $group['employee_id'],
                    'installments_count' => $group['installments'],
                    'first_installment_days' => app(PayrollSettings::class)->merchandise_first_installment_days,
                    'first_due_date' => $group['first_due_date'],
                    'total_amount' => $group['total'],
                    'status' => 'pending',
                    'notes' => $group['notes'] !== '' ? $group['notes'] : null,
                ]);

                foreach ($group['items'] as $item) {
                    MerchandiseWithdrawalItem::create([
                        'merchandise_withdrawal_id' => $withdrawal->id,
                        'code' => $item['code'] !== '' ? $item['code'] : null,
                        'name' => $item['name'],
                        'price' => $item['price'],
                        'quantity' => $item['quantity'],
                        'subtotal' => $item['subtotal'],
                    ]);
                    $items++;
                }

                $created++;
            }
        });

        return ['created' => $created, 'skipped' => $skipped, 'items' => $items];
    }

    /**
     * Valida un grupo de filas y lo convierte en un retiro de la vista previa.
     *
     * @param  array{key: string, number: string, ci: string, rows: list<int>, raw: list<array{row: int, cells: mixed}>}  $group
     * @return array<string, mixed>
     */
    private function build(array $group, PayrollSettings $settings): array
    {
        $errors = [];
        $items = [];
        $installments = [];
        $dates = [];
        $notes = [];

        foreach ($group['raw'] as $entry) {
            $cells = $entry['cells'];
            $row = $entry['row'];
            $name = trim((string) ($cells[3] ?? ''));
            $price = $this->number($cells[4] ?? null);
            $quantity = $this->number($cells[5] ?? null);

            if ($name === '') {
                $errors[] = "Fila {$row}: falta el producto.";

                continue;
            }

            if ($price === null || $price <= 0) {
                $errors[] = "Fila {$row}: precio inválido.";

                continue;
            }

            if ($quantity === null || $quantity < 1 || floor($quantity) !== $quantity) {
                $errors[] = "Fila {$row}: la cantidad debe ser un número entero mayor a cero.";

                continue;
            }

            $items[] = [
                'code' => trim((string) ($cells[2] ?? '')),
                'name' => $name,
                'price' => $price,
                'quantity' => (int) $quantity,
                'subtotal' => round($price * $quantity, 2),
            ];

            $installments[] = $this->number($cells[6] ?? null);
            $dates[] = trim((string) ($cells[7] ?? ''));
            $notes[] = trim((string) ($cells[8] ?? ''));
        }

        $employee = null;

        if ($group['number'] === '') {
            $errors[] = 'Falta el número de retiro.';
        }

        if ($group['ci'] === '') {
            $errors[] = 'Falta la CI.';
        } else {
            $employee = Employee::with('activeContract')->where('ci', $group['ci'])->where('status', 'active')->first();

            if (! $employee) {
                $errors[] = "No hay un empleado activo con la CI {$group['ci']}.";
            } elseif (! $employee->activeContract) {
                $errors[] = 'El empleado no tiene un contrato activo.';
            }
        }

        $count = $this->consistent($installments, $errors, 'cuotas distintas entre los productos del mismo retiro');
        $count = $count !== null ? (int) $count : null;

        if ($count === null || $count < 1) {
            $errors[] = 'La cantidad de cuotas es obligatoria y debe ser mayor a cero.';
        } elseif ($count > $settings->merchandise_max_installments) {
            $errors[] = "Las cuotas ({$count}) superan el máximo configurado ({$settings->merchandise_max_installments}).";
        }

        $firstDue = null;
        $rawDate = $this->consistent($dates, $errors, 'fechas de primera cuota distintas entre los productos del mismo retiro');

        if ($rawDate !== null && $rawDate !== '') {
            $firstDue = $this->date($rawDate);

            if (! $firstDue) {
                $errors[] = "La fecha de primera cuota «{$rawDate}» no es válida (usar dd/mm/aaaa).";
            } elseif ($firstDue->lt(Carbon::today())) {
                $errors[] = 'La fecha de primera cuota ya pasó ('.$firstDue->format('d/m/Y').'); corregirla en el archivo.';
            }
        }

        $total = round(array_sum(array_column($items, 'subtotal')), 2);
        $max = (float) $settings->merchandise_max_amount;

        if ($max > 0 && $total > $max) {
            $errors[] = 'El total (Gs. '.number_format($total, 0, ',', '.').') supera el máximo por retiro (Gs. '.number_format($max, 0, ',', '.').').';
        }

        $warnings = [];

        if ($employee && $total > 0) {
            $duplicate = MerchandiseWithdrawal::where('employee_id', $employee->id)
                ->whereIn('status', ['pending', 'approved'])
                ->where('total_amount', $total)
                ->exists();

            if ($duplicate) {
                $warnings[] = 'Ya hay un retiro pendiente o aprobado del mismo empleado por el mismo total: posible duplicado.';
            }
        }

        return [
            'key' => $group['key'],
            'number' => $group['number'],
            'ci' => $group['ci'],
            'employee_id' => $employee?->id,
            'employee' => $employee?->full_name ?? '',
            'rows' => $group['rows'],
            'items' => $items,
            'total' => $total,
            'installments' => $count ?? 0,
            'first_due_date' => $firstDue?->toDateString(),
            'notes' => implode(' | ', array_unique(array_filter($notes))),
            'errors' => array_values(array_unique($errors)),
            'warnings' => $warnings,
        ];
    }

    /**
     * Devuelve el valor común de las filas de un retiro; si no coinciden agrega el error y devuelve el primero.
     *
     * @param  list<mixed>  $values
     * @param  list<string>  $errors
     */
    private function consistent(array $values, array &$errors, string $message): mixed
    {
        $unique = array_values(array_unique(array_filter($values, fn ($v) => $v !== null && $v !== ''), SORT_REGULAR));

        if (count($unique) > 1) {
            $errors[] = ucfirst($message).'.';
        }

        return $unique[0] ?? null;
    }

    /** Convierte una celda a número aceptando «1.250.000», «1250000» y «1.250,50». */
    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = preg_replace('/[^\d.,-]/', '', (string) $value);

        if ($text === '' || $text === null) {
            return null;
        }

        $thousands = preg_match('/^-?\d{1,3}(\.\d{3})+$/', $text) === 1;
        $text = str_contains($text, ',') || $thousands ? str_replace(['.', ','], ['', '.'], $text) : $text;

        return is_numeric($text) ? (float) $text : null;
    }

    /** Convierte una celda de fecha: número de serie de Excel, dd/mm/aaaa o aaaa-mm-dd. */
    private function date(string $value): ?Carbon
    {
        try {
            if (is_numeric($value) && (float) $value > 20000) {
                return Carbon::instance(Date::excelToDateTimeObject((float) $value))->startOfDay();
            }

            foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $format) {
                $date = Carbon::createFromFormat($format, $value);

                if ($date && $date->format($format) === $value) {
                    return $date->startOfDay();
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }
}
