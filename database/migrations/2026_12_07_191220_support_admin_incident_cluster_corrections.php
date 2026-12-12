<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table): void {
            $table->boolean('cluster_manually_managed')->default(false);
        });

        Schema::table('incident_clusters', function (Blueprint $table): void {
            $table->decimal('centroid_latitude', 10, 7)->nullable()->change();
            $table->decimal('centroid_longitude', 10, 7)->nullable()->change();
            $table->foreignId('lead_ranger_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::create('incident_cluster_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('revision')->default(0);
        });
        DB::table('incident_cluster_state')->insert(['id' => 1]);

        Schema::create('incident_cluster_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_cluster_id')->constrained('incident_clusters')->restrictOnDelete();
            $table->foreignId('target_cluster_id')->nullable()->constrained('incident_clusters')->restrictOnDelete();
            $table->foreignId('admin_id')->constrained('users')->restrictOnDelete();
            $table->string('operation', 16);
            $table->json('incident_ids');
            $table->json('assignment_snapshot');
            $table->foreignId('lead_ranger_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('incident_cluster_corrections');
        Schema::dropIfExists('incident_cluster_state');

        DB::table('incident_clusters')->whereNull('centroid_latitude')->update(['centroid_latitude' => 0]);
        DB::table('incident_clusters')->whereNull('centroid_longitude')->update(['centroid_longitude' => 0]);
        Schema::table('incident_clusters', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lead_ranger_id');
            $table->decimal('centroid_latitude', 10, 7)->change();
            $table->decimal('centroid_longitude', 10, 7)->change();
        });

        Schema::table('incidents', function (Blueprint $table): void {
            $table->dropColumn('cluster_manually_managed');
        });
    }
};
