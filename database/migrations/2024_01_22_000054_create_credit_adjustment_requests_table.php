<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Credit Adjustment Requests Table
     * 
     * PURPOSE: Manual credit corrections with dual approval
     * 
     * CRITICAL RULES:
     * - No direct ledger write without approval
     * - Approved adjustments generate new ledger entry
     * - Dual approval enforced (requester ≠ approver)
     * - All rejections logged
     */
    public function up()
    {
        Schema::create('credit_adjustment_requests', function (Blueprint $table) {
            $table->id();
            
            // Teacher link
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // Adjustment details
            $table->decimal('requested_credit_hours', 8, 2)->comment('Credit hours to add or deduct');
            $table->enum('adjustment_type', ['add', 'deduct'])->default('add');
            $table->text('reason')->comment('Justification for adjustment (required)');
            $table->text('supporting_documents')->nullable()->comment('References to supporting evidence');
            
            // Request workflow
            $table->foreignId('requested_by_user_id')->constrained('users')->onDelete('restrict')
                ->comment('User who requested the adjustment');
            $table->timestamp('requested_at')->useCurrent();
            
            // Approval workflow
            $table->enum('approval_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->onDelete('restrict')
                ->comment('User who approved/rejected (must be different from requester)');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_remarks')->nullable();
            
            // Ledger link (after approval)
            $table->foreignId('credit_ledger_id')->nullable()->constrained('credit_ledger')->onDelete('restrict')
                ->comment('Link to ledger entry created upon approval');
            
            // Audit
            $table->timestamps();
            
            // Indexes
            $table->index('teacher_id');
            $table->index('approval_status');
            $table->index('requested_by_user_id');
            $table->index('approved_by_user_id');
            $table->index('requested_at');
        });

        DB::statement("
            COMMENT ON TABLE credit_adjustment_requests IS 'Manual credit corrections with dual approval. No direct ledger write. Approved requests generate ledger entry.'
        ");

        DB::statement("
            COMMENT ON COLUMN credit_adjustment_requests.approval_status IS 'CRITICAL: pending=awaiting approval, approved=ledger entry created, rejected=no ledger entry.'
        ");

        DB::statement("
            COMMENT ON COLUMN credit_adjustment_requests.approved_by_user_id IS 'DUAL APPROVAL: Approver must be different from requester. Self-approval forbidden.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('credit_adjustment_requests');
    }
};