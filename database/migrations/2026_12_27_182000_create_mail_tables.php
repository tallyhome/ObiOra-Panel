<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_domains', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->boolean('dkim_enabled')->default(false);
            $table->text('dkim_selector')->nullable();
            $table->text('dkim_public_key')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();

            $table->unique(['server_id', 'domain']);
        });

        Schema::create('mail_mailboxes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_domain_id')->constrained('mail_domains')->cascadeOnDelete();
            $table->string('local_part');
            $table->unsignedInteger('quota_mb')->default(1024);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['mail_domain_id', 'local_part']);
        });

        Schema::create('mail_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_domain_id')->constrained('mail_domains')->cascadeOnDelete();
            $table->string('source');
            $table->string('destination');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_aliases');
        Schema::dropIfExists('mail_mailboxes');
        Schema::dropIfExists('mail_domains');
    }
};
