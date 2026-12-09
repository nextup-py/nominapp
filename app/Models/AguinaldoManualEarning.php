<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Monto devengado por un empleado en un mes que no pasó por una nómina del sistema. Entra en la base del aguinaldo
 * solo si ese mes no tiene nómina generada (el sistema manda sobre lo cargado).
 */
class AguinaldoManualEarning extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    /** @var array<int, string> Campos auditados. */
    protected array $auditInclude = ['employee_id', 'year', 'month', 'amount'];

    protected $fillable = ['employee_id', 'year', 'month', 'amount', 'created_by_id'];

    protected $casts = ['amount' => 'decimal:2'];

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
