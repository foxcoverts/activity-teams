<?php

namespace App\Filament\Teams\Resources\Bookings\Pages;

use App\Enums\BookingAttendeeStatus;
use App\Filament\Teams\Resources\Bookings\Actions\CreateAction;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Models\Booking;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListBookings extends ListRecords
{
    protected static string $resource = BookingResource::class;

    /**
     * @return \Filament\Actions\CreateAction[]
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'upcoming' => Tab::make(__('Upcoming'))
                ->modifyQueryUsing(function (Builder $query): Builder {
                    /** @var Builder<Booking> $query */
                    return $query->todayOrFuture();
                }),
            'invites' => Tab::make(__('Invites'))
                ->modifyQueryUsing(function (Builder $query): Builder {
                    /** @var Builder<Booking> $query */
                    return $query
                        ->todayOrFuture()
                        ->notCancelled()
                        ->attendeeStatus(auth()->user(), BookingAttendeeStatus::outstanding());
                }),
            'rota' => Tab::make(__('My rota'))
                ->modifyQueryUsing(function (Builder $query): Builder {
                    /** @var Builder<Booking> $query */
                    return $query
                        ->todayOrFuture()
                        ->attendeeStatus(auth()->user(), [
                            BookingAttendeeStatus::Accepted,
                            BookingAttendeeStatus::Tentative,
                        ]);
                }),
            'history' => Tab::make(__('History'))
                ->modifyQueryUsing(function (Builder $query): Builder {
                    /** @var Builder<Booking> $query */
                    return $query->beforeToday();
                }),
        ];
    }

    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        $this->tableSort = null;
    }
}
