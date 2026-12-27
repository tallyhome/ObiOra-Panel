<div>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">{{ $title }}</h1>
            <p class="text-muted mb-0">
                Versions PHP-FPM installées
                @if($default)
                    — défaut : <strong>{{ $default }}</strong>
                @endif
            </p>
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
                        <th>Version</th>
                        <th>Binaire</th>
                        <th>FPM</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($versions as $row)
                        <tr>
                            <td class="fw-medium">{{ $row['version'] ?? '—' }}</td>
                            <td class="font-monospace small">{{ $row['binary'] ?? '—' }}</td>
                            <td>
                                @php $fpm = $row['fpm'] ?? 'unknown'; @endphp
                                <span class="badge {{ $fpm === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $fpm }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center text-muted py-4">Aucune version PHP détectée (disponible sur Linux).</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
