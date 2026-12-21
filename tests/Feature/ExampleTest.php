<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class ExampleTest extends TestCase
{
    public function test_the_application_serves_the_public_home_page(): void
    {
        $this->get('/')->assertOk();
    }
}
