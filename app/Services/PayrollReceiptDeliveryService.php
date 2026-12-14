<?php

namespace App\Services;

use App\Mail\PayrollReceiptMail;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Settings\PayrollSettings;
use App\Support\PrivateStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Entrega de los recibos de una planilla: ZIP con los PDF, un PDF único para imprimir y envío por correo a cada
 * empleado con el recibo adjunto (protegido con clave según el ajuste). Solo entran los recibos aprobados en
 * adelante: antes de aprobar el neto todavía puede cambiar. Cada envío deja su resultado en el recibo.
 */
class PayrollReceiptDeliveryService
{
    /** Estados desde los que un recibo se puede entregar. */
    public const DELIVERABLE_STATUSES = ['approved', 'disbursed', 'paid'];

    /** Modos de clave del PDF enviado por correo. */
    public const PASSWORD_NONE = 'none';

    public const PASSWORD_CI = 'ci';

    public const PASSWORD_CI_BIRTHDATE = 'ci_birthdate';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_NO_EMAIL = 'no_email';

    /**
     * Etiquetas de los modos de clave.
     *
     * @return array<string, string>
     */
    public static function passwordModeOptions(): array
    {
        return [
            self::PASSWORD_NONE => 'Sin clave',
            self::PASSWORD_CI => 'Número de cédula',
            self::PASSWORD_CI_BIRTHDATE => 'Cédula y fecha de nacimiento (ddmmaaaa)',
        ];
    }

    /**
     * Recibos de la planilla que se pueden entregar.
     *
     * @return Builder<Payroll>
     */
    public function deliverable(PayrollPeriod $period): Builder
    {
        return Payroll::query()
            ->where('payroll_period_id', $period->id)
            ->whereIn('status', self::DELIVERABLE_STATUSES);
    }

    /**
     * Resumen para la pantalla: entregables, enviados, sin correo y fallidos.
     *
     * @return array{deliverable: int, sent: int, failed: int, no_email: int, pending: int}
     */
    public function summary(PayrollPeriod $period): array
    {
        $counts = $this->deliverable($period)
            ->selectRaw('COALESCE(email_status, \'pending\') as state, COUNT(*) as total')
            ->groupBy('state')
            ->pluck('total', 'state');

        return [
            'deliverable' => (int) $counts->sum(),
            'sent' => (int) ($counts[self::STATUS_SENT] ?? 0),
            'failed' => (int) ($counts[self::STATUS_FAILED] ?? 0),
            'no_email' => (int) ($counts[self::STATUS_NO_EMAIL] ?? 0),
            'pending' => (int) ($counts['pending'] ?? 0),
        ];
    }

    /** El correo está configurado en el panel (sin eso no se puede enviar). */
    public function mailAvailable(): bool
    {
        return MailConfigurator::isEnabled();
    }

    /**
     * Ids de los recibos a enviar: los que no se enviaron aún y, con `$resend`, también los enviados.
     *
     * @return list<int>
     */
    public function sendableIds(PayrollPeriod $period, bool $resend = false): array
    {
        return $this->deliverable($period)
            ->when(! $resend, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereNull('email_status')
                ->orWhere('email_status', '!=', self::STATUS_SENT)))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Clave con la que se protege el PDF del empleado según el ajuste; null si va sin clave.
     * Sin fecha de nacimiento cargada, el modo con fecha usa solo la cédula.
     */
    public function passwordFor(Payroll $payroll, ?string $mode = null): ?string
    {
        $mode ??= app(PayrollSettings::class)->receipt_delivery_password_mode;
        $employee = $payroll->employee;

        return match ($mode) {
            self::PASSWORD_CI => (string) $employee->ci,
            self::PASSWORD_CI_BIRTHDATE => $employee->birth_date
                ? $employee->ci.$employee->birth_date->format('dmY')
                : (string) $employee->ci,
            default => null,
        };
    }

    /** Texto que explica en el correo con qué se abre el PDF. */
    public function passwordHint(string $mode): ?string
    {
        return match ($mode) {
            self::PASSWORD_CI => 'El archivo se abre con tu número de cédula.',
            self::PASSWORD_CI_BIRTHDATE => 'El archivo se abre con tu número de cédula seguido de tu fecha de nacimiento (ddmmaaaa), sin espacios.',
            default => null,
        };
    }

    /**
     * Reemplaza las variables {empleado}, {periodo} y {empresa} del asunto o del cuerpo.
     */
    public function render(string $template, Payroll $payroll): string
    {
        return strtr($template, [
            '{empleado}' => $payroll->employee->full_name,
            '{periodo}' => $payroll->period->name,
            '{empresa}' => $payroll->employee->company?->name ?? '',
        ]);
    }

    /**
     * Envía el recibo por correo y deja el resultado en el recibo. Nunca lanza: un fallo queda registrado.
     *
     * @return string STATUS_SENT, STATUS_FAILED o STATUS_NO_EMAIL
     */
    public function send(Payroll $payroll): string
    {
        $payroll->loadMissing(['employee.branch.company', 'period']);
        $email = trim((string) $payroll->employee->email);

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->record($payroll, self::STATUS_NO_EMAIL, null, 'El empleado no tiene un correo válido.');
        }

        try {
            if (! $this->mailAvailable()) {
                throw new RuntimeException('El correo no está configurado.');
            }

            $settings = app(PayrollSettings::class);
            $mode = $settings->receipt_delivery_password_mode;

            $pdf = app(PayrollPDFGenerator::class)->generateContent($payroll, 'employee', $this->passwordFor($payroll, $mode));

            $body = $this->render($settings->receipt_email_body, $payroll);
            if ($hint = $this->passwordHint($mode)) {
                $body .= "\n\n".$hint;
            }

            Mail::to($email)->send(new PayrollReceiptMail(
                $this->render($settings->receipt_email_subject, $payroll),
                $body,
                $pdf,
                'recibo_'.Str::slug($payroll->period->name, '_').'.pdf',
                $settings->receipt_email_bcc,
            ));
        } catch (Throwable $e) {
            report($e);

            return $this->record($payroll, self::STATUS_FAILED, $email, Str::limit($e->getMessage(), 240, ''));
        }

        return $this->record($payroll, self::STATUS_SENT, $email, null);
    }

    /**
     * Envía una tanda de recibos.
     *
     * @param  list<int>  $ids
     * @return array{sent: int, failed: int, no_email: int}
     */
    public function sendBatch(PayrollPeriod $period, array $ids): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'no_email' => 0];

        foreach ($this->deliverable($period)->whereIn('id', $ids)->with(['employee.branch.company', 'period'])->get() as $payroll) {
            $result[$this->send($payroll)]++;
        }

        return $result;
    }

    /**
     * ZIP con el PDF de cada recibo entregable. Usa el archivo ya generado y solo arma el que falta.
     *
     * @return string Ruta del ZIP temporal (quien lo sirve lo borra después de enviarlo).
     *
     * @throws RuntimeException si no hay recibos o no se puede crear el archivo.
     */
    public function zip(PayrollPeriod $period): string
    {
        $payrolls = $this->deliverable($period)->with('employee')->orderBy('id')->get();

        if ($payrolls->isEmpty()) {
            throw new RuntimeException('No hay recibos aprobados para entregar.');
        }

        return $this->withExtendedLimits(function () use ($payrolls): string {
            $path = tempnam(sys_get_temp_dir(), 'recibos_');
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo crear el archivo ZIP.');
            }

            $generator = app(PayrollPDFGenerator::class);

            foreach ($payrolls as $payroll) {
                $content = PrivateStorage::get($payroll->pdf_path)
                    ?? $generator->generateContent($payroll, 'print');

                $name = 'recibo_'.$payroll->employee->ci.'_'.Str::slug($payroll->employee->full_name, '_').'.pdf';
                $zip->addFromString($name, $content);
            }

            $zip->close();

            return $path;
        });
    }

    /**
     * Un solo PDF con todos los recibos entregables, listo para imprimir.
     *
     * @throws RuntimeException si no hay recibos.
     */
    public function mergedPdf(PayrollPeriod $period): string
    {
        $payrolls = $this->deliverable($period)->with('employee.branch.company')->orderBy('id')->get();

        if ($payrolls->isEmpty()) {
            throw new RuntimeException('No hay recibos aprobados para entregar.');
        }

        return $this->withExtendedLimits(
            fn (): string => app(PayrollPDFGenerator::class)->generateMergedContent($payrolls, 'print'),
            memory: '512M',
        );
    }

    /**
     * Corre una tarea pesada (cientos de PDF) con más tiempo y memoria, y al terminar deja los límites como estaban.
     *
     * Sin restaurarlos, `set_time_limit()` reiniciaba el reloj del proceso en 300 s: en consola (sin límite) eso cortaba
     * todo lo que corría después en el mismo proceso, por ejemplo la suite de tests.
     *
     * @template T
     *
     * @param  callable(): T  $task
     * @return T
     */
    private function withExtendedLimits(callable $task, ?string $memory = null): mixed
    {
        $previousTime = (int) ini_get('max_execution_time');
        $previousMemory = ini_get('memory_limit');

        if ($previousTime !== 0) {
            @set_time_limit(max(300, $previousTime));
        }

        if ($memory !== null) {
            @ini_set('memory_limit', $memory);
        }

        try {
            return $task();
        } finally {
            if ($previousTime !== 0) {
                @set_time_limit($previousTime);
            }

            if ($memory !== null && $previousMemory !== false) {
                @ini_set('memory_limit', $previousMemory);
            }
        }
    }

    /** Guarda el resultado del envío en el recibo y lo devuelve. */
    private function record(Payroll $payroll, string $status, ?string $to, ?string $error): string
    {
        $payroll->forceFill([
            'email_status' => $status,
            'email_sent_at' => $status === self::STATUS_SENT ? now() : null,
            'email_sent_to' => $to,
            'email_error' => $error,
        ])->saveQuietly();

        return $status;
    }
}
