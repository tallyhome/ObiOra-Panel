<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_eggs', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('docker_image');
            $table->unsignedSmallInteger('default_port');
            $table->json('env')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('game_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('ip')->default('0.0.0.0');
            $table->unsignedSmallInteger('port');
            $table->foreignId('assigned_game_server_id')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'ip', 'port']);
        });

        Schema::create('game_servers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_egg_id')->constrained('game_eggs')->cascadeOnDelete();
            $table->foreignId('game_allocation_id')->nullable()->constrained('game_allocations')->nullOnDelete();
            $table->string('name');
            $table->string('container_name')->nullable();
            $table->string('status')->default('stopped');
            $table->unsignedInteger('memory_mb')->default(2048);
            $table->json('env')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_servers');
        Schema::dropIfExists('game_allocations');
        Schema::dropIfExists('game_eggs');
    }
};
