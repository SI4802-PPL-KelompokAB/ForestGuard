
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(
                ['user_id', 'read_at', 'created_at'],
                'notifications_user_read_created_index'
            );
        });
    }

    public function down(): void
    {
        // 1. Lepaskan foreign key terlebih dahulu.
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
        });

        // 2. Hapus composite index.
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_user_read_created_index');
        });

        // 3. Buat kembali foreign key seperti semula.
        Schema::table('notifications', function (Blueprint $table): void {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }
};
