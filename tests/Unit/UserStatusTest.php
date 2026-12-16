<?php

namespace Tests\Unit;

use App\Enums\UserStatus;
use PHPUnit\Framework\TestCase;

final class UserStatusTest extends TestCase
{
    public function test_stored_and_public_status_codes_keep_their_meaning(): void
    {
        $this->assertSame(UserStatus::Inactive, UserStatus::from(0));
        $this->assertSame(UserStatus::Active, UserStatus::from(1));
        $this->assertNull(UserStatus::tryFrom(2));
    }
}
