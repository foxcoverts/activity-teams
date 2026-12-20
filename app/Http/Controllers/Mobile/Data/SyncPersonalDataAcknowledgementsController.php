<?php

namespace App\Http\Controllers\Mobile\Data;

use App\Actions\AcknowledgePersonalDataAction;
use App\Enums\PersonalDataSection;
use App\Http\Controllers\Controller;
use App\Models\PersonalDataAcknowledgement;
use App\Models\User;
use App\Support\OfflineEventTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Audit-only sync of US-58 acknowledgements made on the phone while offline. Storing an
 * event grants nothing and returns no personal data, so it is recorded even if the
 * viewer's access has since ended: discarding it would lose the audit trail.
 */
class SyncPersonalDataAcknowledgementsController extends Controller
{
    public const MAX_EVENTS = 100;

    public function __invoke(Request $request, AcknowledgePersonalDataAction $acknowledge): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 403);

        $validated = $request->validate([
            'viewer_id' => ['required', 'string'],
            'device_now' => ['required', 'date'],
            'events' => ['required', 'array', 'max:'.self::MAX_EVENTS],
            'events.*' => ['array'],
        ]);

        // Events recorded by another account on this device are never replayed under this one.
        abort_unless($validated['viewer_id'] === (string) $viewer->getKey(), 409);

        $deviceNow = CarbonImmutable::parse($validated['device_now']);
        $serverNow = CarbonImmutable::now();
        $oldestAllowed = $serverNow->subMonths(PersonalDataAcknowledgement::RETENTION_MONTHS);

        $results = [];

        /** @var array<string, mixed> $event */
        foreach ($validated['events'] as $event) {
            $id = is_string($event['id'] ?? null) ? $event['id'] : null;

            if ($id === null || ! Str::isUuid($id)) {
                continue;
            }

            $results[] = [
                'id' => $id,
                'status' => $this->store($acknowledge, $viewer, $event, $id, $deviceNow, $serverNow, $oldestAllowed),
            ];
        }

        return response()->json([
            'viewer' => ['id' => (string) $viewer->getKey()],
            'results' => $results,
        ]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return 'stored'|'duplicate'|'rejected'
     */
    private function store(
        AcknowledgePersonalDataAction $acknowledge,
        User $viewer,
        array $event,
        string $id,
        CarbonImmutable $deviceNow,
        CarbonImmutable $serverNow,
        CarbonImmutable $oldestAllowed,
    ): string {
        $section = PersonalDataSection::tryFrom(is_string($event['section'] ?? null) ? $event['section'] : '');
        $subject = is_string($event['subject_id'] ?? null)
            ? User::query()->withTrashed()->find($event['subject_id'])
            : null;
        $time = $event['acknowledged_at'] ?? null;

        if ($section === null || ! $subject instanceof User || $subject->is($viewer) || ! is_string($time) || $time === '') {
            return 'rejected';
        }

        try {
            $deviceEventTime = CarbonImmutable::parse($time);
        } catch (Throwable) {
            return 'rejected';
        }

        $acknowledgedAt = OfflineEventTime::resolve($deviceEventTime, $deviceNow, $serverNow, $oldestAllowed);

        if (! $acknowledgedAt instanceof CarbonImmutable) {
            return 'rejected';
        }

        return $acknowledge->record($viewer, $subject, $section, $acknowledgedAt, $id)
            ? 'stored'
            : 'duplicate';
    }
}
