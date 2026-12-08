<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Truncates every transaction table so the defense demo starts from a clean
 * slate, while leaving master/config data untouched. Driven by the live table
 * list (not a hand-typed table list) so nothing added since is missed.
 *
 * MUST be run only after a full `mysqldump` backup — this is not reversible
 * on its own. Defaults to a dry run; pass --force to actually truncate.
 */
class ResetTransactionsForDemo extends Command
{
    protected $signature = 'demo:reset-transactions
        {--force : actually truncate - without this the command only lists what it would clear}';

    protected $description = 'Truncate all transaction tables for a clean demo, keeping master/config data';

    /** @var list<string> */
    protected array $keep = [
        'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'sessions', 'password_reset_tokens', 'personal_access_tokens', 'passkeys',
        'users',
        'suppliers', 'products', 'product_supplier',
        'employees', 'labor_rates',
        'work_centers', 'overhead_rates', 'overhead_rate_components',
        'accounts',
        'production_formulas', 'production_formula_items',
    ];

    public function handle(): int
    {
        $database = DB::connection()->getDatabaseName();

        $allTables = DB::table('information_schema.tables')
            ->where('table_schema', $database)
            ->pluck('table_name')
            ->map(fn ($name) => (string) $name)
            ->all();

        $toTruncate = array_values(array_diff($allTables, $this->keep));

        if (! $this->option('force')) {
            $this->info('DRY PLAN (pass --force to actually truncate):');
            $this->line('  Database: '.$database);
            $this->line('  Keeping ('.count($this->keep).'): '.implode(', ', $this->keep));
            $this->line('  Truncating ('.count($toTruncate).'):');
            foreach ($toTruncate as $table) {
                $this->line('    - '.$table);
            }
            $this->line('  Also resetting products.current_stock, safety_stock, and reorder_point to 0.');

            return self::SUCCESS;
        }

        if (! $this->confirm("This will permanently truncate {$this->plural(count($toTruncate))} on database '{$database}'. Have you already taken a full mysqldump backup?", false)) {
            $this->warn('Aborted - nothing was changed.');

            return self::FAILURE;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach ($toTruncate as $table) {
            DB::table($table)->truncate();
        }
        DB::table('products')->update(['current_stock' => 0, 'safety_stock' => 0, 'reorder_point' => 0]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->info('Done. Truncated '.$this->plural(count($toTruncate)).' and reset products.current_stock, safety_stock, and reorder_point to 0.');

        return self::SUCCESS;
    }

    protected function plural(int $count): string
    {
        return $count.' '.($count === 1 ? 'table' : 'tables');
    }
}
