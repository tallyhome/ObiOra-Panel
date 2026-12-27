<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">Cache, sessions et files d’attente</p>
        </div>
        <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
    </div>

    @if($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @endif

    <div class="row g-3">
        <div class="col-md-3">
            <div class="card obiora-card"><div class="card-body">
                <div class="small text-muted">État</div>
                <span class="badge {{ $running ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $running ? 'en ligne' : 'hors ligne' }}</span>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card obiora-card"><div class="card-body">
                <div class="small text-muted">Version</div>
                <div>{{ $version ?: '—' }}</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card obiora-card"><div class="card-body">
                <div class="small text-muted">Mémoire</div>
                <div>{{ $memory ?: '—' }}</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card obiora-card"><div class="card-body">
                <div class="small text-muted">Clients</div>
                <div>{{ $clients }}</div>
            </div></div>
        </div>
    </div>
</div>
