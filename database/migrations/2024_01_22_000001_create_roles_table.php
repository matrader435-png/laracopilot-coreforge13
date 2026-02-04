<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique()->comment('R001, R002, etc.');
            $table->string('name', 100)->unique();
            $table->string('official_title', 255);
            $table->text('description')->nullable();
            $table->smallInteger('hierarchy_level')->comment('L0-System, L1-Federal, L2-Directorate, L3-Training, L4-School, L5-Individual');
            $table->integer('max_count')->nullable()->comment('Maximum allowed users with this role');
            $table->boolean('is_system_role')->default(false)->comment('Cannot be deleted or modified');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            
            $table->index('code');
            $table->index('hierarchy_level');
        });
    }

    public function down()
    {
        Schema::dropIfExists('roles');
    }
};