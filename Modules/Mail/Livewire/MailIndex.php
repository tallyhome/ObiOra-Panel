<?php

declare(strict_types=1);

namespace Modules\Mail\Livewire;

use App\Models\MailDomain;
use App\Services\Core\ServerManager;
use App\Services\Mail\MailManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Mail')]
final class MailIndex extends Component
{
    public string $domain = '';

    public string $mailboxLocal = '';

    public string $mailboxPassword = '';

    public string $aliasSource = '';

    public string $aliasDestination = '';

    public ?int $selectedDomainId = null;

    public function mount(MailManager $mail): void
    {
        abort_unless(auth()->user()?->can('mail.view'), 403);
        $status = $mail->status();
        if (! ($status['installed'] ?? false) && $this->selectedDomainId === null) {
            // first visit still ok
        }
    }

    public function install(MailManager $mail): void
    {
        abort_unless(auth()->user()?->can('mail.manage'), 403);
        $result = $mail->installStack();
        $this->dispatch('notify', type: $result['success'] ? 'success' : 'danger', message: $result['message']);
    }

    public function addDomain(MailManager $mail, ServerManager $servers): void
    {
        abort_unless(auth()->user()?->can('mail.manage'), 403);
        $this->validate(['domain' => 'required|string|max:255']);
        $server = $servers->getCurrentServer();
        abort_if($server === null, 422, 'Aucun serveur.');
        $row = $mail->addDomain($server, $this->domain);
        $this->selectedDomainId = $row->id;
        $this->domain = '';
        $this->dispatch('notify', type: 'success', message: 'Domaine mail ajouté.');
    }

    public function addMailbox(MailManager $mail): void
    {
        abort_unless(auth()->user()?->can('mail.manage'), 403);
        $domain = MailDomain::query()->findOrFail((int) $this->selectedDomainId);
        $this->validate([
            'mailboxLocal' => 'required|string|max:64',
            'mailboxPassword' => 'required|string|min:8',
        ]);
        $mail->addMailbox($domain, $this->mailboxLocal, $this->mailboxPassword);
        $this->mailboxLocal = '';
        $this->mailboxPassword = '';
        $this->dispatch('notify', type: 'success', message: 'Boîte créée.');
    }

    public function addAlias(MailManager $mail): void
    {
        abort_unless(auth()->user()?->can('mail.manage'), 403);
        $domain = MailDomain::query()->findOrFail((int) $this->selectedDomainId);
        $this->validate([
            'aliasSource' => 'required|string|max:64',
            'aliasDestination' => 'required|email',
        ]);
        $mail->addAlias($domain, $this->aliasSource, $this->aliasDestination);
        $this->aliasSource = '';
        $this->aliasDestination = '';
        $this->dispatch('notify', type: 'success', message: 'Alias créé.');
    }

    public function render(MailManager $mail, ServerManager $servers)
    {
        $server = $servers->getCurrentServer();
        $domains = $server
            ? MailDomain::query()->where('server_id', $server->id)->with(['mailboxes.domain', 'aliases'])->get()
            : collect();

        if ($this->selectedDomainId === null && $domains->isNotEmpty()) {
            $this->selectedDomainId = $domains->first()->id;
        }

        $selected = $domains->firstWhere('id', $this->selectedDomainId);

        return view('mail::livewire.mail-index', [
            'status' => $mail->status(),
            'domains' => $domains,
            'selected' => $selected,
        ]);
    }
}
