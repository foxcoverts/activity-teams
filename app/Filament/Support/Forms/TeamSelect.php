<?php

declare(strict_types=1);

namespace App\Filament\Support\Forms;

use App\Filament\Support\TeamIdentity;
use App\Models\Team;
use Illuminate\Database\Eloquent\Model;

class TeamSelect extends AvatarSelect
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->getOptionLabelFromRecordUsing(function (Model $record): ?string {
                return $record instanceof Team
                    ? TeamIdentity::optionLabel($record)
                    : null;
            })
            ->getOptionLabelUsing(function (?string $value): ?string {
                $team = TeamIdentity::resolveId($value);

                return $team instanceof Team
                    ? TeamIdentity::optionLabel($team)
                    : null;
            });
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getOptions(): array
    {
        $options = parent::getOptions();
        $ids = [];

        foreach ($options as $value => $label) {
            if (is_array($label)) {
                return $options;
            }

            $ids[] = $value;
        }

        $teams = TeamIdentity::findMany($ids);
        $hydrated = [];

        foreach ($options as $value => $label) {
            $team = $teams->get((string) $value);

            $hydrated[$value] = $team instanceof Team
                ? TeamIdentity::optionLabel($team)
                : $label;
        }

        return $hydrated;
    }
}
