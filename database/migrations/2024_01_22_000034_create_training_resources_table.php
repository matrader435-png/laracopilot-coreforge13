<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Training Resources Table
     * 
     * PURPOSE: Store training materials, documents, links
     * 
     * TYPES:
     * - Course materials (slides, handouts)
     * - Reading materials
     * - Video links
     * - Assessment documents
     * - Reference materials
     */
    public function up()
    {
        Schema::create('training_resources', function (Blueprint $table) {
            $table->id();
            
            // Link to training (not schedule)
            $table->foreignId('training_id')->constrained('trainings')->onDelete('cascade');
            
            // Resource details
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->enum('resource_type', [
                'document',
                'video',
                'link',
                'presentation',
                'assessment',
                'reference'
            ]);
            
            // File storage
            $table->string('file_name', 255)->nullable();
            $table->string('file_path', 500)->nullable();
            $table->string('file_type', 100)->nullable()->comment('MIME type');
            $table->bigInteger('file_size')->nullable()->comment('Size in bytes');
            
            // External link
            $table->text('external_url')->nullable();
            
            // Access control
            $table->enum('access_level', ['public', 'enrolled_only', 'completed_only'])->default('enrolled_only');
            $table->boolean('is_downloadable')->default(true);
            
            // Metadata
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            
            // Audit
            $table->foreignId('uploaded_by_user_id')->constrained('users')->onDelete('restrict');
            $table->timestamps();
            
            // Indexes
            $table->index('training_id');
            $table->index('resource_type');
            $table->index('is_active');
        });

        DB::statement("
            COMMENT ON TABLE training_resources IS 'Training materials and documents. Linked to training program (not specific schedule).'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('training_resources');
    }
};