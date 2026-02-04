<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        // Enable ltree extension for PostgreSQL hierarchical queries
        DB::statement('CREATE EXTENSION IF NOT EXISTS ltree');
        
        Schema::create('hierarchy_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique()->comment('FDE, REG_ISB, SCH_001, etc.');
            $table->string('name', 255);
            $table->enum('type', ['federal', 'regional', 'district', 'school', 'training_center'])->index();
            $table->smallInteger('level')->comment('L0=0, L1=1, L2=2, L3=3, L4=4');
            $table->foreignId('parent_id')->nullable()->constrained('hierarchy_units')->onDelete('restrict');
            $table->string('path')->comment('Hierarchical path using ltree');
            $table->text('address')->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->string('contact_email', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            
            $table->index('level');
            $table->index('parent_id');
        });
        
        // Create GiST index for ltree path queries (PostgreSQL)
        DB::statement('CREATE INDEX idx_hierarchy_path ON hierarchy_units USING GIST (path)');
    }

    public function down()
    {
        Schema::dropIfExists('hierarchy_units');
        DB::statement('DROP EXTENSION IF EXISTS ltree');
    }
};