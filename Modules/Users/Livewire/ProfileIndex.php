<?php

declare(strict_types=1);

namespace Modules\Users\Livewire;

use App\Services\Auth\TotpService;
use App\Services\Infrastructure\PanelUserManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Mon profil')]
final class ProfileIndex extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $twoFactorCode = '';

    public string $twoFactorPassword = '';

    public ?string $pendingTwoFactorSecret = null;

    /** @var list<string> */
    public array $recoveryCodes = [];

    public function mount(): void
    {
        $user = Auth::user();
        abort_if($user === null, 403);

        $this->name = $user->name;
        $this->email = $user->email;
    }

    public function save(PanelUserManager $users): void
    {
        $user = Auth::user();
        abort_if($user === null, 403);

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,'.$user->id,
        ];

        if ($this->password !== '') {
            $rules['password'] = ['required', 'confirmed', Password::min(8)];
        }

        $validated = $this->validate($rules);

        $payload = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

        if ($this->password !== '') {
            $payload['password'] = $this->password;
        }

        $users->update($user, $payload);

        $this->password = '';
        $this->password_confirmation = '';

        $this->dispatch('notify', type: 'success', message: 'Profil mis à jour.');
    }

    public function beginTwoFactor(TotpService $totp): void
    {
        $user = Auth::user();
        abort_if($user === null || $user->is_demo, 403);
        $this->pendingTwoFactorSecret = $totp->generateSecret();
        $this->twoFactorCode = '';
        $this->recoveryCodes = [];
    }

    public function confirmTwoFactor(TotpService $totp): void
    {
        $user = Auth::user();
        abort_if($user === null || $this->pendingTwoFactorSecret === null, 403);

        $this->validate(['twoFactorCode' => 'required|string']);

        if (! $totp->verify($this->pendingTwoFactorSecret, $this->twoFactorCode)) {
            $this->addError('twoFactorCode', 'Code invalide.');

            return;
        }

        $codes = $totp->generateRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $this->pendingTwoFactorSecret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $totp->hashRecoveryCodes($codes),
        ])->save();

        $this->recoveryCodes = $codes;
        $this->pendingTwoFactorSecret = null;
        $this->twoFactorCode = '';
        $this->dispatch('notify', type: 'success', message: '2FA activée. Conservez les codes de récupération.');
    }

    public function disableTwoFactor(): void
    {
        $user = Auth::user();
        abort_if($user === null, 403);

        $this->validate([
            'twoFactorPassword' => 'required|string',
        ]);

        if (! Hash::check($this->twoFactorPassword, (string) $user->password)) {
            $this->addError('twoFactorPassword', 'Mot de passe incorrect.');

            return;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();
        $this->recoveryCodes = [];
        $this->twoFactorPassword = '';
        $this->dispatch('notify', type: 'info', message: '2FA désactivée.');
    }

    public function render()
    {
        $user = Auth::user();

        $otpauth = null;
        if ($this->pendingTwoFactorSecret !== null && $user !== null) {
            $otpauth = app(TotpService::class)->otpauthUri($user, $this->pendingTwoFactorSecret);
        }

        return view('users::livewire.profile-index', [
            'roleLabel' => $user?->roles->first()?->name ?? '—',
            'lastLogin' => $user?->last_login_at?->format('d/m/Y H:i'),
            'twoFactorEnabled' => (bool) $user?->hasTwoFactorEnabled(),
            'otpauth' => $otpauth,
        ]);
    }
}
