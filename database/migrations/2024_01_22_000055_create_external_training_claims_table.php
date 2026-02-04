<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * External Training Claims Table
     * 
     * PURPOSE: Teacher-submitted external training claims requiring verification
     * 
     * CRITICAL RULES:
     * - External training = claim, not fact
     * - Teachers can only submit their own claims
     * - Claims are immutable after decision (approved/rejected)
     * - Verification required before credit generation
     * - Status flow: submitted → verified/rejected
     * 
     * VERIFICATION MODES:
     * - Primary: Email verification to institutional contact
     * - Fallback: Manual verification by authorized role
     */
    public function up()
    {
        Schema::create('external_training_claims', function (Blueprint $table) {
            $table->id();
            
            // Teacher link
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // Training details (as claimed by teacher)
            $table->string('training_title')->comment('Title of external training');
            $table->string('provider_name')->comment('Organization/institution that provided training');
            $table->string('provider_email')->comment('Official institutional contact email');
            $table->string('provider_domain')->comment('Extracted domain from provider_email (for validation)');
            $table->decimal('contact_hours', 8, 2)->comment('Total contact hours claimed');
            $table->date('completion_date')->comment('Date training was completed');
            $table->date('start_date')->nullable()->comment('Training start date (optional)');
            
            // Supporting evidence
            $table->string('certificate_path')->nullable()->comment('Path to uploaded certificate/proof');
            $table->text('description')->nullable()->comment('Training description/content summary');
            
            // Submission
            $table->foreignId('submitted_by_user_id')->constrained('users')->onDelete('restrict')
                ->comment('User who submitted the claim (should be teacher)');
            $table->timestamp('submitted_at')->useCurrent();
            
            // Status workflow
            $table->enum('status', ['submitted', 'verified', 'rejected'])->default('submitted')
                ->comment('submitted=awaiting verification, verified=approved for credit, rejected=denied');
            $table->text('rejection_reason')->nullable()->comment('Reason if rejected');
            
            // Decision tracking
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->onDelete('restrict')
                ->comment('User who made verification decision');
            $table->timestamp('decided_at')->nullable();
            
            // Credit integration (after verification)
            $table->foreignId('credit_ledger_id')->nullable()->constrained('credit_ledger')->onDelete('restrict')
                ->comment('Link to credit ledger entry (if verified and credits generated)');
            
            // Audit
            $table->timestamps();
            
            // Indexes
            $table->index('teacher_id');
            $table->index('status');
            $table->index('provider_domain');
            $table->index('submitted_at');
            $table->index(['teacher_id', 'status']);
        });

        DB::statement("
            COMMENT ON TABLE external_training_claims IS 'Teacher-submitted external training claims. External training = claim (not fact) until verified. Immutable after decision.'
        ");

        DB::statement("
            COMMENT ON COLUMN external_training_claims.provider_email IS 'CRITICAL: Must be institutional email. Free domains (gmail, yahoo) rejected. Domain validated against whitelist.'
        ");

        DB::statement("
            COMMENT ON COLUMN external_training_claims.status IS 'STATUS FLOW: submitted → verified (credits generated) OR rejected (no credits). Immutable after decision.'
        ");

        DB::statement("
            COMMENT ON COLUMN external_training_claims.certificate_path IS 'EVIDENCE: Certificate/proof uploaded by teacher. Required for verification.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('external_training_claims');
    }
};