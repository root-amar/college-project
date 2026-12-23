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

    public function testCheckoutNonceLifecyclePreventsReuse(): void
    {
        $nonce = Security::checkoutNonce();

        $this->assertSame(64, strlen($nonce));
        $this->assertTrue(Security::verifyCheckoutNonce($nonce));

        Security::consumeCheckoutNonce();
        $this->assertFalse(Security::verifyCheckoutNonce($nonce));

        $newNonce = Security::checkoutNonce();
        $this->assertNotSame($nonce, $newNonce);
    }

    public function testOrderConfirmationSessionAuthorization(): void
    {
        $ref = 'FB-20261223-ABCD123456';
        $rawToken = bin2hex(random_bytes(32));

        $this->assertNull(Security::getAuthorizedOrderTokenHash($ref));

        Security::authorizeOrderConfirmation($ref, $rawToken);
        $storedHash = Security::getAuthorizedOrderTokenHash($ref);

        $this->assertSame(hash('sha256', $rawToken), $storedHash);
        $this->assertNull(Security::getAuthorizedOrderTokenHash('FB-20261223-OTHER'));
    }

    public function testSanitizesInternalRedirectsAndRejectsExternalUrls(): void
    {
        $this->assertSame('menu.php?category=pizza', Security::sanitizeInternalRedirect('menu.php?category=pizza'));
        $this->assertSame('item-details.php?id=1', Security::sanitizeInternalRedirect('/item-details.php?id=1'));
        $this->assertSame('cart.php', Security::sanitizeInternalRedirect('https://evil.example/phish'));
        $this->assertSame('cart.php', Security::sanitizeInternalRedirect('//evil.example/phish'));
        $this->assertSame('cart.php', Security::sanitizeInternalRedirect("menu.php\r\nLocation: https://evil.example"));
        $this->assertSame('cart.php', Security::sanitizeInternalRedirect('order-confirmation.php?ref=1'));
    }
}
