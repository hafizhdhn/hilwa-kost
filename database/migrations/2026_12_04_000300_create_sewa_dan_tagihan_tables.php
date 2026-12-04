<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('penanggung_jawab_id')->constrained('tenants')->restrictOnDelete();
            $table->string('siklus', 10);
            $table->bigInteger('harga');
            $table->date('mulai');
            $table->date('tanggal_jatuh_tempo');
            $table->date('selesai')->nullable();
            $table->string('cara_bayar', 10)->default('lunas');
            $table->bigInteger('deposit_jumlah')->default(0);
            $table->decimal('deposit_persen', 5, 2)->nullable();
            $table->bigInteger('deposit_dikembalikan')->nullable();
            $table->bigInteger('deposit_potongan')->nullable();
            $table->text('alasan_potongan')->nullable();
            $table->string('status', 10)->default('aktif');
            $table->text('catatan')->nullable();
            $table->timestampsTz();
            $table->index(['unit_id', 'status']);
        });
        DB::statement("ALTER TABLE leases ADD CONSTRAINT leases_siklus_check CHECK (siklus IN ('bulanan', 'tahunan'))");
        DB::statement("ALTER TABLE leases ADD CONSTRAINT leases_cara_bayar_check CHECK (cara_bayar IN ('lunas', 'cicil_25'))");
        DB::statement("ALTER TABLE leases ADD CONSTRAINT leases_status_check CHECK (status IN ('aktif', 'selesai'))");
        DB::statement('ALTER TABLE leases ADD CONSTRAINT leases_harga_check CHECK (harga > 0)');
        // Satu kamar maksimal punya satu sewa aktif.
        DB::statement("CREATE UNIQUE INDEX leases_satu_aktif_per_unit ON leases (unit_id) WHERE status = 'aktif'");

        Schema::create('occupancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('lease_id')->constrained('leases')->restrictOnDelete();
            $table->date('mulai');
            $table->date('selesai')->nullable();
            $table->string('jenis_akhir', 10)->nullable();
            $table->string('alasan', 50)->nullable();
            $table->text('keterangan')->nullable();
            $table->foreignId('koreksi_dari_id')->nullable()->constrained('occupancies')->nullOnDelete();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['unit_id', 'selesai']);
            $table->index(['tenant_id', 'selesai']);
        });
        DB::statement("ALTER TABLE occupancies ADD CONSTRAINT occupancies_jenis_akhir_check CHECK (jenis_akhir IS NULL OR jenis_akhir IN ('pindah', 'keluar', 'koreksi'))");
        // Satu orang hanya boleh punya satu hunian aktif.
        DB::statement('CREATE UNIQUE INDEX occupancies_satu_aktif_per_orang ON occupancies (tenant_id) WHERE selesai IS NULL');

        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 12)->unique();
            $table->foreignId('lease_id')->constrained('leases')->restrictOnDelete();
            $table->date('periode_mulai');
            $table->date('periode_selesai');
            $table->smallInteger('cicilan_ke')->nullable();
            $table->date('jatuh_tempo')->index();
            $table->bigInteger('jumlah');
            $table->bigInteger('terbayar')->default(0);
            $table->string('status', 12)->default('belum_bayar');
            $table->text('alasan_batal')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE bills ADD CONSTRAINT bills_status_check CHECK (status IN ('belum_bayar', 'sebagian', 'lunas', 'dibatalkan'))");
        DB::statement('ALTER TABLE bills ADD CONSTRAINT bills_jumlah_check CHECK (jumlah > 0 AND terbayar >= 0)');
        DB::statement('ALTER TABLE bills ADD CONSTRAINT bills_cicilan_check CHECK (cicilan_ke IS NULL OR cicilan_ke BETWEEN 1 AND 4)');
        DB::statement('CREATE UNIQUE INDEX bills_lease_periode_cicilan_unique ON bills (lease_id, periode_mulai, cicilan_ke) NULLS NOT DISTINCT');
    }

    public function down(): void
    {
        Schema::dropIfExists('bills');
        Schema::dropIfExists('occupancies');
        Schema::dropIfExists('leases');
    }
};
