<?php

namespace App\Filament\Teams\Resources\Members\Pages;

use App\Filament\Concerns\AcknowledgesPersonalData;
use App\Filament\Teams\Actions\SuspensionActions;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Models\User;
use App\Support\Palette;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditMember extends EditRecord
{
    use AcknowledgesPersonalData;

    protected static string $resource = MemberResource::class;

    protected function getHeaderActions(): array
    {
        $member = $this->getRecord();
        abort_unless($member instanceof User, 404);

        return [
            ViewAction::make($member),
            ActionGroup::make([
                MemberResource::changeRoleAction($member),
                ...SuspensionActions::list($member),
            ])
                ->label(__('More actions'))
                ->icon(Heroicon::EllipsisVertical)
                ->color(Palette::neutral())
                ->button(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
