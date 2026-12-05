<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When each admin last opened a section that counts new records (users, requests, reviews, audit logs, security). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_alert_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('section', 20);
            $table->timestamp('seen_at');
            $table->unique(['user_id', 'section']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_alert_views');
    }
};
