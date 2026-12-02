<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which visit reminders were already sent, per job and visit time, so none is sent twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_visit_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_job_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16); // today | follow_up
            $table->timestamp('visit_at');
            $table->timestamp('created_at')->nullable();
            $table->unique(['provider_job_id', 'kind', 'visit_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_visit_reminders');
    }
};
