<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">
                Backend : <strong>{{ $backend }}</strong>
                — {{ $enabled ? 'actif' : 'inactif' }}
            </p>
        </div>
        <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
    </div>

    @if($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @endif

    <div class="card obiora-card mb-4">
        <div class="card-body">
            <h2 class="h6" id="fw-port-label">Ouvrir / fermer un port</h2>
            <div class="row g-2 align-items-end">
                <div class="col-auto">
                    <label class="form-label small" for="fw-action">Action</label>
                    <select id="fw-action" wire:model="portAction" class="form-select form-select-sm">
                        <option value="open">Ouvrir</option>
                        <option value="close">Fermer</option>
                    </select>
                </div>
                <div class="col-auto">
                    <label class="form-label small" for="fw-port">Port</label>
                    <input id="fw-port" wire:model="portNumber" type="number" min="1" max="65535" class="form-control form-control-sm" style="width:120px">
                    @error('portNumber') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                @can('modules.manage')
                <div class="col-auto">
                    <button type="button" wire:click="applyPort" class="btn btn-primary btn-sm">Appliquer</button>
                </div>
                @endcan
            </div>
        </div>
    </div>

    <div class="card obiora-card">
        <div class="card-header">Règles</div>
        <div class="card-body">
            @forelse($rules as $rule)
                <code class="d-block small mb-1">{{ is_string($rule) ? $rule : json_encode($rule) }}</code>
            @empty
                <p class="text-muted mb-0">Aucune règle listée.</p>
            @endforelse
        </div>
    </div>
</div>
