<?php

declare(strict_types=1);

namespace Modules\Games\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\Games\Livewire\GamesIndex;

class GamesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'games');
        Livewire::component('games.index', GamesIndex::class);
    }
}
