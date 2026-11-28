<?php

namespace App\Support;

use App\Enums\MerchandiseVatTreatment;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MerchandisePersonalisation
{
    /**
     * Normalise catalogue field definitions: ensure each row has a stable key.
     *
     * @param  array<int, mixed>  $fields
     * @return list<array{key: string, label: string, required: bool, surcharge: ?string}>
     */
    public static function normalizeFields(array $fields): array
    {
        $normalized = [];

        foreach ($fields as $row) {
            if (! is_array($row)) {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $key = trim((string) ($row['key'] ?? ''));

            if ($key === '') {
                $key = (string) Str::ulid();
            }

            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'required' => (bool) ($row['required'] ?? false),
                'surcharge' => self::normalizeSurcharge($row['surcharge'] ?? null),
            ];
        }

        return array_values($normalized);
    }

    /**
     * Validate and snapshot answers against the item’s field definitions.
     *
     * @param  list<array{key: string, label: string, required: bool, surcharge: ?string}>  $fields
     * @param  array<string, mixed>  $answers  keyed by field key
     * @return list<array{key: string, label: string, value: string, surcharge: ?string}>
     */
    public static function snapshotAnswers(array $fields, array $answers): array
    {
        $snapshot = [];

        foreach ($fields as $field) {
            $key = $field['key'];
            $value = trim((string) ($answers[$key] ?? ''));

            if ($field['required'] && $value === '') {
                throw ValidationException::withMessages([
                    "personalisation.{$key}" => __(':label is required.', ['label' => $field['label']]),
                ]);
            }

            if ($value === '') {
                continue;
            }

            $snapshot[] = [
                'key' => $key,
                'label' => $field['label'],
                'value' => $value,
                'surcharge' => self::normalizeSurcharge($field['surcharge'] ?? null),
            ];
        }

        return $snapshot;
    }

    /**
     * Stable fingerprint so identical personalisation merges basket lines.
     *
     * @param  list<array{key: string, label: string, value: string, surcharge?: ?string}>  $snapshot
     */
    public static function fingerprint(array $snapshot): string
    {
        $pairs = collect($snapshot)
            ->mapWithKeys(fn (array $row): array => [$row['key'] => $row['value']])
            ->sortKeys()
            ->all();

        return hash('xxh128', json_encode($pairs, JSON_THROW_ON_ERROR));
    }

    /**
     * Sum per-unit surcharges from an answered personalisation snapshot.
     *
     * @param  list<array{key?: string, label?: string, value?: string, surcharge?: ?string}>  $snapshot
     */
    public static function surchargeTotal(array $snapshot): float
    {
        $total = 0.0;

        foreach ($snapshot as $row) {
            $surcharge = self::normalizeSurcharge($row['surcharge'] ?? null);

            if ($surcharge === null) {
                continue;
            }

            $total += (float) $surcharge;
        }

        return round($total, 2);
    }

    /**
     * Field label for shop UI, with optional “(+$X.XX)” when charged.
     * Surcharges are shown as the member-facing amount (gross when Plus VAT).
     *
     * @param  array{key?: string, label: string, required?: bool, surcharge?: ?string}  $field
     */
    public static function displayLabel(
        array $field,
        MerchandiseVatTreatment $vatTreatment = MerchandiseVatTreatment::NoVat,
    ): string {
        $label = $field['label'];
        $surcharge = self::normalizeSurcharge($field['surcharge'] ?? null);

        if ($surcharge === null) {
            return $label;
        }

        $amount = MerchandiseVat::formatMemberPrice((float) $surcharge, $vatTreatment);

        return $label.' (+'.$amount.')';
    }

    /**
     * Normalise a surcharge to a two-decimal pound string, or null when free / invalid / negative.
     */
    public static function normalizeSurcharge(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $amount = (float) $value;

        if ($amount <= 0) {
            return null;
        }

        return number_format($amount, 2, '.', '');
    }
}
