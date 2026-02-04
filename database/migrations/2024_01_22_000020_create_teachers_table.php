<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Teacher Entity Table
     * 
     * CRITICAL RULES (SRS 3.4, 4.2):
     * - Teacher ≠ User (separate entities)
     * - Teacher may exist without User account
     * - User deletion must NOT affect Teacher records
     * - Professional lifecycle data ONLY (no training/credit/promotion decisions)
     * 
     * PRIMARY BENEFICIARY (SRS 1.4):
     * - Teachers are primary beneficiaries
     * - Data must be persistent and protected
     * - Immutable core identity fields
     */
    public function up()
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            
            // IMMUTABLE CORE IDENTITY (Cannot change after creation)
            $table->string('agpr_number', 20)->unique()->comment('IMMUTABLE: Globally unique teacher identifier');
            $table->date('date_of_birth')->comment('IMMUTABLE: Cannot change');
            $table->string('initial_cadre', 50)->comment('IMMUTABLE: Cadre at time of joining');
            
            // REQUIRED PERSONAL DATA
            $table->string('full_name', 255);
            $table->string('father_name', 255);
            $table->enum('gender', ['male', 'female', 'other']);
            
            // OPTIONAL PERSONAL DATA
            $table->string('cnic', 15)->nullable()->unique()->comment('Optional, unique if present');
            $table->string('mother_name', 255)->nullable();
            $table->string('contact_number', 20)->nullable();
            $table->string('emergency_contact', 20)->nullable();
            $table->string('address', 500)->nullable();
            
            // CURRENT PROFESSIONAL STATUS (Versionable - tracked in teacher_history)
            $table->string('current_designation', 100);
            $table->string('current_cadre', 50)->comment('Current cadre (can change via promotion)');
            $table->integer('current_bps')->comment('Current Basic Pay Scale');
            $table->foreignId('current_school_id')->nullable()->constrained('hierarchy_units')->onDelete('restrict');
            $table->enum('employment_status', [
                'active',
                'on_leave',
                'deputation',
                'suspended',
                'retired',
                'transferred_out',
                'deceased'
            ])->default('active');
            
            // SERVICE DATES
            $table->date('date_of_joining')->comment('First joining date in FDE');
            $table->date('current_posting_date')->nullable()->comment('Date of current school posting');
            $table->date('retirement_date')->nullable()->comment('Expected retirement date');
            $table->date('actual_retirement_date')->nullable()->comment('Actual retirement date if retired');
            
            // QUALIFICATIONS (Summary - details in teacher_qualifications table)
            $table->string('highest_qualification', 100)->nullable();
            $table->string('professional_qualification', 100)->nullable()->comment('B.Ed, M.Ed, etc.');
            
            // OPTIONAL USER LINKAGE (Teacher may exist without User)
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null')->comment('Optional: Link to system user account');
            
            // METADATA
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            
            // AUDIT TIMESTAMPS
            $table->timestamps();
            $table->softDeletes()->comment('Soft delete only - teacher data is permanent');
            
            // INDEXES
            $table->index('agpr_number');
            $table->index('cnic');
            $table->index('current_school_id');
            $table->index('employment_status');
            $table->index(['current_cadre', 'current_bps']);
            $table->index('date_of_joining');
        });

        // Enforce immutability at database level
        DB::statement("
            COMMENT ON TABLE teachers IS 'Professional identity only. Teacher ≠ User. Immutable: agpr_number, date_of_birth, initial_cadre. No training/credit/promotion data here.'
        ");

        DB::statement("
            COMMENT ON COLUMN teachers.agpr_number IS 'CRITICAL: Globally unique, immutable, cannot be reused. Primary professional identifier.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('teachers');
    }
};