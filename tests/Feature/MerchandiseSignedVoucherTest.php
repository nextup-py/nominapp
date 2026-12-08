<?php

use App\Filament\Resources\MerchandiseWithdrawalResource\Pages\ListMerchandiseWithdrawals;
use App\Filament\Resources\MerchandiseWithdrawalResource\Pages\ViewMerchandiseWithdrawal;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\MerchandiseWithdrawal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

/** Retiro con el estado dado. */
function signedWithdrawal(string $status = 'approved'): MerchandiseWithdrawal
{
    static $n = 9100000;
    $n++;

    $company = Company::create(['name' => "EmpSV {$n}", 'ruc' => "{$n}-1", 'employer_number' => $n]);
    $branch = Branch::create(['name' => "SucSV {$n}", 'company_id' => $company->id]);
    $employee = Employee::create([
        'first_name' => 'Firma', 'last_name' => "Sv{$n}", 'ci' => (string) $n, 'email' => "sv{$n}@test.com",
        'branch_id' => $branch->id, 'status' => 'active',
    ]);

    return MerchandiseWithdrawal::create([
        'employee_id' => $employee->id, 'total_amount' => 300000, 'installments_count' => 3,
        'installment_amount' => 100000, 'outstanding_balance' => 300000, 'status' => $status,
    ]);
}

/** Usuario con los permisos dados sobre retiros. */
function signedUser(array $abilities = ['update']): User
{
    static $i = 0;
    $i++;

    $role = Role::create(['name' => "SignedRole{$i}", 'guard_name' => 'web']);

    foreach (array_merge(['view_any', 'view'], $abilities) as $ability) {
        $role->givePermissionTo(Permission::findOrCreate("{$ability}_merchandise_withdrawal", 'web'));
    }

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('sube el comprobante firmado al disco privado y deja quién y cuándo', function () {
    $user = signedUser();
    $withdrawal = signedWithdrawal();
    $this->actingAs($user);

    Livewire::test(ViewMerchandiseWithdrawal::class, ['record' => $withdrawal->getRouteKey()])
        ->callAction('upload_signed', ['signed' => UploadedFile::fake()->create('vale.pdf', 100, 'application/pdf')])
        ->assertHasNoActionErrors();

    $withdrawal->refresh();

    expect($withdrawal->hasSignedVoucher())->toBeTrue()
        ->and($withdrawal->signed_uploaded_by_id)->toBe($user->id)
        ->and($withdrawal->signed_uploaded_at)->not->toBeNull();

    Storage::disk('local')->assertExists($withdrawal->signed_path);
});

it('rechaza formatos que no son PDF ni imagen', function () {
    $this->actingAs(signedUser());
    $withdrawal = signedWithdrawal();

    Livewire::test(ViewMerchandiseWithdrawal::class, ['record' => $withdrawal->getRouteKey()])
        ->callAction('upload_signed', ['signed' => UploadedFile::fake()->create('vale.exe', 10, 'application/x-msdownload')])
        ->assertHasActionErrors();

    expect($withdrawal->fresh()->hasSignedVoucher())->toBeFalse();
});

it('al reemplazar borra el archivo anterior', function () {
    $user = signedUser();
    $withdrawal = signedWithdrawal();

    Storage::disk('local')->put('merchandise-signed/viejo.pdf', 'x');
    $withdrawal->attachSignedVoucher('merchandise-signed/viejo.pdf', $user->id);

    Storage::disk('local')->put('merchandise-signed/nuevo.pdf', 'y');
    $withdrawal->attachSignedVoucher('merchandise-signed/nuevo.pdf', $user->id);

    Storage::disk('local')->assertMissing('merchandise-signed/viejo.pdf');
    Storage::disk('local')->assertExists('merchandise-signed/nuevo.pdf');
    expect($withdrawal->fresh()->signed_path)->toBe('merchandise-signed/nuevo.pdf');
});

it('registra el comprobante en el historial de cambios', function () {
    config(['audit.console' => true]);
    $user = signedUser();
    $withdrawal = signedWithdrawal();

    $withdrawal->attachSignedVoucher('merchandise-signed/a.pdf', $user->id);

    $audit = $withdrawal->audits()->latest('id')->first();

    expect($audit->new_values)->toHaveKey('signed_path');
});

it('no deja subir el comprobante a quien no puede editar', function () {
    $this->actingAs(signedUser([]));
    $withdrawal = signedWithdrawal();

    Livewire::test(ViewMerchandiseWithdrawal::class, ['record' => $withdrawal->getRouteKey()])
        ->assertActionHidden('upload_signed');

    expect($withdrawal->fresh()->hasSignedVoucher())->toBeFalse();
});

it('no ofrece subir comprobante en un retiro rechazado o cancelado', function (string $status) {
    $this->actingAs(signedUser());
    $withdrawal = signedWithdrawal($status);

    Livewire::test(ViewMerchandiseWithdrawal::class, ['record' => $withdrawal->getRouteKey()])
        ->assertActionHidden('upload_signed');
})->with(['rejected', 'cancelled']);

it('sirve el comprobante solo a quien puede ver el retiro y no lo expone en el disco público', function () {
    $withdrawal = signedWithdrawal();
    Storage::disk('local')->put('merchandise-signed/c.pdf', '%PDF-1.4');
    $withdrawal->attachSignedVoucher('merchandise-signed/c.pdf', null);

    $this->actingAs(signedUser())
        ->get(route('merchandise-withdrawals.signed', $withdrawal))
        ->assertOk();

    $this->actingAs(User::factory()->create())
        ->get(route('merchandise-withdrawals.signed', $withdrawal))
        ->assertForbidden();
});

it('devuelve 404 si el retiro no tiene comprobante', function () {
    $withdrawal = signedWithdrawal();

    $this->actingAs(signedUser())
        ->get(route('merchandise-withdrawals.signed', $withdrawal))
        ->assertNotFound();
});

it('elimina el archivo al eliminar un retiro pendiente', function () {
    $withdrawal = signedWithdrawal('pending');
    Storage::disk('local')->put('merchandise-signed/d.pdf', 'x');
    $withdrawal->attachSignedVoucher('merchandise-signed/d.pdf', null);

    $withdrawal->delete();

    Storage::disk('local')->assertMissing('merchandise-signed/d.pdf');
});

it('filtra el listado por comprobante firmado', function () {
    $this->actingAs(signedUser());
    $with = signedWithdrawal();
    $without = signedWithdrawal();
    $with->attachSignedVoucher('merchandise-signed/e.pdf', null);

    Livewire::test(ListMerchandiseWithdrawals::class)
        ->filterTable('signed', false)
        ->assertCanSeeTableRecords([$without])
        ->assertCanNotSeeTableRecords([$with])
        ->filterTable('signed', true)
        ->assertCanSeeTableRecords([$with])
        ->assertCanNotSeeTableRecords([$without]);
});

it('el vale imprimible se genera también para un retiro pendiente', function () {
    $withdrawal = signedWithdrawal('pending');

    $this->actingAs(signedUser())
        ->get(route('merchandise-withdrawals.pdf', $withdrawal))
        ->assertOk();
});
