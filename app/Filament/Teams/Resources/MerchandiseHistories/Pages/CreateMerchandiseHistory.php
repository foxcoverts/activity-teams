<?php

namespace App\Filament\Teams\Resources\MerchandiseHistories\Pages;

use App\Actions\RecordMerchandiseGiftAction;
use App\Filament\Teams\Resources\MerchandiseHistories\MerchandiseHistoryResource;
use App\Models\MerchandiseHistory;
use App\Models\MerchandiseItemVariant;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateMerchandiseHistory extends CreateRecord
{
    protected static string $resource = MerchandiseHistoryResource::class;

    public function mount(): void
    {
        parent::mount();

        $team = Filament::getTenant();

        if ($team instanceof Team && $team->hasMerchandiseVariants()) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(__('No variants to issue'))
            ->body(__('Add a catalogue item with at least one variant before recording a gift.'))
            ->send();

        $this->redirect(MerchandiseHistoryResource::getUrl('index'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $team = Filament::getTenant();
        $actor = auth()->user();

        if (! $team instanceof Team || ! $actor instanceof User) {
            throw ValidationException::withMessages([
                'gift' => __('You cannot record issued merchandise for this team.'),
            ]);
        }

        $member = User::query()->find($data['user_id'] ?? null);
        $variant = MerchandiseItemVariant::query()->find($data['merchandise_item_variant_id'] ?? null);

        if (! $member instanceof User || ! $variant instanceof MerchandiseItemVariant) {
            throw ValidationException::withMessages([
                'merchandise_item_variant_id' => __('Choose a member and variant.'),
            ]);
        }

        $fromCupboard = (bool) ($data['from_cupboard'] ?? false);

        try {
            return resolve(RecordMerchandiseGiftAction::class)(
                $team,
                $actor,
                $member,
                $variant,
                (string) $data['issued_on'],
                (int) ($data['quantity'] ?? 1),
                $fromCupboard,
                isset($data['note']) ? (string) $data['note'] : null,
            );
        } catch (ValidationException $validationException) {
            Notification::make()
                ->danger()
                ->title(__('Could not record gift'))
                ->body(collect($validationException->errors())->flatten()->first())
                ->send();

            throw $validationException;
        }
    }

    protected function getRedirectUrl(): string
    {
        $record = $this->getRecord();

        return $record instanceof MerchandiseHistory
            ? $this->getResource()::getUrl('view', ['record' => $record])
            : $this->getResource()::getUrl('index');
    }
}
