<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">
                Backend : <strong>{{ $backend }}</strong>
                — {{ $running ? 'actif' : 'inactif' }}
            </p>
        </div>
        <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
    </div>

    @if($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @endif

    <div class="card obiora-card">
        <div class="card-header">Resolvers / zones</div>
        <div class="list-group list-group-flush">
            @forelse($zones as $zone)
                <div class="list-group-item">
                    <span class="badge text-bg-secondary">{{ $zone['type'] ?? 'zone' }}</span>
                    <span class="font-monospace small">{{ $zone['content'] ?? json_encode($zone) }}</span>
                </div>
            @empty
                <div class="list-group-item text-muted">Aucun resolver listé.</div>
            @endforelse
        </div>
    </div>
</div>
