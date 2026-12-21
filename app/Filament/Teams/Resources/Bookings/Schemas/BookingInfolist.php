<?php

namespace App\Filament\Teams\Resources\Bookings\Schemas;

use App\Enums\BookingStatus;
use App\Enums\TeamFeature;
use App\Enums\WeatherCondition;
use App\Filament\Support\Infolists\LocationEntry;
use App\Filament\Support\Infolists\PersonEntry;
use App\Filament\Support\Infolists\WeatherEntry;
use App\Models\Booking;
use App\Models\User;
use App\Support\BookingWhen;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;

class BookingInfolist
{
    public const string DETAILS_KEY = 'booking-details';

    public static function configure(Schema $schema): Schema
    {
        return $schema->components(static::components());
    }

    /**
     * @return Section[]
     */
    public static function components(): array
    {
        return [
            Section::make(fn (?Booking $record): string => __(':Status booking', [
                'status' => $record?->status->getLabel() ?? __('Booking'),
            ]))
                ->key(self::DETAILS_KEY, isInheritable: false)
                ->icon(fn (?Booking $record): Heroicon => ($record->status ?? BookingStatus::Tentative)->getIcon())
                ->iconColor(fn (?Booking $record): array => $record?->isPast()
                    ? Palette::neutral()
                    : ($record->status ?? BookingStatus::Tentative)->getColor())
                ->afterHeader([
                    static::endedBadge(),
                ])
                ->footer([
                    WeatherEntry::attribution(),
                ])
                ->columns(1)
                ->columnSpanFull()
                ->extraAttributes(fn (Booking $record): array => [
                    ...TourTarget::attributes('member.booking.details'),
                    ...WeatherEntry::sectionAttributes($record),
                ])
                ->schema([
                    TextEntry::make('when')
                        ->label(__('When'))
                        ->state(fn (Booking $record): string => BookingWhen::format($record)),
                    LocationEntry::make(),
                    WeatherEntry::make(),
                    TextEntry::make('activity_title')
                        ->label(__('Activity'))
                        ->state(fn (Booking $record): string => $record->activityTitle())
                        ->icon(fn (Booking $record): ?Heroicon => filled($record->activity_label)
                            && $record->activity !== null
                            ? Heroicon::OutlinedInformationCircle
                            : null)
                        ->iconPosition('after')
                        ->tooltip(fn (Booking $record): ?string => filled($record->activity_label)
                            && $record->activity !== null
                            ? __('Original activity: :name', ['name' => $record->activity->name])
                            : null),
                    TextEntry::make('audience.name')
                        ->label(__('Audience'))
                        ->visible(fn (Booking $record): bool => filled($record->audience?->name)),
                    TextEntry::make('group_name')
                        ->label(__('Group'))
                        ->visible(fn (Booking $record): bool => filled($record->group_name))
                        ->columnSpanFull(),
                    TextEntry::make('notes')
                        ->label(__('Notes'))
                        ->markdown()
                        ->visible(fn (Booking $record): bool => filled($record->notes))
                        ->columnSpanFull(),
                    TextEntry::make('lead_instructor_notes')
                        ->label(__('Lead instructor notes'))
                        ->markdown()
                        ->visible(function (Booking $record): bool {
                            $user = auth()->user();
                            $record->loadMissing('team');

                            return $record->requires_lead_instructor
                                && filled($record->lead_instructor_notes)
                                && $user instanceof User
                                && $record->team !== null
                                && ($record->isLead($user) || $user->manages($record->team));
                        })
                        ->extraAttributes(TourTarget::attributes('member.booking.lead-notes'))
                        ->columnSpanFull(),
                ]),
            Section::make(__('Debrief'))
                ->icon(Heroicon::OutlinedDocumentCheck)
                ->columns(1)
                ->columnSpanFull()
                ->visible(function (Booking $record): bool {
                    $record->loadMissing(['team', 'debrief.equipmentSets', 'debrief.completedBy']);

                    return $record->team !== null
                        && $record->team->featureEnabled(TeamFeature::Debrief)
                        && $record->debrief !== null;
                })
                ->schema([
                    TextEntry::make('debrief.hours')
                        ->label(__('Operating hours'))
                        ->placeholder('-'),
                    TextEntry::make('debrief.participant_count')
                        ->label(__('Participant numbers'))
                        ->placeholder('-'),
                    TextEntry::make('debrief.weather')
                        ->label(__('Weather'))
                        ->formatStateUsing(fn (?WeatherCondition $state): ?string => $state?->getLabel())
                        ->icon(fn (?WeatherCondition $state): ?string => $state?->getIcon())
                        ->iconColor(fn (?WeatherCondition $state): ?array => $state?->getColor())
                        ->visible(fn (Booking $record): bool => $record->debrief?->weather !== null),
                    TextEntry::make('debrief.notes')
                        ->label(__('Notes'))
                        ->visible(fn (Booking $record): bool => filled($record->debrief?->notes)),
                    TextEntry::make('debrief.equipmentSets.name')
                        ->label(__('Equipment used'))
                        ->badge()
                        ->placeholder('-')
                        ->visible(fn (Booking $record): bool => $record->debrief?->equipmentSets->isNotEmpty() ?? false),
                    TextEntry::make('debrief.completed_at')
                        ->label(__('Completed'))
                        ->dateTime('j M Y, H:i')
                        ->placeholder('-'),
                    PersonEntry::make('debrief.completedBy.name')
                        ->label(__('Completed by'))
                        ->placeholder('-')
                        ->memberUrl()
                        ->description(fn (Booking $record): ?string => $record->debrief?->completedByRoleLabel()),
                ]),
        ];
    }

    protected static function endedBadge(): Text
    {
        return Text::make(__('Ended'))
            ->badge()
            ->size(Size::Small)
            ->color(Palette::neutral())
            ->visible(fn (?Booking $record): bool => $record?->isPast() ?? false);
    }
}
