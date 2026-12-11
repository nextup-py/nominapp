<?php

use App\Models\Aguinaldo;
use App\Models\AguinaldoPeriod;
use App\Models\DisbursementBatch;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Support\PrivateStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Support/SuspensionHelpers.php';

/** Usuario con los permisos dados, ya autenticado. */
function privFilesUser(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $role = Role::create(['name' => 'Rol PF '.uniqid(), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

/** Recibo de un empleado nuevo con la ruta de PDF indicada. */
function privFilesPayroll(?string $pdfPath): Payroll
{
    $employee = makeSuspEmployee();
    $period = PayrollPeriod::create([
        'company_id' => $employee->branch->company_id, 'name' => 'Privados', 'start_date' => '2026-03-01',
        'end_date' => '2026-03-31', 'frequency' => 'monthly', 'status' => 'processing',
    ]);

    return Payroll::create([
        'employee_id' => $employee->id, 'payroll_period_id' => $period->id, 'status' => 'approved',
        'base_salary' => 3_000_000, 'gross_salary' => 3_000_000, 'net_salary' => 3_000_000,
        'total_deductions' => 0, 'total_perceptions' => 0, 'payment_method' => 'cash', 'pdf_path' => $pdfPath,
    ]);
}

/** Aguinaldo de un empleado nuevo con la ruta de PDF indicada. */
function privFilesAguinaldo(?string $pdfPath): Aguinaldo
{
    $employee = makeSuspEmployee();
    $period = AguinaldoPeriod::create(['company_id' => $employee->branch->company_id, 'year' => 2026, 'status' => 'draft']);

    return Aguinaldo::create([
        'aguinaldo_period_id' => $period->id, 'employee_id' => $employee->id, 'total_earned' => 0, 'months_worked' => 0,
        'aguinaldo_amount' => 0, 'status' => 'pending', 'generated_at' => now(), 'pdf_path' => $pdfPath,
    ]);
}

/** Lote bancario con los archivos indicados. */
function privFilesBatch(?string $file, ?string $confirmation): DisbursementBatch
{
    $employee = makeSuspEmployee();

    return DisbursementBatch::create([
        'company_id' => $employee->branch->company_id, 'type' => 'advances', 'fecha_credito' => now()->toDateString(),
        'status' => 'pending', 'created_by_id' => User::factory()->create()->id,
        'file_path' => $file, 'bank_confirmation_path' => $confirmation,
    ]);
}

// ─── Ayudante PrivateStorage ────────────────────────────────────────────────

it('busca primero en el disco privado, cae al público y borra de ambos', function () {
    Storage::fake('local');
    Storage::fake('public');

    expect(PrivateStorage::exists('payrolls/a.pdf'))->toBeFalse()
        ->and(PrivateStorage::path(null))->toBeNull();

    Storage::disk('public')->put('payrolls/a.pdf', 'viejo');
    expect(PrivateStorage::diskFor('payrolls/a.pdf'))->toBe('public')
        ->and(PrivateStorage::get('payrolls/a.pdf'))->toBe('viejo');

    PrivateStorage::put('payrolls/a.pdf', 'nuevo');
    expect(PrivateStorage::diskFor('payrolls/a.pdf'))->toBe('local')
        ->and(PrivateStorage::get('payrolls/a.pdf'))->toBe('nuevo');

    PrivateStorage::delete('payrolls/a.pdf');
    expect(Storage::disk('local')->exists('payrolls/a.pdf'))->toBeFalse()
        ->and(Storage::disk('public')->exists('payrolls/a.pdf'))->toBeFalse();
});

// ─── Recibos ────────────────────────────────────────────────────────────────

it('sirve el recibo desde el disco privado, sin caché', function () {
    Storage::fake('local');
    Storage::fake('public');
    privFilesUser(['view_any_payroll', 'view_payroll']);
    $payroll = privFilesPayroll('payrolls/recibo_privado.pdf');
    Storage::disk('local')->put('payrolls/recibo_privado.pdf', '%PDF-1.4 privado');

    $response = $this->get(route('payrolls.download', $payroll))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('sirve un recibo que todavía está en el disco público, pero autenticado', function () {
    Storage::fake('local');
    Storage::fake('public');
    privFilesUser(['view_any_payroll', 'view_payroll']);
    $payroll = privFilesPayroll('payrolls/recibo_viejo.pdf');
    Storage::disk('public')->put('payrolls/recibo_viejo.pdf', '%PDF-1.4 viejo');

    $this->get(route('payrolls.download', $payroll))->assertOk();
});

it('no entrega el recibo a quien no puede verlo', function () {
    Storage::fake('local');
    privFilesUser(['view_any_payroll']);
    $payroll = privFilesPayroll('payrolls/recibo_ajeno.pdf');
    Storage::disk('local')->put('payrolls/recibo_ajeno.pdf', '%PDF-1.4 ajeno');

    $this->get(route('payrolls.download', $payroll))->assertForbidden();
});

it('rechaza un nombre de archivo temporal con recorrido de directorios', function () {
    privFilesUser(['view_any_payroll']);

    $this->get('/recibos/temp/'.rawurlencode('../../../.env'))->assertNotFound();
});

// ─── Aguinaldo ──────────────────────────────────────────────────────────────

it('sirve el PDF del aguinaldo desde el disco privado y 404 si falta', function () {
    Storage::fake('local');
    Storage::fake('public');
    privFilesUser(['view_any_aguinaldo', 'view_aguinaldo']);
    $conArchivo = privFilesAguinaldo('aguinaldos/privado.pdf');
    $sinArchivo = privFilesAguinaldo('aguinaldos/no-existe.pdf');
    Storage::disk('local')->put('aguinaldos/privado.pdf', '%PDF-1.4 aguinaldo');

    $response = $this->get(route('aguinaldos.download', $conArchivo))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->get(route('aguinaldos.download', $sinArchivo))->assertNotFound();
});

// ─── Lote bancario ──────────────────────────────────────────────────────────

it('sirve el archivo y el comprobante del lote por rutas autenticadas', function () {
    Storage::fake('local');
    Storage::fake('public');
    privFilesUser(['view_any_disbursement_batch', 'view_disbursement_batch']);
    $batch = privFilesBatch('disbursement_batches/TRANSFER_1.txt', 'disbursement_batches/confirmations/c.pdf');
    Storage::disk('local')->put('disbursement_batches/TRANSFER_1.txt', 'datos');
    Storage::disk('local')->put('disbursement_batches/confirmations/c.pdf', '%PDF-1.4 banco');

    $this->get(route('disbursement-batches.file', $batch))->assertOk();
    $response = $this->get(route('disbursement-batches.confirmation', $batch))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('da 404 si el lote no tiene archivo y 403 sin permiso de verlo', function () {
    Storage::fake('local');
    $user = privFilesUser(['view_any_disbursement_batch', 'view_disbursement_batch']);
    $batch = privFilesBatch(null, null);

    $this->get(route('disbursement-batches.file', $batch))->assertNotFound();
    $this->get(route('disbursement-batches.confirmation', $batch))->assertNotFound();

    $user->syncRoles([]);
    $sinPermiso = privFilesUser(['view_any_disbursement_batch']);
    $this->get(route('disbursement-batches.file', $batch))->assertForbidden();
});

// ─── Migración ──────────────────────────────────────────────────────────────

it('la migración mueve recibos, aguinaldos, lotes y contratos al disco privado y es idempotente', function () {
    Storage::fake('local');
    Storage::fake('public');
    $payroll = privFilesPayroll('payrolls/mover.pdf');
    $aguinaldo = privFilesAguinaldo('aguinaldos/mover.pdf');
    $batch = privFilesBatch('disbursement_batches/mover.txt', 'disbursement_batches/confirmations/mover.pdf');
    $contract = $payroll->employee->contracts()->first();
    $contract->update(['document_path' => 'contracts/mover.pdf']);

    foreach (['payrolls/mover.pdf', 'aguinaldos/mover.pdf', 'disbursement_batches/mover.txt', 'disbursement_batches/confirmations/mover.pdf', 'contracts/mover.pdf'] as $path) {
        Storage::disk('public')->put($path, 'contenido '.$path);
    }

    $migration = require base_path('database/migrations/2026_12_22_100000_move_payroll_files_to_private_disk.php');
    $migration->up();
    $migration->up();

    foreach (['payrolls/mover.pdf', 'aguinaldos/mover.pdf', 'disbursement_batches/mover.txt', 'disbursement_batches/confirmations/mover.pdf', 'contracts/mover.pdf'] as $path) {
        expect(Storage::disk('local')->get($path))->toBe('contenido '.$path)
            ->and(Storage::disk('public')->exists($path))->toBeFalse();
    }

    expect($payroll->fresh()->pdf_path)->toBe('payrolls/mover.pdf')
        ->and($aguinaldo->fresh()->pdf_path)->toBe('aguinaldos/mover.pdf')
        ->and($batch->fresh()->file_path)->toBe('disbursement_batches/mover.txt')
        ->and($contract->fresh()->document_path)->toBe('contracts/mover.pdf');
});
