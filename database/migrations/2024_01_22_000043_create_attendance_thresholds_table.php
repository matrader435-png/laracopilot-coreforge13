<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Attendance Thresholds Table
     * 
     * PURPOSE: Define minimum attendance requirements for training completion
     * 
     * RULES:
     * - Thresholds linked to training types or specific trainings
     * - Enforced at completion/certification time
     * - Configurable by authorized roles
     */
    public function up()
    {
        Schema::create('attendance_thresholds', function (Blueprint $table) {
            $table->id();
            
            // Threshold scope (applies to training type or specific training)
            $table->foreignId('training_type_id')->nullable()->constrained('training_types')->onDelete('cascade')
                ->comment('If set, applies to all trainings of this type');
            $table->foreignId('training_id')->nullable()->constrained('trainings')->onDelete('cascade')
                ->comment('If set, applies to this specific training (overrides type threshold)');
            
            // Threshold definition
            $table->decimal('minimum_attendance_percentage', 5, 2)->comment('Minimum % required (e.g., 75.00)');
            $table->integer('minimum_sessions_attended')->nullable()->comment('Minimum sessions required (absolute number)');
            
            // Enforcement
            $table->boolean('is_active')->default(true);
            $table->enum('enforcement_level', ['strict', 'warning', 'advisory'])->default('strict')
                ->comment('strict: Blocks completion, warning: Warns but allows, advisory: Info only');
            
            // Description
            $table->text('description')->nullable()->comment('Explanation of threshold policy');
            
            // Audit
            $table->foreignId('created_by_user_id')->constrained('users')->onDelete('restrict');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            $table->timestamps();
            
            // Business rule: Cannot have both training_type_id and training_id
            // Enforced at application level
            
            // Indexes
            $table->index('training_type_id');
            $table->index('training_id');
            $table->index('is_active');
        });

        DB::statement("
            COMMENT ON TABLE attendance_thresholds IS 'Minimum attendance requirements for training completion. Can be set at training type or specific training level.'
        ");

        DB::statement("
            COMMENT ON COLUMN attendance_thresholds.enforcement_level IS 'strict: Blocks completion if not met, warning: Warns but allows, advisory: Informational only.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('attendance_thresholds');
    }
};