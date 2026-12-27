<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">Pure-FTPd / vsftpd détectés sur l’hôte</p>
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
                        <th>Service</th>
                        <th>État</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($services as $svc)
                        <tr>
                            <td>{{ $svc['service'] ?? '—' }}</td>
                            <td>
                                @php $active = $svc['active'] ?? 'unknown'; @endphp
                                <span class="badge {{ $active === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $active }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="text-center text-muted py-4">Aucun daemon FTP. Installez Pure-FTPd depuis le Marketplace.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card obiora-card mt-4">
        <div class="card-header">Comptes FTP</div>
        <div class="card-body">
            @can('modules.manage')
            <div class="row g-2 align-items-end mb-3">
                <div class="col-md-3"><input wire:model="ftpUser" class="form-control form-control-sm" placeholder="utilisateur"></div>
                <div class="col-md-3"><input wire:model="ftpPassword" type="password" class="form-control form-control-sm" placeholder="mot de passe"></div>
                <div class="col-md-4"><input wire:model="ftpHome" class="form-control form-control-sm" placeholder="/var/www/…"></div>
                <div class="col-md-2"><button type="button" wire:click="createUser" class="btn btn-sm btn-primary">Créer</button></div>
            </div>
            @endcan
            <ul class="list-unstyled mb-0 small">
                @forelse($users as $u)
                    <li class="d-flex justify-content-between">
                        <span>{{ $u['user'] ?? '' }}</span>
                        @can('modules.manage')
                        <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deleteUser('{{ $u['user'] ?? '' }}')">×</button>
                        @endcan
                    </li>
                @empty
                    <li class="text-muted">Aucun compte listé.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
