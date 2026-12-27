<div>
    <div class="mb-4">
        <a href="{{ route('websites.show', $website) }}" class="small text-decoration-none">&larr; {{ $website->domain }}</a>
        <h1 class="h3 mt-2 mb-0">Fichiers</h1>
        <p class="text-muted font-monospace small mb-0">{{ $root }} / {{ $path ?: '.' }}</p>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card obiora-card">
                <div class="card-header d-flex justify-content-between">
                    <span>Explorateur</span>
                    @if($path !== '')
                        @php
                            $parent = trim(dirname($path), '.');
                            $parent = $parent === '/' ? '' : $parent;
                        @endphp
                        <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="openDir('{{ $parent }}')">..</button>
                    @endif
                </div>
                <div class="list-group list-group-flush">
                    @foreach($entries as $entry)
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            @if(($entry['type'] ?? '') === 'dir')
                                <button type="button" class="btn btn-link p-0" wire:click="openDir('{{ $entry['path'] }}')">📁 {{ $entry['name'] }}</button>
                            @else
                                <button type="button" class="btn btn-link p-0" wire:click="openFile('{{ $entry['path'] }}')">📄 {{ $entry['name'] }}</button>
                            @endif
                            @can('websites.manage')
                            <span class="d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="chmodPath('{{ $entry['path'] }}')">chmod</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" wire:click="deletePath('{{ $entry['path'] }}')">×</button>
                            </span>
                            @endcan
                        </div>
                    @endforeach
                </div>
                @can('websites.manage')
                <div class="card-body">
                    <label class="form-label small" for="new-folder">Nouveau dossier</label>
                    <div class="d-flex gap-2 mb-2">
                        <input id="new-folder" wire:model="newFolder" class="form-control form-control-sm">
                        <button type="button" wire:click="mkdir" class="btn btn-sm btn-primary">Créer</button>
                    </div>
                    <label class="form-label small" for="chmod-mode">chmod</label>
                    <input id="chmod-mode" wire:model="chmodMode" class="form-control form-control-sm mb-2" style="max-width:6rem">
                    <label class="form-label small" for="up">Upload (8 Mo max)</label>
                    <input id="up" type="file" wire:model="upload" class="form-control form-control-sm">
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" wire:click="uploadFile">Envoyer</button>
                </div>
                @endcan
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card obiora-card">
                <div class="card-header">Éditeur {{ $editorPath ? '— '.$editorPath : '' }}</div>
                <div class="card-body">
                    @if($editorPath)
                        <textarea wire:model="editorContents" class="form-control font-monospace" rows="18"></textarea>
                        @can('websites.manage')
                        <button type="button" class="btn btn-primary btn-sm mt-2" wire:click="saveFile">Enregistrer</button>
                        @endcan
                    @else
                        <p class="text-muted mb-0">Sélectionnez un fichier (8 Mo max dans l’éditeur / upload).</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
