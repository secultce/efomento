<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collectives', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->unsignedBigInteger('external_id')
                ->nullable()
                ->unique()
                ->comment('ID do agente coletivo no Mapas Cultural');

            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('agent_collective', function (Blueprint $table) {
            $table->id();

            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('collective_id')->constrained()->cascadeOnDelete();

            $table->timestamps();

            $table->unique(['agent_id', 'collective_id']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('collective_id')
                ->nullable()
                ->after('agent_id')
                ->constrained()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('collective_id');
        });

        Schema::dropIfExists('agent_collective');
        Schema::dropIfExists('collectives');
    }
};
