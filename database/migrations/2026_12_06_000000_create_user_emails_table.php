<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('email');
            $table->timestamps();
            $table->unique(['user_id', 'email']);
        });

        Schema::table('usernames', function (Blueprint $table) {
            $table->string('email')->nullable()->after('username');
        });

        // Existing usernames were last fetched with the user's current email.
        DB::statement('UPDATE usernames JOIN users ON users.id = usernames.user_id SET usernames.email = users.email');

        // Discord overwrote users.email on every login; the audit log is the only record of earlier emails.
        DB::statement("
            INSERT IGNORE INTO user_emails (user_id, email, created_at, updated_at)
            SELECT id, email, NOW(), NOW() FROM users
        ");
        foreach (['old', 'attributes'] as $side) {
            DB::statement("
                INSERT IGNORE INTO user_emails (user_id, email, created_at, updated_at)
                SELECT DISTINCT subject_id, JSON_UNQUOTE(JSON_EXTRACT(properties, '$.{$side}.email')), NOW(), NOW()
                FROM activity_log
                WHERE subject_type = ?
                  AND JSON_UNQUOTE(JSON_EXTRACT(properties, '$.{$side}.email')) IS NOT NULL
                  AND subject_id IN (SELECT id FROM users)
            ", [User::class]);
        }
    }

    public function down(): void
    {
        Schema::table('usernames', function (Blueprint $table) {
            $table->dropColumn('email');
        });
        Schema::dropIfExists('user_emails');
    }
};
