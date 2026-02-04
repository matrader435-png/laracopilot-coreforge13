<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('user_hierarchy_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('hierarchy_unit_id')->constrained('hierarchy_units')->onDelete('cascade');
            $table->foreignId('role_id')->constrained('roles')->onDelete('cascade');
            $table->enum('scope_type', ['all', 'region', 'district', 'school', 'training_domain'])->default('all');
            $table->json('scope_metadata')->nullable()->comment('Additional scope constraints like training domain');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->onDelete('set null');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->unique(['user_id', 'hierarchy_unit_id', 'role_id', 'is_active'], 'unique_active_assignment');
            $table->index(['user_id', 'is_active']);
            $table->index(['hierarchy_unit_id', 'is_active']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('user_hierarchy_assignments');
    }
};