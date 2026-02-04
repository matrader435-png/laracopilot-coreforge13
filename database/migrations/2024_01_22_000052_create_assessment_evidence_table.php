<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assessment Evidence Table
     * 
     * PURPOSE: Store supporting evidence (files, links) for assessment results
     * 
     * CRITICAL RULES:
     * - Evidence is versioned
     * - Old versions are retained
     * - Locked evidence cannot be replaced
     * - Evidence may be added only before lock
     * - Deletion is forbidden
     */
    public function up()
    {
        Schema::create('assessment_evidence', function (Blueprint $table) {
            $table->id();
            
            // Link to assessment result
            $table->foreignId('assessment_result_id')->constrained('assessment_results')->onDelete('cascade');
            
            // Evidence details
            $table->enum('evidence_type', ['file', 'url', 'text'])->comment('Type of evidence');
            
            // File evidence
            $table->string('file_path', 500)->nullable()->comment('Secure storage path (if type=file)');
            $table->string('original_filename', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->integer('file_size')->nullable()->comment('File size in bytes');
            $table->string('file_hash', 64)->nullable()->comment('SHA256 hash for integrity verification');
            
            // URL evidence
            $table->text('evidence_url')->nullable()->comment('External URL (if type=url)');
            
            // Text evidence
            $table->text('evidence_text')->nullable()->comment('Text content (if type=text)');
            
            // Evidence metadata
            $table->string('title', 255)->nullable();
            $table->text('description')->nullable();
            
            // Versioning
            $table->integer('version')->default(1)->comment('Version number (1, 2, 3...)');
            $table->foreignId('replaces_evidence_id')->nullable()->constrained('assessment_evidence')->onDelete('set null')
                ->comment('Previous version of this evidence (if this is a replacement)');
            $table->boolean('is_current_version')->default(true)->comment('Is this the latest version?');
            
            // Lock (immutability)
            $table->boolean('is_locked')->default(false)->comment('Locked evidence cannot be replaced');
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            
            // Upload details
            $table->foreignId('uploaded_by_user_id')->constrained('users')->onDelete('restrict');
            $table->timestamp('uploaded_at')->useCurrent();
            
            // Audit
            $table->timestamps();
            $table->softDeletes(); // Soft delete for audit trail (but deletion should be forbidden)
            
            // Indexes
            $table->index('assessment_result_id');
            $table->index('evidence_type');
            $table->index('version');
            $table->index('is_current_version');
            $table->index('is_locked');
            $table->index('uploaded_by_user_id');
        });

        DB::statement("
            COMMENT ON TABLE assessment_evidence IS 'Supporting evidence for assessment results. Versioned (old versions retained). Locked evidence cannot be replaced. Deletion forbidden.'
        ");

        DB::statement("
            COMMENT ON COLUMN assessment_evidence.version IS 'Version number. Increments on replacement. Old versions retained for audit trail.'
        ");

        DB::statement("
            COMMENT ON COLUMN assessment_evidence.is_locked IS 'CRITICAL: Locked evidence cannot be replaced. Evidence may only be added before lock.'
        ");

        DB::statement("
            COMMENT ON COLUMN assessment_evidence.file_hash IS 'SHA256 hash of file content for integrity verification. Detects tampering.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('assessment_evidence');
    }
};