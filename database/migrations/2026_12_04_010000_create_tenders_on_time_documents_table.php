<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenders_on_time_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenders_on_time_shortlist_id')->constrained('tenders_on_time_shortlists')->cascadeOnDelete();
            $table->foreignId('source_document_id')->constrained('source_documents')->cascadeOnDelete();
            $table->foreignId('market_organization_id')->nullable()->constrained('market_organizations')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'source_document_id'], 'tot_documents_workspace_source_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenders_on_time_documents');
    }
};
