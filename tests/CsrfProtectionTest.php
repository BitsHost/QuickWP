<?php

declare(strict_types=1);

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Http\CsrfProtection;

class CsrfProtectionTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
        $_SERVER = [];
    }

    public function testGetTokenGeneratesConsistentHexToken(): void
    {
        $token1 = CsrfProtection::getToken();
        $token2 = CsrfProtection::getToken();

        $this->assertSame(64, strlen($token1));
        $this->assertSame($token1, $token2);
    }

    public function testFieldRendersHiddenInputWithToken(): void
    {
        $token = CsrfProtection::getToken();
        $field = CsrfProtection::field();

        $this->assertStringContainsString('type="hidden"', $field);
        $this->assertStringContainsString('name="_csrf_token"', $field);
        $this->assertStringContainsString('value="' . $token . '"', $field);
    }

    public function testValidateChecksSubmittedToken(): void
    {
        $token = CsrfProtection::getToken();

        $this->assertFalse(CsrfProtection::validate());
        $this->assertFalse(CsrfProtection::validate('invalid-token'));
        $this->assertTrue(CsrfProtection::validate($token));

        $_POST[CsrfProtection::FIELD_NAME] = $token;
        $this->assertTrue(CsrfProtection::validate());
    }
}
