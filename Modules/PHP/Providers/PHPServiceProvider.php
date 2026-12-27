<?php

declare(strict_types=1);

namespace Modules\PHP\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\PHP\Livewire\PhpIndex;

class PHPServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'php');
        Livewire::component('php.index', PhpIndex::class);
    }
}
