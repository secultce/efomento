<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->string('use_agent_relation_institution')
                ->nullable()
                ->comment('Raw useAgentRelationInstituicao value from Mapas Cultural (dontUse, optional, required)');
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->dropColumn('use_agent_relation_institution');
        });
    }
};
