<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('active_session_token', 64)->nullable()->after('remember_token');
            $table->string('last_login_device', 100)->nullable()->after('active_session_token');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_device');
            $table->timestamp('last_login_at')->nullable()->after('last_login_ip');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'active_session_token',
                'last_login_device',
                'last_login_ip',
                'last_login_at',
            ]);
        });
    }
};
