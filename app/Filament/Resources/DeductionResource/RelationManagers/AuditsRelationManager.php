<?php

namespace App\Filament\Resources\DeductionResource\RelationManagers;

use App\Filament\RelationManagers\CatalogAuditsRelationManager;

/** Historial de cambios del catálogo de deducciones. */
class AuditsRelationManager extends CatalogAuditsRelationManager
{
    protected static string $emptyDescription = 'Las modificaciones de la deducción (monto, porcentaje, tipo, estado y demás) aparecerán aquí.';
}
