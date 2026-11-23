<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('philpen_assessments', function (Blueprint $table) {
            $table->unsignedSmallInteger('bp1_systolic')->nullable()->after('waist_cm');
            $table->unsignedSmallInteger('bp1_diastolic')->nullable()->after('bp1_systolic');
            $table->unsignedSmallInteger('bp2_systolic')->nullable()->after('bp1_diastolic');
            $table->unsignedSmallInteger('bp2_diastolic')->nullable()->after('bp2_systolic');
            $table->unsignedSmallInteger('bp3_systolic')->nullable()->after('bp2_diastolic');
            $table->unsignedSmallInteger('bp3_diastolic')->nullable()->after('bp3_systolic');
            $table->unsignedSmallInteger('bp_avg_systolic')->nullable()->after('bp3_diastolic');
            $table->unsignedSmallInteger('bp_avg_diastolic')->nullable()->after('bp_avg_systolic');
            $table->string('bp_category', 20)->nullable()->after('bp_avg_diastolic');
        });
    }

    public function down(): void
    {
        Schema::table('philpen_assessments', function (Blueprint $table) {
            $table->dropColumn([
                'bp1_systolic', 'bp1_diastolic', 'bp2_systolic', 'bp2_diastolic',
                'bp3_systolic', 'bp3_diastolic', 'bp_avg_systolic', 'bp_avg_diastolic', 'bp_category',
            ]);
        });
    }
};
