<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->dropUnique(['nup']);
            $table->index('nup');
        });
    }

    /**
     * Falha se já existirem editais com o mesmo NUP.
     */
    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->dropIndex(['nup']);
            $table->unique('nup');
        });
    }
};
