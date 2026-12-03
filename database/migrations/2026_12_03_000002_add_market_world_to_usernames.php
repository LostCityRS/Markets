<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usernames', function (Blueprint $table) {
            $table->unsignedSmallInteger('world')->default(2004);
            $table->unique(['world', 'username']);
            $table->dropUnique(['username']);
        });
    }

    public function down(): void
    {
        if (DB::table('usernames')->where('world', 2005)->exists()) {
            throw new LogicException('Keep the world schema to preserve 2005 character ownership. Disable MARKET_2005_ENABLED instead.');
        }

        Schema::table('usernames', function (Blueprint $table) {
            $table->unique('username');
            $table->dropUnique(['world', 'username']);
            $table->dropColumn('world');
        });
    }
};
