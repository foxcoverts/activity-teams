<?php

namespace App\Support\Mobile;

use App\Models\Key;
use App\Models\User;
use App\Support\Avatars;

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
     * @return array{id: string, name: string, unlocks: list<string>, pass: array{can_pass: bool, url: string, cupboard: bool, members: list<SelectOption>}}
     */
    public function one(Key $key): array
    {
        $canPass = $this->canPass($key);

        return [
            'id' => (string) $key->getKey(),
            'name' => (string) $key->name,
            'unlocks' => $key->lockDescriptions(),
            'pass' => [
                'can_pass' => $canPass,
                'url' => route('mobile.keys.pass', $key),
                'cupboard' => $canPass && $key->holder_id !== null,
                'members' => $canPass ? $this->memberOptions($key) : [],
            ],
        ];
    }

    public function canPass(Key $key): bool
    {
        return $this->viewer->can('pass', $key) && $key->hasPassDestination();
    }

    /**
     * Members the key can go to (the Filament action's Members group), with avatars for a later enhancer.
     *
     * @return list<SelectOption>
     */
    public function memberOptions(Key $key): array
    {
        return $key->passRecipients()
            ->map(fn (User $recipient): SelectOption => new SelectOption(
                value: (string) $recipient->getKey(),
                label: (string) $recipient->name,
                avatarUrl: Avatars::userUrl($recipient, 64),
            ))
            ->values()
            ->all();
    }

    public function holds(Key $key): bool
    {
        return (string) $key->holder_id === (string) $this->viewer->getKey();
    }
}
