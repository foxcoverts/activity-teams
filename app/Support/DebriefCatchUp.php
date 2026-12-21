<?php

namespace App\Support;

use App\Enums\BookingStatus;
use App\Enums\TeamFeature;
use App\Filament\Member\Pages\Dashboard;
use App\Filament\Member\Resources\Inbox\InboxResource;
use App\Mail\BookingDebriefNudgeMail;
use App\Mail\CombinedDigestMail;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Notifications\BookingDebriefNudgeNotification;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

final class DebriefCatchUp
{
    /**
     * Send due debrief nudges for every lead with at least one eligible booking.
     */
    public function sendAll(): void
    {
        User::query()->whereKey($this->candidateUserIds()->all())->each(function (User $user): void {
            $this->send($user);
        });
    }

    /**
     * Send due focused debrief nudges for one lead (one booking → focused mail;
     * several on a team → combined digest section for that team).
     */
    public function send(User $user): void
    {
        $focused = $this->dueFocusedNudges($user);

        if ($focused->isEmpty()) {
            return;
        }

        $focused
            ->groupBy(fn (array $item): string => (string) $item['booking']->team_id)
            ->each(function (Collection $items) use ($user): void {
                if ($items->count() === 1) {
                    $item = $items->first();
                    $this->sendFocused($user, $item['booking'], $item['week']);

                    return;
                }

                $this->sendCombined($user, $items);
            });
    }

    /**
     * @return Collection<int, array{booking: Booking, label: string, week: bool}>
     */
    public function dueFocusedNudges(User $user): Collection
    {
        return $this->outstandingLedBy($user)
            ->map(function (Booking $booking): ?array {
                $end = $booking->end_at;

                if ($end === null) {
                    return null;
                }

                $initialDue = $end->copy()->addHour()->isPast();
                $weekDue = $end->copy()->addWeek()->isPast();

                if ($weekDue && $booking->debrief_week_nudged_at === null) {
                    return [
                        'booking' => $booking,
                        'label' => $booking->display_name,
                        'week' => true,
                    ];
                }

                if ($initialDue && $booking->debrief_nudged_at === null) {
                    return [
                        'booking' => $booking,
                        'label' => $booking->display_name,
                        'week' => false,
                    ];
                }

                return null;
            })
            ->filter()
            ->values();
    }

    /**
     * Outstanding incomplete debriefs for digest summaries (does not enrol CombinedDigest alone).
     *
     * @return Collection<int, array{booking: Booking, label: string}>
     */
    public function outstandingSummary(User $user): Collection
    {
        return $this->outstandingLedBy($user)
            ->filter(fn (Booking $booking): bool => $booking->end_at?->copy()->addHour()->isPast() ?? false)
            ->map(fn (Booking $booking): array => [
                'booking' => $booking,
                'label' => $booking->display_name,
            ])
            ->values();
    }

    /**
     * @return Collection<int, string>
     */
    public function candidateUserIds(): Collection
    {
        return Booking::query()
            ->whereNotNull('lead_instructor_id')
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Tentative->value])
            ->whereDoesntHave('debrief')
            ->whereHas(
                'team',
                fn (Builder $query) => $query->whereFeatureIsEnabled(TeamFeature::Debrief),
            )
            ->where(function (Builder $query): void {
                $query
                    ->where(function (Builder $initial): void {
                        $initial
                            ->whereNull('debrief_nudged_at')
                            ->where('end_at', '<=', now()->subHour());
                    })
                    ->orWhere(function (Builder $week): void {
                        $week
                            ->whereNull('debrief_week_nudged_at')
                            ->where('end_at', '<=', now()->subWeek());
                    });
            })
            ->pluck('lead_instructor_id')
            ->unique()
            ->filter()
            ->values();
    }

    /**
     * Incomplete debriefs for lead dashboards. Shown once the session has ended;
     * mail nudges still wait the one-hour grace in {@see dueFocusedNudges()}.
     *
     * @return Collection<int, Booking>
     */
    public function outstandingLedBy(User $user): Collection
    {
        return Booking::query()
            ->with([
                'team',
                'activity',
                'audience',
                'venue',
                'debrief',
                'attendees' => fn ($attendees) => $attendees->where('users.id', $user->getKey()),
            ])
            ->where('lead_instructor_id', $user->getKey())
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Tentative->value])
            ->whereDoesntHave('debrief')
            ->whereNotNull('end_at')
            ->where('end_at', '<=', now())
            ->whereHas(
                'team',
                fn (Builder $query) => $query->whereFeatureIsEnabled(TeamFeature::Debrief),
            )
            ->oldest('end_at')
            ->get()
            ->filter(fn (Booking $booking): bool => $booking->needsDebrief());
    }

    public function sendFocused(User $user, Booking $booking, bool $week): void
    {
        $user->notify(new BookingDebriefNudgeNotification($booking, $week));
        Mail::to($user)->send(new BookingDebriefNudgeMail($booking, $user, week: $week));
        StampCatchUpInbox::markDigestNotified($user, BookingDebriefNudgeNotification::class, $booking);
        $this->mark($booking, $week);
    }

    public function mark(Booking $booking, bool $week): void
    {
        if ($week) {
            $booking->forceFill([
                'debrief_week_nudged_at' => now(),
                'debrief_nudged_at' => $booking->debrief_nudged_at ?? now(),
            ])->save();

            return;
        }

        $booking->forceFill(['debrief_nudged_at' => now()])->save();
    }

    /**
     * @param  Collection<int, array{booking: Booking, label: string, week: bool}>  $items
     */
    private function sendCombined(User $user, Collection $items): void
    {
        /** @var array{booking: Booking, label: string, week: bool} $first */
        $first = $items->first();
        $team = $first['booking']->team;

        if (! $team instanceof Team) {
            foreach ($items as $item) {
                $this->sendFocused($user, $item['booking'], $item['week']);
            }

            return;
        }

        $teamId = (string) $team->getKey();
        $labels = $this->outstandingSummary($user)
            ->filter(fn (array $row): bool => (string) $row['booking']->team_id === $teamId)
            ->pluck('label')
            ->values()
            ->all();

        if ($labels === []) {
            $labels = $items->map(fn (array $item): string => $item['label'])->values()->all();
        }

        foreach ($items as $item) {
            $user->notify(new BookingDebriefNudgeNotification($item['booking'], $item['week']));
        }

        Mail::to($user)->send(new CombinedDigestMail(
            outstanding: null,
            unreadRemainder: 0,
            rota: null,
            invitationNudges: null,
            sessionReminders: null,
            attentionNew: null,
            attentionOutstanding: null,
            debriefsDue: $labels,
            logbookDue: null,
            inboxUrl: InboxResource::getUrl(panel: 'member'),
            dashboardUrl: Dashboard::getUrl(panel: 'member'),
            managerUrl: null,
            team: $team,
        ));

        foreach ($items as $item) {
            StampCatchUpInbox::markDigestNotified($user, BookingDebriefNudgeNotification::class, $item['booking']);
            $this->mark($item['booking'], $item['week']);
        }
    }
}
