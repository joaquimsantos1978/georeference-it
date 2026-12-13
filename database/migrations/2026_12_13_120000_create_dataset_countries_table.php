<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Which countries each dataset has records in, rebuilt by GbifSyncDatasets together with the
    // per-dataset stats. Answering "datasets with records in country X" straight from
    // `occurrences` (~280M rows, no index covering country + dataset) exceeded the web
    // request's 20 s statement limit.
    public function up(): void
    {
        Schema::create('dataset_countries', function (Blueprint $table) {
            $table->string('country_code', 2);
            $table->string('dataset_key', 36);
            $table->primary(['country_code', 'dataset_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dataset_countries');
    }
};
