<?php

namespace Tests\Browser;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait PreservesIncidentTestData
{
    private static ?string $reviewRunId = null;

    /**
     * Laravel calls this after Dusk drains pending requests and before the next test truncates its tables.
     */
    protected function tearDownPreservesIncidentTestData(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || ! str_ends_with($connection->getDatabaseName(), '_dusk')
            || ! app()->environment('local', 'dusk.local', 'testing')) {
            return;
        }

        $review = $connection->getDatabaseName().'_review';
        $columns = $this->prepareReviewTables($connection, $review);

        $connection->transaction(function () use ($connection, $review, $columns): void {
            $scenarioId = $connection->table($review.'.scenarios')->insertGetId([
                'run_id' => self::$reviewRunId ??= (string) Str::uuid(),
                'pbi' => self::REVIEW_PBI,
                'test_name' => $this->name(),
                'dataset' => $this->dataName() === '' ? null : (string) $this->dataName(),
                'result' => $this->status()->asString(),
                'captured_at' => now(),
            ]);

            foreach ($columns as $table => $fields) {
                $source = $connection->table($table)->selectRaw('? AS scenario_id', [$scenarioId])->addSelect($fields);
                $connection->table($review.'.'.$table)->insertUsing(['scenario_id', ...$fields], $source);
            }
        });
    }

    /** @return array<string, list<string>> */
    private function prepareReviewTables(Connection $connection, string $review): array
    {
        $schema = $connection->getSchemaBuilder();
        $grammar = $connection->getQueryGrammar();
        if (! $schema->hasTable($review.'.scenarios')) {
            $connection->statement('CREATE DATABASE IF NOT EXISTS '.$grammar->wrap($review).' CHARACTER SET utf8mb4');
            $connection->statement('CREATE TABLE IF NOT EXISTS '.$grammar->wrapTable($review.'.scenarios').' (
                scenario_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                run_id CHAR(36) NOT NULL,
                pbi VARCHAR(10) NOT NULL,
                test_name VARCHAR(255) NOT NULL,
                dataset VARCHAR(255) NULL,
                result VARCHAR(20) NOT NULL,
                captured_at DATETIME NOT NULL
            ) ENGINE=InnoDB');
        }

        $tables = ['incidents', 'case_statuses', 'incident_types', 'forest_areas', 'users', 'roles', ...self::REVIEW_TABLES];
        $columns = [];
        foreach ($tables as $table) {
            $columns[$table] = $table === 'users'
                ? ['id', 'name', 'role_id', 'is_active']
                : $schema->getColumnListing($table);

            if ($schema->hasTable($review.'.'.$table)) {
                continue;
            }

            // Copy column types without uniqueness constraints because Dusk reuses IDs between scenarios.
            $source = $connection->table($table)->selectRaw('0 AS scenario_id')->addSelect($columns[$table])->whereRaw('1 = 0');
            $connection->statement('CREATE TABLE IF NOT EXISTS '.$grammar->wrapTable($review.'.'.$table).'
                (scenario_id BIGINT UNSIGNED NOT NULL, INDEX (scenario_id)) ENGINE=InnoDB AS '.$source->toSql());
        }

        return $columns;
    }
}
