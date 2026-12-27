<div>
    <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
            <h1 class="h3 mb-1">Mail</h1>
            <p class="text-muted mb-0">Postfix + Dovecot + OpenDKIM — SpamAssassin + greylist Postgrey — webmail SnappyMail</p>
        </div>
        @can('mail.manage')
        <button type="button" wire:click="install" class="btn btn-outline-primary btn-sm">Installer / réparer la stack</button>
        @endcan
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="card obiora-card"><div class="card-body"><div class="small text-muted">Postfix</div><div>{{ $status['postfix'] ?? '—' }}</div></div></div></div>
        <div class="col-md-3"><div class="card obiora-card"><div class="card-body"><div class="small text-muted">Dovecot</div><div>{{ $status['dovecot'] ?? '—' }}</div></div></div></div>
        <div class="col-md-3"><div class="card obiora-card"><div class="card-body"><div class="small text-muted">OpenDKIM</div><div>{{ $status['opendkim'] ?? '—' }}</div></div></div></div>
        <div class="col-md-3"><div class="card obiora-card"><div class="card-body"><div class="small text-muted">Webmail</div><div class="small">{{ $status['webmail'] ?? '—' }}</div></div></div></div>
        <div class="col-md-3"><div class="card obiora-card"><div class="card-body"><div class="small text-muted">SpamAssassin</div><div>{{ $status['spamassassin'] ?? '—' }}</div></div></div></div>
        <div class="col-md-3"><div class="card obiora-card"><div class="card-body"><div class="small text-muted">Postgrey</div><div>{{ $status['postgrey'] ?? '—' }}</div></div></div></div>
    </div>

    @can('mail.manage')
    <div class="card obiora-card mb-4">
        <div class="card-body">
            <label class="form-label" for="mail-domain">Ajouter un domaine</label>
            <div class="d-flex gap-2">
                <input id="mail-domain" wire:model="domain" class="form-control" placeholder="example.com">
                <button type="button" wire:click="addDomain" class="btn btn-primary">Ajouter</button>
            </div>
            @error('domain') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
    </div>
    @endcan

    <div class="row g-3">
        <div class="col-md-4">
            <div class="card obiora-card">
                <div class="card-header">Domaines</div>
                <div class="list-group list-group-flush">
                    @forelse($domains as $d)
                        <button type="button" wire:click="$set('selectedDomainId', {{ $d->id }})"
                                class="list-group-item list-group-item-action {{ $selected?->id === $d->id ? 'active' : '' }}">
                            {{ $d->domain }}
                            @if($d->dkim_enabled)<span class="badge text-bg-success ms-1">DKIM</span>@endif
                        </button>
                    @empty
                        <div class="p-3 text-muted small">Aucun domaine mail.</div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-md-8">
            @if($selected)
                <div class="card obiora-card mb-3">
                    <div class="card-header">Boîtes — {{ $selected->domain }}</div>
                    <div class="card-body">
                        @can('mail.manage')
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><input wire:model="mailboxLocal" class="form-control" placeholder="local (ex. contact)"></div>
                            <div class="col-md-4"><input wire:model="mailboxPassword" type="password" class="form-control" placeholder="mot de passe"></div>
                            <div class="col-md-4"><button type="button" wire:click="addMailbox" class="btn btn-primary">Créer</button></div>
                        </div>
                        @endcan
                        <ul class="list-unstyled mb-0">
                            @forelse($selected->mailboxes as $box)
                                <li class="mb-1">{{ $box->email() }} <span class="text-muted small">{{ $box->quota_mb }} Mo</span></li>
                            @empty
                                <li class="text-muted">Aucune boîte.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
                <div class="card obiora-card mb-3">
                    <div class="card-header">Aliases</div>
                    <div class="card-body">
                        @can('mail.manage')
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><input wire:model="aliasSource" class="form-control" placeholder="source"></div>
                            <div class="col-md-4"><input wire:model="aliasDestination" class="form-control" placeholder="dest@example.com"></div>
                            <div class="col-md-4"><button type="button" wire:click="addAlias" class="btn btn-primary">Créer</button></div>
                        </div>
                        @endcan
                        <ul class="list-unstyled mb-0">
                            @forelse($selected->aliases as $alias)
                                <li class="mb-1">{{ $alias->source }}@{{ $selected->domain }} → {{ $alias->destination }}</li>
                            @empty
                                <li class="text-muted">Aucun alias.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
                <div class="card obiora-card">
                    <div class="card-header">DNS — DKIM / SPF / DMARC</div>
                    <div class="card-body">
                        @if($selected->dkim_public_key)
                            <p class="small mb-1"><strong>{{ $selected->dkim_selector }}._domainkey.{{ $selected->domain }}</strong> TXT</p>
                            <pre class="small">{{ $selected->dkim_public_key }}</pre>
                        @endif
                        <p class="small mb-1"><strong>{{ $selected->domain }}</strong> TXT (SPF)</p>
                        <pre class="small">v=spf1 mx a -all</pre>
                        <p class="small mb-1"><strong>_dmarc.{{ $selected->domain }}</strong> TXT</p>
                        <pre class="small mb-0">v=DMARC1; p=quarantine; rua=mailto:postmaster@{{ $selected->domain }}</pre>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
