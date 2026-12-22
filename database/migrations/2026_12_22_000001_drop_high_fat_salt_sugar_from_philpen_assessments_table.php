<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The clinic no longer asks about a high fat, salt and sugar diet (requested 2026-12-22)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('philpen_assessments', function (Blueprint $table) {
            $table->dropColumn('high_fat_salt_sugar');
        });
    }

    // Brings the column back empty; answers saved before the drop are not restored
    public function down(): void
    {
        Schema::table('philpen_assessments', function (Blueprint $table) {
            $table->boolean('high_fat_salt_sugar')->nullable()->after('fruit_veg_intake');
        });
    }
};
