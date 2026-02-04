<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('action', 50)->comment('CREATE, UPDATE, DELETE, etc.');
            $table->string('entity_type', 100)->comment('Teacher, Credit, Promotion, etc.');
            $table->bigInteger('entity_id');
            $table->json('old_values')->nullable()->comment('State before change');
            $table->json('new_values')->nullable()->comment('State after change');
            $table->string('ip_address', 45);
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->index();
            
            $table->index(['entity_type', 'entity_id']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });

        // Add comment to table
        DB::statement("COMMENT ON TABLE audit_logs IS 'Immutable audit trail - records become immutable after 30 days'");
    }

    public function down()
    {
        Schema::dropIfExists('audit_logs');
    }
};