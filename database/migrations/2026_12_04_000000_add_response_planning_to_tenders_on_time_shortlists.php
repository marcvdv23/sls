<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders_on_time_shortlists', function (Blueprint $table) {
            $table->boolean('plan_response')->default(false);
            $table->dateTime('questions_deadline_at')->nullable();
            $table->dateTime('response_deadline_at')->nullable();
            $table->string('deadline_timezone', 64)->default('UTC');
            $table->string('purchaser_name_override')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenders_on_time_shortlists', function (Blueprint $table) {
            $table->dropColumn(['plan_response', 'questions_deadline_at', 'response_deadline_at', 'deadline_timezone', 'purchaser_name_override']);
        });
    }
};
