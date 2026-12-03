<?php

namespace Tests\Unit;

use App\Support\RemoteUrlGuard;
use PHPUnit\Framework\TestCase;

class RemoteUrlGuardTest extends TestCase
{
    public function test_allows_public_https_urls(): void
    {
        $this->assertTrue(RemoteUrlGuard::isSafeHttpUrl('https://example.com/image.jpg'));
    }

    public function test_blocks_localhost_and_private_ips(): void
    {
        $this->assertFalse(RemoteUrlGuard::isSafeHttpUrl('http://127.0.0.1/secret'));
        $this->assertFalse(RemoteUrlGuard::isSafeHttpUrl('http://localhost/logo.png'));
        $this->assertFalse(RemoteUrlGuard::isSafeHttpUrl('http://192.168.1.10/a.jpg'));
    }
}