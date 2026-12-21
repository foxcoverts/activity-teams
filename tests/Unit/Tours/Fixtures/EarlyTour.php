<?php

declare(strict_types=1);

namespace Tests\Unit\Tours\Fixtures;

class EarlyTour extends FakeTour
{
    public function __construct()
    {
        parent::__construct(key: 'fake.early', rank: 10);
    }
}
