<?php

namespace App\Models;

use App\Enums\CalendarMethod;
use App\Enums\InboundMailOutcome;
use App\Support\InboundCalendar;
use Database\Factories\InboundMailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @property string $id
 * @property string $body
 * @property string|null $from_address
 * @property string|null $to_address
 * @property string|null $subject
 * @property CalendarMethod|null $calendar_method
 * @property InboundMailOutcome|null $outcome
 * @property string|null $outcome_detail
 * @property string|null $resource_type
 * @property string|null $resource_id
 * @property Carbon|null $handled_at
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Comment> $comments
 * @property-read int|null $comments_count
 * @property-read object $payload
 * @property-read string|null $raw_calendar
 * @property-read Model|\Eloquent|null $resource
 * @property-read string|null $rawCalendar
 *
 * @method static \Database\Factories\InboundMailFactory factory($count = null, $state = [])
 * @method static Builder<static>|InboundMail needsReview()
 * @method static Builder<static>|InboundMail newModelQuery()
 * @method static Builder<static>|InboundMail newQuery()
 * @method static Builder<static>|InboundMail query()
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'body',
    'from_address',
    'to_address',
    'subject',
    'calendar_method',
    'outcome',
    'outcome_detail',
    'resource_type',
    'resource_id',
    'handled_at',
    'reviewed_at',
])]
class InboundMail extends Model
{
    /** @use HasFactory<InboundMailFactory> */
    use HasFactory;

    use HasUlids;

    protected function casts(): array
    {
        return [
            'calendar_method' => CalendarMethod::class,
            'outcome' => InboundMailOutcome::class,
            'handled_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function resource(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function linkedComment(): ?Comment
    {
        return $this->comments()->latest('created_at')->first();
    }

    /**
     * @return Attribute<never, string>
     *
     * @throws InvalidArgumentException
     */
    protected function body(): Attribute
    {
        return Attribute::make(set: function (string $value): array {
            $json = json_decode($value);
            if ($json === null || $json === false) {
                throw new InvalidArgumentException('Body must be valid JSON.');
            }
            if (! is_object($json) || ! property_exists($json, 'subject')) {
                throw new InvalidArgumentException('Body does not look like an encoded email object.');
            }

            return ['body' => $value];
        });
    }

    /**
     * @return Attribute<object, never>
     */
    protected function payload(): Attribute
    {
        return Attribute::make(
            get: fn (): object => json_decode($this->attributes['body'] ?? '{}') ?: (object) [],
        );
    }

    public function calendar(): ?InboundCalendar
    {
        $raw = $this->rawCalendar;

        return $raw === null ? null : InboundCalendar::loadData($raw);
    }

    /**
     * @return Attribute<?string, never>
     */
    protected function rawCalendar(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $attachments = $this->payload->attachments ?? [];

                foreach ($attachments as $attachment) {
                    if (! is_object($attachment)) {
                        continue;
                    }

                    if (($attachment->contentType ?? null) !== 'text/calendar') {
                        continue;
                    }

                    $content = $attachment->content ?? null;

                    if (is_object($content) && ($content->type ?? null) === 'Buffer' && is_array($content->data ?? null)) {
                        $data = '';

                        foreach ($content->data as $byte) {
                            $data .= chr(((int) $byte) & 0xFF);
                        }

                        return $data;
                    }

                    if (is_string($content) && $content !== '') {
                        return $content;
                    }

                    if (is_string($attachment->content ?? null) && $attachment->content !== '') {
                        return $attachment->content;
                    }
                }

                return null;
            },
        );
    }

    public function markReviewed(): static
    {
        $this->reviewed_at ??= $this->freshTimestamp();

        return $this;
    }

    public function messageText(): ?string
    {
        $text = $this->payload->text ?? null;

        if (! is_string($text)) {
            return null;
        }

        $text = trim($text);

        return $text === '' ? null : $text;
    }

    /**
     * @return list<string>
     */
    public function attachmentLabels(): array
    {
        $labels = [];

        foreach ($this->payload->attachments ?? [] as $attachment) {
            if (! is_object($attachment)) {
                continue;
            }

            $filename = is_string($attachment->filename ?? null) && filled($attachment->filename)
                ? (string) $attachment->filename
                : null;
            $type = is_string($attachment->contentType ?? null) && filled($attachment->contentType)
                ? (string) $attachment->contentType
                : null;

            $labels[] = match (true) {
                $filename !== null && $type !== null => $filename.' ('.$type.')',
                $filename !== null => $filename,
                $type !== null => $type,
                default => __('Attachment'),
            };
        }

        return $labels;
    }

    public function diagnosticJson(): string
    {
        $payload = json_decode($this->attributes['body'] ?? '{}', true);

        if (! is_array($payload)) {
            return (string) ($this->attributes['body'] ?? '');
        }

        unset($payload['raw'], $payload['headerLines'], $payload['html']);

        if (isset($payload['attachments']) && is_array($payload['attachments'])) {
            $payload['attachments'] = array_map(
                fn (mixed $attachment): mixed => is_array($attachment)
                    ? $this->summariseAttachmentForDiagnostic($attachment)
                    : $attachment,
                $payload['attachments'],
            );
        }

        $this->scrubDiagnosticSecrets($payload);

        return json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ) ?: '';
    }

    /**
     * @param  Builder<static>  $query
     */
    protected function scopeNeedsReview(Builder $query): void
    {
        $query->whereNull('reviewed_at')
            ->where(function (Builder $query): void {
                $query->whereNull('handled_at')
                    ->orWhereIn('outcome', [
                        InboundMailOutcome::Queued->value,
                        InboundMailOutcome::Failed->value,
                    ]);
            });
    }

    public static function extractAddress(?object $field): ?string
    {
        if ($field === null) {
            return null;
        }

        $value = $field->value[0]->address ?? null;

        return is_string($value) && $value !== '' ? strtolower($value) : null;
    }

    /**
     * @return array<string, string|null>
     */
    public static function summarizeFromPayload(object $payload): array
    {
        return [
            'from_address' => self::extractAddress($payload->from ?? null),
            'to_address' => self::extractAddress($payload->to ?? null),
            'subject' => is_string($payload->subject ?? null) ? $payload->subject : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $attachment
     * @return array<string, mixed>
     */
    private function summariseAttachmentForDiagnostic(array $attachment): array
    {
        $content = $attachment['content'] ?? null;

        if (is_array($content) && ($content['type'] ?? null) === 'Buffer' && is_array($content['data'] ?? null)) {
            $attachment['content'] = sprintf('[binary, %d bytes]', count($content['data']));

            return $attachment;
        }

        if (is_string($content) && strlen($content) > 2000) {
            $attachment['content'] = Str::limit($content, 500);
        }

        return $attachment;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function scrubDiagnosticSecrets(array &$payload): void
    {
        foreach ($payload as $key => &$value) {
            if (is_array($value)) {
                if (in_array($key, ['publicKey', 'canonicalizedHeader', 'rr'], true)) {
                    $value = '[redacted]';

                    continue;
                }

                $this->scrubDiagnosticSecrets($value);
            }
        }
    }
}
