<div @class(['alert mb-0 py-3', 'alert-danger' => ($crashHunterDisk['alert_level'] ?? 0) >= 95, 'alert-warning' => ($crashHunterDisk['alert_level'] ?? 0) === 85 || ($crashHunterDisk['alert_level'] ?? 0) === 70, 'alert-secondary' => empty($crashHunterDisk['warning'])])>
    <div class="d-flex flex-wrap justify-content-between gap-3">
        <div class="small">
            <strong>Stockage CrashHunter</strong>
            {{ $crashHunterDisk['total_human'] ?? '—' }} / {{ $crashHunterDisk['quota_human'] ?? '5 Go' }}
            ({{ $crashHunterDisk['usage_percent'] ?? 0 }} %)
            <span class="d-block text-muted mt-1">
                spool {{ $crashHunterDisk['spool_human'] ?? '—' }} ({{ $crashHunterDisk['spool_count'] ?? 0 }})
                · incidents {{ $crashHunterDisk['incidents_human'] ?? '—' }} ({{ $crashHunterDisk['incident_count'] ?? 0 }})
                · bundles {{ $crashHunterDisk['bundles_human'] ?? '—' }} ({{ $crashHunterDisk['bundle_count'] ?? 0 }})
                · reports {{ $crashHunterDisk['reports_human'] ?? '—' }} ({{ $crashHunterDisk['report_count'] ?? 0 }})
            </span>
            @if(!empty($crashHunterDisk['last_cleanup']['at']))
                <span class="d-block text-muted">Dernier passage : {{ $crashHunterDisk['last_cleanup']['at'] }} ({{ $crashHunterDisk['last_cleanup']['mode'] ?? '—' }}, {{ $crashHunterDisk['last_cleanup']['deleted'] ?? 0 }} supprimé(s))</span>
            @else
                <span class="d-block text-muted">Aucun nettoyage enregistré.</span>
            @endif
            @if(!empty($crashHunterDisk['message']))
                <span class="d-block">{{ $crashHunterDisk['message'] }}</span>
            @endif
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-start">
            <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="refreshCrashHunterDisk">Actualiser</button>
            @if($canManage ?? auth()->user()?->can('modules.manage'))
                <button type="button" class="btn btn-outline-info btn-sm" wire:click="previewCrashHunterStorage">Simuler</button>
                <button type="button" class="btn btn-outline-warning btn-sm" wire:click="applyCrashHunterStorage" wire:confirm="Appliquer la rétention ? Seules les archives terminées et hors délai seront supprimées.">Appliquer</button>
            @endif
        </div>
    </div>

    @if($canManage ?? auth()->user()?->can('modules.manage'))
        <div class="row g-2 mt-2">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0">Quota (Go)</label>
                <input type="number" class="form-control form-control-sm" wire:model="storageQuotaGb">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0">Rétention (j)</label>
                <input type="number" class="form-control form-control-sm" wire:model="storageRetentionDays">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0">Bundles gardés</label>
                <input type="number" class="form-control form-control-sm" wire:model="storageMaxBundles">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0">TTL spool (h)</label>
                <input type="number" class="form-control form-control-sm" wire:model="storageSpoolTtl">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-0">Grâce incident (h)</label>
                <input type="number" class="form-control form-control-sm" wire:model="storageIncidentGrace">
            </div>
            <div class="col-6 col-md-2 d-flex align-items-end">
                <div class="form-check mb-1">
                    <input id="ch-auto-apply" type="checkbox" class="form-check-input" wire:model="storageAutoApply">
                    <label class="form-check-label small" for="ch-auto-apply">Auto</label>
                </div>
            </div>
            <div class="col-12">
                <button type="button" class="btn btn-primary btn-sm" wire:click="saveCrashHunterStorage">Enregistrer la politique</button>
                <span class="small text-muted ms-2">Le passage automatique horaire reste une simulation tant que « Auto » n'est pas coché.</span>
            </div>
        </div>
    @endif

    @if(!empty($crashHunterDisk['candidates']))
        <div class="mt-3">
            <div class="small fw-semibold mb-1">
                Prochain nettoyage : {{ $crashHunterDisk['candidate_count'] ?? count($crashHunterDisk['candidates']) }} fichier(s),
                {{ $crashHunterDisk['candidate_human'] ?? '' }}
                @if(!empty($crashHunterDisk['candidates_truncated']))
                    — aperçu des 40 premiers
                @endif
            </div>
            <ul class="small mb-0" style="max-height: 180px; overflow: auto;">
                @foreach($crashHunterDisk['candidates'] as $candidate)
                    <li><code>{{ $candidate['kind'] ?? '' }}</code> {{ $candidate['reason'] ?? '' }} — {{ $candidate['path'] ?? '' }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
