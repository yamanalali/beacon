<?php

namespace App\Services\Operations;

use App\Models\BackupRun;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Section 56 (and 53 "protected stored backups"): encrypted backups of the database and private documents,
 * plus an automated restore test that restores into an isolated temporary copy (never the live database).
 *
 * The automated restore test does NOT replace the formal restoration exercise in a separate environment
 * required before final acceptance; see docs/operations/backup-and-restore.md.
 */
class BackupService
{
    public function backup(?User $actor = null): BackupRun
    {
        $run = BackupRun::query()->create([
            'type' => BackupRun::TYPE_BACKUP, 'status' => BackupRun::STATUS_RUNNING,
            'triggered_by' => $actor?->id, 'started_at' => now(),
        ]);
        $work = $this->tempDir();

        try {
            $driver = DB::connection()->getDriverName();
            $native = $driver === 'sqlite' ? null : app(NativeDatabaseBackup::class)->snapshot(DB::connection(), $work);
            if ($driver === 'sqlite') {
                $this->snapshotDatabase($work.'/database.sqlite');
            }
            $documents = $this->copyDocuments($work.'/documents');
            $manifest = [
                'format' => $native === null ? 1 : 2,
                'database' => $native,
                'created_at' => now()->toIso8601String(),
                'tables' => $native === null ? $this->rowCounts(new PDO('sqlite:'.$work.'/database.sqlite')) : array_fill_keys($native['tables'], null),
                'documents' => $documents,
            ];
            File::put($work.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));

            $zipPath = $work.'.zip';
            $this->zip($work, $zipPath);
            $encrypted = $this->encrypter()->encryptString(base64_encode(File::get($zipPath)));
            File::delete($zipPath);

            $relative = trim(config('operations.backup.path'), '/').'/beacon-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.bak';
            if (! $this->disk()->put($relative, $encrypted)) {
                throw new RuntimeException('Backup storage write failed.');
            }

            $run->update([
                'status' => BackupRun::STATUS_SUCCEEDED,
                'file_path' => $relative,
                'size_bytes' => strlen($encrypted),
                'checksum_sha256' => hash('sha256', $encrypted),
                'details' => ['tables' => count($manifest['tables']), 'documents' => count($documents)],
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $run->update(['status' => BackupRun::STATUS_FAILED, 'error' => $e->getMessage(), 'finished_at' => now()]);
        } finally {
            File::deleteDirectory($work);
            File::delete($work.'.zip');
        }

        return $run->fresh();
    }

    public function restoreTest(BackupRun $backup, ?User $actor = null): BackupRun
    {
        $run = BackupRun::query()->create([
            'type' => BackupRun::TYPE_RESTORE_TEST, 'status' => BackupRun::STATUS_RUNNING,
            'backup_run_id' => $backup->id, 'triggered_by' => $actor?->id, 'started_at' => now(),
        ]);
        $work = $this->tempDir();

        try {
            if ($backup->type !== BackupRun::TYPE_BACKUP || $backup->status !== BackupRun::STATUS_SUCCEEDED || $backup->pruned_at !== null) {
                throw new RuntimeException('Selected run is not an available successful backup.');
            }
            $encrypted = $this->disk()->get($backup->file_path);
            if ($encrypted === null || ! hash_equals((string) $backup->checksum_sha256, hash('sha256', $encrypted))) {
                throw new RuntimeException('Backup file missing or checksum mismatch.');
            }
            File::put($work.'.zip', base64_decode($this->encrypter()->decryptString($encrypted)));
            $zip = new ZipArchive;
            if ($zip->open($work.'.zip') !== true) {
                throw new RuntimeException('Backup archive cannot be opened.');
            }
            $zip->extractTo($work);
            $zip->close();
            File::delete($work.'.zip');

            $manifest = json_decode(File::get($work.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            $nativeDetails = [];
            $mismatched = [];
            if (($manifest['format'] ?? 1) === 2) {
                $nativeDetails = app(NativeDatabaseBackup::class)->restoreTest($manifest['database'], $work);
                $integrity = $nativeDetails['integrity_check'];
            } else {
                $pdo = new PDO('sqlite:'.$work.'/database.sqlite');
                $integrity = $pdo->query('PRAGMA integrity_check')->fetchColumn();
                $counts = $this->rowCounts($pdo);
                $pdo = null;
                foreach ($manifest['tables'] as $table => $count) {
                    if (($counts[$table] ?? null) !== $count) {
                        $mismatched[] = $table;
                    }
                }
            }
            $missingDocs = array_values(array_filter($manifest['documents'], fn ($d) => ! File::exists($work.'/documents/'.$d['path'])
                || hash_file('sha256', $work.'/documents/'.$d['path']) !== $d['sha256']));

            $ok = $integrity === 'ok' && $mismatched === [] && $missingDocs === [];
            $run->update([
                'status' => $ok ? BackupRun::STATUS_SUCCEEDED : BackupRun::STATUS_FAILED,
                'details' => $nativeDetails + [
                    'integrity_check' => $integrity,
                    'tables_checked' => count($manifest['tables']),
                    'tables_mismatched' => $mismatched,
                    'documents_checked' => count($manifest['documents']),
                    'documents_failed' => array_column($missingDocs, 'path'),
                ],
                'error' => $ok ? null : 'Restored copy did not match the backup manifest.',
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $run->update(['status' => BackupRun::STATUS_FAILED, 'error' => $e->getMessage(), 'finished_at' => now()]);
        } finally {
            File::deleteDirectory($work);
            File::delete($work.'.zip');
        }

        return $run->fresh();
    }

    /**
     * Decrypts a backup archive into a new, empty directory for a restoration exercise.
     * Never writes to the live database or the private documents disk.
     *
     * @return array<string, mixed> the backup manifest
     */
    public function extract(string $archive, string $destination): array
    {
        if (! File::isFile($archive)) {
            throw new RuntimeException('Backup file not found.');
        }
        if (File::exists($destination) && (! File::isDirectory($destination) || ! File::isEmptyDirectory($destination))) {
            throw new RuntimeException('Destination must be a new or empty directory.');
        }

        $plain = base64_decode($this->encrypter()->decryptString(File::get($archive)), true);
        if ($plain === false) {
            throw new RuntimeException('Backup archive is corrupted.');
        }

        $work = $this->tempDir();
        $zipPath = $work.'.zip';
        try {
            File::put($zipPath, $plain);
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException('Backup archive cannot be opened.');
            }
            $zip->extractTo($work);
            $zip->close();

            $manifest = json_decode(File::get($work.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
            foreach ($manifest['documents'] as $document) {
                $path = $work.'/documents/'.$document['path'];
                if (! File::isFile($path) || ! hash_equals($document['sha256'], hash_file('sha256', $path))) {
                    throw new RuntimeException('A document in the backup failed its checksum.');
                }
            }
            if (($manifest['format'] ?? 1) === 2) {
                $dump = $work.'/'.basename((string) $manifest['database']['file']);
                if (! File::isFile($dump) || ! hash_equals((string) $manifest['database']['sha256'], hash_file('sha256', $dump))) {
                    throw new RuntimeException('Database dump checksum mismatch.');
                }
            }

            File::ensureDirectoryExists($destination, 0700);
            if (! File::copyDirectory($work, $destination)) {
                throw new RuntimeException('Could not write the extracted backup.');
            }

            return $manifest;
        } finally {
            File::deleteDirectory($work);
            File::delete($zipPath);
        }
    }

    /**
     * @return int number of pruned backups
     */
    public function prune(): int
    {
        // Beacon decision: backups are kept without automatic deletion.
        return 0;
    }

    private function snapshotDatabase(string $target): void
    {
        if (DB::transactionLevel() > 0) {
            throw new RuntimeException('Backups cannot run inside an open database transaction.');
        }
        DB::statement('VACUUM INTO ?', [$target]);
    }

    /** @return list<array{path:string,sha256:string}> */
    private function copyDocuments(string $target): array
    {
        File::ensureDirectoryExists($target);
        if (! config('operations.backup.include_documents')) {
            return [];
        }
        $disk = Storage::disk(config('documents.disk', 'local'));
        $skip = trim(config('operations.backup.path'), '/').'/';
        $files = [];
        foreach ($disk->allFiles() as $path) {
            if (str_starts_with($path, $skip) || str_starts_with($path, '.')) {
                continue;
            }
            $contents = $disk->get($path);
            File::ensureDirectoryExists(dirname($target.'/'.$path));
            File::put($target.'/'.$path, $contents);
            $files[] = ['path' => $path, 'sha256' => hash('sha256', $contents)];
        }

        return $files;
    }

    /** @return array<string,int> */
    private function rowCounts(PDO $pdo): array
    {
        $counts = [];
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $counts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM "'.str_replace('"', '""', $table).'"')->fetchColumn();
        }

        return $counts;
    }

    private function zip(string $dir, string $zipPath): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create backup archive.');
        }
        foreach (File::allFiles($dir, true) as $file) {
            $zip->addFile($file->getPathname(), str_replace('\\', '/', $file->getRelativePathname()));
        }
        $zip->close();
    }

    private function encrypter(): Encrypter
    {
        $key = config('operations.backup.key') ?: config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7));
        }

        return new Encrypter($key, config('app.cipher'));
    }

    private function disk()
    {
        return Storage::disk(config('operations.backup.disk'));
    }

    private function tempDir(): string
    {
        $dir = storage_path('app/backup-work/'.Str::random(16));
        File::ensureDirectoryExists($dir, 0700);

        return $dir;
    }
}
