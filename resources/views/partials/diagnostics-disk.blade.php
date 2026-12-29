<div class="card obiora-card mb-4">
    <div class="card-header fw-semibold">Fichiers de diagnostic</div>
    <div class="card-body">
        <p class="small text-muted mb-2">
            Rapports, bundles et copies d'envoi de Crash Analyzer, CrashHunter et Doctor.
            Les agents, leur configuration et le dernier rapport Doctor de chaque serveur restent en place.
        </p>
        @if(!empty($diagnosticsDisk['available']))
            <p class="mb-2">
                <strong>{{ $diagnosticsDisk['total_human'] ?? '0 o' }}</strong>
                <span class="text-muted small">sur le serveur du panel</span>
            </p>
            @if(!empty($diagnosticsDisk['items']))
                <ul class="small mb-3">
                    @foreach(array_slice($diagnosticsDisk['items'], 0, 8) as $item)
                        <li><code>{{ $item['path'] }}</code> — {{ $item['human'] }}</li>
                    @endforeach
                </ul>
            @else
                <p class="small text-muted mb-3">Aucun fichier de rapport à purger.</p>
            @endif
        @else
            <p class="small text-muted mb-3">{{ $diagnosticsDisk['message'] ?? 'Mesure indisponible.' }}</p>
        @endif
        @if($canManage ?? auth()->user()?->can('modules.manage'))
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" wire:click="refreshDiagnosticsDisk" class="btn btn-outline-secondary btn-sm">
                    Actualiser la taille
                </button>
                <button type="button"
                        wire:click="purgeDiagnosticsDisk"
                        wire:confirm="Supprimer les rapports, bundles et copies d'envoi ? Les agents restent installés."
                        wire:loading.attr="disabled"
                        class="btn btn-outline-danger btn-sm">
                    <span wire:loading.remove wire:target="purgeDiagnosticsDisk">Tout purger</span>
                    <span wire:loading wire:target="purgeDiagnosticsDisk">Purge…</span>
                </button>
            </div>
        @endif
    </div>
</div>
