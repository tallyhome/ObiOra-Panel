<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Connexion')]
final class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'login.'.$this->email;

        try {
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw ValidationException::withMessages([
                    'email' => __('panel.auth.too_many', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            // Cache/Redis KO : ne pas bloquer le login derrière un 500 opaque.
        }

        $user = User::query()->where('email', $this->email)->where('is_active', true)->first();

        if ($user === null || ! Hash::check($this->password, $user->password)) {
            try {
                RateLimiter::hit($key, 60);
            } catch (\Throwable) {
                // ignore
            }
            throw ValidationException::withMessages([
                'email' => __('panel.auth.invalid_credentials'),
            ]);
        }

        if ($user->isDemoExpired()) {
            throw ValidationException::withMessages([
                'email' => __('panel.auth.demo_expired'),
            ]);
        }

        try {
            RateLimiter::clear($key);
        } catch (\Throwable) {
            // ignore
        }

        if ($user->hasTwoFactorEnabled()) {
            session()->regenerate();
            session([
                'obiora.2fa.user_id' => $user->id,
                'obiora.2fa.remember' => $this->remember,
            ]);
            $this->redirect(route('two-factor.challenge'));

            return;
        }

        Auth::login($user, $this->remember);
        session()->regenerate();

        $this->redirectIntended(default: route('dashboard'));
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
