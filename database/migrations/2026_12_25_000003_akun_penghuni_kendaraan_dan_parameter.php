<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v2.3 bagian 3: akun Penghuni, kendaraan, popup jatuh tempo, dan Parameter Kost (FR-57 sampai FR-68).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('no_hp_hash', 64)->nullable();
            $table->foreignId('tenant_id')->nullable()->unique()->constrained('tenants')->restrictOnDelete();
            $table->string('alasan_nonaktif', 255)->nullable();
            $table->timestampTz('dinonaktifkan_at')->nullable();
        });
        DB::statement('ALTER TABLE users ALTER COLUMN email DROP NOT NULL');
        DB::statement('ALTER TABLE users ALTER COLUMN password DROP NOT NULL');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_peran_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_peran_check CHECK (peran IN ('pengurus', 'pemilik', 'penghuni'))");
        // Penghuni wajib terhubung ke data penghuni dan nomor HP; peran lain wajib email dan kata sandi.
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_identitas_check CHECK (
            (peran = 'penghuni' AND tenant_id IS NOT NULL AND no_hp_hash IS NOT NULL)
            OR (peran <> 'penghuni' AND tenant_id IS NULL AND no_hp_hash IS NULL AND email IS NOT NULL AND password IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX users_no_hp_hash_aktif_unique ON users (no_hp_hash) WHERE aktif AND no_hp_hash IS NOT NULL');

        Schema::create('account_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('jenis', 10);
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('kedaluwarsa_at');
            $table->timestampTz('dipakai_at')->nullable();
            $table->timestampTz('dibatalkan_at')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index('user_id');
        });
        DB::statement("ALTER TABLE account_links ADD CONSTRAINT account_links_jenis_check CHECK (jenis IN ('undangan', 'reset'))");

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->string('jenis', 10);
            $table->string('merek_tipe', 60)->nullable();
            $table->string('warna', 30)->nullable();
            $table->string('nomor_polisi', 15)->nullable()->index();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_jenis_check CHECK (jenis IN ('motor', 'mobil', 'sepeda', 'lainnya'))");
        DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_nopol_check CHECK (jenis NOT IN ('motor', 'mobil') OR nomor_polisi IS NOT NULL)");

        Schema::create('bill_popup_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained('bills')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('tanggal');
            $table->timestampTz('ditutup_at')->useCurrent();
            $table->unique(['bill_id', 'user_id', 'tanggal']);
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // Jadwal pengingat kini bebas diatur, jadi log menyimpan jenis dan jarak harinya. Isi log lama dipetakan sama persis.
        DB::statement('ALTER TABLE reminder_logs DROP CONSTRAINT reminder_logs_jenis_check');
        DB::statement('ALTER TABLE reminder_logs ALTER COLUMN jenis TYPE varchar(15)');
        Schema::table('reminder_logs', fn (Blueprint $t) => $t->renameColumn('hari_telat', 'hari'));
        DB::statement("UPDATE reminder_logs SET
            hari = CASE jenis WHEN 'h_1_bulan' THEN 1 WHEN 'h_5' THEN 5 WHEN 'h_1' THEN 1 ELSE hari END,
            jenis = CASE jenis WHEN 'h_1_bulan' THEN 'sebelum_bulan' WHEN 'h_5' THEN 'sebelum_hari' WHEN 'h_1' THEN 'sebelum_hari' ELSE jenis END");
        DB::statement("ALTER TABLE reminder_logs ADD CONSTRAINT reminder_logs_jenis_check CHECK (jenis IN ('sebelum_bulan', 'sebelum_hari', 'telat'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reminder_logs DROP CONSTRAINT reminder_logs_jenis_check');
        DB::statement("DELETE FROM reminder_logs WHERE jenis = 'sebelum_hari' AND hari NOT IN (1, 5)");
        DB::statement("UPDATE reminder_logs SET
            jenis = CASE WHEN jenis = 'sebelum_bulan' THEN 'h_1_bulan' WHEN jenis = 'sebelum_hari' AND hari = 5 THEN 'h_5' WHEN jenis = 'sebelum_hari' THEN 'h_1' ELSE jenis END,
            hari = CASE WHEN jenis = 'telat' THEN hari ELSE 0 END");
        DB::statement('ALTER TABLE reminder_logs ALTER COLUMN jenis TYPE varchar(12)');
        Schema::table('reminder_logs', fn (Blueprint $t) => $t->renameColumn('hari', 'hari_telat'));
        DB::statement("ALTER TABLE reminder_logs ADD CONSTRAINT reminder_logs_jenis_check CHECK (jenis IN ('h_1_bulan', 'h_5', 'h_1', 'telat'))");
        Schema::table('settings', fn (Blueprint $t) => $t->dropConstrainedForeignId('updated_by'));
        Schema::dropIfExists('bill_popup_views');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('account_links');
        DB::statement("DELETE FROM users WHERE peran = 'penghuni'");
        DB::statement('DROP INDEX users_no_hp_hash_aktif_unique');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_identitas_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_peran_check');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_peran_check CHECK (peran IN ('pengurus', 'pemilik'))");
        DB::statement('ALTER TABLE users ALTER COLUMN email SET NOT NULL');
        DB::statement('ALTER TABLE users ALTER COLUMN password SET NOT NULL');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn(['no_hp_hash', 'alasan_nonaktif', 'dinonaktifkan_at']);
        });
    }
};
