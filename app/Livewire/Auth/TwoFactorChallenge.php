<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Models\User;
use App\Services\Auth\TotpService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Vérification 2FA')]
final class TwoFactorChallenge extends Component
{
    public string $code = '';

    public function mount(): void
    {
        if (! session()->has('obiora.2fa.user_id')) {
            $this->redirect(route('login'));
        }
    }

    public function verify(TotpService $totp): void
    {
        $userId = (int) session('obiora.2fa.user_id');
        $user = User::query()->find($userId);

        if ($user === null || ! $user->hasTwoFactorEnabled()) {
            session()->forget(['obiora.2fa.user_id', 'obiora.2fa.remember']);
            $this->redirect(route('login'));

            return;
        }

        $this->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $key = '2fa.'.$user->id;
        try {
            if (RateLimiter::tooManyAttempts($key, 8)) {
                $this->addError('code', __('panel.auth.too_many', ['seconds' => RateLimiter::availableIn($key)]));

                return;
            }
        } catch (\Throwable) {
            // Cache/Redis KO : ne pas bloquer la 2FA.
        }

        $ok = $totp->verify((string) $user->two_factor_secret, $this->code);

        if (! $ok) {
            $consumed = $totp->consumeRecoveryCode(
                $user->two_factor_recovery_codes ?? [],
                $this->code,
            );

            if ($consumed['ok']) {
                $user->update(['two_factor_recovery_codes' => $consumed['remaining']]);
                $ok = true;
            }
        }

        if (! $ok) {
            try {
                RateLimiter::hit($key, 60);
            } catch (\Throwable) {
                // ignore
            }
            $this->addError('code', __('panel.auth.invalid_2fa'));

            return;
        }

        try {
            RateLimiter::clear($key);
        } catch (\Throwable) {
            // ignore
        }
        $remember = (bool) session('obiora.2fa.remember', false);
        session()->forget(['obiora.2fa.user_id', 'obiora.2fa.remember']);
        Auth::login($user, $remember);
        session()->regenerate();

        $this->redirectIntended(default: route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.two-factor-challenge');
    }
}
