<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\BookingAttendeeStatus;
use App\Models\Activity as CatalogActivity;
use App\Models\Audience;
use App\Models\Booking;
use App\Models\Team;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonInterface;
use DateTimeInterface;
use DateTimeZone;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Spatie\Activitylog\Models\Activity;

/**
 * Member-audience sentences for a booking timeline, with names as text.
 */
final class BookingMemberTimeline
{
    /**
     * @var array<string, string>
     */
    private const array ATTRIBUTE_LABELS = [
        'activity_id' => 'activity',
        'audience_id' => 'audience',
        'venue_id' => 'venue',
        'start_at' => 'start',
        'end_at' => 'end',
        'lead_needed_at' => 'lead needed',
        'notes' => 'team notes',
        'lead_instructor_notes' => 'lead instructor notes',
        'lead_instructor_id' => 'lead instructor',
        'requires_lead_instructor' => 'require lead instructor',
        'team_id' => 'team',
        'activity_label' => 'activity name',
    ];

    /**
     * @var list<string>
     */
    private const array LONG_TEXT_ATTRIBUTES = ['notes', 'lead_instructor_notes', 'description'];

    /** @var Collection<string, User>|null */
    private ?Collection $users = null;

    public function __construct(
        private readonly Booking $booking,
        private readonly User $viewer,
        private readonly bool $managerLikeLead = false,
    ) {}

    /**
     * @return Collection<int, Activity>
     */
    public function activities(): Collection
    {
        return BookingTimelineFilter::memberActivitiesFor($this->booking, $this->viewer, $this->managerLikeLead);
    }

    public function html(Activity $activity): ?string
    {
        $causerName = $this->causerName($activity);

        $html = match ($activity->event) {
            'created' => $this->withActor($causerName, 'created the booking.'),
            'deleted' => $this->withActor($causerName, 'deleted the booking.'),
            'restored' => $this->withActor($causerName, 'restored the booking.'),
            'attendance_updated' => $this->attendanceHtml($activity, $causerName),
            'lead_stepped_down' => $this->leadSteppedDownHtml($activity, $causerName),
            'debrief_completed' => $this->withActor($causerName, 'completed the debrief.'),
            'updated' => $this->updatedHtml($activity, $causerName),
            default => filled($activity->description)
                ? $this->withActor($causerName, lcfirst((string) $activity->description))
                : null,
        };

        return filled(trim(strip_tags((string) $html))) ? $html : null;
    }

    private function updatedHtml(Activity $activity, ?string $causerName): ?string
    {
        if ($activity->description !== $activity->event) {
            $clauses = $this->changeClauses($activity);
            $summary = $clauses->isEmpty() ? null : $clauses->implode(', ');

            return $this->withActor($causerName, 'noted '.$activity->description.'.', $summary);
        }

        $update = TimelineUpdateSummary::forTransition(
            $activity->subject_type,
            data_get($activity->attribute_changes, 'old.status'),
            data_get($activity->attribute_changes, 'attributes.status'),
        );

        $clauses = $this->changeClauses($activity, $update->ignoredAttributes);
        $formatted = $update->summarize($clauses->values()->all());

        if ($formatted === null) {
            return null;
        }

        $intro = $this->withActor(
            $causerName,
            $formatted['leadIn'],
            escape: $formatted['escapeLeadIn'],
        );

        if ($formatted['listItems'] === []) {
            return $intro;
        }

        $list = '<ul>'.collect($formatted['listItems'])
            ->map(fn (string $clause): string => '<li>'.trim((string) str($clause)->inlineMarkdown()).'</li>')
            ->implode('').'</ul>';

        return $intro.$list;
    }

    private function attendanceHtml(Activity $activity, ?string $causerName): string
    {
        [$actorName, $update] = $this->attendanceParts($activity, $causerName);

        return $this->withActor($actorName, $update, escape: false);
    }

    private function leadSteppedDownHtml(Activity $activity, ?string $causerName): string
    {
        [$actorName, $attendance] = $this->attendanceParts($activity, $causerName);
        $attendance = rtrim($attendance, '.');
        $becameTentative = data_get($activity->properties, 'booking_status') === 'tentative';

        $update = $becameTentative
            ? __(':attendance and stepped down as lead instructor, leaving the booking tentative.', [
                'attendance' => $attendance,
            ])
            : __(':attendance and stepped down as lead instructor.', [
                'attendance' => $attendance,
            ]);

        return $this->withActor($actorName, $update, escape: false);
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function attendanceParts(Activity $activity, ?string $causerName): array
    {
        $attendeeId = data_get($activity->properties, 'attendee_id');
        $status = $this->attendanceStatus($activity);
        $isSelf = $status instanceof BookingAttendeeStatus
            && filled($attendeeId)
            && (string) $activity->causer_id === (string) $attendeeId;
        $viewerIsAttendee = filled($attendeeId)
            && (string) $this->viewer->getKey() === (string) $attendeeId;

        if ($isSelf) {
            return [$causerName, $this->selfAttendancePhrase($status)];
        }

        if ($status instanceof BookingAttendeeStatus && filled($attendeeId)) {
            if ($viewerIsAttendee) {
                return [$causerName, $this->recordedAttendanceForYouPhrase($status)];
            }

            $attendee = $this->user($attendeeId);

            return [
                $attendee instanceof User ? $attendee->name : $causerName,
                $this->selfAttendancePhrase($status),
            ];
        }

        return [$causerName, lcfirst((string) $activity->description)];
    }

    private function selfAttendancePhrase(BookingAttendeeStatus $status): string
    {
        $statusLabel = lcfirst($status->getLabel());

        return $status === BookingAttendeeStatus::Tentative
            ? __('said **:status**.', ['status' => $statusLabel])
            : __('said they **:status**.', ['status' => $statusLabel]);
    }

    private function recordedAttendanceForYouPhrase(BookingAttendeeStatus $status): string
    {
        $statusLabel = lcfirst($status->getLabel());

        return $status === BookingAttendeeStatus::Tentative
            ? __('recorded that you said **:status**.', ['status' => $statusLabel])
            : __('recorded that you **:status**.', ['status' => $statusLabel]);
    }

    /**
     * @param  list<string>  $extraIgnored
     * @return Collection<int, string>
     */
    private function changeClauses(Activity $activity, array $extraIgnored = []): Collection
    {
        $attributes = collect(ActivityChanges::attributes($activity));
        $oldAttributes = collect(ActivityChanges::old($activity));
        $hidden = BookingTimelineFilter::hiddenMemberAttributes(
            BookingTimelineFilter::viewerSeesLeadNotes($this->viewer, $this->booking, $this->managerLikeLead),
        );
        $ignored = array_merge(['created_at', 'updated_at', 'deleted_at'], $extraIgnored, $hidden);

        return $attributes
            ->reject(fn (mixed $value, string $key): bool => in_array($key, $ignored, true))
            ->filter(fn (mixed $value, string $key): bool => $this->formattedValue($activity, $key, $oldAttributes->get($key), 'old') !== $this->formattedValue($activity, $key, $value, 'attributes'))
            ->map(fn (mixed $value, string $key): string => $this->changeClause($activity, $key, $value, $oldAttributes->get($key)))
            ->values();
    }

    private function changeClause(Activity $activity, string $key, mixed $value, mixed $oldValue): string
    {
        $attributeLabel = $this->attributeLabel($key);

        if (in_array($key, self::LONG_TEXT_ATTRIBUTES, true)) {
            return $this->longTextChangeClause($attributeLabel, $value, $oldValue);
        }

        $attributeValue = $this->formattedValue($activity, $key, $value, 'attributes');
        $oldAttributeValue = $this->formattedValue($activity, $key, $oldValue, 'old');

        if (blank($attributeValue)) {
            if (blank($oldAttributeValue)) {
                return __('filament-activitylog::translations.activity-timeline-item.event-descriptions.changesSummary.attributeFromBlankToBlankWithOld', [
                    'attributeLabel' => $attributeLabel,
                    'oldAttributeValue' => $oldAttributeValue,
                    'newAttributeValue' => $attributeValue,
                ]);
            }

            return __('filament-activitylog::translations.activity-timeline-item.event-descriptions.changesSummary.attributeToBlankWithOld', [
                'attributeLabel' => $attributeLabel,
                'oldAttributeValue' => $oldAttributeValue,
                'newAttributeValue' => $attributeValue,
            ]);
        }

        if (blank($oldAttributeValue)) {
            return __('filament-activitylog::translations.activity-timeline-item.event-descriptions.changesSummary.attributeFromBlankWithOld', [
                'attributeLabel' => $attributeLabel,
                'oldAttributeValue' => $oldAttributeValue,
                'newAttributeValue' => $attributeValue,
            ]);
        }

        return __('filament-activitylog::translations.activity-timeline-item.event-descriptions.changesSummary.attributeWithOld', [
            'attributeLabel' => $attributeLabel,
            'oldAttributeValue' => $oldAttributeValue,
            'newAttributeValue' => $attributeValue,
        ]);
    }

    private function formattedValue(Activity $activity, string $key, mixed $rawValue, string $section): ?string
    {
        $named = $this->namedValue($key, $rawValue);

        if ($named !== null || in_array($key, ['activity_id', 'audience_id', 'venue_id', 'lead_instructor_id', 'team_id'], true)) {
            return $named;
        }

        $cast = $this->booking->getCasts()[$key] ?? null;
        $value = $rawValue;

        if (is_string($cast)) {
            if (is_array($value)) {
                $value = json_encode($value);
            }

            $model = (new Booking)->setRawAttributes([
                ...((array) ($activity->attribute_changes?->get($section, []) ?? [])),
                $key => $value,
            ]);
            $value = $model->getAttributeValue($key);
        }

        if ($key === 'timezone') {
            if ($value instanceof DateTimeZone) {
                return $value->getName();
            }

            return is_string($value) ? $value : null;
        }

        if ($value instanceof CarbonInterface || $value instanceof DateTimeInterface) {
            return Date::instance($value)
                ->timezone(config('app.timezone'))
                ->format('j M Y, H:i');
        }

        if ($value instanceof HasLabel) {
            $label = $value->getLabel();

            if ($label === null) {
                return null;
            }

            return is_string($label) ? $label : $label->toHtml();
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return null;
        }

        return is_scalar($value) ? (string) $value : null;
    }

    private function namedValue(string $key, mixed $rawValue): ?string
    {
        if (blank($rawValue)) {
            return null;
        }

        return match ($key) {
            'activity_id' => CatalogActivity::query()->whereKey($rawValue)->first()?->name,
            'audience_id' => Audience::query()->whereKey($rawValue)->first()?->name,
            'venue_id' => Venue::query()->withPrivate()->whereKey($rawValue)->first()?->name,
            'lead_instructor_id' => $this->user($rawValue)?->name,
            'team_id' => Team::query()->whereKey($rawValue)->first()?->name,
            default => null,
        };
    }

    private function longTextChangeClause(string $attributeLabel, mixed $value, mixed $oldValue): string
    {
        $newText = $this->rawTextValue($value);
        $oldText = $this->rawTextValue($oldValue);

        if (blank($newText)) {
            return __('cleared the **:attributeLabel**', ['attributeLabel' => $attributeLabel]);
        }

        if (blank($oldText)) {
            return __('set the **:attributeLabel**', ['attributeLabel' => $attributeLabel]);
        }

        return __('updated the **:attributeLabel**', ['attributeLabel' => $attributeLabel]);
    }

    private function rawTextValue(mixed $value): ?string
    {
        if ($value === null || ! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function attributeLabel(string $key): string
    {
        if (isset(self::ATTRIBUTE_LABELS[$key])) {
            return __(self::ATTRIBUTE_LABELS[$key]);
        }

        return str((string) str($key)->headline())->lower()->toString();
    }

    private function withActor(?string $causerName, string $update, ?string $changesSummary = null, bool $escape = true): string
    {
        if ($escape) {
            $update = lcfirst($update);
        }

        if (filled($changesSummary)) {
            $update .= ' '.$changesSummary;
        }

        if (blank($causerName)) {
            return str((string) str($update)->ucfirst())->inlineMarkdown()->toHtmlString()->toHtml();
        }

        return str(__('**:name** :update', [
            'name' => $causerName,
            'update' => $update,
        ]))->inlineMarkdown()->toHtmlString()->toHtml();
    }

    private function causerName(Activity $activity): ?string
    {
        $causer = $activity->causer;

        return $causer instanceof User ? $causer->name : null;
    }

    private function attendanceStatus(Activity $activity): ?BookingAttendeeStatus
    {
        $status = data_get($activity->properties, 'status');

        return is_string($status) ? BookingAttendeeStatus::tryFrom($status) : null;
    }

    private function user(mixed $id): ?User
    {
        if (blank($id)) {
            return null;
        }

        $this->users ??= collect();

        $key = (string) $id;

        if (! $this->users->has($key)) {
            $user = User::query()->find($id);
            if ($user instanceof User) {
                $this->users->put($key, $user);
            }
        }

        $user = $this->users->get($key);

        return $user instanceof User ? $user : null;
    }
}
