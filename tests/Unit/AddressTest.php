<?php

namespace Tests\Unit;

use App\Support\Address;
use PHPUnit\Framework\TestCase;

class AddressTest extends TestCase
{
    public function test_it_accepts_the_same_addresses_as_the_api_intake(): void
    {
        $this->assertTrue(Address::isValid('user@example.com'));
        $this->assertTrue(Address::isValid('Name <user@example.com>'));
        $this->assertFalse(Address::isValid('not-an-email'));
        $this->assertFalse(Address::isValid(''));
        $this->assertFalse(Address::isValid('user@'));
    }

    public function test_email_only_strips_display_names_and_lowercases(): void
    {
        $this->assertSame('user@example.com', Address::emailOnly('Raka <User@Example.COM>'));
        $this->assertSame('', Address::emailOnly('broken'));
    }

    public function test_domain_and_local_part(): void
    {
        $this->assertSame('example.com', Address::domainOf('Raka <raka@Example.com>'));
        $this->assertSame('', Address::domainOf('nope'));

        $this->assertSame('raka', Address::localPart('Raka <raka@example.com>'));
    }

    public function test_display_name(): void
    {
        $this->assertSame('Raka Pratama', Address::displayName('Raka Pratama <raka@example.com>'));
        $this->assertSame('', Address::displayName('raka@example.com'));
    }
}
