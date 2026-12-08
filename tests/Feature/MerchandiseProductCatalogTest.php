<?php

use App\Filament\Resources\MerchandiseProductResource;
use App\Filament\Resources\MerchandiseProductResource\Pages\ImportMerchandiseProducts;
use App\Filament\Resources\MerchandiseProductResource\Pages\ManageMerchandiseProducts;
use App\Filament\Resources\MerchandiseWithdrawalResource\Pages\ViewMerchandiseWithdrawal;
use App\Filament\Resources\MerchandiseWithdrawalResource\RelationManagers\ItemsRelationManager;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\MerchandiseProduct;
use App\Models\MerchandiseWithdrawal;
use App\Models\User;
use App\Services\MerchandiseProductImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

/** Guarda un Excel de productos (sin encabezado: se agrega solo) y devuelve su ruta absoluta. */
function productFile(array $rows): string
{
    $export = new class($rows) implements FromArray, WithHeadings
    {
        public function __construct(private array $rows) {}

        public function array(): array
        {
            return $this->rows;
        }

        public function headings(): array
        {
            return ['Código', 'Producto', 'Descripción', 'Precio'];
        }
    };

    Excel::store($export, 'imports/products.xlsx', 'local');

    return Storage::disk('local')->path('imports/products.xlsx');
}

/** Usuario con permisos sobre el catálogo (y retiros, para el selector del ítem). */
function productUser(array $abilities = ['create']): User
{
    static $i = 0;
    $i++;

    $role = Role::create(['name' => "ProductRole{$i}", 'guard_name' => 'web']);

    foreach (array_merge(['view_any', 'view'], $abilities) as $ability) {
        $role->givePermissionTo(Permission::findOrCreate("{$ability}_merchandise_product", 'web'));
    }

    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('clasifica altas, cambios, sin cambios y errores por código', function () {
    MerchandiseProduct::create(['code' => 'A-01', 'name' => 'Crema', 'price' => 85000]);
    MerchandiseProduct::create(['code' => 'A-02', 'name' => 'Shampoo', 'price' => 45000]);

    $rows = app(MerchandiseProductImportService::class)->preview(productFile([
        ['A-01', 'Crema', '', 90000],          // cambio de precio
        ['A-02', 'Shampoo', '', 45000],        // sin cambios
        ['A-03', 'Perfume', 'Eau de toilette', '150.000'], // nuevo
        ['', 'Sin código', '', 1000],          // error
        ['A-04', 'Sin precio', '', 0],         // error
        ['a-03', 'Repetido', '', 5000],        // código repetido en el archivo
    ]));

    expect(array_column($rows, 'action'))->toBe(['update', 'same', 'create', 'error', 'error', 'error'])
        ->and($rows[0]['changes'])->toContain('Precio: Gs. 85.000 → Gs. 90.000')
        ->and($rows[2]['price'])->toBe(150000.0)
        ->and($rows[5]['errors'][0])->toContain('se repite')
        ->and(MerchandiseProduct::count())->toBe(2);
});

it('importa altas y cambios, reactiva y no borra la descripción con una celda vacía', function () {
    MerchandiseProduct::create(['code' => 'A-01', 'name' => 'Crema', 'description' => 'Original', 'price' => 85000, 'is_active' => false]);

    $result = app(MerchandiseProductImportService::class)->import(productFile([
        ['A-01', 'Crema facial', '', 90000],
        ['A-09', 'Nuevo', 'Detalle', 12000],
        ['', 'Error', '', 1],
    ]));

    $existing = MerchandiseProduct::where('code', 'A-01')->first();

    expect($result)->toBe(['created' => 1, 'updated' => 1, 'unchanged' => 0, 'errors' => 1])
        ->and($existing->name)->toBe('Crema facial')
        ->and((float) $existing->price)->toBe(90000.0)
        ->and($existing->description)->toBe('Original')
        ->and($existing->is_active)->toBeTrue()
        ->and(MerchandiseProduct::where('code', 'A-09')->exists())->toBeTrue();
});

it('el código es único y se limpia de espacios', function () {
    MerchandiseProduct::create(['code' => ' B-01 ', 'name' => 'X', 'price' => 1000]);

    expect(MerchandiseProduct::first()->code)->toBe('B-01');

    $this->actingAs(productUser(['create', 'update']));

    Livewire::test(ManageMerchandiseProducts::class)
        ->callAction('create', ['code' => 'B-01', 'name' => 'Otro', 'price' => 2000, 'is_active' => true])
        ->assertHasActionErrors(['code' => 'unique']);
});

it('un producto ya retirado no se elimina, se desactiva', function () {
    $product = MerchandiseProduct::create(['code' => 'C-01', 'name' => 'Crema', 'price' => 5000]);

    expect($product->deletionBlocker())->toBeNull();

    $company = Company::create(['name' => 'EmpMP', 'ruc' => '9300001-1', 'employer_number' => 9300001]);
    $branch = Branch::create(['name' => 'SucMP', 'company_id' => $company->id]);
    $employee = Employee::create(['first_name' => 'Pro', 'last_name' => 'Ducto', 'ci' => '9300001', 'email' => 'mp@test.com', 'branch_id' => $branch->id, 'status' => 'active']);
    $withdrawal = MerchandiseWithdrawal::create(['employee_id' => $employee->id, 'total_amount' => 5000, 'installments_count' => 1, 'installment_amount' => 5000, 'outstanding_balance' => 5000, 'status' => 'pending']);
    $withdrawal->items()->create(['merchandise_product_id' => $product->id, 'code' => 'C-01', 'name' => 'Crema', 'price' => 5000, 'quantity' => 1, 'subtotal' => 5000]);

    expect($product->fresh()->deletionBlocker())->toContain('desactivarlo');

    expect(fn () => $product->fresh()->delete())->toThrow(DomainException::class);
});

it('agrega un ítem al retiro vinculado al producto del catálogo', function () {
    $this->actingAs(productUser());
    $product = MerchandiseProduct::create(['code' => 'D-01', 'name' => 'Crema', 'price' => 85000]);

    $company = Company::create(['name' => 'EmpMQ', 'ruc' => '9300002-1', 'employer_number' => 9300002]);
    $branch = Branch::create(['name' => 'SucMQ', 'company_id' => $company->id]);
    $employee = Employee::create(['first_name' => 'Pro', 'last_name' => 'Dos', 'ci' => '9300002', 'email' => 'mq@test.com', 'branch_id' => $branch->id, 'status' => 'active']);
    $withdrawal = MerchandiseWithdrawal::create(['employee_id' => $employee->id, 'total_amount' => 0, 'installments_count' => 1, 'installment_amount' => 0, 'outstanding_balance' => 0, 'status' => 'pending']);

    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));
    $this->actingAs($admin);

    Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $withdrawal, 'pageClass' => ViewMerchandiseWithdrawal::class])
        ->callTableAction('create', data: [
            'merchandise_product_id' => $product->id,
            'code' => 'D-01', 'name' => 'Crema', 'price' => 80000, 'quantity' => 2, 'subtotal' => 160000,
        ])
        ->assertHasNoTableActionErrors();

    $item = $withdrawal->items()->first();

    expect($item->merchandise_product_id)->toBe($product->id)
        ->and((float) $item->price)->toBe(80000.0)
        ->and((float) $product->fresh()->price)->toBe(85000.0);
});

it('importa desde la pantalla con vista previa y confirmación', function () {
    $this->actingAs(productUser());
    $path = productFile([['E-01', 'Crema', '', 85000], ['E-02', 'Shampoo', '', 45000]]);

    Storage::disk('local')->put('imports/merchandise-products/p.xlsx', file_get_contents($path));

    Livewire::test(ImportMerchandiseProducts::class)
        ->set('data.file', ['imports/merchandise-products/p.xlsx'])
        ->call('preview')
        ->assertSet('rows.0.action', 'create')
        ->call('confirm')
        ->assertSet('result.created', 2);

    expect(MerchandiseProduct::count())->toBe(2);
});

it('solo quien puede crear productos abre la importación', function (bool $allowed) {
    $this->actingAs(productUser($allowed ? ['create'] : []));

    expect(ImportMerchandiseProducts::canAccess())->toBe($allowed)
        ->and(MerchandiseProductResource::canCreate())->toBe($allowed);
})->with([true, false]);
