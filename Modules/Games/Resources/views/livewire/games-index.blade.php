<div>
    <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
            <h1 class="h3 mb-1">Serveurs de jeu</h1>
            <p class="text-muted mb-0">Eggs + allocations — daemon Wings (superviseur Docker) + isolation (réseau dédié, cap-drop, no-new-privileges, limites RAM/PID, volume jail)</p>
        </div>
        @can('games.manage')
        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="installWings">Installer / réparer Wings</button>
        @endcan
    </div>

    <div class="alert alert-light border mb-4 py-2 small">
        Daemon Wings : <strong>{{ $wings['active'] ?? '—' }}</strong>
        — conteneurs suivis : {{ $wings['containers'] ?? 0 }}
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="card obiora-card h-100">
                <div class="card-header">Allocations</div>
                <div class="card-body">
                    @can('games.manage')
                    <div class="row g-2 mb-3">
                        <div class="col-5">
                            <label class="form-label small" for="alloc-ip">IP</label>
                            <input id="alloc-ip" wire:model="allocIp" class="form-control form-control-sm">
                        </div>
                        <div class="col-4">
                            <label class="form-label small" for="alloc-port">Port</label>
                            <input id="alloc-port" wire:model="allocPort" type="number" class="form-control form-control-sm">
                        </div>
                        <div class="col-3 d-flex align-items-end">
                            <button type="button" wire:click="addAllocation" class="btn btn-sm btn-primary w-100">Ajouter</button>
                        </div>
                    </div>
                    @endcan
                    <ul class="list-unstyled mb-0 small">
                        @forelse($allocations as $a)
                            <li class="mb-1">
                                {{ $a->label() }}
                                @if($a->assigned_game_server_id)
                                    <span class="badge text-bg-warning">occupée</span>
                                @else
                                    <span class="badge text-bg-success">libre</span>
                                @endif
                            </li>
                        @empty
                            <li class="text-muted">Aucune allocation.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card obiora-card h-100">
                <div class="card-header">Nouveau serveur</div>
                <div class="card-body">
                    @can('games.manage')
                    <div class="mb-2">
                        <label class="form-label small" for="gs-name">Nom</label>
                        <input id="gs-name" wire:model="serverName" class="form-control form-control-sm">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small" for="gs-egg">Egg</label>
                        <select id="gs-egg" wire:model="eggId" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach($eggs as $egg)
                                <option value="{{ $egg->id }}">{{ $egg->name }} ({{ $egg->default_port }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small" for="gs-alloc">Allocation</label>
                        <select id="gs-alloc" wire:model="allocationId" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach($allocations->whereNull('assigned_game_server_id') as $a)
                                <option value="{{ $a->id }}">{{ $a->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small" for="gs-mem">RAM (Mo)</label>
                        <input id="gs-mem" wire:model="memoryMb" type="number" class="form-control form-control-sm">
                    </div>
                    <button type="button" wire:click="createServer" class="btn btn-primary btn-sm">Créer</button>
                    @endcan
                </div>
            </div>
        </div>
    </div>

    <div class="card obiora-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Egg</th>
                        <th>Allocation</th>
                        <th>Statut</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($gameServers as $gs)
                        <tr>
                            <td class="fw-medium">{{ $gs->name }}</td>
                            <td>{{ $gs->egg?->name }}</td>
                            <td class="font-monospace small">{{ $gs->allocation?->label() ?? '—' }}</td>
                            <td><span class="badge {{ $gs->status === 'running' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $gs->status }}</span></td>
                            <td class="text-end text-nowrap">
                                @can('games.manage')
                                <button type="button" class="btn btn-sm btn-outline-success" wire:click="start({{ $gs->id }})">Start</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="stop({{ $gs->id }})">Stop</button>
                                <button type="button" class="btn btn-sm btn-outline-info" wire:click="console({{ $gs->id }})">Console</button>
                                <button type="button" class="btn btn-sm btn-outline-primary" wire:click="backupServer({{ $gs->id }})">Backup</button>
                                <button type="button" class="btn btn-sm btn-outline-warning" wire:click="reinstallServer({{ $gs->id }})">Réinstall</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="sftpServer({{ $gs->id }})">SFTP</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deleteServer({{ $gs->id }})">Suppr.</button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Aucun serveur de jeu.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($consoleServerId)
        <div class="card obiora-card mt-3" @if($consoleServerId) wire:poll.2s="refreshConsole" @endif>
            <div class="card-header">Console TTY — serveur #{{ $consoleServerId }}</div>
            <div class="card-body">
                <pre class="small bg-dark text-light p-3 mb-2" style="max-height:280px;overflow:auto">{{ $consoleOutput }}</pre>
                @can('games.manage')
                <div class="d-flex gap-2">
                    <input wire:model="consoleCommand" class="form-control form-control-sm font-monospace" placeholder="commande (rcon / stdin PID 1)" wire:keydown.enter="sendConsoleCommand">
                    <button type="button" class="btn btn-sm btn-primary" wire:click="sendConsoleCommand">Envoyer</button>
                </div>
                @endcan
            </div>
        </div>
    @endif
    @if($sftpHint !== '')
        <div class="alert alert-warning mt-3 font-monospace small">{{ $sftpHint }}</div>
    @endif
    @can('games.manage')
    <div class="card obiora-card mt-3">
        <div class="card-body">
            <label class="form-label" for="egg-env">Variables d’egg (JSON)</label>
            <select wire:model="envServerId" class="form-select form-select-sm mb-2">
                <option value="">— serveur —</option>
                @foreach($gameServers as $gs)
                    <option value="{{ $gs->id }}">{{ $gs->name }}</option>
                @endforeach
            </select>
            <textarea id="egg-env" wire:model="envJson" class="form-control font-monospace" rows="4"></textarea>
            @error('envJson') <div class="text-danger small">{{ $message }}</div> @enderror
            <button type="button" class="btn btn-sm btn-primary mt-2" wire:click="saveEnv">Enregistrer (prise en compte au Start / réinstall)</button>
        </div>
    </div>
    @endcan
</div>
