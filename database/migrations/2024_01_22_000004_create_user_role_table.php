<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('user_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('role_id')->constrained('roles')->onDelete('cascade');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->onDelete('set null');
            $table->date('valid_from');
            $table->date('valid_to')->nullable()->comment('NULL means indefinite');
            $table->text('assignment_justification')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->unique(['user_id', 'role_id', 'is_active']);
            $table->index(['user_id', 'is_active']);
            $table->index('valid_from');
            $table->index('valid_to');
        });
    }

    public function down()
    {
        Schema::dropIfExists('user_role');
    }
};