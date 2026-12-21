<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Actions\DeleteUserAction;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Concerns\AcknowledgesPersonalData;
use App\Filament\Teams\Actions\SuspensionActions;
use App\Models\User;
use App\Support\Palette;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditUser extends EditRecord
{
    use AcknowledgesPersonalData;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        $user = $this->getRecord();
        abort_unless($user instanceof User, 404);

        return [
            ViewAction::make(),
            DeleteAction::make()
                ->using(function (User $record): void {
                    $actor = auth()->user();

                    if ($actor instanceof User) {
                        resolve(DeleteUserAction::class)->delete($actor, $record);
                    }
                }),
            RestoreAction::make(),
            ActionGroup::make(SuspensionActions::list($user))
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
