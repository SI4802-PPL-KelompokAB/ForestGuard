<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(['user_id', 'read_at', 'created_at'], 'notifications_user_read_created_index');
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql' && ! Schema::hasIndex('notifications', 'notifications_user_id_foreign')) {
            Schema::table('notifications', function (Blueprint $table): void {
                $table->index('user_id', 'notifications_user_id_foreign');
            });
        }

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_user_read_created_index');
        });
    }
};
