<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
{
    Schema::create('audit_logs', function (Blueprint $table) {
        $table->id();
        $table->string('action', 10);            // create | update | delete
        $table->string('entity', 40);            // PhilpenAssessment | AnnualMedicalExam
        $table->unsignedBigInteger('entity_id');
        $table->unsignedInteger('emp_id')->nullable()->index();
        $table->string('employee_name')->nullable();
        $table->unsignedSmallInteger('year')->nullable();
        $table->string('actor_emp_id', 20)->nullable();
        $table->string('actor_name')->nullable();
        $table->string('actor_username', 100)->nullable();
        $table->string('ip', 45)->nullable();
        $table->json('old_values')->nullable();
        $table->json('new_values')->nullable();
        $table->timestamp('created_at')->useCurrent();
    });
}

public function down(): void
{
    Schema::dropIfExists('audit_logs');
}
};
