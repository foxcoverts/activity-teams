<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Member-audience rules for a booking's Recent activity feed.
 * Filament uses these for members and for View as member. `/m` always uses this
 * audience, and treats a team manager like the lead for lead instructor notes.
 */
final class BookingTimelineFilter
{
    /**
     * @var list<string>
     */
    public const array HIDDEN_MEMBER_EVENTS = [
        'attendees_invited',
        'attendee_removed',
        'attendance_confirmed',
    ];

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public static function constrainMemberQuery(Builder $query): Builder
    {
        return $query->where(function (Builder $events): void {
            $events->whereNull('event')
                ->orWhereNotIn('event', self::HIDDEN_MEMBER_EVENTS);
        });
    }

    /**
     * @return list<string>
     */
    public static function hiddenMemberAttributes(bool $viewerSeesLeadNotes): array
    {
        $hidden = ['lead_needed_at'];

        if (! $viewerSeesLeadNotes) {
            $hidden[] = 'lead_instructor_notes';
        }

        return $hidden;
    }

    /**
     * Filament's member feed shows lead instructor notes only to the lead.
     * `/m` has no manager audience, so a team manager is treated like the lead.
     */
    public static function viewerSeesLeadNotes(User $viewer, Booking $booking, bool $managerLikeLead = false): bool
    {
        if ($booking->isLead($viewer)) {
            return true;
        }

        if (! $managerLikeLead) {
            return false;
        }

        $booking->loadMissing('team');

        return $booking->team !== null && $viewer->manages($booking->team);
    }

    /**
     * Drop updates whose only changed fields are hidden from this member viewer.
     *
     * @param  Collection<int, Activity>  $activities
     * @return Collection<int, Activity>
     */
    public static function visibleMemberActivities(Collection $activities, bool $viewerSeesLeadNotes): Collection
    {
        $hidden = self::hiddenMemberAttributes($viewerSeesLeadNotes);

        return $activities
            ->reject(function (Activity $activity) use ($hidden): bool {
                if ($activity->event !== 'updated' || $activity->description !== $activity->event) {
                    return false;
                }

                $keys = collect(ActivityChanges::attributes($activity))->keys();

                if ($keys->isEmpty()) {
                    return false;
                }

                $ignored = ['created_at', 'updated_at', 'deleted_at'];
                $visible = $keys->reject(
                    fn (string $key): bool => in_array($key, $hidden, true) || in_array($key, $ignored, true)
                );

                return $visible->isEmpty();
            })
            ->values();
    }

    /**
     * @return Collection<int, Activity>
     */
    public static function memberActivitiesFor(Booking $booking, User $viewer, bool $managerLikeLead = false): Collection
    {
        $query = Activity::query()
            ->whereMorphedTo('subject', $booking)
            ->with('causer')
            ->latest()
            ->orderByDesc('id');

        self::constrainMemberQuery($query);

        return self::visibleMemberActivities(
            $query->get(),
            self::viewerSeesLeadNotes($viewer, $booking, $managerLikeLead),
        );
    }
}
