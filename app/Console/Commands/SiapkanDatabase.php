<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Dijalankan otomatis saat container Vercel menyala (deploy/mulai.sh): migrasi, lalu isi data awal bila akun belum ada.
 * Kunci advisory PostgreSQL mencegah dua instance memigrasi bersamaan. Seeder aman diulang (tanpa duplikat).
 * Akun awal hanya dibuat bila SEED_PENGURUS_* dan SEED_PEMILIK_* terisi, supaya tidak pernah ada kata sandi acak di log.
 */
class SiapkanDatabase extends Command
{
    protected $signature = 'hilwa:siapkan-database';

    protected $description = 'Migrasi database dan isi data awal (aman dijalankan berulang)';

    private const KUNCI = 482_617_903;

    public function handle(): int
    {
        if (blank(config('database.connections.pgsql.url')) && blank(env('DB_HOST'))) {
            $this->warn('Database belum diatur (DB_URL kosong), migrasi dilewati.');

            return self::SUCCESS;
        }

        try {
            DB::select('select pg_advisory_lock(?)', [self::KUNCI]);
            try {
                $this->call('migrate', ['--force' => true, '--no-interaction' => true]);

                $akunSiap = collect(['SEED_PENGURUS_EMAIL', 'SEED_PENGURUS_PASSWORD', 'SEED_PEMILIK_EMAIL', 'SEED_PEMILIK_PASSWORD'])
                    ->every(fn (string $v): bool => filled(env($v)));

                if ($akunSiap) {
                    $this->call('db:seed', ['--force' => true, '--no-interaction' => true]);
                } else {
                    $this->warn('SEED_PENGURUS_* atau SEED_PEMILIK_* belum lengkap, data awal belum diisi.');
                }
            } finally {
                DB::select('select pg_advisory_unlock(?)', [self::KUNCI]);
            }
        } catch (Throwable $e) {
            // Jangan hentikan server: halaman tetap menyala dan galat tercatat di log Vercel.
            report($e);
            $this->error('Persiapan database gagal: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
