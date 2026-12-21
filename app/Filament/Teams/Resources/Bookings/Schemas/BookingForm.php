<?php

namespace App\Filament\Teams\Resources\Bookings\Schemas;

use App\Enums\BookingStatus;
use App\Filament\Forms\Components\TimezoneSelect;
use App\Filament\Venues\VenueLocationSchema;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\Team;
use App\Models\Venue;
use App\Support\BookingSchedule;
use App\Tours\TourTarget;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\FusedGroup;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Livewire\Component as LivewireComponent;

class BookingForm
{
    public const OTHER_ACTIVITY = 'other';

    public const OTHER_VENUE = 'other';

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(fn (?Booking $record): string => __(':Status booking', [
                    'status' => $record?->status->getLabel() ?? __('New'),
                ]))
                    ->icon(fn (?Booking $record): Heroicon => ($record->status ?? BookingStatus::Tentative)->getIcon())
                    ->iconColor(fn (?Booking $record): array => ($record->status ?? BookingStatus::Tentative)->getColor())
                    ->columnSpanFull()
                    ->schema([
                        ...static::detailComponents(),
                    ]),
            ]);
    }

    /**
     * @return list<Component>
     */
    public static function detailComponents(): array
    {
        return [
            Select::make('activity_id')
                ->label(__('Activity'))
                ->options(fn (?Booking $record): array => static::activityOptions(
                    $record instanceof Booking && filled($record->activity_id)
                        ? (string) $record->activity_id
                        : null,
                ))
                ->default(fn (): ?string => self::teamDefault('activities'))
                ->searchable()
                ->selectablePlaceholder(false)
                ->extraFieldWrapperAttributes(TourTarget::attributes('teams.booking.activity'))
                ->visible(fn (?Booking $record): bool => static::teamHasCatalogActivities()
                    || ($record instanceof Booking && filled($record->activity_id)))
                ->live()
                ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                    // Keep a custom activity name when remapping catalog activities
                    // (e.g. Maintenance under Climbing → Climbing & Abseiling).
                    $activityId = is_string($state) ? $state : null;
                    $requiresLabel = $state === self::OTHER_ACTIVITY
                        || ! static::teamHasCatalogActivities()
                        || static::activityRequiresLabel($activityId);

                    $set(
                        'show_activity_label',
                        $requiresLabel || filled($get('activity_label')),
                    );

                    if ($state === self::OTHER_ACTIVITY) {
                        $set('audience_id', null);

                        return;
                    }

                    $offered = static::audienceOptions($activityId);
                    $current = $get('audience_id');

                    if (is_string($current) && array_key_exists($current, $offered)) {
                        return;
                    }

                    $set('audience_id', static::defaultAudienceId($activityId));
                })
                ->rule(fn (?Booking $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (blank($value) || $value === self::OTHER_ACTIVITY) {
                        return;
                    }

                    if (array_key_exists((string) $value, static::teamOptions('activities'))) {
                        return;
                    }

                    if ($record instanceof Booking && (string) $record->activity_id === (string) $value) {
                        return;
                    }

                    $fail(__('This activity is not on the team.'));
                })
                ->required(fn (?Booking $record): bool => static::teamHasCatalogActivities()
                    || ($record instanceof Booking && filled($record->activity_id)))
                ->suffixAction(
                    Action::make('showAs')
                        ->label(__('Set activity name'))
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->tooltip(__('Use a different name for this booking.'))
                        ->extraAttributes(TourTarget::attributes('teams.booking.activity-label-toggle'))
                        ->visible(fn (Get $get, ?Booking $record): bool => (
                            static::teamHasCatalogActivities()
                            || ($record instanceof Booking && filled($record->activity_id))
                        )
                            && $get('activity_id') !== self::OTHER_ACTIVITY
                            && ! static::activityRequiresLabel(is_string($get('activity_id')) ? $get('activity_id') : null)
                            && ! $get('show_activity_label'))
                        ->action(function (Set $set, LivewireComponent $livewire): void {
                            $set('show_activity_label', true);

                            $livewire->js(
                                'setTimeout(() => document.getElementById('.Js::from('booking-activity-label')->toHtml().')?.focus(), 50)',
                            );
                        }),
                ),
            Hidden::make('show_activity_label')
                ->default(false)
                ->dehydrated(false),
            TextInput::make('activity_label')
                ->label(__('Activity name'))
                ->id('booking-activity-label')
                ->extraFieldWrapperAttributes(TourTarget::attributes('teams.booking.activity-label'))
                ->placeholder(function (Get $get, ?Booking $record): ?string {
                    $activityId = $get('activity_id');

                    if ($activityId === self::OTHER_ACTIVITY || ! static::teamHasCatalogActivities()) {
                        return __('Enter an activity name');
                    }

                    $currentId = $record instanceof Booking && filled($record->activity_id)
                        ? (string) $record->activity_id
                        : null;

                    return static::activityOptions($currentId)[(string) $activityId] ?? null;
                })
                ->maxLength(255)
                ->live(onBlur: true)
                ->visible(fn (Get $get): bool => ! static::teamHasCatalogActivities()
                    || $get('activity_id') === self::OTHER_ACTIVITY
                    || static::activityRequiresLabel(is_string($get('activity_id')) ? $get('activity_id') : null)
                    || (bool) $get('show_activity_label'))
                ->required(fn (Get $get): bool => ! static::teamHasCatalogActivities()
                    || $get('activity_id') === self::OTHER_ACTIVITY
                    || static::activityRequiresLabel(is_string($get('activity_id')) ? $get('activity_id') : null)),
            Select::make('audience_id')
                ->label(__('Audience'))
                ->options(fn (Get $get): array => static::audienceOptions(is_string($get('activity_id')) ? $get('activity_id') : null))
                ->default(fn (): ?string => static::defaultAudienceId(self::teamDefault('activities')))
                ->selectablePlaceholder(false)
                ->visible(fn (Get $get): bool => static::teamHasCatalogActivities()
                    && $get('activity_id') !== self::OTHER_ACTIVITY)
                ->required(fn (Get $get): bool => static::teamHasCatalogActivities()
                    && $get('activity_id') !== self::OTHER_ACTIVITY),
            TextInput::make('group_name')
                ->maxLength(255),
            Grid::make(['default' => 1, 'sm' => 6])
                ->key('schedule_groups')
                ->extraAttributes(TourTarget::attributes('teams.booking.when'))
                ->schema([
                    FusedGroup::make([
                        DatePicker::make('start_date')
                            ->label(__('Date'))
                            ->default(fn (): string => static::defaultScheduleStart()->toDateString())
                            ->live()
                            ->afterStateUpdated(function (mixed $state, mixed $old, Set $set, Get $get): void {
                                static::shiftEndToKeepDuration($state, $old, true, $set, $get);
                            })
                            ->required()
                            ->columnSpan(['sm' => 2]),
                        TimePicker::make('start_time')
                            ->label(__('Start'))
                            ->seconds(false)
                            ->default(fn (): string => static::defaultScheduleStart()->format('H:i'))
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (mixed $state, mixed $old, Set $set, Get $get): void {
                                static::shiftEndToKeepDuration($state, $old, false, $set, $get);
                            })
                            ->required()
                            ->columnSpan(['sm' => 1]),
                    ])
                        ->key('start_schedule')
                        ->label(__('Start'))
                        ->columns(['default' => 1, 'sm' => 3])
                        ->columnSpan(['default' => 1, 'sm' => 3]),
                    FusedGroup::make([
                        TimePicker::make('end_time')
                            ->label(__('End'))
                            ->seconds(false)
                            ->default(fn (): string => static::defaultScheduleEnd()->format('H:i'))
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (mixed $state, mixed $old, Set $set, Get $get): void {
                                static::updateEndTime($state, $old, $set, $get);
                            })
                            ->required()
                            ->columnSpan(['sm' => 1]),
                        DatePicker::make('end_date')
                            ->label(__('Date'))
                            ->default(fn (): string => static::defaultScheduleEnd()->toDateString())
                            ->live()
                            ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                                static::updateEndDate($state, $set, $get);
                            })
                            ->minDate(fn (Get $get): mixed => $get('start_date'))
                            ->visible(fn (Get $get, string $operation): bool => static::shouldShowEndDate($get, $operation))
                            ->required()
                            ->columnSpan(['sm' => 2]),
                    ])
                        ->key('end_schedule')
                        ->label(__('End'))
                        ->extraAttributes(['class' => 'booking-end-schedule'])
                        ->columns(fn (Get $get, string $operation): array => [
                            'default' => 1,
                            'sm' => static::shouldShowEndDate($get, $operation) ? 3 : 1,
                        ])
                        ->columnSpan(fn (Get $get, string $operation): array => [
                            'default' => 1,
                            'sm' => static::shouldShowEndDate($get, $operation) ? 3 : 1,
                        ]),
                ]),
            TimezoneSelect::make('timezone')
                ->searchable()
                ->required()
                ->selectablePlaceholder(false)
                ->default(static::defaultTimezone())
                ->live()
                ->afterStateUpdated(function (mixed $state, mixed $old, Set $set, Get $get): void {
                    static::changeScheduleTimezone($state, $old, $set, $get);
                })
                ->columnSpanFull(),
            Toggle::make('confirm_past')
                ->label(__('This booking starts in the past'))
                ->helperText(fn (string $operation): string => $operation === 'edit'
                    ? __('Check here to confirm you want to move this booking into the past.')
                    : __('Check here to confirm you want to create this booking in the past.'))
                ->visible(fn (Get $get, string $operation, ?Booking $record): bool => static::shouldConfirmPastStart(
                    $get,
                    $operation,
                    $record,
                ))
                ->accepted(fn (Get $get, string $operation, ?Booking $record): bool => static::shouldConfirmPastStart(
                    $get,
                    $operation,
                    $record,
                ))
                ->validationMessages([
                    'accepted' => fn (string $operation): string => $operation === 'edit'
                        ? __('Confirm that you want to move this booking into the past.')
                        : __('Confirm that this booking starts in the past.'),
                ])
                ->dehydrated(false)
                ->default(false)
                ->columnSpanFull(),
            Select::make('venue_id')
                ->label(__('Venue'))
                ->options(fn (): array => static::venueOptions())
                ->default(fn (): ?string => self::teamDefault('venues'))
                ->selectablePlaceholder(false)
                ->searchable()
                ->live()
                ->required()
                ->extraFieldWrapperAttributes(TourTarget::attributes('teams.booking.venue'))
                ->afterStateUpdated(function (mixed $state): void {
                    $team = Filament::getTenant();

                    if (! $team instanceof Team || ! is_string($state) || $state === self::OTHER_VENUE) {
                        return;
                    }

                    $venue = Venue::query()->find($state);

                    if (
                        $venue instanceof Venue
                        && ! $team->venues()->whereKey($venue->getKey())->exists()
                    ) {
                        $team->addVenue($venue);
                    }
                })
                ->createOptionForm(fn (): array => VenueLocationSchema::creationSteps())
                ->createOptionAction(fn (Action $action): Action => $action
                    ->steps(fn (): array => VenueLocationSchema::creationSteps())
                    ->modifyWizardUsing(fn (Wizard $wizard): Wizard => VenueLocationSchema::prepareActionWizard($wizard))
                )
                ->createOptionUsing(function (array $data): string {
                    $team = Filament::getTenant();

                    if (! $team instanceof Team) {
                        throw ValidationException::withMessages([
                            'venue_id' => __('Choose a team.'),
                        ]);
                    }

                    $similarVenueId = $data['similar_venue_id'] ?? null;

                    if (! is_string($similarVenueId) || $similarVenueId === '') {
                        VenueLocationSchema::validateCatalogName($data);
                    }

                    $venue = is_string($similarVenueId) && $similarVenueId !== ''
                        ? Venue::query()->findOrFail($similarVenueId)
                        : Venue::query()->create(Arr::only($data, VenueLocationSchema::venueAttributes(
                            includeCentreQualifications: true,
                        )));

                    $team->addVenue($venue);

                    return (string) $venue->getKey();
                }),
            ...VenueLocationSchema::components(
                visible: fn (Get $get): bool => $get('venue_id') === self::OTHER_VENUE,
            ),
            MarkdownEditor::make('notes')
                ->label(__('Team notes'))
                ->columnSpanFull(),
            MarkdownEditor::make('lead_instructor_notes')
                ->helperText('These notes will be visible to the Lead instructor. You can use these to share access arrangements, gate codes, etc.')
                ->visible(fn (Get $get): bool => (bool) ($get('requires_lead_instructor') ?? true))
                ->columnSpanFull(),
            Section::make(__('Settings'))
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->collapsed()
                ->columns(1)
                ->columnSpanFull()
                ->schema([
                    Toggle::make('requires_lead_instructor')
                        ->label(__('Require lead instructor'))
                        ->helperText(__('Turn off for events led by someone outside the team. Record the organiser in the notes if needed.'))
                        ->default(true)
                        ->live(),
                ]),
        ];
    }

    public static function activityRequiresLabel(?string $activityId): bool
    {
        if ($activityId === null || $activityId === self::OTHER_ACTIVITY) {
            return false;
        }

        return (bool) Activity::query()
            ->whereKey($activityId)
            ->where('requires_activity_label', true)
            ->exists();
    }

    /**
     * @return array<string, string>
     */
    public static function teamOptions(string $relation): array
    {
        $team = Filament::getTenant();

        if (! $team instanceof Team) {
            return [];
        }

        $query = $team->{$relation}()->orderBy('name');

        if ($relation === 'activities') {
            $query->withAudiences();
        }

        return $query
            ->pluck('name', $relation === 'activities' ? 'activities.id' : 'venues.id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function activityOptions(?string $currentActivityId = null): array
    {
        $options = static::teamOptions('activities');

        if (
            filled($currentActivityId)
            && $currentActivityId !== self::OTHER_ACTIVITY
            && ! array_key_exists($currentActivityId, $options)
        ) {
            $activity = Activity::query()->find($currentActivityId);
            $name = $activity instanceof Activity ? $activity->name : $currentActivityId;
            $team = Filament::getTenant();
            $onTeam = $team instanceof Team
                && $team->activities()->whereKey($currentActivityId)->exists();

            $options[$currentActivityId] = $onTeam
                ? __(':name (no audiences)', ['name' => $name])
                : __(':name (removed from team)', ['name' => $name]);
        }

        return [
            ...$options,
            self::OTHER_ACTIVITY => __('Other'),
        ];
    }

    public static function teamHasCatalogActivities(): bool
    {
        $team = Filament::getTenant();

        return $team instanceof Team && $team->activities()->withAudiences()->exists();
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public static function venueOptions(): array
    {
        // Ungrouped special option first (Pass cupboard pattern) so it stays findable
        // above long team/catalogue lists.
        $options = [
            self::OTHER_VENUE => __('Private address'),
        ];

        $team = Filament::getTenant();

        if (! $team instanceof Team) {
            return $options;
        }

        $teamVenues = $team->venues()
            ->orderBy('venues.name')
            ->get(['venues.id', 'venues.name', 'venues.street', 'venues.city', 'venues.region', 'venues.postcode'])
            ->mapWithKeys(fn (Venue $venue): array => [
                (string) $venue->getKey() => $venue->optionLabel(),
            ])
            ->all();
        $otherVenues = Venue::selectOptions(
            Venue::query()->whereDoesntHave(
                'teams',
                fn (Builder $teams) => $teams->whereKey($team->getKey()),
            ),
        );

        if ($teamVenues !== []) {
            $options[__('This team')] = $teamVenues;
        }

        if ($otherVenues !== []) {
            $options[__('Other teams')] = $otherVenues;
        }

        return $options;
    }

    private static function teamDefault(string $relation): ?string
    {
        $team = Filament::getTenant();
        $defaultId = match ($relation) {
            'activities' => $team instanceof Team ? $team->default_activity_id : null,
            'venues' => $team instanceof Team ? $team->default_venue_id : null,
            default => null,
        };

        return $defaultId === null ? null : (string) $defaultId;
    }

    /**
     * @return array<string, string>
     */
    public static function audienceOptions(?string $activityId): array
    {
        if (blank($activityId)) {
            return [];
        }

        return Audience::query()
            ->whereHas(
                'activityAudiences',
                fn ($query) => $query->where('activity_id', $activityId),
            )
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function defaultAudienceId(?string $activityId): ?string
    {
        $team = Filament::getTenant();

        if (! $team instanceof Team || blank($activityId)) {
            return null;
        }

        $activity = Activity::query()->find($activityId);

        if (! $activity instanceof Activity) {
            return null;
        }

        $audienceId = $team->defaultAudienceFor($activity)?->getKey();

        return $audienceId === null ? null : (string) $audienceId;
    }

    public static function defaultTimezone(): string
    {
        $timezone = auth()->user()?->timezone;

        if ($timezone instanceof DateTimeZone) {
            return $timezone->getName();
        }

        return filled($timezone) ? (string) $timezone : 'Europe/London';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function hydrateBookingFormData(array $data, Booking $booking): array
    {
        $data = static::hydrateScheduleData($data);

        if (blank($data['activity_id'] ?? null)) {
            $data['activity_id'] = self::OTHER_ACTIVITY;
        }

        $data['show_activity_label'] = $data['activity_id'] !== self::OTHER_ACTIVITY
            && filled($data['activity_label'] ?? null);

        $privateVenue = Venue::query()->onlyPrivate()
            ->where('booking_id', $booking->getKey())
            ->whereKey($booking->venue_id)
            ->first();

        if ($privateVenue instanceof Venue) {
            $data['venue_id'] = self::OTHER_VENUE;

            foreach (VenueLocationSchema::venueAttributes() as $attribute) {
                $data[$attribute] = $privateVenue->{$attribute};
            }

            $data['has_map_pin'] = $privateVenue->coords !== null;
        }

        return $data;
    }

    public static function scheduleTimezone(Get $get): string
    {
        $timezone = $get('timezone');

        return filled($timezone) ? (string) $timezone : static::defaultTimezone();
    }

    public static function shouldShowEndDate(Get $get, string $operation): bool
    {
        return $operation === 'edit'
            || (filled($get('end_date')) && $get('end_date') !== $get('start_date'));
    }

    public static function shouldConfirmPastStart(Get $get, string $operation, ?Booking $record = null): bool
    {
        $start = static::scheduleStartFromGet($get);

        if (! $start instanceof Carbon || ! $start->lt(now())) {
            return false;
        }

        if ($operation === 'create') {
            return true;
        }

        if ($operation !== 'edit') {
            return false;
        }

        $previousStart = $record?->start_at;

        return $previousStart === null || ! $previousStart->lt(now());
    }

    public static function scheduleStartFromGet(Get $get): ?Carbon
    {
        return self::makeScheduleDateTime(
            $get('start_date'),
            $get('start_time'),
            static::scheduleTimezone($get),
        );
    }

    public static function defaultScheduleStart(): CarbonImmutable
    {
        return self::defaultBookingSchedule()->start(static::defaultTimezone());
    }

    public static function defaultScheduleEnd(): CarbonImmutable
    {
        return self::defaultBookingSchedule()->end(static::defaultTimezone());
    }

    private static function defaultBookingSchedule(): BookingSchedule
    {
        $team = Filament::getTenant();

        return $team instanceof Team ? $team->bookingSchedule() : new BookingSchedule;
    }

    public static function shiftEndToKeepDuration(mixed $state, mixed $old, bool $isDate, Set $set, Get $get): void
    {
        $timezone = static::scheduleTimezone($get);
        $startDate = $isDate ? $state : $get('start_date');
        $startTime = $isDate ? $get('start_time') : $state;
        $previousStartDate = $isDate ? $old : $get('start_date');
        $previousStartTime = $isDate ? $get('start_time') : $old;
        $start = self::makeScheduleDateTime($startDate, $startTime, $timezone);

        if (! $start instanceof Carbon) {
            return;
        }

        $previousStart = self::makeScheduleDateTime($previousStartDate, $previousStartTime, $timezone);
        $end = self::makeScheduleDateTime(
            $get('end_date') ?: $get('start_date'),
            $get('end_time'),
            $timezone,
        );
        $duration = ($previousStart instanceof Carbon && $end instanceof Carbon)
            ? max(0, (int) $previousStart->diffInSeconds($end, absolute: false))
            : 7200;

        self::setEndSchedule($start->addSeconds($duration), $set);
    }

    public static function updateEndTime(mixed $state, mixed $old, Set $set, Get $get): void
    {
        $timezone = static::scheduleTimezone($get);
        $start = self::makeScheduleDateTime($get('start_date'), $get('start_time'), $timezone);
        $endDate = self::dateValue($get('end_date')) ?? self::dateValue($get('start_date'));
        $endTime = self::timeValue($state);
        $previousEndTime = self::timeValue($old);

        if (! $start instanceof Carbon || $endDate === null || $endTime === null) {
            return;
        }

        $startDate = $start->toDateString();

        if ($endDate === $startDate && $endTime < $start->format('H:i')) {
            $endDate = $start->copy()->addDay()->toDateString();
        } elseif (
            $endDate === $start->copy()->addDay()->toDateString()
            && $previousEndTime !== null
            && $previousEndTime < $start->format('H:i')
            && $endTime >= $start->format('H:i')
        ) {
            $endDate = $startDate;
        }

        $end = self::makeScheduleDateTime($endDate, $endTime, $timezone);

        if ($end instanceof Carbon) {
            self::setEndSchedule($end, $set);
        }
    }

    public static function updateEndDate(mixed $state, Set $set, Get $get): void
    {
        $start = self::makeScheduleDateTime(
            $get('start_date'),
            $get('start_time'),
            static::scheduleTimezone($get),
        );
        $endDate = self::dateValue($state);
        $endTime = self::timeValue($get('end_time'));

        if (
            $start instanceof Carbon
            && $endDate === $start->toDateString()
            && $endTime !== null
            && $endTime < $start->format('H:i')
        ) {
            $set('end_time', $start->format('H:i'));
        }
    }

    public static function changeScheduleTimezone(mixed $state, mixed $old, Set $set, Get $get): void
    {
        if (blank($state) || blank($old) || $state === $old) {
            return;
        }

        $start = self::makeScheduleDateTime($get('start_date'), $get('start_time'), (string) $old);
        $end = self::makeScheduleDateTime(
            $get('end_date') ?: $get('start_date'),
            $get('end_time'),
            (string) $old,
        );

        if ($start instanceof Carbon) {
            $start = $start->setTimezone((string) $state);
            $set('start_date', $start->toDateString());
            $set('start_time', $start->format('H:i'));
        }

        if ($end instanceof Carbon) {
            self::setEndSchedule($end->setTimezone((string) $state), $set);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function hydrateScheduleData(array $data): array
    {
        $timezone = (string) ($data['timezone'] ?? config('app.timezone'));

        foreach (['start_at' => 'start', 'end_at' => 'end'] as $key => $prefix) {
            if (blank($data[$key] ?? null)) {
                continue;
            }

            $dateTime = Date::parse($data[$key])->setTimezone($timezone);
            $data["{$prefix}_date"] = $dateTime->toDateString();
            $data["{$prefix}_time"] = $dateTime->format('H:i');
        }

        unset($data['start_at'], $data['end_at']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mergeScheduleData(array $data): array
    {
        $timezone = (string) ($data['timezone'] ?? config('app.timezone'));
        $start = self::makeScheduleDateTime($data['start_date'] ?? null, $data['start_time'] ?? null, $timezone);
        $endDate = $data['end_date'] ?? $data['start_date'] ?? null;
        $end = self::makeScheduleDateTime($endDate, $data['end_time'] ?? null, $timezone);

        if (! $start instanceof Carbon || ! $end instanceof Carbon) {
            throw ValidationException::withMessages([
                'start_date' => __('A valid start date and time are required.'),
                'end_time' => __('A valid end date and time are required.'),
            ]);
        }

        if ($end->lessThan($start)) {
            throw ValidationException::withMessages([
                'end_date' => __('The end date and time must not be before the start.'),
            ]);
        }

        $data['start_at'] = $start->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        $data['end_at'] = $end->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        unset($data['start_date'], $data['start_time'], $data['end_date'], $data['end_time']);

        $selectedActivityId = $data['activity_id'] ?? null;

        if ($selectedActivityId === self::OTHER_ACTIVITY) {
            $data['activity_id'] = null;
            $data['audience_id'] = null;
        } elseif (! static::teamHasCatalogActivities()) {
            // Free-text mode, unless an orphan catalog activity is still selected on edit.
            if (blank($selectedActivityId) || ! Activity::query()->whereKey($selectedActivityId)->exists()) {
                $data['activity_id'] = null;
                $data['audience_id'] = null;
            }
        }

        $data['activity_label'] = filled($data['activity_label'] ?? null)
            ? trim((string) $data['activity_label'])
            : null;

        $isPrivateVenue = ($data['venue_id'] ?? null) === self::OTHER_VENUE;
        $data['private_venue'] = $isPrivateVenue
            ? Arr::only($data, VenueLocationSchema::venueAttributes())
            : null;

        if ($isPrivateVenue) {
            $data['venue_id'] = null;
        }

        foreach (VenueLocationSchema::venueAttributes() as $attribute) {
            unset($data[$attribute]);
        }

        unset(
            $data['show_activity_label'],
            $data['similar_venue_id'],
            $data['has_map_pin'],
            $data['map'],
        );

        return $data;
    }

    private static function makeScheduleDateTime(mixed $date, mixed $time, string $timezone): ?Carbon
    {
        $date = self::dateValue($date);
        $time = self::timeValue($time);

        if ($date === null || $time === null) {
            return null;
        }

        return Date::createFromFormat('!Y-m-d H:i', "{$date} {$time}", $timezone) ?: null;
    }

    private static function dateValue(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return Date::parse($value, config('app.timezone'))->toDateString();
    }

    private static function timeValue(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->format('H:i');
        }

        if (preg_match('/^\d{2}:\d{2}(?::\d{2})?$/', (string) $value) === 1) {
            return substr((string) $value, 0, 5);
        }

        return Date::parse($value, config('app.timezone'))->format('H:i');
    }

    private static function setEndSchedule(Carbon $end, Set $set): void
    {
        $set('end_date', $end->toDateString());
        $set('end_time', $end->format('H:i'));
    }
}
