<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Teacher Designation History Table
     * 
     * PURPOSE: Track all designation changes over career
     * 
     * RULES:
     * - Append-only (no updates/deletes)
     * - Timestamped
     * - Linked to acting user
     */
    public function up()
    {
        Schema::create('teacher_designation_history', function (Blueprint $table) {
            $table->id();
            
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('cascade');
            
            // Designation change details
            $table->string('previous_designation', 100)->nullable();
            $table->string('new_designation', 100);
            $table->integer('previous_bps')->nullable();
            $table->integer('new_bps');
            $table->string('previous_cadre', 50)->nullable();
            $table->string('new_cadre', 50);
            
            $table->date('effective_date');
            $table->string('order_number', 100)->nullable();
            $table->date('order_date')->nullable();
            
            $table->text('justification')->nullable();
            $table->text('remarks')->nullable();
            
            // Audit trail
            $table->foreignId('recorded_by')->constrained('users')->onDelete('restrict');
            $table->timestamp('recorded_at')->useCurrent();
            
            $table->timestamps();
            
            // Indexes
            $table->index('teacher_id');
            $table->index('effective_date');
            $table->index(['teacher_id', 'effective_date']);
        });

        DB::statement("
            COMMENT ON TABLE teacher_designation_history IS 'Append-only designation changes. No updates/deletes allowed.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('teacher_designation_history');
    }
};