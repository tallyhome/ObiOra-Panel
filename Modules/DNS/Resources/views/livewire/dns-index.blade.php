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

    <div class="card obiora-card mt-4">
        <div class="card-header">Zones gérées</div>
        <div class="card-body">
            @can('modules.manage')
            <div class="row g-2 mb-3">
                <div class="col-md-4"><input wire:model="zone" class="form-control form-control-sm" placeholder="example.com"></div>
                <div class="col-md-2"><button type="button" wire:click="addZone" class="btn btn-sm btn-primary">Ajouter zone</button></div>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-md-8"><input wire:model="record" class="form-control form-control-sm" placeholder="www IN A 1.2.3.4"></div>
                <div class="col-md-2"><button type="button" wire:click="addRecord" class="btn btn-sm btn-outline-primary">Ajouter record</button></div>
                <div class="col-md-2"><button type="button" wire:click="reloadBind" class="btn btn-sm btn-outline-secondary">Recharger Bind</button></div>
            </div>
            @endcan
            @forelse($managedZones as $mz)
                <div class="mb-2">
                    <strong>{{ $mz['zone'] ?? '' }}</strong>
                    <pre class="small mb-0">{{ implode("\n", $mz['records'] ?? []) }}</pre>
                </div>
            @empty
                <p class="text-muted mb-0">Aucune zone. Ajoutez-en : Bind est installé/rechargé automatiquement (rndc reload).</p>
            @endforelse
        </div>
    </div>
</div>
