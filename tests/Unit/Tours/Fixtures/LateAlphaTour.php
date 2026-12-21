<?php

declare(strict_types=1);

namespace Tests\Unit\Tours\Fixtures;

class LateAlphaTour extends FakeTour
{
    public function __construct()
    {
        parent::__construct(key: 'fake.alpha', rank: 50);
    }
}
