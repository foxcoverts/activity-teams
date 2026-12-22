<?php

namespace App\Filament\Admin\Resources\Teams\Schemas;

use App\Enums\BookingStartProblem;
use App\Enums\BrandColor;
use App\Enums\MembershipRole;
use App\Enums\TeamFeature;
use App\Filament\Support\Forms\PersonSelect;
use App\Filament\Teams\Resources\Bookings\Schemas\BookingForm;
use App\Models\Team;
use App\Support\Avatars;
use App\Support\BookingDuration;
use App\Support\BookingSchedule;
use App\Support\BookingStartExpression;
use App\Support\TwoWordMailFromName;
use App\Support\ValidBookingStartExpression;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class TeamForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Team Details'))
                    ->columns(1)->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->live(onBlur: true),
                        TextInput::make('slug')
                            ->live(onBlur: true)
                            ->helperText(__('Leave blank to generate from the name.'))
                            ->alphaDash()
                            ->unique(ignoreRecord: true)
                            ->prefix('/')
                            ->visible(fn (string $operation): bool => $operation === 'edit'),
                        Select::make('color')
                            ->label(__('Colour'))
                            ->options(fn (): array => collect(BrandColor::cases())
                                ->mapWithKeys(fn (BrandColor $color): array => [
                                    $color->value => '<span class="flex items-center gap-2">'
                                        .'<img src="'.e(Avatars::brandSwatchUrl($color, 24)).'" alt="" width="20" height="20" class="size-5 rounded" />'
                                        .e($color->getLabel())
                                        .'</span>',
                                ])
                                ->all())
                            ->allowHtml()
                            ->native(false)
                            ->searchable()
                            ->nullable()
                            ->placeholder(__('Automatic from name'))
                            ->helperText(__('Leave blank to derive from the team name (updates if the name changes). Pick a colour to lock it.')),
                        PersonSelect::make('manager_id')
                            ->label(__('First manager'))
                            ->relationship('managers', 'name')
                            ->pivotData([
                                'role' => MembershipRole::Manager,
                            ])
                            ->visible(fn (string $operation): bool => $operation === 'create'),
                    ]),
                Section::make(__('Features'))
                    ->icon(Heroicon::OutlinedPuzzlePiece)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('features.'.TeamFeature::Tasks->value)
                            ->label(TeamFeature::Tasks->getLabel())
                            ->helperText(__('Show Tasks in the team navigation and allow attaching tasks to bookings.'))
                            ->default(false),
                        Toggle::make('features.'.TeamFeature::Debrief->value)
                            ->label(TeamFeature::Debrief->getLabel())
                            ->helperText(__('Expect a post-session debrief, chase the lead, and show outstanding debriefs to managers. Turning this on starts chasing from now; older sessions can still be debriefed but are not chased.'))
                            ->default(false),
                        Toggle::make('features.'.TeamFeature::Shop->value)
                            ->label(TeamFeature::Shop->getLabel())
                            ->helperText(__('Show the Merchandise group in the team navigation for catalogue items and issued kit.'))
                            ->default(false)
                            ->live(),
                    ]),
                Section::make(__('Booking defaults'))
                    ->icon(Heroicon::OutlinedClock)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('default_booking_start')
                            ->label(__('Default start'))
                            ->default(BookingSchedule::DEFAULT_START)
                            ->required()
                            ->maxLength(BookingStartExpression::MAX_LENGTH)
                            ->live(onBlur: true)
                            ->rule(fn (): ValidBookingStartExpression => new ValidBookingStartExpression(BookingForm::defaultTimezone()))
                            ->helperText(fn (Get $get): string => self::startPreview($get)),
                        TextInput::make('duration_hours')
                            ->label(__('Default duration: hours'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(intdiv(BookingDuration::MAX, 60))
                            ->required()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (TextInput $component, ?Team $record): void {
                                $component->state(BookingDuration::split(
                                    $record?->bookingSchedule()->durationInMinutes() ?? BookingSchedule::DEFAULT_DURATION,
                                )['hours']);
                            }),
                        TextInput::make('duration_minutes')
                            ->label(__('Default duration: minutes'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(59)
                            ->required()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (TextInput $component, ?Team $record): void {
                                $component->state(BookingDuration::split(
                                    $record?->bookingSchedule()->durationInMinutes() ?? BookingSchedule::DEFAULT_DURATION,
                                )['minutes']);
                            })
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                $total = BookingDuration::combine((int) $get('duration_hours'), (int) $value);

                                if (! BookingDuration::isWithinBounds($total)) {
                                    $fail(__('Use a duration between :min minutes and :max hours.', [
                                        'min' => BookingDuration::MIN,
                                        'max' => intdiv(BookingDuration::MAX, 60),
                                    ]));
                                }
                            }),
                        Hidden::make('default_booking_duration')
                            ->dehydrateStateUsing(fn (Get $get): int => BookingDuration::combine(
                                (int) $get('duration_hours'),
                                (int) $get('duration_minutes'),
                            )),
                    ]),
                Section::make(__('Mail'))
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->columns(1)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('mail_from_name')
                            ->label(__('From name'))
                            ->placeholder(fn (Get $get, ?Team $record): string => (string) ($get('name') ?: $record?->name ?: ''))
                            ->helperText(fn (Get $get, ?Team $record): ?string => self::senderLine($get, $record))
                            ->live(onBlur: true)
                            ->maxLength(255)
                            ->rule(fn (Get $get): TwoWordMailFromName => new TwoWordMailFromName((string) ($get('name') ?: ''))),
                        TextInput::make('mail_from_local')
                            ->label(__('From address'))
                            ->live(onBlur: true)
                            ->placeholder(fn (Get $get, ?Team $record): string => self::previewTeam($get, $record)->defaultMailFromLocal())
                            ->suffix('@'.Team::mailFromDomain())
                            ->maxLength(255)
                            ->rule('regex:/^[a-zA-Z0-9!#$%&\'*+\\/=?^_`{|}~-]+(?:\\.[a-zA-Z0-9!#$%&\'*+\\/=?^_`{|}~-]+)*$/')
                            ->unique(ignoreRecord: true)
                            ->validationMessages([
                                'regex' => __('Enter a valid email local part.'),
                            ]),
                        TextInput::make('treasurer_email')
                            ->label(__('Treasurer email'))
                            ->email()
                            ->maxLength(255)
                            ->helperText(__('Optional. Prefills the request when approving a shop order that needs payment.'))
                            ->visible(fn (Get $get): bool => (bool) $get('features.'.TeamFeature::Shop->value)),
                    ]),
            ]);
    }

    private static function startPreview(Get $get): string
    {
        $expression = (string) $get('default_booking_start');
        $timezone = BookingForm::defaultTimezone();

        if (BookingStartExpression::problem($expression, $timezone) instanceof BookingStartProblem) {
            return __('Relative to today, for example “next Saturday 10:00” or “next Sunday 09:30”.');
        }

        $start = BookingStartExpression::resolve($expression, $timezone);

        return __('New bookings would start :start.', [
            'start' => $start?->format('D j M Y, H:i') ?? '',
        ]);
    }

    private static function senderLine(Get $get, ?Team $record): ?string
    {
        $team = self::previewTeam($get, $record);

        if ($team->mailFromName() === '') {
            return null;
        }

        return __('Mail is sent as :name <:address>', [
            'name' => $team->mailFromName(),
            'address' => $team->mailFromAddress(),
        ]);
    }

    private static function previewTeam(Get $get, ?Team $record): Team
    {
        return new Team([
            'name' => $get('name') ?: $record?->name,
            'slug' => $get('slug') ?: $record?->slug,
            'mail_from_name' => $get('mail_from_name'),
            'mail_from_local' => $get('mail_from_local'),
        ]);
    }
}
