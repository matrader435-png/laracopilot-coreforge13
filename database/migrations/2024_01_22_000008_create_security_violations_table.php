<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('security_violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->enum('violation_type', [
                'HIERARCHY_BREACH',
                'PERMISSION_BYPASS',
                'UNAUTHORIZED_ACCESS',
                'ROLE_ESCALATION',
                'DATA_EXFILTRATION_ATTEMPT',
                'AUDIT_MANIPULATION_ATTEMPT'
            ])->index();
            $table->text('description');
            $table->json('context_data')->nullable()->comment('Request details, attempted action, etc.');
            $table->string('ip_address', 45);
            $table->text('user_agent')->nullable();
            $table->enum('severity', ['low', 'medium', 'high', 'critical'])->default('medium');
            $table->boolean('is_investigated')->default(false);
            $table->foreignId('investigated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('investigated_at')->nullable();
            $table->text('investigation_notes')->nullable();
            $table->timestamp('created_at')->index();
            
            $table->index(['user_id', 'violation_type']);
            $table->index(['severity', 'is_investigated']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('security_violations');
    }
};