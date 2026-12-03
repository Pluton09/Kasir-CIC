<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'db:backup
        {--keep= : Jumlah hari berkas backup disimpan (mengalahkan BACKUP_KEEP_DAYS)}';

    protected $description = 'Membuat backup database MySQL ke storage/app/backups';

    public function handle(): int
    {
        $connectionName = config('database.default');
        $connection = config('database.connections.'.$connectionName);

        if (($connection['driver'] ?? null) !== 'mysql') {
            $this->error('Perintah backup hanya mendukung koneksi MySQL.');

            return self::FAILURE;
        }

        $disk = Storage::disk('backups');
        $directory = '';

        $timestamp = now('Asia/Jakarta')->format('Ymd-His');
        $filename = 'kasir-'.$timestamp.'.sql';

        $command = [
            (string) config('backup.mysqldump', 'mysqldump'),
            '--host='.$connection['host'],
            '--port='.$connection['port'],
            '--user='.$connection['username'],
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--default-character-set=utf8mb4',
            '--no-tablespaces',
            (string) $connection['database'],
        ];

        try {
            $result = Process::timeout((int) config('backup.timeout', 300))
                ->env(['MYSQL_PWD' => (string) ($connection['password'] ?? '')])
                ->run($command);
        } catch (Throwable $exception) {
            $this->error('Backup gagal dijalankan: '.$exception->getMessage());
            $this->line('Pastikan MYSQLDUMP_PATH di .env menunjuk ke binary mysqldump.');

            return self::FAILURE;
        }

        if ($result->failed()) {
            $message = trim($result->errorOutput()) ?: 'tidak ada pesan dari mysqldump';
            $this->error('Backup gagal: '.$message);

            return self::FAILURE;
        }

        $sql = $result->output();

        if (trim($sql) === '') {
            $this->error('Backup gagal: mysqldump tidak menghasilkan data.');

            return self::FAILURE;
        }

        $disk->put($filename, $sql);

        $removed = $this->prune($disk, $directory, $this->keepDays());

        $this->info('Backup dibuat: '.$disk->path($filename));

        if ($removed > 0) {
            $this->line($removed.' berkas backup lama dihapus.');
        }

        return self::SUCCESS;
    }

    private function keepDays(): int
    {
        if ($this->option('keep') !== null) {
            return max(0, (int) $this->option('keep'));
        }

        return max(1, (int) config('backup.keep_days', 14));
    }

    private function prune(Filesystem $disk, string $directory, int $keepDays): int
    {
        $limit = now()->subDays($keepDays)->getTimestamp();
        $removed = 0;

        foreach ($disk->files($directory) as $file) {
            if (! preg_match('/^kasir-\d{8}-\d{6}\.sql$/', basename($file))) {
                continue;
            }

            if ($disk->lastModified($file) < $limit) {
                $disk->delete($file);
                $removed++;
            }
        }

        return $removed;
    }
}
