<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->text('persona_role')->nullable()->after('system_instructions');
            $table->text('mission_goal')->nullable()->after('persona_role');
            $table->text('conversation_style')->nullable()->after('mission_goal');
            $table->text('guardrails')->nullable()->after('conversation_style');
            $table->text('knowledge_context')->nullable()->after('guardrails');
            $table->string('opening_style', 32)->default('open_welcome')->after('knowledge_context');
        });
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->dropColumn([
                'persona_role',
                'mission_goal',
                'conversation_style',
                'guardrails',
                'knowledge_context',
                'opening_style',
            ]);
        });
    }
};
