<?php

namespace App\Filament\Resources\SpecialDayResource\Pages;

use App\Filament\Resources\SpecialDayResource;
use App\Models\Company;
use App\Models\SpecialDay;
use App\Services\SpecialDayService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSpecialDays extends ManageRecords
{
    protected static string $resource = SpecialDayResource::class;

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nuevo día especial')
                ->modalHeading('Nuevo día especial')
                ->createAnother(false)
                ->mutateFormDataUsing(function (array $data): array {
                    $data['company_id'] ??= Company::active()->value('id');
                    $data['created_by_id'] = auth()->id();
                    $data['branch_ids'] = ($data['branch_ids'] ?? []) ?: null;

                    return $data;
                })
                ->after(function (SpecialDay $record): void {
                    SpecialDayResource::notifyRecalculated(app(SpecialDayService::class)->recalculate($record));
                }),
        ];
    }
}
