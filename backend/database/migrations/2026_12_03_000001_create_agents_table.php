<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('name');
            $table->text('greeting');
            $table->text('system_instructions');
            $table->string('llm_provider')->default('gemini');
            $table->string('llm_model')->nullable();
            $table->json('voice_map')->nullable();
            $table->string('default_language', 16)->default('en');
            $table->unsignedTinyInteger('max_reply_sentences')->default(3);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agents');
    }
};
