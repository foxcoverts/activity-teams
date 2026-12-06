<?php

namespace Tests\Unit\Tours\Fixtures;

class EarlyTour extends FakeTour
{
    public function __construct()
    {
        parent::__construct(key: 'fake.early', rank: 10);
    }
}
