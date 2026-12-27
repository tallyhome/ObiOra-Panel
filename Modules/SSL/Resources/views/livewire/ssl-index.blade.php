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

    @can('modules.manage')
    <div class="card obiora-card mb-4">
        <div class="card-body">
            <h2 class="h6">Émettre un certificat Let's Encrypt</h2>
            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small" for="ssl-dom">Domaine</label>
                    <input id="ssl-dom" wire:model="issueDomain" class="form-control form-control-sm" placeholder="example.com">
                </div>
                <div class="col-md-4">
                    <label class="form-label small" for="ssl-em">Email</label>
                    <input id="ssl-em" wire:model="issueEmail" type="email" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <button type="button" wire:click="issue" class="btn btn-primary btn-sm">Émettre</button>
                </div>
            </div>
        </div>
    </div>
    @endcan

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
