<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * External Training Verifications Table
     * 
     * PURPOSE: Record of verification actions for external training claims
     * 
     * CRITICAL RULES:
     * - One verification record per claim
     * - Verification required for approval
     * - Two verification methods: email (primary), manual (fallback)
     * - Manual verification requires justification
     * - All verification attempts logged
     */
    public function up()
    {
        Schema::create('external_training_verifications', function (Blueprint $table) {
            $table->id();
            
            // Claim link
            $table->foreignId('external_training_claim_id')->constrained('external_training_claims')->onDelete('cascade');
            
            // Verification method
            $table->enum('verification_method', ['email', 'manual'])
                ->comment('email=institutional email verification, manual=manual override by authority');
            
            // Email verification details
            $table->string('verification_token')->nullable()->comment('Unique token sent in verification email');
            $table->string('verification_link')->nullable()->comment('Full verification URL sent to provider');
            $table->timestamp('verification_email_sent_at')->nullable()->comment('When verification email was sent');
            $table->timestamp('verification_link_expires_at')->nullable()->comment('Token expiry (default: 7 days)');
            $table->string('responder_email')->nullable()->comment('Email of person who clicked verification link');
            $table->string('responder_ip')->nullable()->comment('IP address of responder (for audit)');
            $table->timestamp('verified_at')->nullable()->comment('When verification was completed');
            
            // Manual verification details
            $table->text('manual_verification_reason')->nullable()->comment('Justification for manual verification');
            $table->text('supporting_documents')->nullable()->comment('References to supporting evidence');
            
            // Verification decision
            $table->enum('verification_decision', ['approved', 'rejected'])
                ->comment('approved=claim verified, rejected=claim invalid');
            $table->text('verification_notes')->nullable()->comment('Notes from verifier');
            
            // Verifier
            $table->foreignId('verified_by_user_id')->constrained('users')->onDelete('restrict')
                ->comment('User who performed verification (for manual) or system user (for email)');
            
            // Audit
            $table->timestamps();
            
            // Indexes
            $table->index('external_training_claim_id');
            $table->index('verification_method');
            $table->index('verification_token');
            $table->index('verified_at');
        });

        DB::statement("
            COMMENT ON TABLE external_training_verifications IS 'Verification records for external training claims. Primary=email to institutional contact. Fallback=manual by authority.'
        ");

        DB::statement("
            COMMENT ON COLUMN external_training_verifications.verification_method IS 'PRIMARY: email (institutional verification). FALLBACK: manual (requires justification).'
        ");

        DB::statement("
            COMMENT ON COLUMN external_training_verifications.verification_token IS 'Unique token for email verification. Time-bound (7 days). Single-use.'
        ");

        DB::statement("
            COMMENT ON COLUMN external_training_verifications.manual_verification_reason IS 'MANDATORY for manual verification. Why email verification was not possible.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('external_training_verifications');
    }
};