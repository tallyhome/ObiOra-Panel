<?php

declare(strict_types=1);

namespace Modules\Websites\Livewire;

use App\Models\Website;
use App\Services\Web\SiteFileManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Fichiers du site')]
final class WebsiteFiles extends Component
{
    use WithFileUploads;

    public Website $website;

    public string $path = '';

    public string $editorPath = '';

    public string $editorContents = '';

    public string $newFolder = '';

    public string $chmodMode = '644';

    public ?TemporaryUploadedFile $upload = null;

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

    public function chmodPath(string $path, SiteFileManager $files): void
    {
        abort_unless(auth()->user()?->can('websites.manage'), 403);
        $this->validate(['chmodMode' => 'required|regex:/^[0-7]{3,4}$/']);
        $files->chmod($this->website, $path, $this->chmodMode);
        $this->dispatch('notify', type: 'success', message: 'chmod '.$this->chmodMode);
    }

    public function uploadFile(SiteFileManager $files): void
    {
        abort_unless(auth()->user()?->can('websites.manage'), 403);
        $this->validate(['upload' => 'required|file|max:8192']);
        $name = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) $this->upload->getClientOriginalName()) ?: 'file.bin';
        $rel = trim($this->path.'/'.$name, '/');
        $tmpDir = storage_path('app/tmp');
        if (! is_dir($tmpDir) && ! mkdir($tmpDir, 0750, true) && ! is_dir($tmpDir)) {
            throw new \RuntimeException('Impossible de créer le dossier temporaire.');
        }
        $absolute = $tmpDir.'/upload-'.bin2hex(random_bytes(6)).'-'.$name;
        copy((string) $this->upload->getRealPath(), $absolute);
        $files->upload($this->website, $rel, $absolute);
        $this->upload = null;
        $this->dispatch('notify', type: 'success', message: 'Fichier envoyé.');
    }

    public function render(SiteFileManager $files)
    {
        return view('websites::livewire.website-files', [
            'entries' => $files->list($this->website, $this->path),
            'root' => $this->website->document_root,
        ]);
    }
}
