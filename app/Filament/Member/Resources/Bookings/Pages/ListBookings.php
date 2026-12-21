<?php

namespace App\Filament\Member\Resources\Bookings\Pages;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Member\Resources\Bookings\BookingResource;
use App\Models\Booking;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListBookings extends ListRecords
{
    protected static string $resource = BookingResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'rota' => Tab::make(__('Rota'))
                ->modifyQueryUsing(function (Builder $query): Builder {
                    /** @var Builder<Booking> $query */
                    return $query
                        ->todayOrFuture()
                        ->notCancelled()
                        ->attendeeStatus(auth()->user(), [
                            BookingAttendeeStatus::Accepted,
                            BookingAttendeeStatus::Tentative,
                        ]);
                }),
            'invites' => Tab::make(__('Invites'))
                ->modifyQueryUsing(function (Builder $query): Builder {
                    /** @var Builder<Booking> $query */
                    return $query
                        ->todayOrFuture()
                        ->notCancelled()
                        ->attendeeStatus(auth()->user(), BookingAttendeeStatus::outstanding());
                }),
        ];
    }
}
