<?php

namespace App\Console\Commands;

use App\Models\Property;
use App\Services\AkunDemo;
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

    public function handle(AkunDemo $demo): int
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
                $this->demo($demo);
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

    /** Akun demo dibuat hanya bila DEMO_SANDI diisi, dan dihapus bila DEMO_HAPUS=true. Kegagalannya tidak mengganggu situs. */
    private function demo(AkunDemo $demo): void
    {
        try {
            if (filter_var(env('DEMO_HAPUS'), FILTER_VALIDATE_BOOL)) {
                $this->info('Akun demo dibersihkan: '.$demo->hapus());

                return;
            }
            $sandi = trim((string) env('DEMO_SANDI'));
            if ($sandi === '' || Property::query()->doesntExist()) {
                return;
            }
            if (! AkunDemo::sandiSah($sandi)) {
                $this->warn('DEMO_SANDI belum memenuhi syarat (minimal 10 karakter, huruf dan angka), akun demo tidak dibuat.');

                return;
            }
            $this->info('Akun demo baru: '.$demo->siapkan($sandi, [
                'pengurus' => env('DEMO_PENGURUS_EMAIL'), 'pemilik' => env('DEMO_PEMILIK_EMAIL'), 'hp' => [env('DEMO_PENGHUNI_1_HP'), env('DEMO_PENGHUNI_2_HP')],
            ]));
        } catch (Throwable $e) {
            report($e);
            $this->error('Akun demo gagal disiapkan: '.$e->getMessage());
        }
    }
}
