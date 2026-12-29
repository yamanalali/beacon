<?php

namespace App\Console\Commands;

use App\Services\Operations\BackupService;
use Illuminate\Console\Command;
use Throwable;

class BeaconBackupExtract extends Command
{
    protected $signature = 'beacon:backup:extract {archive : path to the .bak file} {destination : new or empty directory}';

    protected $description = 'Decrypt a backup into an empty directory for restoration. Never touches the live database.';

    public function handle(BackupService $service): int
    {
        try {
            $manifest = $service->extract((string) $this->argument('archive'), (string) $this->argument('destination'));
        } catch (Throwable $e) {
            $this->error('Backup extraction failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Extracted backup from %s: %d tables, %d documents.',
            $manifest['created_at'],
            count($manifest['tables']),
            count($manifest['documents']),
        ));

        return self::SUCCESS;
    }
}
