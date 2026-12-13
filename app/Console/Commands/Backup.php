<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dagelijkse reservekopie van de Atlas-database als SQL-bestand (gzip) in storage/app/backups.
 * Bewaart de laatste 30 dagen. Werkt zonder mysqldump, dus ook op Plesk zonder SSH.
 */
class Backup extends Command
{
    protected $signature = 'atlas:backup {--bewaar=30 : Aantal dagen dat kopieën bewaard blijven}';

    protected $description = 'Maak een reservekopie van de database (storage/app/backups)';

    public function handle(): int
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        file_put_contents($dir.'/.htaccess', "Require all denied\n");

        $file = $dir.'/atlas-'.now()->format('Y-m-d-His').'.sql.gz';
        $gz = gzopen($file, 'wb6');
        $pdo = DB::connection()->getPdo();
        $mysql = DB::connection()->getDriverName() === 'mysql';
        gzwrite($gz, '-- Atlas reservekopie '.now()->toDateTimeString()."\n");
        if ($mysql) {
            gzwrite($gz, "SET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n");
        }
        $rows = 0;
        foreach ($this->tables() as $table) {
            if ($mysql) {
                $create = (array) DB::selectOne("SHOW CREATE TABLE `$table`");
                gzwrite($gz, "\nDROP TABLE IF EXISTS `$table`;\n".array_values($create)[1].";\n");
            }
            foreach (DB::table($table)->cursor() as $row) {
                $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $row);
                gzwrite($gz, "INSERT INTO `$table` (`".implode('`,`', array_keys((array) $row)).'`) VALUES ('.implode(',', $vals).");\n");
                $rows++;
            }
        }
        if ($mysql) {
            gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        }
        gzclose($gz);

        // Oude kopieën opruimen
        $keep = now()->subDays(max(1, (int) $this->option('bewaar')))->getTimestamp();
        foreach (glob($dir.'/atlas-*.sql.gz') as $old) {
            if (filemtime($old) < $keep) {
                unlink($old);
            }
        }
        $this->info('Reservekopie gemaakt: '.basename($file)." ($rows rijen, ".round(filesize($file) / 1024).' kB)');

        return self::SUCCESS;
    }

    private function tables(): array
    {
        return collect(Schema::getTables())->pluck('name')
            ->reject(fn ($t) => in_array($t, ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'], true))
            ->values()->all();
    }
}
