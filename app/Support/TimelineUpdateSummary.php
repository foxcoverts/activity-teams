<?php

namespace App\Support;

use App\Enums\BookingStatus;
use App\Enums\TaskStatus;
use App\Models\Booking;
use App\Models\Task;

readonly class TimelineUpdateSummary
{
    /**
     * @param  list<string>  $ignoredAttributes
     */
    public function __construct(
        public ?string $statusPhrase,
        public array $ignoredAttributes = [],
    ) {}

    public static function forTransition(?string $subjectType, mixed $oldStatus, mixed $newStatus): self
    {
        if ($subjectType === Booking::class) {
            return self::forBookingStatus($oldStatus, $newStatus);
        }

        if ($subjectType === Task::class) {
            return self::forTaskStatus($oldStatus, $newStatus);
        }

        return new self(null);
    }

    /**
     * @param  list<string>  $clauses
     * @return array{leadIn: string, listItems: list<string>, escapeLeadIn: bool}|null
     */
    public function summarize(array $clauses): ?array
    {
        $clauses = array_values($clauses);

        if ($this->statusPhrase !== null) {
            if ($clauses === []) {
                return [
                    'leadIn' => $this->statusPhrase.'.',
                    'listItems' => [],
                    'escapeLeadIn' => true,
                ];
            }

            return [
                'leadIn' => $this->statusPhrase.', and',
                'listItems' => $clauses,
                'escapeLeadIn' => true,
            ];
        }

        if ($clauses === []) {
            return null;
        }

        if (count($clauses) === 1) {
            return [
                'leadIn' => $clauses[0].'.',
                'listItems' => [],
                'escapeLeadIn' => false,
            ];
        }

        return [
            'leadIn' => 'made some changes:',
            'listItems' => $clauses,
            'escapeLeadIn' => true,
        ];
    }

    private static function forBookingStatus(mixed $oldStatus, mixed $newStatus): self
    {
        $new = self::parseBookingStatus($newStatus);
        $old = self::parseBookingStatus($oldStatus);

        if ($new === null || $old === $new) {
            return new self(null);
        }

        $phrase = match ($new) {
            BookingStatus::Confirmed => 'confirmed the booking',
            BookingStatus::Cancelled => 'cancelled the booking',
            BookingStatus::Tentative => match ($old) {
                BookingStatus::Cancelled => 'restored the booking',
                BookingStatus::Confirmed => 'returned the booking to tentative',
                default => null,
            },
        };

        if ($phrase === null) {
            return new self(null);
        }

        return new self($phrase, ['status']);
    }

    private static function forTaskStatus(mixed $oldStatus, mixed $newStatus): self
    {
        $new = self::parseTaskStatus($newStatus);
        $old = self::parseTaskStatus($oldStatus);

        if ($new === null || $old === $new) {
            return new self(null);
        }

        return match ($new) {
            TaskStatus::InProcess => new self('started the task', ['status', 'started_at', 'completed_at']),
            TaskStatus::Completed => new self('completed the task', ['status', 'completed_at', 'started_at']),
            TaskStatus::Cancelled => new self('cancelled the task', ['status']),
            TaskStatus::NeedsAction => new self('reopened the task', ['status', 'completed_at']),
        };
    }

    private static function parseBookingStatus(mixed $value): ?BookingStatus
    {
        if ($value instanceof BookingStatus) {
            return $value;
        }

        return is_string($value) ? BookingStatus::tryFrom($value) : null;
    }

    private static function parseTaskStatus(mixed $value): ?TaskStatus
    {
        if ($value instanceof TaskStatus) {
            return $value;
        }

        return is_string($value) ? TaskStatus::tryFrom($value) : null;
    }
}
