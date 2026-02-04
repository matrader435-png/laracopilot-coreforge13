<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assessments Table
     * 
     * PURPOSE: Define assessment structure per training
     * 
     * SEPARATION:
     * - Assessment = what is being measured (definition)
     * - AssessmentResult = teacher's outcome (result)
     * - AssessmentEvidence = supporting files/links (evidence)
     * 
     * CRITICAL RULES:
     * - Each training may have zero or one pre-assessment
     * - Each training may have zero or one post-assessment
     * - Assessments cannot be modified after results exist
     */
    public function up()
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            
            // Link to training
            $table->foreignId('training_id')->constrained('trainings')->onDelete('cascade');
            
            // Assessment type
            $table->enum('assessment_type', ['pre', 'post'])->comment('Pre-assessment or Post-assessment');
            
            // Assessment details
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            
            // Scoring
            $table->decimal('max_score', 5, 2)->comment('Maximum possible score');
            $table->decimal('passing_score', 5, 2)->comment('Minimum score to pass');
            
            // Assessment status
            $table->boolean('is_active')->default(true);
            $table->boolean('is_locked')->default(false)->comment('Locked assessments cannot be modified');
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            
            // Metadata
            $table->integer('duration_minutes')->nullable()->comment('Time limit for assessment');
            $table->integer('attempts_allowed')->default(1)->comment('Number of attempts allowed');
            $table->enum('grading_type', ['manual', 'automatic'])->default('manual');
            
            // Audit
            $table->foreignId('created_by_user_id')->constrained('users')->onDelete('restrict');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            $table->timestamps();
            
            // Business rule: One assessment per type per training
            $table->unique(['training_id', 'assessment_type'], 'unique_assessment_per_type');
            
            // Indexes
            $table->index('training_id');
            $table->index('assessment_type');
            $table->index('is_active');
            $table->index('is_locked');
        });

        DB::statement("
            COMMENT ON TABLE assessments IS 'Assessment definitions per training. Each training may have one pre-assessment and one post-assessment. Locked assessments cannot be modified.'
        ");

        DB::statement("
            COMMENT ON COLUMN assessments.is_locked IS 'CRITICAL: Locked assessments cannot be modified if results exist. Prevents tampering after evaluation.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('assessments');
    }
};