<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assessment Results Table
     * 
     * PURPOSE: Store teacher assessment outcomes
     * 
     * CRITICAL RULES:
     * - One result per teacher per assessment
     * - Results become read-only after lock
     * - Locked results cannot be modified
     * - No score changes after lock
     */
    public function up()
    {
        Schema::create('assessment_results', function (Blueprint $table) {
            $table->id();
            
            // Links
            $table->foreignId('assessment_id')->constrained('assessments')->onDelete('cascade');
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade')->comment('Teacher being assessed');
            
            // Result details
            $table->decimal('score', 5, 2)->nullable()->comment('Teacher\'s score (null if not yet graded)');
            $table->enum('result_status', ['pending', 'pass', 'fail', 'incomplete'])->default('pending');
            
            // Evaluation
            $table->foreignId('evaluated_by_user_id')->nullable()->constrained('users')->onDelete('restrict')
                ->comment('User who evaluated/graded this result');
            $table->timestamp('evaluated_at')->nullable();
            $table->text('evaluator_remarks')->nullable();
            
            // Submission
            $table->timestamp('submitted_at')->nullable()->comment('When teacher submitted assessment');
            $table->integer('attempt_number')->default(1)->comment('Which attempt (1, 2, 3...)');
            
            // Lock (immutability)
            $table->boolean('is_locked')->default(false)->comment('Locked results are read-only');
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            $table->text('lock_reason')->nullable();
            
            // Audit
            $table->timestamps();
            $table->softDeletes(); // Soft delete for audit trail
            
            // Business rule: One result per teacher per assessment per attempt
            $table->unique(['assessment_id', 'teacher_id', 'attempt_number'], 'unique_result_per_attempt');
            
            // Indexes
            $table->index('assessment_id');
            $table->index('teacher_id');
            $table->index('result_status');
            $table->index('is_locked');
            $table->index('evaluated_by_user_id');
        });

        DB::statement("
            COMMENT ON TABLE assessment_results IS 'Teacher assessment outcomes. One result per teacher per assessment. Locked results are read-only and cannot be modified.'
        ");

        DB::statement("
            COMMENT ON COLUMN assessment_results.is_locked IS 'CRITICAL: Locked results cannot be modified. No score changes, no re-evaluation. Corrections require new assessment cycle.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('assessment_results');
    }
};