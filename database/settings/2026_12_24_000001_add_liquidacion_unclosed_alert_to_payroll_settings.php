<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Días que una liquidación calculada puede esperar sin cerrarse antes de avisar (0 = no avisar)
        $this->migrator->add('payroll.liquidacion_unclosed_alert_days', 7);
    }

    public function down(): void
    {
        $this->migrator->delete('payroll.liquidacion_unclosed_alert_days');
    }
};
