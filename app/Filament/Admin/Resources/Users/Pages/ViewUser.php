<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Filament\Admin\Resources\Users\UserInvitationActions;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Admin\Resources\Users\UserSecurityActions;
use App\Filament\Concerns\AcknowledgesPersonalData;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Components\ViewComponent;

class ViewUser extends ViewRecord
{
    use AcknowledgesPersonalData;

    protected static string $resource = UserResource::class;

    /**
     * @return ViewComponent[]
     */
    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();

        abort_unless($record instanceof User, 404);

        return [
            UserInvitationActions::group($record),
            UserSecurityActions::group($record),
            EditAction::make(),
            RestoreAction::make(),
        ];
    }
}
