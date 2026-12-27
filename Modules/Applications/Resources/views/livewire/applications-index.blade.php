<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">Inventaire packages système et conteneurs Docker</p>
        </div>
        <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
    </div>

    @if($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <div class="card obiora-card"><div class="card-body">
                <div class="small text-muted">Conteneurs Docker en cours</div>
                <div class="h4 mb-0">{{ $dockerRunning }}</div>
            </div></div>
        </div>
    </div>

    <div class="card obiora-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Gestionnaire</th>
                        <th>Paquets installés</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($packages as $pkg)
                        <tr>
                            <td>{{ $pkg['type'] ?? '—' }}</td>
                            <td>{{ $pkg['count'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="text-center text-muted py-4">Inventaire indisponible hors Linux.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer small text-muted">
            Les apps seedbox se gèrent dans le <a href="{{ route('plugins.index') }}">Marketplace</a>.
        </div>
    </div>
</div>
