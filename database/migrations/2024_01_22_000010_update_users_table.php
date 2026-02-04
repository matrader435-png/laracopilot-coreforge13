<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Update users table to align with SRS requirements
     * 
     * CRITICAL RULE: User ≠ Teacher
     * This table ONLY handles system access, identity, and authorization
     * 
     * FORBIDDEN: Any professional/career data (AGPR, designation, training, credits, promotions)
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            // Status management
            $table->enum('status', ['active', 'suspended', 'locked'])->default('active')->after('password');
            
            // Hierarchy linkage (organizational assignment)
            $table->foreignId('hierarchy_unit_id')->nullable()->after('status')->constrained('hierarchy_units')->onDelete('restrict');
            
            // Session and security tracking
            $table->timestamp('last_login_at')->nullable()->after('hierarchy_unit_id');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->integer('failed_login_attempts')->default(0)->after('last_login_ip');
            $table->timestamp('locked_at')->nullable()->after('failed_login_attempts');
            $table->string('locked_reason', 255)->nullable()->after('locked_at');
            
            // Password management
            $table->timestamp('password_changed_at')->nullable()->after('locked_reason');
            $table->boolean('password_change_required')->default(false)->after('password_changed_at');
            
            // 2FA readiness (no UI yet, but schema ready)
            $table->boolean('two_factor_enabled')->default(false)->after('password_change_required');
            $table->text('two_factor_secret')->nullable()->after('two_factor_enabled');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            
            // Account management
            $table->foreignId('created_by')->nullable()->after('two_factor_recovery_codes')->constrained('users')->onDelete('set null');
            $table->foreignId('suspended_by')->nullable()->after('created_by')->constrained('users')->onDelete('set null');
            $table->timestamp('suspended_at')->nullable()->after('suspended_by');
            $table->text('suspension_reason')->nullable()->after('suspended_at');
            
            // Soft delete
            $table->softDeletes()->after('updated_at');
            
            // Indexes
            $table->index('status');
            $table->index('hierarchy_unit_id');
            $table->index('last_login_at');
            $table->index(['email', 'status']);
        });

        // Add comment to enforce separation
        DB::statement("COMMENT ON TABLE users IS 'System access identity only. Professional data belongs in teachers table. User ≠ Teacher.'");
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['hierarchy_unit_id']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['suspended_by']);
            
            $table->dropColumn([
                'status',
                'hierarchy_unit_id',
                'last_login_at',
                'last_login_ip',
                'failed_login_attempts',
                'locked_at',
                'locked_reason',
                'password_changed_at',
                'password_change_required',
                'two_factor_enabled',
                'two_factor_secret',
                'two_factor_recovery_codes',
                'created_by',
                'suspended_by',
                'suspended_at',
                'suspension_reason',
                'deleted_at'
            ]);
        });
    }
};