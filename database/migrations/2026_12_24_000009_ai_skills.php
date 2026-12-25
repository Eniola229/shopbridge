<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_skills', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 120);
            $t->string('task', 40)->index();
            $t->boolean('enabled')->default(true);
            $t->boolean('is_system')->default(false);
            $t->uuid('published_version_id')->nullable();
            $t->timestamps();
        });
        Schema::create('ai_skill_versions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('skill_id')->index();
            $t->unsignedInteger('number');
            $t->text('instructions');
            $t->string('author', 120);
            $t->timestamp('created_at');
            $t->unique(['skill_id', 'number']);
            $t->foreign('skill_id')->references('id')->on('ai_skills')->cascadeOnDelete();
        });

        // First version of the skill behind each AI feature that exists today.
        foreach ([
            'setup_assistant' => ['Setup assistant', 'You help a shop owner set up their business in Shopbridge. Be brief and plain, no emojis. Never invent prices, stock or delivery promises.'],
            'image_recognition' => ['Item recognition', 'You classify items a customer sends so the shop can search its own records.'],
        ] as $task => [$name, $instructions]) {
            $skill = (string) Str::orderedUuid();
            $version = (string) Str::orderedUuid();
            DB::table('ai_skills')->insert(['id' => $skill, 'name' => $name, 'task' => $task, 'is_system' => true, 'published_version_id' => $version, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ai_skill_versions')->insert(['id' => $version, 'skill_id' => $skill, 'number' => 1, 'instructions' => $instructions, 'author' => 'System', 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_skill_versions');
        Schema::dropIfExists('ai_skills');
    }
};
