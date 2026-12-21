<?php

namespace App\Actions;

use App\Enums\PersonalDataSection;
use App\Models\PersonalDataAcknowledgement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;

class AcknowledgePersonalDataAction
{
    /**
     * Record an on-screen acknowledgement now, unless one is already current. Returns the
     * acknowledgement in force (null for the viewer's own details, which need none).
     */
    public function __invoke(User $viewer, User $subject, PersonalDataSection $section): ?PersonalDataAcknowledgement
    {
        if ($viewer->is($subject)) {
            return null;
        }

        $current = PersonalDataAcknowledgement::query()
            ->current()
            ->where('viewer_id', $viewer->getKey())
            ->where('subject_id', $subject->getKey())
            ->where('section', $section)
            ->latest('acknowledged_at')
            ->first();

        return $current ?? PersonalDataAcknowledgement::query()->create([
            'viewer_id' => $viewer->getKey(),
            'viewer_name' => $viewer->name,
            'subject_id' => $subject->getKey(),
            'subject_name' => $subject->name,
            'section' => $section,
            'acknowledged_at' => now(),
        ]);
    }

    /**
     * Store an acknowledgement made on a device while offline, once per device event, at the
     * time it happened. Every genuine acknowledgement is its own audit row, and validity is
     * still judged from acknowledged_at, so a late sync never becomes a fresh 30-minute grant.
     * Returns false when this event was already stored.
     */
    public function record(
        User $viewer,
        User $subject,
        PersonalDataSection $section,
        CarbonInterface $acknowledgedAt,
        string $clientEventId,
    ): bool {
        $existing = PersonalDataAcknowledgement::query()
            ->where('viewer_id', $viewer->getKey())
            ->where('client_event_id', $clientEventId)
            ->exists();

        if ($existing) {
            return false;
        }

        try {
            PersonalDataAcknowledgement::query()->create([
                'viewer_id' => $viewer->getKey(),
                'viewer_name' => $viewer->name,
                'subject_id' => $subject->getKey(),
                'subject_name' => $subject->name,
                'section' => $section,
                'acknowledged_at' => $acknowledgedAt,
                'client_event_id' => $clientEventId,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
