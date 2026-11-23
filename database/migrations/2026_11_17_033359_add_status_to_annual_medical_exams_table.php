<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annual_medical_exams', function (Blueprint $table) {
            $table->string('status', 10)->default('completed')->after('year');
            $table->date('exam_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('annual_medical_exams', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
