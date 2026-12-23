<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->uuid('current_business_id')->nullable();
            $t->string('pending_email', 190)->nullable();
            $t->text('two_factor_secret')->nullable();
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
        });

        Schema::table('uploads', function (Blueprint $t) {
            $t->uuid('user_id')->nullable()->index();
            $t->string('purpose', 20)->default('product');
            $t->text('multipart_id')->nullable(); // set while a large upload is in progress
        });

        Schema::create('business_invitations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('email', 190)->index();
            $t->string('role', 20);
            $t->string('token_hash', 64)->unique();
            $t->uuid('invited_by')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });

        Schema::create('legal_documents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('slug', 60);
            $t->unsignedInteger('version');
            $t->string('title', 150);
            $t->longText('body');
            $t->uuid('published_by')->nullable();
            $t->timestamps();
            $t->unique(['slug', 'version']);
        });

        Schema::create('legal_acceptances', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('user_id')->index();
            $t->uuid('legal_document_id')->index();
            $t->string('slug', 60);
            $t->unsignedInteger('version');
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $t->foreign('legal_document_id')->references('id')->on('legal_documents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_acceptances');
        Schema::dropIfExists('legal_documents');
        Schema::dropIfExists('business_invitations');
        Schema::table('uploads', fn (Blueprint $t) => $t->dropColumn(['user_id', 'purpose', 'multipart_id']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['current_business_id', 'pending_email', 'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes']));
    }
};
