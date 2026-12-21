<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class SecureDatabaseBackup extends Command
{
    protected $signature = 'db:backup-secure {--verify-restore : Uji dekripsi dan validitas struktur SQL hasil backup}';

    protected $description = 'Backup database PostgreSQL menggunakan pg_dump dengan enkripsi lokal di storage private';

    public function handle(): int
    {
        $conn = config('database.default');
        $cfg = config("database.connections.{$conn}");

        if (($cfg['driver'] ?? '') !== 'pgsql') {
            $this->warn("Koneksi aktif ({$conn}) bukan PostgreSQL. Gunakan pg_dump pada environment PostgreSQL / Supabase.");

            return self::FAILURE;
        }

        $backupDir = storage_path('app/private/backups');
        File::ensureDirectoryExists($backupDir);

        $timestamp = now()->format('Ymd_His');
        $rawPath = "{$backupDir}/stokara_{$timestamp}.sql";
        $encPath = "{$rawPath}.enc";

        $env = [];
        if (! empty($cfg['password'])) {
            $env['PGPASSWORD'] = (string) $cfg['password'];
        }

        $cmd = [
            'pg_dump',
            '--no-owner',
            '--no-acl',
            '-h', (string) ($cfg['host'] ?? '127.0.0.1'),
            '-p', (string) ($cfg['port'] ?? '5432'),
            '-U', (string) ($cfg['username'] ?? 'postgres'),
            '-d', (string) ($cfg['database'] ?? 'postgres'),
            '-f', $rawPath,
        ];

        $process = new Process($cmd, base_path(), $env, null, 180);
        $process->run();

        if (! $process->isSuccessful() || ! File::exists($rawPath)) {
            $this->error('pg_dump gagal: '.$process->getErrorOutput());

            return self::FAILURE;
        }

        $plaintext = File::get($rawPath);
        File::put($encPath, Crypt::encryptString($plaintext));
        File::delete($rawPath);

        $this->info("Backup terenkripsi tersimpan di: {$encPath}");

        if ($this->option('verify-restore')) {
            $decrypted = Crypt::decryptString(File::get($encPath));
            if (strlen($decrypted) > 0 && str_contains($decrypted, 'CREATE TABLE')) {
                $this->info('Verifikasi dekripsi & struktur SQL backup: VALID.');
            } else {
                $this->error('Verifikasi backup gagal: isi SQL tidak valid.');

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
