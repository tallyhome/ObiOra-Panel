<div>
    <div class="mb-4">
        <h1 class="h3 mb-1">Virtualizor</h1>
        <p class="text-muted mb-0">Configuration API pour provisioning VPS (Phase 13)</p>
    </div>

    <div class="card obiora-card">
        <div class="card-body">
            <form wire:submit="save">
                <div class="mb-3">
                    <label class="form-label">URL API Virtualizor</label>
                    <input wire:model="apiUrl" type="url" class="form-control obiora-input" placeholder="https://vps.example.com:4085">
                </div>
                <div class="mb-3">
                    <label class="form-label">Clé API</label>
                    <input wire:model="apiKey" type="password" class="form-control obiora-input" placeholder="Laisser vide pour conserver" autocomplete="new-password">
                </div>
                @can('modules.manage')
                    <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                @endcan
            </form>
            <p class="text-muted small mt-3 mb-0">La clé API est chiffrée (coffre Laravel). Rebuild/create passent par l’API.</p>
        </div>
    </div>

    @can('modules.manage')
    <div class="card obiora-card mt-4">
        <div class="card-header">Créer un VPS</div>
        <div class="card-body">
            <div class="row g-2">
                <div class="col-md-3"><input wire:model="newHostname" class="form-control form-control-sm" placeholder="hostname"></div>
                <div class="col-md-2"><input wire:model="newRam" type="number" class="form-control form-control-sm" placeholder="RAM Mo"></div>
                <div class="col-md-2"><input wire:model="newDisk" type="number" class="form-control form-control-sm" placeholder="Disque Go"></div>
                <div class="col-md-2"><input wire:model="newPassword" type="password" class="form-control form-control-sm" placeholder="root password"></div>
                <div class="col-md-3">
                    <select wire:model="osid" class="form-select form-select-sm">
                        <option value="">— template OS —</option>
                        @foreach($osTemplates as $os)
                            <option value="{{ $os['osid'] }}">{{ $os['name'] }} ({{ $os['osid'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2"><button type="button" wire:click="createVps" class="btn btn-sm btn-primary">Créer</button></div>
            </div>
        </div>
    </div>
    @endcan

    @if(!empty($vpsList['configured']))
        <div class="card obiora-card mt-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>VPS</span>
                @if($osTemplates !== [])
                    <select wire:model="rebuildOsid" class="form-select form-select-sm" style="max-width:16rem">
                        <option value="">Rebuild : OS actuel</option>
                        @foreach($osTemplates as $os)
                            <option value="{{ $os['osid'] }}">{{ $os['name'] }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div class="card-body">
                @if($vpsList['error'])
                    <div class="alert alert-warning">{{ $vpsList['error'] }}</div>
                @endif
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>ID</th><th>Hostname</th><th>IP</th><th>Statut</th><th></th></tr></thead>
                        <tbody>
                            @forelse($vpsList['vps'] as $vps)
                                <tr>
                                    <td>{{ $vps['id'] }}</td>
                                    <td>{{ $vps['hostname'] }}</td>
                                    <td class="font-monospace">{{ $vps['ip'] }}</td>
                                    <td>{{ $vps['status'] }}</td>
                                    <td>
                                        @can('modules.manage')
                                        <button type="button" class="btn btn-sm btn-outline-warning" wire:click="rebuild('{{ $vps['id'] }}')">Rebuild</button>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-muted">Aucun VPS renvoyé par l’API.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
