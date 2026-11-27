<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenders_on_time_shortlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('country_update_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shortlisted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'country_update_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenders_on_time_shortlists');
    }
};
