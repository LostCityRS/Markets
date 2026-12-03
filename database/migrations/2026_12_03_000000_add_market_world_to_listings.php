<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->unsignedSmallInteger('world')->default(2004);
            $table->index(['world', 'updated_at']);
            $table->index(['world', 'sold_at']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Removing market worlds would merge separate economies. Restore from backup instead.');
    }
};
