<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('role_code', 10)->nullable();
            $table->string('permission_code', 50)->nullable();
            $table->string('action', 100)->comment('e.g., teachers.view, training.create');
            $table->string('resource_type', 100)->nullable()->comment('Teacher, TrainingProgram, etc.');
            $table->bigInteger('resource_id')->nullable();
            $table->enum('result', ['granted', 'denied'])->index();
            $table->text('denial_reason')->nullable();
            $table->string('ip_address', 45);
            $table->text('user_agent')->nullable();
            $table->string('request_method', 10)->nullable();
            $table->string('request_url', 500)->nullable();
            $table->timestamp('created_at')->index();
            
            $table->index(['user_id', 'created_at']);
            $table->index(['action', 'result']);
            $table->index('created_at');
        });
    }

    public function down()
    {
        Schema::dropIfExists('access_logs');
    }
};