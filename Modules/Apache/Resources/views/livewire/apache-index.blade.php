<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">
                Service :
                <span class="badge {{ $active === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $active }}</span>
            </p>
        </div>
        <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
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
                        <th>ServerName</th>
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
                            <td colspan="2" class="text-center text-muted py-4">Aucun vhost Apache. Le panel provisionne surtout Nginx.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('modules.manage')
    <div class="card obiora-card mt-4">
        <div class="card-body">
            <h2 class="h6">Créer / activer un vhost</h2>
            <div class="row g-2 align-items-end">
                <div class="col-md-4"><input wire:model="vhostDomain" class="form-control form-control-sm" placeholder="site.example.com"></div>
                <div class="col-md-5"><input wire:model="vhostRoot" class="form-control form-control-sm" placeholder="/var/www/site.example.com/public"></div>
                <div class="col-md-3"><button type="button" wire:click="saveVhost" class="btn btn-sm btn-primary">Écrire & activer</button></div>
            </div>
        </div>
    </div>
    @endcan
</div>
