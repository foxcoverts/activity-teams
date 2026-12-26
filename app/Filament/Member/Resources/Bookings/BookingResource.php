<?php

namespace App\Filament\Member\Resources\Bookings;

use App\Enums\BookingStatus;
use App\Filament\Bookings\BookingActivityColumn;
use App\Filament\Bookings\BookingStartDateGroup;
use App\Filament\Bookings\SearchesBookingsGlobally;
use App\Filament\Member\Resources\Bookings\Pages\ListBookings;
use App\Filament\Support\Tables\EnumSelectFilter;
use App\Filament\Support\Tables\TeamColumn;
use App\Filament\Support\Tables\TeamFilter;
use App\Filament\Teams\Resources\Bookings\BookingResource as TeamsBookingResource;
use App\Models\Booking;
use App\Tours\TourTarget;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BookingResource extends Resource
{
    use SearchesBookingsGlobally;

    protected static ?string $model = Booking::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'display_name';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<Booking>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Booking> $query */
        $query = parent::getEloquentQuery();

        return $query
            ->with(['activity', 'audience', 'team', 'venue', 'attendees'])
            ->forUser(auth()->user());
    }

    public static function viewUrl(Booking $booking): string
    {
        $booking->loadMissing('team');

        return TeamsBookingResource::getUrl('view', ['record' => $booking], panel: 'teams', tenant: $booking->team);
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        if (! $record instanceof Booking || ! static::canView($record)) {
            return null;
        }

        return static::viewUrl($record);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->extraAttributes(TourTarget::attributes('member.bookings.list'))
            ->recordUrl(fn (Booking $record): string => static::viewUrl($record))
            ->defaultGroup(BookingStartDateGroup::make())
            ->groupingSettingsHidden()
            ->recordClasses(fn (Booking $record): array => BookingActivityColumn::attendanceRecordClasses($record))
            ->columns([
                TextColumn::make('start_at')
                    ->label(__('Start'))
                    ->formatStateUsing(fn (mixed $state, Booking $record): string => $record->start_at
                        ->timezone($record->timezone)
                        ->format('H:i'))
                    ->verticallyAlignStart()
                    ->width('1%')
                    ->grow(false)
                    ->sortable(),
                BookingActivityColumn::make(),
                TeamColumn::make('team.name')
                    ->label(__('Team'))
                    ->heading(false)
                    ->grow(false)
                    ->visible(fn (HasTable $livewire): bool => blank($livewire->getTableFilterState('team_id')['value'] ?? null)),
                BookingActivityColumn::attendanceStatusColumn(),
            ])
            ->filters([
                EnumSelectFilter::make('status')->options(BookingStatus::class),
                TeamFilter::make('team_id')
                    ->label(__('Team'))
                    ->options(fn (): array => auth()->user()?->teams()->orderBy('teams.name')->pluck('teams.name', 'teams.id')->all() ?? []),
            ])
            ->recordActions([
                ViewAction::make()
                    ->url(fn (Booking $record): string => static::viewUrl($record)),
            ])
            ->defaultSort('start_at');
    }

    /**
     * @return PageRegistration[]
     */
    public static function getPages(): array
    {
        return [
            'index' => ListBookings::route('/'),
        ];
    }
}
