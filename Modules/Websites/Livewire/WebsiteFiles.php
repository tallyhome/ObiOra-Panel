<?php

declare(strict_types=1);

namespace Modules\Websites\Livewire;

use App\Models\Website;
use App\Services\Web\SiteFileManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Fichiers du site')]
final class WebsiteFiles extends Component
{
    public Website $website;

    public string $path = '';

    public string $editorPath = '';

    public string $editorContents = '';

    public string $newFolder = '';

    public function mount(Website $website): void
    {
        abort_unless(auth()->user()?->can('websites.view'), 403);
        $this->website = $website;
    }

    public function openDir(string $path): void
    {
        $this->path = $path;
        $this->editorPath = '';
        $this->editorContents = '';
    }

    public function openFile(string $path, SiteFileManager $files): void
    {
        abort_unless(auth()->user()?->can('websites.manage'), 403);
        $this->editorPath = $path;
        $this->editorContents = $files->read($this->website, $path);
    }

    public function saveFile(SiteFileManager $files): void
    {
        abort_unless(auth()->user()?->can('websites.manage'), 403);
        $files->write($this->website, $this->editorPath, $this->editorContents);
        $this->dispatch('notify', type: 'success', message: 'Fichier enregistré.');
    }

    public function mkdir(SiteFileManager $files): void
    {
        abort_unless(auth()->user()?->can('websites.manage'), 403);
        $this->validate(['newFolder' => 'required|string|max:64']);
        $rel = trim($this->path.'/'.$this->newFolder, '/');
        $files->mkdir($this->website, $rel);
        $this->newFolder = '';
        $this->dispatch('notify', type: 'success', message: 'Dossier créé.');
    }

    public function deletePath(string $path, SiteFileManager $files): void
    {
        abort_unless(auth()->user()?->can('websites.manage'), 403);
        $files->delete($this->website, $path);
        if ($this->editorPath === $path) {
            $this->editorPath = '';
            $this->editorContents = '';
        }
        $this->dispatch('notify', type: 'success', message: 'Supprimé.');
    }

    public function render(SiteFileManager $files)
    {
        return view('websites::livewire.website-files', [
            'entries' => $files->list($this->website, $this->path),
            'root' => $this->website->document_root,
        ]);
    }
}
