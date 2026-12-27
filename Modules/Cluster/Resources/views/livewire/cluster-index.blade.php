<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">{{ $count }} nœud(s) — promotion maître (failover logique ; IP flottante / keepalived reste ops)</p>
        </div>
        <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
    </div>

    <div class="card obiora-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>IP</th>
                        <th>Rôle</th>
                        <th>Statut</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($nodes as $node)
                        <tr>
                            <td class="fw-medium">{{ $node['name'] ?? '—' }}</td>
                            <td class="font-monospace small">{{ $node['ip'] ?? '—' }}</td>
                            <td>
                                @if(!empty($node['is_master']))
                                    <span class="badge text-bg-primary">Maître</span>
                                @else
                                    <span class="badge text-bg-secondary">Slave</span>
                                @endif
                            </td>
                            <td>{{ $node['status'] ?? '—' }}</td>
                            <td class="text-end">
                                @can('modules.manage')
                                    @unless(!empty($node['is_master']))
                                        <button type="button" class="btn btn-sm btn-outline-primary" wire:click="promote({{ (int) ($node['id'] ?? 0) }})">Promouvoir</button>
                                    @endunless
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Aucun serveur. Ajoutez-en depuis Serveurs.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
