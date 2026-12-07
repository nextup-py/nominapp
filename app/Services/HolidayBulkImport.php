<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Holiday;
use Carbon\Carbon;

/**
 * Alta masiva de feriados desde una lista pegada («fecha;nombre;tipo;sucursales», una por línea). Valida cada línea
 * con las mismas reglas que el formulario (a lo sumo un feriado por sucursal y día), en la base y dentro de la lista.
 */
class HolidayBulkImport
{
    /**
     * Interpreta la lista y marca cada línea como válida o con su error.
     *
     * @return list<array{line: int, date: ?Carbon, name: string, type: string, branch_ids: ?array<int, int>, error: ?string}>
     */
    public function parse(?string $text): array
    {
        $branches = Branch::query()->active()->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower(trim($name)) => (int) $id])->all();
        $types = $this->typeMap();
        $rows = [];

        foreach (preg_split('/\R/u', (string) $text) as $index => $raw) {
            if (trim($raw) === '') {
                continue;
            }

            [$dateText, $name, $typeText, $branchText] = array_pad(array_map('trim', explode(';', $raw)), 4, '');
            $row = ['line' => $index + 1, 'date' => null, 'name' => $name, 'type' => Holiday::TYPE_MOVING, 'branch_ids' => null, 'error' => null];

            $row['date'] = $this->parseDate($dateText);
            $row['error'] = match (true) {
                $row['date'] === null => "Fecha no válida «{$dateText}» (usar dd/mm/aaaa o aaaa-mm-dd).",
                $name === '' => 'Falta el nombre.',
                default => null,
            };

            if ($typeText !== '') {
                $type = $types[mb_strtolower($typeText)] ?? null;
                if ($type === null) {
                    $row['error'] ??= "Tipo no válido «{$typeText}» (fijo, móvil o no laborable).";
                } else {
                    $row['type'] = $type;
                }
            }

            if ($branchText !== '') {
                $ids = [];

                foreach (array_map('trim', explode(',', $branchText)) as $branchName) {
                    if (isset($branches[mb_strtolower($branchName)])) {
                        $ids[] = $branches[mb_strtolower($branchName)];
                    } else {
                        $row['error'] ??= "Sucursal no encontrada «{$branchName}».";
                    }
                }

                $row['branch_ids'] = $ids === [] ? null : array_values(array_unique($ids));
            }

            $rows[] = $row;
        }

        return $this->flagConflicts($rows);
    }

    /**
     * Impacto total: jornadas ya calculadas que se rehacerían con las líneas válidas.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function recalculable(array $rows): int
    {
        $service = app(HolidayService::class);

        return (int) collect($rows)->whereNull('error')->sum(fn (array $row): int => $service->impact($row['date'], $row['branch_ids'])['recalculable']);
    }

    /**
     * Crea los feriados de las líneas válidas y rehace la asistencia afectada.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, recalculated: int, skipped: int}
     */
    public function apply(array $rows): array
    {
        $result = ['created' => 0, 'recalculated' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            if ($row['error'] !== null) {
                continue;
            }

            $holiday = Holiday::create(['date' => $row['date']->toDateString(), 'name' => $row['name'], 'type' => $row['type'], 'branch_ids' => $row['branch_ids']]);
            $recalc = app(HolidayService::class)->recalculateHoliday($holiday);
            $result['created']++;
            $result['recalculated'] += $recalc['recalculated'];
            $result['skipped'] += $recalc['skipped'];
        }

        return $result;
    }

    /**
     * Marca las líneas que chocan con un feriado ya cargado o con una línea anterior de la lista.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function flagConflicts(array $rows): array
    {
        $accepted = [];

        foreach ($rows as &$row) {
            if ($row['error'] !== null) {
                continue;
            }

            $conflict = Holiday::conflictFor($row['date'], $row['branch_ids']);

            if ($conflict !== null) {
                $row['error'] = "Ya hay un feriado ese día para {$conflict->branchesLabel()}: «{$conflict->name}».";

                continue;
            }

            foreach ($accepted as $other) {
                $sameDay = $other['date']->isSameDay($row['date']);
                $shares = empty($row['branch_ids']) || empty($other['branch_ids']) || array_intersect($row['branch_ids'], $other['branch_ids']) !== [];

                if ($sameDay && $shares) {
                    $row['error'] = "Repite el día de la línea {$other['line']} para las mismas sucursales.";

                    continue 2;
                }
            }

            $accepted[] = $row;
        }

        return $rows;
    }

    /**
     * Tipos aceptados en la lista (clave del tipo y etiquetas, sin distinguir mayúsculas).
     *
     * @return array<string, string>
     */
    private function typeMap(): array
    {
        $map = [];

        foreach (Holiday::getTypeLabels() as $key => $label) {
            $map[mb_strtolower($key)] = $key;
            $map[mb_strtolower($label)] = $key;
        }

        return $map + ['movil' => Holiday::TYPE_MOVING, 'no laborable' => Holiday::TYPE_NON_WORKING];
    }

    /** Fecha en dd/mm/aaaa o aaaa-mm-dd; null si no es válida. */
    private function parseDate(string $text): ?Carbon
    {
        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $text);
            } catch (\Throwable) {
                continue;
            }

            if ($date !== false && $date->format($format) === $text) {
                return $date;
            }
        }

        return null;
    }
}
