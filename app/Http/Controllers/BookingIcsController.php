<?php

namespace App\Http\Controllers;

use App\Enums\BookingAttendeeStatus;
use App\Enums\TaskAttendeeStatus;
use App\Models\Booking;
use App\Models\Task;
use App\Models\User;
use App\Support\BookingIcsFactory;
use App\Support\CombinedCalendarIcs;
use DateInterval;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class BookingIcsController extends Controller
{
    public function __construct(private readonly CombinedCalendarIcs $combined) {}

    public function index(Request $request, User $user): Response
    {
        Gate::authorize('viewAny', Booking::class);

        $bookings = Booking::query()->forUser($request->user())->with(['activity', 'venue', 'related'])->get();

        return $this->download(
            $bookings,
            __(':Name Bookings', ['name' => config('app.name')]),
            'bookings.ics',
        );
    }

    public function rota(Request $request, User $user): Response
    {
        Gate::authorize('viewOwn', Booking::class);

        $viewer = $request->user();
        assert($viewer instanceof User);

        $bookings = Booking::query()
            ->attendeeStatus($viewer, [
                BookingAttendeeStatus::Accepted,
                BookingAttendeeStatus::Tentative,
            ])
            ->with(['activity', 'venue', 'related'])
            ->get();

        $tasks = Task::query()
            ->whereHas('attendance', function (Builder $query) use ($viewer): void {
                $query->where('user_id', $viewer->getKey())
                    ->whereIn('status', array_map(
                        fn (TaskAttendeeStatus $status): string => $status->value,
                        TaskAttendeeStatus::onRota(),
                    ));
            })
            ->with(['bookings', 'venue', 'attendance'])
            ->orderedForList()
            ->get();

        $body = $this->combined->make(
            $bookings,
            $tasks,
            __(':Name Rota', ['name' => config('app.name')]),
            DateInterval::createFromDateString('7 days'),
            forTaskAssignee: $viewer,
        );

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="rota.ics"',
        ]);
    }

    public function show(Request $request, Booking $booking): Response
    {
        Gate::authorize('view', $booking);

        return $this->download(
            collect([$booking->load(['activity', 'venue', 'related'])]),
            __(':Name Bookings', ['name' => config('app.name')]),
            'booking-'.$booking->id.'.ics',
        );
    }

    /**
     * @param  iterable<Booking>  $bookings
     */
    protected function download(iterable $bookings, string $title, string $filename): Response
    {
        $body = resolve(BookingIcsFactory::class)->make(
            $bookings,
            $title,
            publishedTtl: DateInterval::createFromDateString('7 days'),
        );

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
