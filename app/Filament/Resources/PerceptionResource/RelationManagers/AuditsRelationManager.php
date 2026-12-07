<?php

namespace App\Filament\Resources\PerceptionResource\RelationManagers;

use App\Filament\RelationManagers\CatalogAuditsRelationManager;

/** Historial de cambios del catálogo de percepciones. */
class AuditsRelationManager extends CatalogAuditsRelationManager
{
    protected static string $emptyDescription = 'Las modificaciones de la percepción (monto, porcentaje, tipo, afecta IPS, estado y demás) aparecerán aquí.';
}
