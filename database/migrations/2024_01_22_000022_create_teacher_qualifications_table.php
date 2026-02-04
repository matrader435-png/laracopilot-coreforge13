<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Teacher Qualifications Table
     * 
     * PURPOSE: Store academic and professional qualifications
     * Multiple qualifications per teacher
     */
    public function up()
    {
        Schema::create('teacher_qualifications', function (Blueprint $table) {
            $table->id();
            
            // Teacher reference
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // Qualification details
            $table->enum('qualification_type', [
                'academic',       // BA, MA, MSc, PhD
                'professional',   // B.Ed, M.Ed, B.T, C.T
                'technical',      // IT certifications, subject specializations
                'other'
            ]);
            $table->string('degree_title', 255);
            $table->string('major_subject', 100)->nullable();
            $table->string('institution', 255);
            $table->string('university', 255)->nullable();
            $table->integer('year_obtained')->nullable();
            $table->string('grade_division', 50)->nullable();
            $table->decimal('cgpa', 4, 2)->nullable();
            
            // Verification
            $table->boolean('is_verified')->default(false);
            $table->date('verification_date')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->onDelete('set null');
            
            // Document tracking
            $table->string('certificate_number', 100)->nullable();
            $table->string('document_path', 500)->nullable()->comment('Path to scanned certificate');
            
            // Metadata
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            
            // Timestamps
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes
            $table->index('teacher_id');
            $table->index('qualification_type');
            $table->index('is_verified');
        });
    }

    public function down()
    {
        Schema::dropIfExists('teacher_qualifications');
    }
};