<?php
declare(strict_types=1);

namespace FoodHub\Tests\Unit;

use FoodHub\Security;
use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testEscapesHtmlAndQuotesSafely(): void
    {
        $payload = '<script>alert("xss" & \'test\')</script>';
        $escaped = e($payload);

        $this->assertSame(
            '&lt;script&gt;alert(&quot;xss&quot; &amp; &#039;test&#039;)&lt;/script&gt;',
            $escaped
        );
        $this->assertSame('', e(null));
    }

    public function testCsrfTokenGenerationAndVerification(): void
    {
        $token = Security::csrfToken();

        $this->assertSame(64, strlen($token));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertSame($token, Security::csrfToken());

        $this->assertTrue(Security::verifyCsrfToken($token));
        $this->assertFalse(Security::verifyCsrfToken(null));
        $this->assertFalse(Security::verifyCsrfToken(''));
        $this->assertFalse(Security::verifyCsrfToken(str_repeat('0', 64)));
    }
}
