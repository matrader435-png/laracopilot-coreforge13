<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Teacher Transfer History Table
     * 
     * PURPOSE: Track all school/location transfers
     * 
     * RULES:
     * - Append-only (no updates/deletes)
     * - Timestamped
     * - Linked to acting user
     */
    public function up()
    {
        Schema::create('teacher_transfer_history', function (Blueprint $table) {
            $table->id();
            
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // Transfer details
            $table->foreignId('from_school_id')->nullable()->constrained('hierarchy_units')->onDelete('restrict');
            $table->foreignId('to_school_id')->constrained('hierarchy_units')->onDelete('restrict');
            
            $table->enum('transfer_type', [
                'initial_posting',
                'routine_transfer',
                'request_transfer',
                'administrative_transfer',
                'promotion_transfer',
                'deputation'
            ]);
            
            $table->date('transfer_date');
            $table->date('joining_date')->nullable()->comment('Actual date of joining new school');
            $table->string('order_number', 100)->nullable();
            $table->date('order_date')->nullable();
            
            $table->text('reason')->nullable();
            $table->text('remarks')->nullable();
            
            // Audit trail
            $table->foreignId('recorded_by')->constrained('users')->onDelete('restrict');
            $table->timestamp('recorded_at')->useCurrent();
            
            $table->timestamps();
            
            // Indexes
            $table->index('teacher_id');
            $table->index('from_school_id');
            $table->index('to_school_id');
            $table->index('transfer_date');
            $table->index(['teacher_id', 'transfer_date']);
        });

        DB::statement("
            COMMENT ON TABLE teacher_transfer_history IS 'Append-only transfer records. No updates/deletes allowed.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('teacher_transfer_history');
    }
};