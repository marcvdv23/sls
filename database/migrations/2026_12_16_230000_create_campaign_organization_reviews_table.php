<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_organization_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('campaign_key', 100);
            $table->string('row_fingerprint', 64);
            $table->string('country');
            $table->string('country_iso', 8)->nullable()->index();
            $table->string('organization_name');
            $table->string('acronym')->nullable();
            $table->string('organization_type')->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->string('head_name')->nullable();
            $table->string('head_title')->nullable();
            $table->string('head_email')->nullable();
            $table->string('general_email')->nullable();
            $table->string('head_source_url', 2048)->nullable();
            $table->date('head_checked_at')->nullable();
            $table->text('source_note')->nullable();
            $table->json('candidate_ids')->nullable();
            $table->json('candidate_evidence')->nullable();
            $table->json('rejected_ids')->nullable();
            $table->foreignId('matched_organization_id')->nullable()->constrained('market_organizations')->nullOnDelete();
            $table->string('status', 40)->index();
            $table->text('match_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'campaign_key', 'row_fingerprint'], 'campaign_org_review_row_unique');
        });

        Schema::create('market_organization_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('source_organization_id');
            $table->foreignId('target_organization_id')->constrained('market_organizations');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('source_snapshot');
            $table->json('moved_counts');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_organization_merges');
        Schema::dropIfExists('campaign_organization_reviews');
    }
};
