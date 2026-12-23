<?php

namespace App\Filament\Teams\Resources\Bookings\RelationManagers;

use App\Actions\AddAttendeeAction;
use App\Actions\OverrideAttendanceAction;
use App\Actions\ResendBookingIcsAction;
use App\Enums\BookingAttendeeResponse;
use App\Enums\BookingAttendeeStatus;
use App\Filament\Bookings\ConfirmAttendeesAction;
use App\Filament\Support\Forms\PersonSelect;
use App\Filament\Support\Person;
use App\Filament\Support\SubmitsOnModEnter;
use App\Filament\Teams\Resources\Members\MemberResource;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\User;
use App\Support\BookingGuestList;
use App\Support\Palette;
use App\Tours\TourTarget;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use RuntimeException;

class AttendeesRelationManager extends RelationManager
{
    protected static ?string $title = 'Guest list';

    protected static string $relationship = 'attendees';

    public ?string $inviteSession = null;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $actor = auth()->user();

        if (! $ownerRecord instanceof Booking || ! $actor instanceof User) {
            return false;
        }

        $ownerRecord->loadMissing('team');

        if ($ownerRecord->team === null) {
            return false;
        }

        return $actor->isCurrentMemberOf($ownerRecord->team)
            || $actor->can('update', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([])
            ->content(fn (): View => $this->guestListContent())
            ->paginated(false)
            ->headerActions([
                ActionGroup::make([
                    Action::make('addToCalendar')
                        ->label(__('Add to Calendar'))
                        ->icon(Heroicon::OutlinedCalendarDays)
                        ->url(fn (): string => route('booking.show.ics', $this->booking()))
                        ->openUrlInNewTab(),
                    Action::make('sendToEmail')
                        ->label(__('Send to Email'))
                        ->icon(Heroicon::OutlinedEnvelope)
                        ->action(function (): void {
                            $user = auth()->user();

                            if (! $user instanceof User) {
                                return;
                            }

                            resolve(ResendBookingIcsAction::class)($this->booking(), $user, force: true, inviteWhenUnanswered: true);

                            Notification::make()
                                ->success()
                                ->title(__('Booking details have been sent to your email address.'))
                                ->send();
                        }),
                ])
                    ->label(__('Calendar'))
                    ->hiddenLabel()
                    ->tooltip(__('Calendar'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->button()
                    ->visible(fn (): bool => $this->canUseCalendarActions()),
                ConfirmAttendeesAction::make(),
                ActionGroup::make([
                    Action::make('invite')
                        ->icon(Heroicon::OutlinedPaperAirplane)
                        ->visible(fn (): bool => $this->canManageBooking() && $this->booking()->acceptsInvites())
                        ->modalHeading(__('Invite'))
                        ->modalIcon(Heroicon::OutlinedPaperAirplane)
                        ->modalSubmitAction(false)
                        ->modalCancelAction(false)
                        ->modalWidth(Width::TwoExtraLarge)
                        ->extraAttributes(TourTarget::attributes('teams.booking.invite'))
                        ->extraModalWindowAttributes([
                            'class' => 'modal-mobile-full',
                            ...TourTarget::attributes('teams.booking.invite-panel'),
                        ])
                        ->mountUsing(function (): void {
                            $this->inviteSession = (string) Str::ulid();
                        })
                        ->modalContent(fn (): View => view('filament.bookings.invite-attendees-host', [
                            'booking' => $this->booking(),
                            'inviteSession' => $this->inviteSession,
                        ])),
                    Action::make('add')
                        ->label(__('Add'))
                        ->icon(Heroicon::OutlinedUserPlus)
                        ->modalHeading(__('Add'))
                        ->modalIcon(Heroicon::OutlinedUserPlus)
                        ->extraAttributes(TourTarget::attributes('teams.booking.add'))
                        ->extraModalWindowAttributes(TourTarget::attributes('teams.booking.add-form'))
                        ->visible(fn (): bool => $this->canManageBooking()
                            && ! $this->booking()->isCancelled()
                            && (bool) auth()->user()?->can('create', [BookingAttendance::class, $this->booking()]))
                        ->schema([
                            $this->memberSelect(existing: false),
                            ...$this->attendanceFields(),
                        ])
                        ->action(function (array $data): void {
                            $manager = auth()->user();
                            $response = $this->responseFrom($data);
                            $attendee = User::query()->find($data['user_id'] ?? null);

                            if (! $manager instanceof User || ! $attendee instanceof User || ! $response instanceof BookingAttendeeResponse) {
                                return;
                            }

                            resolve(AddAttendeeAction::class)(
                                $this->booking(),
                                $attendee,
                                $manager,
                                $response->toStatus(),
                                $data['comment'] ?? null,
                            );

                            $this->attendanceChanged();
                        }),
                ])
                    ->label(__('People'))
                    ->hiddenLabel()
                    ->tooltip(__('People'))
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->button()
                    ->extraAttributes(TourTarget::attributes('teams.booking.people-menu'))
                    ->extraDropdownAttributes(TourTarget::attributes('teams.booking.people-choice'))
                    ->color(fn (): ?array => $this->booking()->isPast() ? Palette::neutral() : null)
                    ->visible(fn (): bool => $this->canManageBooking()
                        && ! ConfirmAttendeesAction::isAvailable($this->booking(), auth()->user())
                        && ($this->booking()->acceptsInvites()
                            || (! $this->booking()->isCancelled()
                                && (bool) auth()->user()?->can('create', [BookingAttendance::class, $this->booking()])))),
            ])
            ->recordActions([
                Action::make('personDetails')
                    ->modalHeading(fn (User $record): HtmlString => new HtmlString(
                        view('filament.bookings.contact-modal-heading', ['person' => $record])->render(),
                    ))
                    ->modalWidth(Width::Large)
                    ->extraModalWindowAttributes(fn (User $record): array => [
                        'class' => 'booking-contact-panel booking-person-panel modal-mobile-full',
                        'x-data' => '{ hasViewMember: '.($this->canShowViewMember($record) ? 'true' : 'false').' }',
                        'x-init' => "Alpine.store('bookingPersonDetails', { qualification: null })",
                        'x-bind:data-footer-open' => 'hasViewMember || ($store.bookingPersonDetails?.qualification != null)',
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelAction(false)
                    ->modalFooterActionsAlignment(Alignment::Start)
                    ->authorize(fn (User $record): bool => $this->canOpenPersonDetails($record))
                    ->modalFooterActions(fn (User $record): array => [
                        Action::make('backToQualifications')
                            ->label(__('Back'))
                            ->color('gray')
                            ->outlined()
                            ->alpineClickHandler('$store.bookingPersonDetails.qualification = null')
                            ->visible(fn (): bool => $this->canSeeQualifications($record))
                            ->extraAttributes([
                                'class' => 'booking-person-footer-back',
                                'x-show' => '$store.bookingPersonDetails?.qualification != null',
                                'x-cloak' => true,
                            ]),
                        Action::make('viewMember')
                            ->label(__('View member'))
                            ->icon(Heroicon::OutlinedUser)
                            ->color('gray')
                            ->url(fn (): string => MemberResource::getUrl(
                                'view',
                                ['record' => $record],
                                panel: 'teams',
                                tenant: $this->booking()->team,
                            ))
                            ->visible(fn (): bool => $this->canShowViewMember($record))
                            ->extraAttributes([
                                'class' => 'booking-person-footer-end',
                            ]),
                    ])
                    ->modalContent(function (User $record, array $arguments): View {
                        $showQualifications = $this->canSeeQualifications($record);
                        $showKeys = $this->canSeeHeldKeys($record);
                        $showContact = $this->canOpenContact($this->attendee($record));
                        $requested = $arguments['tab'] ?? null;
                        $allowed = array_values(array_filter([
                            $showQualifications ? 'qualifications' : null,
                            $showKeys ? 'keys' : null,
                            $showContact ? 'contact' : null,
                        ]));
                        $tab = is_string($requested) && in_array($requested, $allowed, true)
                            ? $requested
                            : ($allowed[0] ?? 'contact');

                        return view('filament.bookings.person-details-host', [
                            'booking' => $this->booking(),
                            'person' => $record,
                            'tab' => $tab,
                            'showQualifications' => $showQualifications,
                            'showKeys' => $showKeys,
                            'showContact' => $showContact,
                        ]);
                    }),
                Action::make('editAttendance')
                    ->label(__('Edit'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalHeading(__('Edit attendance'))
                    ->modalIcon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->extraModalWindowAttributes(TourTarget::attributes('teams.booking.edit-attendance-form'))
                    ->visible(fn (): bool => $this->canManageBooking())
                    ->authorize(function (User $record): bool {
                        $attendance = $record->attendance;

                        return $attendance instanceof BookingAttendance
                            && (bool) auth()->user()?->can('override', $attendance);
                    })
                    ->fillForm(fn (User $record): array => [
                        'user_id' => $record->getKey(),
                        'response' => BookingAttendeeResponse::tryFromStatus($record->attendance?->status)?->value,
                        'comment' => $record->attendance?->comment,
                    ])
                    ->schema([
                        $this->memberSelect(existing: true),
                        ...$this->attendanceFields(),
                    ])
                    ->action(function (User $record, array $data): void {
                        $manager = auth()->user();
                        $response = $this->responseFrom($data);

                        if (! $manager instanceof User || ! $response instanceof BookingAttendeeResponse) {
                            return;
                        }

                        resolve(OverrideAttendanceAction::class)(
                            $this->booking(),
                            $record,
                            $manager,
                            $response->toStatus(),
                            $data['comment'] ?? null,
                        );

                        $this->attendanceChanged();
                    }),
                DetachAction::make()
                    ->label(__('Remove'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->visible(fn (): bool => $this->canManageBooking())
                    ->authorize(fn (User $record): bool => $this->canRemoveAttendee($record))
                    ->after(function (User $record): void {
                        activity()
                            ->causedBy(auth()->user())
                            ->performedOn($this->booking())
                            ->withProperties(['user_id' => $record->getKey()])
                            ->event('attendee_removed')
                            ->log('Attendee removed');

                        $this->attendanceChanged();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make()
                        ->visible(fn (): bool => $this->canManageBooking())
                        ->authorizeIndividualRecords(fn (User $record): bool => $this->canRemoveAttendee($record))
                        ->after(function (): void {
                            $this->attendanceChanged();
                        }),
                ]),
            ]);
    }

    #[On('booking-attendance-updated')]
    public function refreshAfterAttendanceChange(): void {}

    #[On('invites-sent')]
    public function invitesSent(): void
    {
        $this->closeInvite();
        $this->attendanceChanged();
    }

    #[On('close-invite')]
    public function closeInvite(): void
    {
        $this->unmountTableAction();
    }

    private function attendanceChanged(): void
    {
        $this->booking()->unsetRelation('attendees');
        $this->dispatch('booking-attendance-updated');
    }

    private function canManageBooking(): bool
    {
        $actor = auth()->user();
        $booking = $this->booking();

        return $actor instanceof User && $actor->can('update', $booking);
    }

    private function canUseCalendarActions(): bool
    {
        $actor = auth()->user();
        $booking = $this->booking();

        if (! $actor instanceof User || ! $booking->acceptsInvites()) {
            return false;
        }

        $attendee = $booking->attendees()->whereKey($actor->getKey())->first();
        $status = $attendee?->attendance?->status;

        return $status !== null
            && (
                $status->isSame(BookingAttendeeStatus::NeedsAction)
                || $status->isSame(BookingAttendeeStatus::Accepted)
                || $status->isSame(BookingAttendeeStatus::Tentative)
            );
    }

    /**
     * @return list<User>
     */
    protected function membersNotOnBooking(): array
    {
        $booking = $this->booking();
        $booking->loadMissing('team');

        if ($booking->team === null) {
            return [];
        }

        $booking->loadMissing('attendees');

        $onBookingIds = $booking->attendees
            ->reject(fn (User $attendee): bool => $attendee->attendance?->isEligibleForReinvite($booking) ?? false)
            ->map(fn (User $attendee): string => (string) $attendee->getKey())
            ->all();

        return $booking->team->members()
            ->where('suspended', false)
            ->when(
                $onBookingIds !== [],
                fn (Builder $query) => $query->whereKeyNot($onBookingIds),
            )
            ->ordered()
            ->get()
            ->values()
            ->all();
    }

    protected function memberSelect(bool $existing): PersonSelect
    {
        $select = PersonSelect::make('user_id')->label(__('Member'));

        if ($existing) {
            return $select
                ->options(fn (User $record): array => Person::optionsFor([$record]))
                ->disabled()
                ->dehydrated(false);
        }

        return $select
            ->options(fn (): array => Person::optionsFor($this->membersNotOnBooking()))
            ->required();
    }

    /**
     * @return array<int, ToggleButtons|Textarea>
     */
    protected function attendanceFields(): array
    {
        return [
            ToggleButtons::make('response')
                ->label(__('Status'))
                ->options(BookingAttendeeResponse::class)
                ->required(),
            Textarea::make('comment')
                ->extraAlpineAttributes(SubmitsOnModEnter::attributes()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function responseFrom(array $data): ?BookingAttendeeResponse
    {
        $response = $data['response'] ?? null;

        return $response instanceof BookingAttendeeResponse
            ? $response
            : BookingAttendeeResponse::tryFrom((string) $response);
    }

    protected function booking(): Booking
    {
        $booking = $this->getOwnerRecord();

        if (! $booking instanceof Booking) {
            throw new RuntimeException('Attendees belong to a booking.');
        }

        return $booking;
    }

    protected function canRemoveAttendee(User $attendee): bool
    {
        $attendance = $attendee->attendance;

        return $attendance instanceof BookingAttendance
            && (bool) auth()->user()?->can('delete', $attendance);
    }

    protected function guestListContent(): View
    {
        $booking = $this->booking();
        $actor = auth()->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $roster = BookingGuestList::forViewer($booking, $actor);
        $isManager = $roster['is_manager'];

        $groups = array_map(function (array $group) use ($booking, $isManager): array {
            $group['people'] = array_map(function (array $person) use ($booking, $isManager): array {
                $attendee = $booking->attendees->firstWhere('id', $person['id']);
                $attendance = $attendee?->attendance;

                return $person + [
                    'can_edit' => $isManager
                        && $attendee instanceof User
                        && ! $booking->isCancelled()
                        && ! $attendee->isSuspended(),
                    'can_remove' => $isManager
                        && $attendee instanceof User
                        && $attendance instanceof BookingAttendance
                        && (! $booking->isLead($attendee) || ! $attendance->isAccepted()),
                    'can_phone' => $this->canViewContact($attendee, 'viewPhone'),
                    'can_emergency' => $this->canViewContact($attendee, 'viewEmergencyContact'),
                    'has_contact_details' => $this->hasSharedContactDetails($attendee),
                ];
            }, $group['people']);

            return $group;
        }, $roster['groups']);

        return view('filament.bookings.guest-list', [
            'groups' => $groups,
            'showQualified' => $roster['show_qualified'],
            'showKeys' => $roster['show_keys'],
            'showAccessDetails' => $roster['shows_access_details'],
            'showHeading' => false,
            'panel' => $isManager ? 'teams' : 'member-relation-manager',
        ]);
    }

    private function attendee(User $person): ?User
    {
        /** @var Booking $ownerRecord */
        $ownerRecord = $this->getOwnerRecord();

        return $ownerRecord->attendees()->whereKey($person->getKey())->first();
    }

    private function canOpenContact(?User $person): bool
    {
        return $this->canViewContact($person, 'viewPhone')
            || $this->canViewContact($person, 'viewEmergencyContact');
    }

    private function canSeeQualifications(User $record): bool
    {
        return $this->accessDetails($record)['qualified'];
    }

    private function canSeeHeldKeys(User $record): bool
    {
        return $this->accessDetails($record)['key_holder'];
    }

    /**
     * @return array{qualified: bool, key_holder: bool}
     */
    private function accessDetails(User $person): array
    {
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return ['qualified' => false, 'key_holder' => false];
        }

        return BookingGuestList::accessDetails(BookingGuestList::forViewer($this->booking(), $actor), $person);
    }

    private function canOpenPersonDetails(User $record): bool
    {
        return $this->canSeeQualifications($record)
            || $this->canSeeHeldKeys($record)
            || $this->canOpenContact($this->attendee($record));
    }

    private function canShowViewMember(User $record): bool
    {
        return $this->canOpenContact($this->attendee($record))
            && MemberResource::canViewAny()
            && MemberResource::canView($record);
    }

    private function hasSharedContactDetails(?User $person): bool
    {
        if (! $person instanceof User) {
            return false;
        }

        return $this->canViewContact($person, 'viewPhone')
            || ($this->canViewContact($person, 'viewEmergencyContact') && filled($person->emergency_phone));
    }

    private function canViewContact(?User $person, string $ability): bool
    {
        $actor = auth()->user();
        $attendance = $person?->attendance;

        if (! $actor instanceof User || ! $person instanceof User || $attendance === null) {
            return false;
        }

        if (! $actor->can($ability, $attendance)) {
            return false;
        }

        // Phone: only offer the channel when a number exists. Emergency: allow the
        // empty tip path when the policy window/role allows it.
        if ($ability === 'viewPhone') {
            return filled($person->phone);
        }

        return true;
    }
}
