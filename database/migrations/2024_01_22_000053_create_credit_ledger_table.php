<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Credit Ledger Table
     * 
     * PURPOSE: Ledger-based credit tracking (immutable, append-only)
     * 
     * CRITICAL RULES:
     * - Every credit event = new row
     * - No overwriting or deletion
     * - Totals derived by summation
     * - Expiry is date-based (auto-computed)
     * - Ledger = truth, balance = view
     * 
     * FORMULA:
     * - credit_hours = contact_hours / 16 (rounded per policy)
     * - expires_on = earned_on + 5 years
     * - status = auto-derivable by date comparison
     */
    public function up()
    {
        Schema::create('credit_ledger', function (Blueprint $table) {
            $table->id();
            
            // Teacher link
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // Credit source
            $table->enum('source_type', ['training', 'external', 'adjustment'])
                ->comment('Training=from completed training, External=from external training, Adjustment=manual correction');
            $table->unsignedBigInteger('source_reference_id')->nullable()
                ->comment('Training ID, External Training ID, or Adjustment Request ID');
            
            // Credit values
            $table->decimal('contact_hours', 8, 2)->comment('Total contact hours');
            $table->decimal('credit_hours', 8, 2)->comment('Computed: contact_hours / 16');
            
            // Dates
            $table->date('earned_on')->comment('Date credits were earned');
            $table->date('expires_on')->comment('Expiry date (earned_on + 5 years)');
            
            // Status
            $table->enum('status', ['valid', 'expired', 'revoked'])->default('valid')
                ->comment('Valid=active, Expired=past expiry date, Revoked=manually revoked');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            $table->text('revocation_reason')->nullable();
            
            // Reference links (nullable, depends on source_type)
            $table->foreignId('training_enrollment_id')->nullable()->constrained('training_enrollments')->onDelete('restrict')
                ->comment('Link to training enrollment (if source_type=training)');
            $table->foreignId('assessment_result_id')->nullable()->constrained('assessment_results')->onDelete('restrict')
                ->comment('Link to assessment result (if source_type=training)');
            
            // Audit
            $table->foreignId('created_by_user_id')->constrained('users')->onDelete('restrict')
                ->comment('User who created this ledger entry (system or admin)');
            $table->timestamps();
            
            // Indexes
            $table->index('teacher_id');
            $table->index('source_type');
            $table->index('earned_on');
            $table->index('expires_on');
            $table->index('status');
            $table->index(['teacher_id', 'status', 'expires_on']); // Common query pattern
        });

        DB::statement("
            COMMENT ON TABLE credit_ledger IS 'Immutable credit ledger. Every credit event = new row. No deletion. Totals derived by summation. Ledger = truth.'
        ");

        DB::statement("
            COMMENT ON COLUMN credit_ledger.credit_hours IS 'FORMULA: contact_hours / 16 (16 contact hours = 1 credit hour). Rounded per policy.'
        ");

        DB::statement("
            COMMENT ON COLUMN credit_ledger.expires_on IS 'FORMULA: earned_on + 5 years. Expired credits remain in ledger but excluded from active balance.'
        ");

        DB::statement("
            COMMENT ON COLUMN credit_ledger.status IS 'CRITICAL: Status is date-derivable. Expired = expires_on < today. No manual changes without audit.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('credit_ledger');
    }
};