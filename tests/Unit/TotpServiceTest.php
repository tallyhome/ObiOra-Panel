<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\User;
use App\Services\Auth\TotpService;
use ReflectionMethod;
use Tests\TestCase;

final class TotpServiceTest extends TestCase
{
    public function test_generates_base32_secret_and_otpauth_uri(): void
    {
        $totp = new TotpService;
        $secret = $totp->generateSecret();

        $this->assertSame(32, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]+$/', $secret);

        $user = new User(['email' => 'admin@example.com']);
        $uri = $totp->otpauthUri($user, $secret);

        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString($secret, $uri);
    }

    public function test_verify_accepts_current_window_code(): void
    {
        $totp = new TotpService;
        $secret = $totp->generateSecret();
        $hotp = new ReflectionMethod(TotpService::class, 'hotp');
        $code = $hotp->invoke($totp, $secret, (int) floor(time() / 30));

        $this->assertTrue($totp->verify($secret, $code));
        $this->assertFalse($totp->verify($secret, '000000'));
    }

    public function test_recovery_codes_are_single_use(): void
    {
        $totp = new TotpService;
        $codes = $totp->generateRecoveryCodes(2);
        $hashed = $totp->hashRecoveryCodes($codes);

        $first = $totp->consumeRecoveryCode($hashed, $codes[0]);
        $this->assertTrue($first['ok']);
        $this->assertCount(1, $first['remaining']);

        $replay = $totp->consumeRecoveryCode($first['remaining'], $codes[0]);
        $this->assertFalse($replay['ok']);
    }
}
