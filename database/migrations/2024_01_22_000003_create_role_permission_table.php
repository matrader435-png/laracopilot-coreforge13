<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('role_permission', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->onDelete('cascade');
            $table->foreignId('permission_id')->constrained('permissions')->onDelete('cascade');
            $table->boolean('is_granted')->default(true);
            $table->timestamps();
            
            $table->unique(['role_id', 'permission_id']);
            $table->index(['role_id', 'is_granted']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('role_permission');
    }
};