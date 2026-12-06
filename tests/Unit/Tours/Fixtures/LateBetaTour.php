<?php

namespace Tests\Unit\Tours\Fixtures;

class LateBetaTour extends FakeTour
{
    public function __construct()
    {
        parent::__construct(key: 'fake.beta', rank: 50);
    }
}
