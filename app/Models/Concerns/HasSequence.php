<?php

namespace App\Models\Concerns;

trait HasSequence
{
    /** @return list<string> */
    abstract protected function sequenced(): array;

    public static function bootHasSequence(): void
    {
        static::saving(function (self $model): void {
            $model->updateSequence();
        });
    }

    public function updateSequence(): static
    {
        $sequenceColumn = $this->getSequenceColumn();

        if (! is_null($sequenceColumn) && ! $this->isDirty($sequenceColumn)) {
            if (! $this->exists) {
                $this->{$sequenceColumn} = $this->freshSequence();
            } elseif ($this->isDirty($this->sequenced())) {
                $this->{$sequenceColumn}++;
            }
        }

        return $this;
    }

    public function freshSequence(): int
    {
        return 0;
    }

    public function getSequenceColumn(): ?string
    {
        return 'sequence';
    }
}
