<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\AccountStatus;
use App\Enums\InvitationStatus;
use PHPUnit\Framework\TestCase;

final class AccountStatusTest extends TestCase
{
    public function test_invitation_states_keep_their_icons_on_the_account(): void
    {
        foreach (InvitationStatus::cases() as $invitation) {
            $account = AccountStatus::from($invitation->value);

            $this->assertSame($invitation->getIcon(), $account->getIcon());
        }
    }
}
