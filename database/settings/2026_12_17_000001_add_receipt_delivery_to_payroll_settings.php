<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Clave del PDF enviado por correo: none, ci o ci_birthdate
        $this->migrator->add('payroll.receipt_delivery_password_mode', 'ci');
        $this->migrator->add('payroll.receipt_email_subject', 'Recibo de salario - {periodo}');
        $this->migrator->add('payroll.receipt_email_body', "Hola {empleado},\n\nAdjuntamos tu recibo de salario de {periodo} de {empresa}.");
        $this->migrator->add('payroll.receipt_email_bcc', null);
        $this->migrator->add('payroll.receipt_email_auto', false);
    }

    public function down(): void
    {
        foreach (['receipt_delivery_password_mode', 'receipt_email_subject', 'receipt_email_body', 'receipt_email_bcc', 'receipt_email_auto'] as $name) {
            $this->migrator->delete('payroll.'.$name);
        }
    }
};
