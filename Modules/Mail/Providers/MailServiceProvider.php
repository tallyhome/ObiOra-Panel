<?php

declare(strict_types=1);

namespace Modules\Mail\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\Mail\Livewire\MailIndex;

class MailServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'mail');
        Livewire::component('mail.index', MailIndex::class);
    }
}
