<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Old → new tour KEY values after audience-folder reorganisation.
     * Keys that did not change are omitted.
     *
     * @return array<string, string>
     */
    private function map(): array
    {
        return [
            'member.avatar' => 'user.avatar',
            'member.dashboard' => 'user.dashboard',
            'member.inbox' => 'user.inbox',
            'member.calendar-feeds' => 'user.calendar-feeds',
            'member.respond-to-task' => 'assignee.respond-to-task',
            'member.booking-view' => 'attendee.booking-view',
            'member.respond-to-booking' => 'attendee.respond-to-booking',
            'member.maybe-booking' => 'attendee.maybe-booking',
            'member.lead-instructor' => 'lead-instructor.leading',
            'member.complete-debrief' => 'lead-instructor.complete-debrief',
            'teams.activities' => 'manager.activities',
            'teams.create-booking' => 'manager.create-booking',
            'teams.equipment-sets' => 'manager.equipment-sets',
            'teams.organise-equipment-sets' => 'manager.organise-equipment-sets',
            'teams.invite-booking-people' => 'manager.invite-booking-people',
            'teams.invite-team-members' => 'manager.invite-team-members',
            'teams.manage-booking-attendance' => 'manager.manage-booking-attendance',
            'teams.venues' => 'manager.venues',
        ];
    }

    public function up(): void
    {
        foreach ($this->map() as $from => $to) {
            $this->remapKey($from, $to);
        }
    }

    public function down(): void
    {
        foreach (array_flip($this->map()) as $from => $to) {
            $this->remapKey($from, $to);
        }
    }

    private function remapKey(string $from, string $to): void
    {
        $duplicates = DB::table('user_tour_completions')
            ->where('tour_key', $from)
            ->whereIn('user_id', function ($query) use ($to): void {
                $query->select('user_id')
                    ->from('user_tour_completions')
                    ->where('tour_key', $to);
            })
            ->get(['id', 'user_id', 'completed_at', 'skipped_at', 'updated_at']);

        foreach ($duplicates as $old) {
            $existing = DB::table('user_tour_completions')
                ->where('user_id', $old->user_id)
                ->where('tour_key', $to)
                ->first();

            if ($existing === null) {
                continue;
            }

            $keepOld = $this->preferOldRow($old, $existing);

            if ($keepOld) {
                DB::table('user_tour_completions')->where('id', $existing->id)->delete();
                DB::table('user_tour_completions')
                    ->where('id', $old->id)
                    ->update(['tour_key' => $to]);
            } else {
                DB::table('user_tour_completions')->where('id', $old->id)->delete();
            }
        }

        DB::table('user_tour_completions')
            ->where('tour_key', $from)
            ->update(['tour_key' => $to]);
    }

    /**
     * @param  object{completed_at: mixed, skipped_at: mixed, updated_at: mixed}  $old
     * @param  object{completed_at: mixed, skipped_at: mixed, updated_at: mixed}  $existing
     */
    private function preferOldRow(object $old, object $existing): bool
    {
        $oldFinished = filled($old->completed_at) || filled($old->skipped_at);
        $existingFinished = filled($existing->completed_at) || filled($existing->skipped_at);

        if ($oldFinished && ! $existingFinished) {
            return true;
        }

        if (! $oldFinished && $existingFinished) {
            return false;
        }

        return strcmp((string) $old->updated_at, (string) $existing->updated_at) >= 0;
    }
};
