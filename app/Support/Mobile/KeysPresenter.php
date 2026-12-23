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
     * @return array{id: string, name: string, unlocks: list<string>, pass: array{can_pass: bool, url: string, options: list<SelectOption>}}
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
                'options' => $canPass ? $this->passOptions($key) : [],
            ],
        ];
    }

    public function canPass(Key $key): bool
    {
        return $this->viewer->can('pass', $key) && $key->hasPassDestination();
    }

    /**
     * Same choices as the Filament pass action, as plain-named options with avatars.
     *
     * @return list<SelectOption>
     */
    public function passOptions(Key $key): array
    {
        $options = [];

        if ($key->holder_id !== null) {
            $options[] = new SelectOption(
                value: Key::CUPBOARD,
                label: __('In the cupboard'),
                group: __('Cupboard'),
                icon: 'heroicon-o-archive-box',
            );
        }

        foreach ($key->passRecipients() as $recipient) {
            $options[] = new SelectOption(
                value: (string) $recipient->getKey(),
                label: (string) $recipient->name,
                group: __('Members'),
                avatarUrl: Avatars::userUrl($recipient, 64),
            );
        }

        return $options;
    }

    public function holds(Key $key): bool
    {
        return (string) $key->holder_id === (string) $this->viewer->getKey();
    }
}
