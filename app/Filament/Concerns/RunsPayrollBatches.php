<?php

namespace App\Filament\Concerns;

use App\Filament\Pages\ContractReport;
use App\Models\Contract;
use App\Models\PayrollPeriod;
use App\Services\PayrollPeriodWorkflow;
use App\Services\PayrollService;
use App\Settings\GeneralSettings;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

/**
 * Generación de recibos por tandas desde el navegador, compartida por la pantalla de la planilla y el generador.
 *
 * Macro no tiene worker de cola: cada tanda es una petición corta y lo ya generado queda guardado, así que si se
 * interrumpe basta con volver a iniciar para continuar donde quedó. Quien lo usa define `batchPeriod()` y puede
 * reaccionar al final en `afterBatchFinished()`.
 */
trait RunsPayrollBatches
{
    /** Empleados que se calculan por tanda: acota el tiempo de cada petición en hostings sin cola de trabajos. */
    public const BATCH_SIZE = 20;

    /** @var bool Hay una generación por tandas en curso en este navegador. */
    #[Locked]
    public bool $batchRunning = false;

    /** @var int Empleados con recibo por generar al iniciar la generación (para la barra de avance). */
    #[Locked]
    public int $batchTotal = 0;

    /** @var int Recibos generados hasta ahora en esta corrida. */
    #[Locked]
    public int $batchGenerated = 0;

    /** @var list<int> Empleados ya intentados (con o sin recibo): no se reintentan en la misma corrida. */
    #[Locked]
    public array $batchTried = [];

    /** @var list<array{name: string, ci: int|string, reason: string}> Empleados omitidos con su motivo. */
    #[Locked]
    public array $batchSkipped = [];

    /** Planilla sobre la que se generan los recibos. */
    abstract protected function batchPeriod(): ?PayrollPeriod;

    /** Se llama al terminar una corrida (ya con la planilla en «En proceso» si se generó algo). */
    abstract protected function afterBatchFinished(): void;

    /**
     * Barra de avance mientras se generan los recibos; null si no hay una corrida en curso.
     */
    protected function batchProgressHtml(): ?HtmlString
    {
        if (! $this->batchRunning) {
            return null;
        }

        $done = count($this->batchTried);
        $percent = $this->batchTotal > 0 ? min(100, (int) round($done / $this->batchTotal * 100)) : 0;
        $label = e("Generando recibos: {$done} de {$this->batchTotal}. No cierre esta pantalla hasta que termine.");

        return new HtmlString(
            '<div style="max-width:32rem;margin-top:.5rem;">'
            .'<div style="font-size:.875rem;margin-bottom:.25rem;">'.$label.'</div>'
            .'<div style="height:.5rem;border-radius:9999px;background:rgba(var(--gray-500),.2);overflow:hidden;">'
            .'<div style="height:100%;width:'.$percent.'%;background:rgb(var(--primary-500));transition:width .3s;"></div>'
            .'</div></div>'
        );
    }

    /**
     * Arranca la generación por tandas: deja el estado en cero y pide la primera tanda al navegador.
     */
    public function startBatchGeneration(): void
    {
        abort_unless(auth()->user()->can('generate_payrolls_period'), 403);

        $period = $this->batchPeriod();
        abort_unless($period && in_array($period->status, ['draft', 'processing'], true), 403);

        $this->batchRunning = true;
        $this->batchTotal = app(PayrollPeriodWorkflow::class)->pendingEmployeesCount($period);
        $this->batchGenerated = 0;
        $this->batchTried = [];
        $this->batchSkipped = [];

        $this->js('$wire.generateNextBatch()');
    }

    /**
     * Genera la siguiente tanda de recibos y, si quedan empleados, pide la siguiente al navegador.
     */
    public function generateNextBatch(PayrollService $payrollService): void
    {
        abort_unless(auth()->user()->can('generate_payrolls_period'), 403);

        $period = $this->batchPeriod();

        if (! $this->batchRunning || ! $period) {
            return;
        }

        try {
            $result = $payrollService->generateForPeriod($period, limit: self::BATCH_SIZE, exclude: $this->batchTried);
        } catch (\Throwable $e) {
            $this->resetBatchState();

            Notification::make()
                ->danger()
                ->title('No se pudo continuar la generación')
                ->body($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Ocurrió un error. Los recibos ya generados se conservan: volver a pulsar «Generar Recibos» para continuar.')
                ->persistent()
                ->send();

            return;
        }

        $this->batchGenerated += $result['generated'];
        $this->batchTried = array_values(array_unique(array_merge($this->batchTried, $result['attempted'])));
        $this->batchSkipped = array_merge($this->batchSkipped, $result['skipped']);

        if ($result['remaining'] > 0 && $result['attempted'] !== []) {
            $this->js('setTimeout(() => $wire.generateNextBatch(), 50)');

            return;
        }

        $this->finishBatchGeneration($period);
    }

    /**
     * Cierra la corrida: pasa la planilla a «En proceso», avisa el resultado y deja que la pantalla se actualice.
     */
    private function finishBatchGeneration(PayrollPeriod $period): void
    {
        $count = $this->batchGenerated;
        $skipped = $this->batchSkipped;
        $this->resetBatchState();

        if ($count > 0) {
            $period->update(['status' => 'processing']);

            $reciboLabel = $count === 1 ? '1 recibo generado' : "{$count} recibos generados";
            $bodyParts = [$period->name];
            if ($period->company) {
                $bodyParts[] = $period->company->name;
            }

            Notification::make()
                ->success()
                ->title($reciboLabel)
                ->body(implode(' · ', $bodyParts))
                ->send();

            $alertDays = app(GeneralSettings::class)->contract_alert_days;
            $expiringCount = Contract::expiringSoon($alertDays)
                ->when($period->company_id, fn ($q) => $q->whereHas(
                    'employee.branch',
                    fn ($q) => $q->where('company_id', $period->company_id)
                ))
                ->count();

            if ($expiringCount > 0) {
                $label = $expiringCount === 1
                    ? '1 empleado tiene contrato por vencer'
                    : "{$expiringCount} empleados tienen contrato por vencer";

                Notification::make()
                    ->warning()
                    ->title('Contratos por vencer')
                    ->body("{$label} en los próximos {$alertDays} días.")
                    ->persistent()
                    ->actions([
                        \Filament\Notifications\Actions\Action::make('ver_reporte')
                            ->label('Ver reporte')
                            ->url(ContractReport::getUrl())
                            ->button(),
                    ])
                    ->send();
            }
        } else {
            Notification::make()
                ->warning()
                ->title('No se generaron recibos')
                ->body('Todos los empleados activos ya tienen recibo en esta planilla.')
                ->send();
        }

        if (! empty($skipped)) {
            $lines = array_map(
                fn ($s) => "{$s['name']} (CI: {$s['ci']}) — {$s['reason']}",
                $skipped
            );
            $noun = count($skipped) === 1 ? 'empleado omitido' : 'empleados omitidos';

            Notification::make()
                ->warning()
                ->title(count($skipped).' '.$noun)
                ->body(implode("\n", $lines))
                ->persistent()
                ->send();
        }

        $this->afterBatchFinished();
    }

    /** Limpia el estado de la generación por tandas. */
    private function resetBatchState(): void
    {
        $this->batchRunning = false;
        $this->batchTotal = 0;
        $this->batchGenerated = 0;
        $this->batchTried = [];
        $this->batchSkipped = [];
    }
}
