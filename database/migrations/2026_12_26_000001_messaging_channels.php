<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_connections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('channel', 12);
            $t->string('external_id', 80);
            $t->string('name', 190)->nullable();
            $t->text('access_token')->nullable();
            $t->text('refresh_token')->nullable();
            $t->timestamp('token_expires_at')->nullable();
            $t->json('meta')->nullable();
            $t->string('status', 14)->default('active'); // active error disconnected
            $t->text('last_error')->nullable();
            $t->boolean('auto_reply')->default(false);
            $t->timestamp('connected_at')->nullable();
            $t->timestamp('last_inbound_at')->nullable();
            $t->timestamp('last_outbound_at')->nullable();
            $t->timestamps();
            $t->unique(['channel', 'external_id']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        Schema::create('conversations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('channel_connection_id');
            $t->string('channel', 12);
            $t->string('contact_id', 160);
            $t->string('contact_alt_id', 160)->nullable(); // WhatsApp business-scoped user ID
            $t->string('contact_phone', 40)->nullable();
            $t->string('contact_name', 190)->nullable();
            $t->uuid('customer_id')->nullable()->index();
            $t->uuid('assigned_user_id')->nullable()->index();
            $t->string('mode', 6)->default('auto'); // auto human
            $t->unsignedInteger('unread_count')->default(0);
            $t->string('preview', 190)->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('last_inbound_at')->nullable();
            $t->timestamps();
            $t->unique(['channel_connection_id', 'contact_id']);
            $t->index(['business_id', 'last_message_at']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
            $t->foreign('channel_connection_id')->references('id')->on('channel_connections')->cascadeOnDelete();
        });
        Schema::create('messages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('conversation_id');
            $t->string('direction', 3); // in out
            $t->string('sender', 9); // customer user assistant system
            $t->uuid('user_id')->nullable();
            $t->string('external_id', 255)->nullable();
            $t->string('type', 6)->default('text'); // text image video audio file system
            $t->text('body')->nullable();
            $t->string('media_key')->nullable()->index();
            $t->boolean('media_private')->default(true);
            $t->string('media_mime', 100)->nullable();
            $t->string('media_name', 190)->nullable();
            $t->string('status', 9)->default('received'); // received queued sent delivered read failed
            $t->string('error', 500)->nullable();
            $t->string('client_token', 40)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['conversation_id', 'external_id']);
            $t->unique(['conversation_id', 'client_token']);
            $t->index(['conversation_id', 'created_at']);
            $t->index(['conversation_id', 'updated_at']);
            $t->foreign('conversation_id')->references('id')->on('conversations')->cascadeOnDelete();
        });
        Schema::table('bookings', fn (Blueprint $t) => $t->uuid('conversation_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $t) {
            $t->dropIndex(['conversation_id']);
            $t->dropColumn('conversation_id');
        });
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('channel_connections');
    }
};
