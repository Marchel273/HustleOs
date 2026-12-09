<?php

namespace App\Console\Commands;

use App\Services\FreelanceJobFetcher;
use Illuminate\Console\Command;

class FetchFreelanceJobs extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'jobs:fetch';

    /**
     * The console command description.
     */
    protected $description = 'Fetch freelance & remote web/backend jobs concurrently across public sources';

    /**
     * Execute the console command.
     */
    public function handle(FreelanceJobFetcher $fetcher): int
    {
        $this->info('Memindai lowongan freelance & developer terbaru di web...');

        $result = $fetcher->fetchAll();

        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }

        $sourceSummary = collect($result['sources'])
            ->map(fn (int $count, string $source): string => "{$source}: {$count}")
            ->implode(', ');

        $this->info("Selesai! {$result['total_upserted']} diproses ({$result['newly_added']} baru) [{$sourceSummary}].");

        return self::SUCCESS;
    }
}
