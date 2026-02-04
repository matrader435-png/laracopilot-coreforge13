<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique()->comment('teachers.view, training.create, etc.');
            $table->string('module', 50)->comment('teachers, training, credits, promotions, audit, system');
            $table->string('action', 50)->comment('view, create, update, delete, approve, etc.');
            $table->text('description');
            $table->boolean('requires_hierarchy_check')->default(true);
            $table->boolean('is_system_permission')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->index('module');
            $table->index('code');
        });
    }

    public function down()
    {
        Schema::dropIfExists('permissions');
    }
};