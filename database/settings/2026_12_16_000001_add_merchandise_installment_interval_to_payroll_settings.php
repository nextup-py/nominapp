<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Separación por defecto entre cuotas de un retiro: monthly, thirty_days o biweekly
        $this->migrator->add('payroll.merchandise_installment_interval', 'monthly');
    }

    public function down(): void
    {
        $this->migrator->delete('payroll.merchandise_installment_interval');
    }
};
