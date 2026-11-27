<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders_on_time_shortlists', function (Blueprint $table) {
            $table->longText('raw_api_record')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenders_on_time_shortlists', function (Blueprint $table) {
            $table->dropColumn('raw_api_record');
        });
    }
};
