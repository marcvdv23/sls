<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenders_on_time_reviewed_ids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->timestamp('reviewed_at');
            $table->unique(['workspace_id', 'user_id', 'external_id'], 'tot_reviewed_workspace_user_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenders_on_time_reviewed_ids');
    }
};
