<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupDatabaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'backup.mysqldump' => 'mysqldump',
            'backup.keep_days' => 14,
        ]);
    }

    public function test_backup_membuat_berkas_sql(): void
    {
        Process::fake([
            '*' => Process::result("-- dump\nCREATE TABLE contoh (id int);\n"),
        ]);

        $this->artisan('db:backup')->assertSuccessful();

        $files = Storage::disk('backups')->files();

        $this->assertCount(1, $files);
        $this->assertStringContainsString(
            'CREATE TABLE contoh',
            Storage::disk('backups')->get($files[0]),
        );

        Process::assertRan(function ($process) {
            return $process->command[0] === 'mysqldump'
                && in_array('--single-transaction', $process->command, true)
                && in_array(config('database.connections.mysql.database'), $process->command, true);
        });
    }

    public function test_backup_lama_dihapus_sesuai_masa_simpan(): void
    {
        Process::fake([
            '*' => Process::result("-- dump\n"),
        ]);

        $disk = Storage::disk('backups');
        $oldFile = 'kasir-20200101-000000.sql';
        $disk->put($oldFile, 'backup lama');
        touch($disk->path($oldFile), now()->subDays(30)->getTimestamp());

        $this->artisan('db:backup', ['--keep' => 14])->assertSuccessful();

        $this->assertFalse($disk->exists($oldFile));
        $this->assertCount(1, $disk->files());
    }

    public function test_backup_gagal_tidak_menyimpan_berkas(): void
    {
        Process::fake([
            '*' => Process::result('', 'mysqldump: not found', 1),
        ]);

        $this->artisan('db:backup')
            ->expectsOutputToContain('Backup gagal')
            ->assertFailed();

        $this->assertCount(0, Storage::disk('backups')->files());
    }
}
