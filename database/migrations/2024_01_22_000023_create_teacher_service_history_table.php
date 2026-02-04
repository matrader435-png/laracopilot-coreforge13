<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Teacher Service History Table
     * 
     * PURPOSE: Track complete service timeline of teacher
     * 
     * RULES:
     * - Append-only (no updates/deletes)
     * - Timestamped
     * - Linked to acting user
     */
    public function up()
    {
        Schema::create('teacher_service_history', function (Blueprint $table) {
            $table->id();
            
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // Service event details
            $table->enum('event_type', [
                'joining',
                'confirmation',
                'leave',
                'return_from_leave',
                'deputation_start',
                'deputation_end',
                'suspension',
                'reinstatement',
                'retirement',
                'termination',
                'resignation'
            ]);
            
            $table->date('event_date')->comment('Date of service event');
            $table->string('order_number', 100)->nullable();
            $table->date('order_date')->nullable();
            
            $table->text('description')->nullable();
            $table->text('remarks')->nullable();
            
            // Audit trail
            $table->foreignId('recorded_by')->constrained('users')->onDelete('restrict');
            $table->timestamp('recorded_at')->useCurrent();
            
            $table->timestamps();
            
            // Indexes
            $table->index('teacher_id');
            $table->index('event_type');
            $table->index('event_date');
            $table->index(['teacher_id', 'event_date']);
        });

        DB::statement("
            COMMENT ON TABLE teacher_service_history IS 'Append-only service timeline. No updates/deletes allowed.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('teacher_service_history');
    }
};