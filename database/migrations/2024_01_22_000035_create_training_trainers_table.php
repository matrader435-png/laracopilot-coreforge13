<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training Trainers Pivot Table
     * 
     * PURPOSE: Link trainers to training programs
     * 
     * CRITICAL RULES:
     * - Only users with Master Trainer role may be assigned
     * - Trainer can be lead or co-trainer
     * - Multiple trainers per training allowed
     * - Assignment is auditable
     */
    public function up()
    {
        Schema::create('training_trainers', function (Blueprint $table) {
            $table->id();
            
            // Links
            $table->foreignId('training_id')->constrained('trainings')->onDelete('cascade');
            $table->foreignId('trainer_user_id')->constrained('users')->onDelete('restrict')->comment('User with Master Trainer role');
            
            // Trainer role
            $table->enum('role', ['lead', 'co_trainer'])->default('co_trainer');
            
            // Assignment details
            $table->text('specialization')->nullable()->comment('Subject matter expertise');
            $table->text('responsibilities')->nullable();
            $table->boolean('is_active')->default(true);
            
            // Audit
            $table->foreignId('assigned_by_user_id')->constrained('users')->onDelete('restrict');
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamps();
            
            // Prevent duplicate assignments
            $table->unique(['training_id', 'trainer_user_id'], 'unique_trainer_assignment');
            
            // Indexes
            $table->index('training_id');
            $table->index('trainer_user_id');
            $table->index('role');
            $table->index('is_active');
        });

        DB::statement("
            COMMENT ON TABLE training_trainers IS 'Trainer assignments to trainings. Only Master Trainer role users allowed. Assignment is auditable.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('training_trainers');
    }
};