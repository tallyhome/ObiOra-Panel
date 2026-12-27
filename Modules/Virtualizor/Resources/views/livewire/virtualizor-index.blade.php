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
                    <input wire:model="apiKey" type="password" class="form-control obiora-input">
                </div>
                @can('modules.manage')
                    <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                @endcan
            </form>
            <p class="text-muted small mt-3 mb-0">Les VPS listés viennent de l’API Virtualizor (lecture). Le create/rebuild reste côté Virtualizor.</p>
        </div>
    </div>

    @if(!empty($vpsList['configured']))
        <div class="card obiora-card mt-4">
            <div class="card-header">VPS</div>
            <div class="card-body">
                @if($vpsList['error'])
                    <div class="alert alert-warning">{{ $vpsList['error'] }}</div>
                @endif
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>ID</th><th>Hostname</th><th>IP</th><th>Statut</th></tr></thead>
                        <tbody>
                            @forelse($vpsList['vps'] as $vps)
                                <tr>
                                    <td>{{ $vps['id'] }}</td>
                                    <td>{{ $vps['hostname'] }}</td>
                                    <td class="font-monospace">{{ $vps['ip'] }}</td>
                                    <td>{{ $vps['status'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">Aucun VPS renvoyé par l’API.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
