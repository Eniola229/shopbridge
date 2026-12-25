<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('user_id')->index();
            $t->string('subject', 120);
            $t->string('status', 20)->default('open')->index();
            $t->uuid('agent_id')->nullable()->index();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->string('rating_comment', 500)->nullable();
            foreach (['user_msg_at', 'agent_msg_at', 'user_read_at', 'agent_read_at'] as $c) {
                $t->timestamp($c)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('support_messages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('ticket_id')->index();
            $t->string('sender', 10);
            $t->string('name', 190)->nullable();
            $t->text('body')->nullable();
            $t->string('file_key')->nullable();
            $t->string('file_mime', 60)->nullable();
            $t->boolean('internal')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};
