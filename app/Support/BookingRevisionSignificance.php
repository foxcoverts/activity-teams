<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Audience;
use App\Models\Booking;
use BackedEnum;
use DateTimeInterface;
use DateTimeZone;

/**
 * Whether a booking revision changes the calendar surface or should notify attendees.
 *
 * Catalog FK remaps that leave activityTitle() and contextLabel() unchanged are quiet.
 */
final class BookingRevisionSignificance
{
    /**
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $current
     * @param  array{activity: ?string, audience: ?string}  $previousNames
     * @param  array{activity: ?string, audience: ?string}  $currentNames
     */
    public function __construct(
        private array $previous,
        private array $current,
        private readonly array $previousNames = ['activity' => null, 'audience' => null],
        private readonly array $currentNames = ['activity' => null, 'audience' => null],
        private readonly bool $privateVenueChanged = false,
    ) {}

    /**
     * Snapshot while the model is dirty (before or during saving).
     */
    public static function forPendingSave(Booking $booking, bool $privateVenueChanged = false): self
    {
        $previous = [];
        $current = [];

        foreach (self::trackedAttributes() as $attribute) {
            $previous[$attribute] = $booking->getOriginal($attribute);
            $current[$attribute] = $booking->getAttribute($attribute);
        }

        return new self(
            $previous,
            $current,
            self::catalogNames(
                self::stringId($previous['activity_id'] ?? null),
                self::stringId($previous['audience_id'] ?? null),
            ),
            self::catalogNames(
                self::stringId($current['activity_id'] ?? null),
                self::stringId($current['audience_id'] ?? null),
            ),
            $privateVenueChanged,
        );
    }

    /**
     * Snapshot after save(), using getChanges() / getPrevious() / current attributes.
     *
     * Attributes that were null (or absent) before the save are missing from
     * getPrevious(); treat those as null when getChanges() lists the key.
     */
    public static function forSavedBooking(Booking $booking, bool $privateVenueChanged = false): self
    {
        $changes = $booking->getChanges();
        $previousSnapshot = $booking->getPrevious();
        $previous = [];
        $current = [];

        foreach (self::trackedAttributes() as $attribute) {
            $current[$attribute] = $booking->getAttribute($attribute);

            if (array_key_exists($attribute, $changes)) {
                $previous[$attribute] = array_key_exists($attribute, $previousSnapshot)
                    ? $previousSnapshot[$attribute]
                    : null;
            } else {
                $previous[$attribute] = $current[$attribute];
            }
        }

        return new self(
            $previous,
            $current,
            self::catalogNames(
                self::stringId($previous['activity_id'] ?? null),
                self::stringId($previous['audience_id'] ?? null),
            ),
            self::catalogNames(
                self::stringId($current['activity_id'] ?? null),
                self::stringId($current['audience_id'] ?? null),
            ),
            $privateVenueChanged || $booking->privateVenueDetailsChanged,
        );
    }

    public function affectsCalendar(): bool
    {
        if ($this->privateVenueChanged) {
            return true;
        }

        foreach (['start_at', 'end_at', 'venue_id', 'status', 'timezone', 'group_name', 'activity_label'] as $attribute) {
            if ($this->attributeChanged($attribute)) {
                return true;
            }
        }

        if ($this->activityTitle($this->previous, $this->previousNames) !== $this->activityTitle($this->current, $this->currentNames)) {
            return true;
        }

        return $this->contextLabel($this->previous, $this->previousNames) !== $this->contextLabel($this->current, $this->currentNames);
    }

    public function affectsAttendees(): bool
    {
        if ($this->affectsCalendar()) {
            return true;
        }

        return $this->attributeChanged('notes') || $this->attributeChanged('lead_instructor_id');
    }

    /**
     * @return list<string>
     */
    private static function trackedAttributes(): array
    {
        return [
            'activity_id',
            'audience_id',
            'activity_label',
            'start_at',
            'end_at',
            'venue_id',
            'status',
            'timezone',
            'group_name',
            'notes',
            'lead_instructor_id',
        ];
    }

    /**
     * @return array{activity: ?string, audience: ?string}
     */
    private static function catalogNames(?string $activityId, ?string $audienceId): array
    {
        return [
            'activity' => filled($activityId)
                ? Activity::query()->whereKey($activityId)->value('name')
                : null,
            'audience' => filled($audienceId)
                ? Audience::query()->whereKey($audienceId)->value('name')
                : null,
        ];
    }

    private static function stringId(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array{activity: ?string, audience: ?string}  $names
     */
    private function activityTitle(array $attributes, array $names): string
    {
        $label = $attributes['activity_label'] ?? null;

        if (filled($label)) {
            return trim((string) $label);
        }

        return (string) ($names['activity'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array{activity: ?string, audience: ?string}  $names
     */
    private function contextLabel(array $attributes, array $names): ?string
    {
        $group = $attributes['group_name'] ?? null;

        if (filled($group)) {
            return (string) $group;
        }

        $audience = $names['audience'] ?? null;

        return filled($audience) ? (string) $audience : null;
    }

    private function attributeChanged(string $attribute): bool
    {
        return $this->normalize($this->previous[$attribute] ?? null)
            !== $this->normalize($this->current[$attribute] ?? null);
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeZone) {
            return $value->getName();
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value === '') {
            return null;
        }

        return $value;
    }
}
