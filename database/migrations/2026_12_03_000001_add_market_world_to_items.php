<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->unsignedSmallInteger('world')->default(2004);
            $table->unique(['world', 'game_id']);
            $table->unique(['world', 'slug']);
        });
        Schema::table('items', function (Blueprint $table) {
            $table->dropUnique(['game_id']);
            $table->dropUnique(['slug']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Removing market worlds would merge separate catalogs. Restore from backup instead.');
    }
};
