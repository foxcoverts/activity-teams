<?php

namespace App\Support\EmailReply;

use Illuminate\Support\Str;

final class InboundReplyAnonymizer
{
    /**
     * Scrub live PII from plain reply text while preserving quote / disclaimer structure.
     */
    public function scrubText(string $text): string
    {
        $text = preg_replace(
            '/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i',
            'person@example.test',
            $text,
        ) ?? $text;

        $text = preg_replace(
            '/\b01[0-9a-z]{24}\b/i',
            '01xxxxxxxxxxxxxxxxxxxxxx01',
            $text,
        ) ?? $text;

        $text = preg_replace(
            '/\b[a-f0-9]{64}\b/i',
            str_repeat('a', 64),
            $text,
        ) ?? $text;

        $text = preg_replace(
            '/\b[a-f0-9]{40}\b/i',
            str_repeat('b', 40),
            $text,
        ) ?? $text;

        $text = str_ireplace(
            [
                'climbfoxcoverts.co.uk',
                'foxcoverts.org.uk',
                'foxcoverts.co.uk',
                'hinckleydistrictscouts.org.uk',
            ],
            [
                'example.test',
                'example.org',
                'example.org',
                'district.example.org',
            ],
            $text,
        );

        return $this->anonymiseNamesInReply($text);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function scrubPayload(array $payload): array
    {
        $decoded = $this->scrubValue($payload);

        if (! is_array($decoded)) {
            return [];
        }

        unset(
            $decoded['raw'],
            $decoded['headerLines'],
            $decoded['html'],
            $decoded['dkim'],
            $decoded['spf'],
            $decoded['arc'],
            $decoded['dmarc'],
            $decoded['bimi'],
        );

        if (isset($decoded['headers']) && is_array($decoded['headers'])) {
            foreach (array_keys($decoded['headers']) as $key) {
                if (Str::contains(strtolower((string) $key), ['dkim', 'arc', 'authentication', 'spam', 'received'])) {
                    unset($decoded['headers'][$key]);
                }
            }
        }

        if (isset($decoded['from']['value'][0]) && is_array($decoded['from']['value'][0])) {
            $decoded['from']['value'][0]['name'] = 'Example Person';
            $decoded['from']['value'][0]['address'] = 'person@example.test';
        }

        if (isset($decoded['from']['text'])) {
            $decoded['from']['text'] = '"Example Person" <person@example.test>';
        }

        if (isset($decoded['from']['html']) && is_string($decoded['from']['html'])) {
            $decoded['from']['html'] = '<span class="mp_address_group"><span class="mp_address_name">Example Person</span> &lt;<a href="mailto:person@example.test" class="mp_address_email">person@example.test</a>&gt;</span>';
        }

        if (isset($decoded['session']) && is_array($decoded['session'])) {
            $decoded['session']['sender'] = 'person@example.test';
            $decoded['session']['remoteAddress'] = '127.0.0.1';
        }

        return $decoded;
    }

    public function anonymiseNamesInReply(string $text): string
    {
        $replacements = [
            'Lisa Dean' => 'Example Person',
            'Lisa' => 'Alex',
            'Climbing,' => 'Team,',
            'Tower Maintenance' => 'Example Activity',
            'Fox Coverts Campsite' => 'Example Venue',
            'Verona' => 'Example City',
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $text);
    }

    private function scrubValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->scrubText($value);
        }

        if (is_array($value)) {
            $out = [];

            foreach ($value as $key => $child) {
                $out[$key] = $this->scrubValue($child);
            }

            return $out;
        }

        return $value;
    }
}
