<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Porcentaje del bruto bajo el cual el neto se marca como bajo (0 = solo marca el neto negativo)
        $this->migrator->add('payroll.low_net_percent', 50);
    }

    public function down(): void
    {
        $this->migrator->delete('payroll.low_net_percent');
    }
};
