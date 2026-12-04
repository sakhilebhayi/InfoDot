<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/** Reads the request-timing logs and shows, for each page, how often it was seen and its typical (p50) and slow (p95) time. */
class PerfSummary extends Command
{
    protected $signature = 'perf:summary {--days=7 : How many days of logs to read} {--guest : Only requests from signed-out visitors} {--top=25 : How many pages to show}';

    protected $description = 'Show typical and slow response times per page from the request-timing log';

    public function handle(): int
    {
        $files = glob(storage_path('logs/perf-*.log')) ?: [];
        sort($files);
        $files = array_slice($files, -max(1, (int) $this->option('days')));

        $by = [];
        foreach ($files as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $pos = strpos($line, 'req {');
                if ($pos === false) {
                    continue;
                }
                $row = json_decode(substr($line, $pos + 4), true);
                if (! is_array($row) || ! isset($row['route'], $row['ms'])) {
                    continue;
                }
                if ($this->option('guest') && empty($row['guest'])) {
                    continue;
                }
                $by[$row['method'].' '.$row['route']][] = $row;
            }
        }

        if ($by === []) {
            $this->warn('No timing records yet. They are written as pages are visited (see config/perf.php).');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($by as $page => $list) {
            $ms = array_column($list, 'ms');
            $rows[] = [
                $page, count($list), self::pct($ms, 50), self::pct($ms, 95), max($ms),
                (int) round(array_sum(array_column($list, 'db_ms')) / count($list)),
                (int) round(array_sum(array_column($list, 'queries')) / count($list)),
            ];
        }
        usort($rows, fn ($a, $b) => $b[3] <=> $a[3]);

        $this->table(['Page', 'Seen', 'p50 ms', 'p95 ms', 'Max ms', 'Avg DB ms', 'Avg queries'], array_slice($rows, 0, max(1, (int) $this->option('top'))));
        $this->line('Slow requests are always logged; others are sampled, so the counts are not traffic totals.');

        return self::SUCCESS;
    }

    /** @param  list<int|float>  $values */
    public static function pct(array $values, int $p): int
    {
        sort($values);
        $i = (int) ceil(count($values) * $p / 100) - 1;

        return (int) $values[max(0, min($i, count($values) - 1))];
    }
}
