<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">Certificats Let's Encrypt — renouvellement et expiration</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
            @can('modules.manage')
            <button type="button" wire:click="renew('')" class="btn btn-primary btn-sm" wire:loading.attr="disabled">
                Renouveler tout
            </button>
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
                        <th>Domaine</th>
                        <th>Émetteur</th>
                        <th>Expiration</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($certificates as $cert)
                        @php $domain = $cert['domain'] ?? $cert['name'] ?? '—'; @endphp
                        <tr>
                            <td class="fw-medium">{{ $domain }}</td>
                            <td class="small text-muted">{{ $cert['issuer'] ?? 'letsencrypt' }}</td>
                            <td>{{ $cert['expiry'] ?? '—' }}</td>
                            <td class="text-end">
                                @can('modules.manage')
                                <button type="button" class="btn btn-outline-primary btn-sm"
                                        wire:click="renew('{{ $domain }}')" wire:loading.attr="disabled">
                                    Renouveler
                                </button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">Aucun certificat. Activez SSL depuis la fiche d’un site.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
