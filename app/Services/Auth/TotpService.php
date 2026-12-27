<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Str;

final class TotpService
{
    public function generateSecret(): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';

        for ($i = 0; $i < 32; $i++) {
            $secret .= $chars[random_int(0, 31)];
        }

        return $secret;
    }

    public function otpauthUri(User $user, string $secret): string
    {
        $issuer = rawurlencode((string) config('obiora.name', 'ObiOra Panel'));
        $account = rawurlencode($user->email);

        return "otpauth://totp/{$issuer}:{$account}?secret={$secret}&issuer={$issuer}&period=30&digits=6";
    }

    public function verify(string $secret, string $code, int $window = 1): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $timeSlice = (int) floor(time() / 30);

        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals($this->hotp($secret, $timeSlice + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(Str::random(4).'-'.Str::random(4));
        }

        return $codes;
    }

    /**
     * @param  list<string>  $hashedCodes
     * @return array{ok: bool, remaining: list<string>}
     */
    public function consumeRecoveryCode(array $hashedCodes, string $plain): array
    {
        $plain = strtoupper(trim($plain));
        $remaining = [];
        $ok = false;

        $peppered = $this->hashRecoveryCode($plain);
        $legacy = hash('sha256', $plain);

        foreach ($hashedCodes as $hash) {
            if (! $ok && (hash_equals((string) $hash, $peppered) || hash_equals((string) $hash, $legacy))) {
                $ok = true;

                continue;
            }

            $remaining[] = (string) $hash;
        }

        return ['ok' => $ok, 'remaining' => $remaining];
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function hashRecoveryCodes(array $codes): array
    {
        return array_map(fn (string $code): string => $this->hashRecoveryCode($code), $codes);
    }

    public function hashRecoveryCode(string $code): string
    {
        return hash_hmac('sha256', strtoupper($code), (string) config('app.key'));
    }

    private function hotp(string $secret, int $counter): string
    {
        $binary = $this->base32Decode($secret);
        $time = pack('N*', 0).pack('N*', $counter);
        $hash = hash_hmac('sha1', $time, $binary, true);
        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF)
        ) % 1_000_000;

        return str_pad((string) $truncated, 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $map = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $buffer = 0;
        $bits = 0;
        $out = '';

        foreach (str_split($secret) as $char) {
            $buffer = ($buffer << 5) | ($map[$char] ?? 0);
            $bits += 5;

            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buffer >> $bits) & 0xFF);
            }
        }

        return $out;
    }
}
