<?php

namespace App\Support\Mobile;

use App\Models\Key;
use App\Models\User;

/**
 * JSON + view payload for `/m/keys` and `/m/keys/{key}`: keys the viewer holds.
 */
final readonly class KeysPresenter
{
    public function __construct(public User $viewer) {}

    /**
     * @return list<array{id: string, name: string, url: string, unlocks: string}>
     */
    public function list(): array
    {
        return Key::query()
            ->where('holder_id', $this->viewer->getKey())
            ->with('locks.covers')
            ->orderBy('name')
            ->get()
            ->map(fn (Key $key): array => [
                'id' => (string) $key->getKey(),
                'name' => (string) $key->name,
                'url' => route('mobile.keys.show', $key),
                'unlocks' => $key->locks->pluck('name')->implode(', '),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{id: string, name: string, unlocks: list<string>}
     */
    public function one(Key $key): array
    {
        return [
            'id' => (string) $key->getKey(),
            'name' => (string) $key->name,
            'unlocks' => $key->lockDescriptions(),
        ];
    }

    public function holds(Key $key): bool
    {
        return (string) $key->holder_id === (string) $this->viewer->getKey();
    }
}
