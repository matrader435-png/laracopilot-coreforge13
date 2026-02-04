<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allowed Training Domains Table
     * 
     * PURPOSE: Whitelist of approved institutional email domains
     * 
     * CRITICAL RULES:
     * - Only institutional domains allowed (no gmail, yahoo, etc.)
     * - Free email domains rejected
     * - Manual domain approval by DAQA/SADM
     * - Domain validation enforced at claim submission
     */
    public function up()
    {
        Schema::create('allowed_training_domains', function (Blueprint $table) {
            $table->id();
            
            // Domain
            $table->string('domain')->unique()->comment('Email domain (e.g., edu.pk, gov.pk, university.edu)');
            $table->string('organization_name')->comment('Organization/institution name');
            $table->enum('domain_type', ['government', 'university', 'training_institute', 'international', 'other'])
                ->default('other');
            
            // Approval
            $table->enum('approval_status', ['approved', 'pending', 'rejected'])->default('pending');
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->onDelete('restrict');
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            
            // Usage tracking
            $table->boolean('is_active')->default(true)->comment('Active domains can be used for verification');
            $table->integer('claims_count')->default(0)->comment('Number of claims using this domain');
            
            // Audit
            $table->timestamps();
            
            // Indexes
            $table->index('domain');
            $table->index('approval_status');
            $table->index('is_active');
        });

        DB::statement("
            COMMENT ON TABLE allowed_training_domains IS 'Whitelist of approved institutional email domains. Free email domains (gmail, yahoo) not allowed.'
        ");

        DB::statement("
            COMMENT ON COLUMN allowed_training_domains.domain IS 'Email domain only (no @ symbol). Example: edu.pk, not user@edu.pk'
        ");

        DB::statement("
            COMMENT ON COLUMN allowed_training_domains.is_active IS 'Only active, approved domains can be used for claim submission.'
        ");
    }

    public function down()
    {
        Schema::dropIfExists('allowed_training_domains');
    }
};