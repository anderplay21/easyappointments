<?php

namespace Tests\Unit\Library;

use ReflectionClass;
use Sso_token;
use Tests\TestCase;

class SsoTokenTest extends TestCase
{
    private const SECRET = 'shared-secret';

    private const NOW = 1_800_000_000;

    private function sso(): Sso_token
    {
        require_once APPPATH . 'libraries/Sso_token.php';

        return (new ReflectionClass(Sso_token::class))->newInstanceWithoutConstructor();
    }

    public function testValidTokenReturnsItsPayload()
    {
        $token = $this->sso()->create(self::SECRET, 'admin', self::NOW + 60, 'abc');

        $this->assertSame(
            ['u' => 'admin', 'exp' => self::NOW + 60, 'n' => 'abc'],
            $this->sso()->verify($token, self::SECRET, self::NOW),
        );
    }

    public function testExpiredTokenIsRejected()
    {
        $token = $this->sso()->create(self::SECRET, 'admin', self::NOW - 1, 'abc');

        $this->assertNull($this->sso()->verify($token, self::SECRET, self::NOW));
    }

    public function testTokenSignedWithAnotherSecretIsRejected()
    {
        $token = $this->sso()->create('other-secret', 'admin', self::NOW + 60, 'abc');

        $this->assertNull($this->sso()->verify($token, self::SECRET, self::NOW));
    }

    public function testTamperedPayloadIsRejected()
    {
        $token = $this->sso()->create(self::SECRET, 'barber', self::NOW + 60, 'abc');
        [, $signature] = explode('.', $token);

        $forged = rtrim(strtr(base64_encode('{"u":"admin","exp":' . (self::NOW + 60) . ',"n":"abc"}'), '+/', '-_'), '=');

        $this->assertNull($this->sso()->verify($forged . '.' . $signature, self::SECRET, self::NOW));
    }

    public function testMalformedTokensAndEmptySecretAreRejected()
    {
        $valid = $this->sso()->create(self::SECRET, 'admin', self::NOW + 60, 'abc');

        $this->assertNull($this->sso()->verify('', self::SECRET, self::NOW));
        $this->assertNull($this->sso()->verify('no-dot', self::SECRET, self::NOW));
        $this->assertNull($this->sso()->verify('a.b.c', self::SECRET, self::NOW));
        $this->assertNull($this->sso()->verify($valid, '', self::NOW)); // An unconfigured secret never validates.
    }

    public function testPayloadWithoutRequiredFieldsIsRejected()
    {
        $encoded = rtrim(strtr(base64_encode(json_encode(['u' => 'admin'])), '+/', '-_'), '=');
        $token = $encoded . '.' . hash_hmac('sha256', $encoded, self::SECRET);

        $this->assertNull($this->sso()->verify($token, self::SECRET, self::NOW));
    }
}
