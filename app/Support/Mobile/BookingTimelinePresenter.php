<?php

declare(strict_types=1);

namespace App\Support\Mobile;

use App\Models\Booking;
use App\Models\User;
use App\Support\BookingMemberTimeline;
use Spatie\Activitylog\Models\Activity;

/**
 * Member-audience Recent activity for the phone booking snapshot.
 * A team manager is treated like the lead, because `/m` has no manager timeline.
 */
final class BookingTimelinePresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @return ?array{
     *     summary: string,
     *     items: list<array{id: string, when_label: string, html: string}>
     * }
     */
    public function for(Booking $booking): ?array
    {
        $timeline = new BookingMemberTimeline($booking, $this->viewer, managerLikeLead: true);

        $items = $timeline->activities()
            ->map(function (Activity $activity) use ($timeline): ?array {
                $html = $timeline->html($activity);

                if ($html === null) {
                    return null;
                }

                return [
                    'id' => (string) $activity->getKey(),
                    'when_label' => $activity->created_at?->timezone(config('app.timezone'))->format('j M Y, H:i') ?? '',
                    'html' => $html,
                ];
            })
            ->filter()
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        return [
            'summary' => __('Recent activity (:count)', ['count' => $items->count()]),
            'items' => array_values($items->all()),
        ];
    }
}
