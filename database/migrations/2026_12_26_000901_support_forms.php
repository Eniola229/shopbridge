<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_messages', function (Blueprint $t) {
            $t->json('form')->nullable();
            $t->text('answers')->nullable(); // encrypted
            $t->timestamp('answered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('support_messages', fn (Blueprint $t) => $t->dropColumn(['form', 'answers', 'answered_at']));
    }
};
