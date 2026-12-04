<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Config\SiteConfig;
use QuickWP\Http\AccessControl;

class AccessControlTest extends TestCase
{
    protected function setUp(): void
    {
        $_GET = [];
        $_POST = [];
        $_SERVER = [];
        $_SESSION = [];
    }

    public function testNoneModeGrantsAccess(): void
    {
        $config = new SiteConfig(['access_mode' => 'none']);
        $access = new AccessControl($config);

        $this->assertTrue($access->isGranted());
    }

    public function testBasicAuthGrantsWithValidCredentials(): void
    {
        $_SERVER['PHP_AUTH_USER'] = 'admin';
        $_SERVER['PHP_AUTH_PW'] = 's3cr3t';

        $config = new SiteConfig([
            'access_mode' => 'basic',
            'access_basic_user' => 'admin',
            'access_basic_password' => 's3cr3t',
        ]);
        $access = new AccessControl($config);

        $this->assertTrue($access->isGranted());
    }

    public function testBasicAuthDeniesWhenExpectedCredentialsEmpty(): void
    {
        $_SERVER['PHP_AUTH_USER'] = '';
        $_SERVER['PHP_AUTH_PW'] = '';

        $config = new SiteConfig([
            'access_mode' => 'basic',
            'access_basic_user' => '',
            'access_basic_password' => '',
        ]);
        $access = new AccessControl($config);

        $this->assertFalse($access->isGranted());
    }

    public function testTokenAuthAcceptsGetPostHeaderAndSession(): void
    {
        $config = new SiteConfig([
            'access_mode' => 'token',
            'access_token' => 'my-long-secret-token',
        ]);
        $access = new AccessControl($config);

        // Missing token -> denied
        $this->assertFalse($access->isGranted());

        // GET token
        $_GET['token'] = 'my-long-secret-token';
        $this->assertTrue($access->isGranted());
        $_GET = [];

        // Header token
        $_SERVER['HTTP_X_QUICKWP_TOKEN'] = 'my-long-secret-token';
        $this->assertTrue($access->isGranted());
        $_SERVER = [];

        // Session token
        $_SESSION['quickwp_access_token'] = 'my-long-secret-token';
        $this->assertTrue($access->isGranted());

        // Wrong token
        $_SESSION['quickwp_access_token'] = 'wrong-token';
        $this->assertFalse($access->isGranted());
    }
}
