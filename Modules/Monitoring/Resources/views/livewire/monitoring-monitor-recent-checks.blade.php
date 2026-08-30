<div class="card obiora-card">
    <div class="card-body py-3">
        <button type="button" wire:click="toggle" class="btn btn-link btn-sm text-start p-0 text-decoration-none w-100">
            <span class="fw-medium">Derniers checks</span>
            <span class="text-muted ms-1">
                @if($open)
                    ({{ $rows->count() }} / {{ $limit }} — cliquez pour masquer)
                @else
                    (cliquez pour afficher les {{ $limit }} dernières sondes)
                @endif
            </span>
            <span class="ms-1" aria-hidden="true">{{ $open ? '▾' : '▸' }}</span>
            <span class="small text-primary ms-2" wire:loading wire:target="toggle">Chargement…</span>
        </button>
        @if($open)
            <p class="small text-muted mt-2 mb-0">Colonnes légères (statut, latence, date) — sans lecture du JSON metrics.</p>
            <div class="table-responsive mt-2">
                <table class="table table-sm obiora-table mb-0">
                    <thead class="obiora-table-head">
                        <tr>
                            <th>Statut</th>
                            <th>Réponse</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $check)
                            <tr>
                                <td>
                                    @if($check['status'] === 'up')
                                        <span class="badge text-bg-success">Up</span>
                                    @else
                                        <span class="badge text-bg-danger">Down</span>
                                    @endif
                                </td>
                                <td>{{ $check['response_ms'] ? $check['response_ms'].' ms' : '—' }}</td>
                                <td class="small text-nowrap">{{ $check['checked_at'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted small">Aucun check enregistré — la sonde démarre au prochain cycle.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
