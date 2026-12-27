<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">{{ $count }} nœud(s) — failover Keepalived (VIP VRRP)</p>
        </div>
        <button type="button" wire:click="refresh" class="btn btn-outline-secondary btn-sm">Actualiser</button>
    </div>

    <div class="card obiora-card mb-4">
        <div class="card-header">Keepalived — IP flottante</div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <div class="small text-muted">Service</div>
                    <div>{{ $keepalived['active'] ?? ($keepalived['message'] ?? '—') }}</div>
                </div>
                <div class="col-md-3">
                    <div class="small text-muted">État VRRP</div>
                    <div>{{ $keepalived['state'] ?? '—' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="small text-muted">VIP</div>
                    <div class="font-monospace">{{ $keepalived['vip'] ?? '—' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="small text-muted">VIP sur cet hôte</div>
                    <div>{{ !empty($keepalived['vip_present']) ? 'oui' : 'non' }}</div>
                </div>
            </div>
            @can('modules.manage')
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small" for="ka-vip">VIP</label>
                    <input id="ka-vip" wire:model="vip" class="form-control form-control-sm" placeholder="203.0.113.10">
                </div>
                <div class="col-md-2">
                    <label class="form-label small" for="ka-if">Interface</label>
                    <input id="ka-if" wire:model="iface" class="form-control form-control-sm" placeholder="eth0">
                </div>
                <div class="col-md-3">
                    <label class="form-label small" for="ka-peers">Pairs unicast (IP, virgule)</label>
                    <input id="ka-peers" wire:model="peers" class="form-control form-control-sm" placeholder="203.0.113.11">
                </div>
                <div class="col-md-2">
                    <label class="form-label small" for="ka-auth">Auth (8 car. max)</label>
                    <input id="ka-auth" type="password" wire:model="authPass" class="form-control form-control-sm" autocomplete="new-password">
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="installKeepalived">Installer</button>
                    <button type="button" class="btn btn-sm btn-primary" wire:click="saveHa">Appliquer</button>
                </div>
            </div>
            <p class="small text-muted mt-2 mb-0">Installez le même keepalived sur chaque nœud (VIP + pairs). Promouvoir un nœud local passe MASTER (prio 200) ; un nœud distant passe cet hôte en BACKUP pour lâcher la VIP.</p>
            @endcan
        </div>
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
