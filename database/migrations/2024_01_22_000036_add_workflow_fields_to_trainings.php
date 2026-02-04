<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add Approval Workflow Fields to Trainings
     * 
     * PURPOSE: Implement mandatory approval workflow
     * 
     * WORKFLOW:
     * draft → submitted → approved → published
     * 
     * RULES:
     * - Creator cannot self-approve (unless explicitly allowed)
     * - All transitions audited
     * - Published trainings are read-only
     */
    public function up()
    {
        Schema::table('trainings', function (Blueprint $table) {
            // Workflow timestamps
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->foreignId('submitted_by')->nullable()->after('submitted_at')->constrained('users')->onDelete('restrict');
            
            // Archive
            $table->timestamp('archived_at')->nullable()->after('approved_at');
            $table->foreignId('archived_by')->nullable()->after('archived_at')->constrained('users')->onDelete('restrict');
            $table->text('archive_reason')->nullable()->after('archived_by');
            
            // Read-only flag (set when published)
            $table->boolean('is_locked')->default(false)->after('status')->comment('True when published - core fields become read-only');
        });

        // Update existing status enum to include 'submitted'
        DB::statement("ALTER TABLE trainings MODIFY COLUMN status ENUM('draft', 'submitted', 'pending_approval', 'approved', 'published', 'archived') DEFAULT 'draft'");

        DB::statement("
            COMMENT ON COLUMN trainings.is_locked IS 'When true (published), core fields are read-only. Only admin fields can be updated.'
        ");
    }

    public function down()
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropForeign(['submitted_by']);
            $table->dropForeign(['archived_by']);
            $table->dropColumn([
                'submitted_at',
                'submitted_by',
                'archived_at',
                'archived_by',
                'archive_reason',
                'is_locked'
            ]);
        });
    }
};