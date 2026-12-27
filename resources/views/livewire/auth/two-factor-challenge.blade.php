<div class="card obiora-card shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 mb-3">{{ __('panel.auth.two_factor_title') }}</h2>
        <p class="small text-muted">{{ __('panel.auth.two_factor_help') }}</p>

        <form wire:submit="verify">
            <div class="mb-3">
                <label class="form-label" for="code">{{ __('panel.auth.two_factor_code') }}</label>
                <input wire:model="code" type="text" id="code" inputmode="numeric" autocomplete="one-time-code"
                       class="form-control @error('code') is-invalid @enderror" autofocus>
                @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-primary w-100" wire:loading.attr="disabled">
                {{ __('panel.auth.two_factor_submit') }}
            </button>
        </form>
    </div>
</div>
