<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Http\SessionHelper;

class SessionHelperTest extends TestCase
{
    protected function setUp(): void
    {
        $_SERVER = [];
    }

    public function testDetectsHttpByDefault(): void
    {
        $this->assertFalse(SessionHelper::isHttps());
    }

    public function testDetectsHttpsServerVar(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $this->assertTrue(SessionHelper::isHttps());

        $_SERVER['HTTPS'] = 'off';
        $this->assertFalse(SessionHelper::isHttps());
    }

    public function testDetectsPort443(): void
    {
        $_SERVER['SERVER_PORT'] = '443';
        $this->assertTrue(SessionHelper::isHttps());
    }

    public function testDetectsForwardedProtoHeader(): void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https, http';
        $this->assertTrue(SessionHelper::isHttps());

        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
        $this->assertFalse(SessionHelper::isHttps());
    }
}
