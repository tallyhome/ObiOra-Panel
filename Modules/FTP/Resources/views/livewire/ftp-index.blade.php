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
</div>
