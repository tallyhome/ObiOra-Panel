<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">
                Service :
                <span class="badge {{ $active === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $active }}</span>
            </p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
            @can('modules.manage')
            <button type="button" wire:click="reload" class="btn btn-primary btn-sm">Tester &amp; recharger</button>
            @endcan
        </div>
    </div>

    @if($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @endif

    <div class="card obiora-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Fichier</th>
                        <th>server_name</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($vhosts as $vhost)
                        <tr>
                            <td class="font-monospace small">{{ $vhost['file'] ?? '—' }}</td>
                            <td>{{ $vhost['server_name'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="text-center text-muted py-4">Aucun vhost. Créez un site dans Sites web.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
