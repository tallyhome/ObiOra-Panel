<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Sauvegardes</h1>
            <p class="text-muted mb-0">Serveur : <strong>{{ $serverName }}</strong></p>
        </div>
        <a href="{{ route('backups.create') }}" class="btn btn-primary btn-sm">Nouvelle sauvegarde</a>
    </div>

    <div class="card obiora-card mb-4">
        <div class="card-header">Planifications</div>
        <div class="card-body">
            @can('backups.manage')
            <div class="row g-2 align-items-end mb-3">
                <div class="col-md-2">
                    <label class="form-label small" for="sch-name">Nom</label>
                    <input id="sch-name" wire:model="scheduleName" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small" for="sch-type">Type</label>
                    <select id="sch-type" wire:model="scheduleType" class="form-select form-select-sm">
                        <option value="database">database</option>
                        <option value="files">files</option>
                        <option value="full">full</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small" for="sch-freq">Fréquence</label>
                    <select id="sch-freq" wire:model="scheduleFrequency" class="form-select form-select-sm">
                        <option value="daily">quotidien</option>
                        <option value="weekly">hebdo</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small" for="sch-hour">Heure (UTC)</label>
                    <input id="sch-hour" wire:model="scheduleHour" type="number" min="0" max="23" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <button type="button" wire:click="saveSchedule" class="btn btn-sm btn-primary">Planifier</button>
                </div>
            </div>
            @endcan
            <ul class="list-unstyled mb-0 small">
                @forelse($schedules as $sch)
                    <li class="d-flex justify-content-between mb-1">
                        <span>{{ $sch->name }} — {{ $sch->type->value }} — {{ $sch->frequency }} @ {{ $sch->hour }}h
                            @if($sch->last_run_at) <span class="text-muted">(dernier {{ $sch->last_run_at->format('d/m H:i') }})</span> @endif
                        </span>
                        @can('backups.manage')
                        <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deleteSchedule({{ $sch->id }})">×</button>
                        @endcan
                    </li>
                @empty
                    <li class="text-muted">Aucune planification. Le cron <code>obiora:run-backup-schedules</code> tourne chaque heure.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="card obiora-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Type</th>
                        <th>Taille</th>
                        <th>Date</th>
                        <th>Statut</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($backups as $backup)
                        <tr>
                            <td>
                                <a href="{{ route('backups.show', $backup) }}" class="text-decoration-none fw-medium">
                                    {{ $backup->name }}
                                </a>
                                <div class="small text-muted font-monospace">{{ $backup->filename }}</div>
                            </td>
                            <td><span class="badge text-bg-light text-dark">{{ $backup->type->value }}</span></td>
                            <td>{{ $backup->humanSize() }}</td>
                            <td class="small text-muted">{{ $backup->completed_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td>
                                @php
                                    $badge = match($backup->status->value) {
                                        'completed' => 'success',
                                        'error' => 'danger',
                                        default => 'warning',
                                    };
                                @endphp
                                <span class="badge text-bg-{{ $badge }}">{{ $backup->status->value }}</span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('backups.show', $backup) }}" class="btn btn-outline-primary btn-sm">Détails</a>
                                <button type="button" wire:loading.attr="disabled"
                                    onclick="obioraConfirmWire(this, 'delete', 'Supprimer la sauvegarde', 'Supprimer cette sauvegarde ?', {{ $backup->id }})"
                                    class="btn btn-outline-danger btn-sm">Supprimer</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                Aucune sauvegarde.
                                <a href="{{ route('backups.create') }}">Créer la première</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
