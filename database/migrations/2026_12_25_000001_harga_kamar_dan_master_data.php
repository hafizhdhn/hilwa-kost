<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v2.3 bagian 1: tipe dan harga kamar, status AC, nomor token listrik, fasilitas, layanan, alasan, riwayat harga
 * (FR-67, FR-69 sampai FR-71, FR-75, FR-76). Kolom lama (harga_default, fasilitas) dibiarkan supaya data asal tidak hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        $kini = now();
        $hariIni = now('Asia/Jakarta')->toDateString();

        Schema::create('unit_types', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 60)->unique();
            $table->string('kunci_sistem', 20)->nullable()->unique();
            $table->string('jenis_properti', 10);
            $table->smallInteger('kapasitas')->default(1);
            $table->bigInteger('harga_default');
            $table->bigInteger('harga_berdua')->nullable();
            $table->date('berlaku_sejak');
            $table->boolean('aktif')->default(true);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE unit_types ADD CONSTRAINT unit_types_jenis_check CHECK (jenis_properti IN ('kost', 'kontrakan'))");
        DB::statement('ALTER TABLE unit_types ADD CONSTRAINT unit_types_nilai_check CHECK (kapasitas >= 1 AND harga_default > 0 AND (harga_berdua IS NULL OR harga_berdua > 0))');

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 60)->unique();
            $table->string('kunci_sistem', 20)->nullable()->unique();
            $table->string('jenis_properti', 10);
            $table->bigInteger('biaya_periode');
            $table->bigInteger('biaya_awal')->default(0);
            $table->bigInteger('deposit')->default(0);
            $table->date('berlaku_sejak');
            $table->boolean('aktif')->default(true);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE services ADD CONSTRAINT services_jenis_check CHECK (jenis_properti IN ('kost', 'kontrakan'))");
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_biaya_check CHECK (biaya_periode >= 0 AND biaya_awal >= 0 AND deposit >= 0)');

        Schema::create('price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_type_id')->nullable()->constrained('unit_types')->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->cascadeOnDelete();
            $table->jsonb('nilai');
            $table->date('berlaku_sejak');
            $table->foreignId('diubah_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['unit_type_id', 'berlaku_sejak']);
            $table->index(['service_id', 'berlaku_sejak']);
        });
        DB::statement('ALTER TABLE price_histories ADD CONSTRAINT price_histories_induk_check CHECK ((unit_type_id IS NULL) <> (service_id IS NULL))');

        Schema::create('facilities', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 60)->unique();
            $table->boolean('aktif')->default(true);
        });
        Schema::create('facility_unit', function (Blueprint $table) {
            $table->foreignId('facility_id')->constrained('facilities')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->primary(['facility_id', 'unit_id']);
        });

        Schema::create('reasons', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 10);
            $table->string('nama', 50);
            $table->boolean('sistem')->default(false);
            $table->boolean('aktif')->default(true);
            $table->unique(['jenis', 'nama']);
        });
        DB::statement("ALTER TABLE reasons ADD CONSTRAINT reasons_jenis_check CHECK (jenis IN ('pindah', 'keluar'))");

        // Isi awal Master Data (Dokumen Kebutuhan Sistem 7.2).
        $tipe = [
            'non_ac' => ['Kamar non AC', 'kost', 2, 1_300_000, null],
            'ac_bawaan' => ['Kamar AC bawaan', 'kost', 2, 1_500_000, 1_700_000],
            'kontrakan' => ['Unit kontrakan', 'kontrakan', 4, 18_000_000, null],
        ];
        $idTipe = [];
        foreach ($tipe as $kunci => [$nama, $jenis, $kapasitas, $harga, $berdua]) {
            $idTipe[$kunci] = DB::table('unit_types')->insertGetId([
                'nama' => $nama, 'kunci_sistem' => $kunci, 'jenis_properti' => $jenis, 'kapasitas' => $kapasitas,
                'harga_default' => $harga, 'harga_berdua' => $berdua, 'berlaku_sejak' => $hariIni, 'aktif' => true,
                'created_at' => $kini, 'updated_at' => $kini,
            ]);
            DB::table('price_histories')->insert([
                'unit_type_id' => $idTipe[$kunci], 'nilai' => json_encode(['harga_default' => $harga, 'harga_berdua' => $berdua]),
                'berlaku_sejak' => $hariIni, 'created_at' => $kini,
            ]);
        }
        $idAc = DB::table('services')->insertGetId([
            'nama' => 'Sewa AC', 'kunci_sistem' => 'sewa_ac', 'jenis_properti' => 'kost', 'biaya_periode' => 200_000,
            'biaya_awal' => 100_000, 'deposit' => 200_000, 'berlaku_sejak' => $hariIni, 'aktif' => true, 'created_at' => $kini, 'updated_at' => $kini,
        ]);
        DB::table('price_histories')->insert([
            'service_id' => $idAc, 'nilai' => json_encode(['biaya_periode' => 200_000, 'biaya_awal' => 100_000, 'deposit' => 200_000]),
            'berlaku_sejak' => $hariIni, 'created_at' => $kini,
        ]);
        foreach (['Kasur', 'Lemari', 'Kamar mandi dalam', 'Kipas angin', 'Listrik token', 'Parkir motor', 'Jemuran bersama', 'WiFi'] as $nama) {
            DB::table('facilities')->insert(['nama' => $nama, 'aktif' => $nama !== 'WiFi']);
        }
        $alasan = [
            'pindah' => ['Permintaan penghuni', 'Ganti ukuran kamar', 'Kamar diperbaiki', 'Lainnya'],
            'keluar' => ['Lulus', 'Pindah kota/kerja', 'Habis masa sewa', 'Pindah ke tempat lain', 'Lainnya'],
        ];
        foreach ($alasan as $jenis => $daftar) {
            foreach ($daftar as $nama) {
                DB::table('reasons')->insert(['jenis' => $jenis, 'nama' => $nama, 'sistem' => $nama === 'Lainnya', 'aktif' => true]);
            }
        }

        // Kamar: tipe, harga khusus, status AC, nomor token.
        Schema::table('units', function (Blueprint $table) {
            $table->foreignId('unit_type_id')->nullable()->constrained('unit_types')->restrictOnDelete();
            $table->bigInteger('harga_khusus')->nullable();
            $table->string('status_ac', 10)->default('tanpa');
            $table->string('nomor_token_listrik', 12)->nullable();
        });
        DB::statement('ALTER TABLE units ALTER COLUMN harga_default DROP NOT NULL');
        DB::statement('ALTER TABLE units ADD CONSTRAINT units_harga_khusus_check CHECK (harga_khusus IS NULL OR harga_khusus > 0)');
        DB::statement("ALTER TABLE units ADD CONSTRAINT units_status_ac_check CHECK (status_ac IN ('tanpa', 'bawaan', 'sewaan', 'penghuni'))");
        DB::statement("ALTER TABLE units ADD CONSTRAINT units_token_check CHECK (nomor_token_listrik IS NULL OR nomor_token_listrik ~ '^[0-9]{11,12}$')");

        // K-21: semua kamar kost ikut harga Kamar non AC. Unit kontrakan yang harganya berbeda disimpan sebagai harga khusus.
        DB::statement("UPDATE units u SET unit_type_id = ? FROM properties p WHERE p.id = u.property_id AND p.jenis = 'kost'", [$idTipe['non_ac']]);
        DB::statement("UPDATE units u SET unit_type_id = ?, harga_khusus = CASE WHEN u.harga_default <> 18000000 THEN u.harga_default END FROM properties p WHERE p.id = u.property_id AND p.jenis = 'kontrakan'", [$idTipe['kontrakan']]);

        // Fasilitas teks menjadi pilihan. AC dilewati karena sekarang dicatat sebagai status AC.
        foreach (DB::table('units')->whereNotNull('fasilitas')->orderBy('id')->get(['id', 'fasilitas']) as $u) {
            foreach (preg_split('/[,;\n]+/', $u->fasilitas) as $nama) {
                $nama = mb_substr(trim($nama), 0, 60);
                if ($nama === '' || mb_strtolower($nama) === 'ac') {
                    continue;
                }
                $id = DB::table('facilities')->whereRaw('lower(nama) = ?', [mb_strtolower($nama)])->value('id')
                    ?? DB::table('facilities')->insertGetId(['nama' => mb_strtoupper(mb_substr($nama, 0, 1)).mb_substr($nama, 1), 'aktif' => true]);
                DB::table('facility_unit')->insertOrIgnore(['facility_id' => $id, 'unit_id' => $u->id]);
            }
        }
        DB::statement('ALTER TABLE units ALTER COLUMN unit_type_id SET NOT NULL');

        // Alasan pindah dan keluar: teks lama tetap tersimpan di kolom alasan.
        Schema::table('occupancies', function (Blueprint $table) {
            $table->foreignId('reason_id')->nullable()->constrained('reasons')->restrictOnDelete();
        });
        DB::statement('UPDATE occupancies o SET reason_id = r.id FROM reasons r WHERE r.jenis = o.jenis_akhir AND r.nama = o.alasan');
    }

    public function down(): void
    {
        Schema::table('occupancies', fn (Blueprint $t) => $t->dropConstrainedForeignId('reason_id'));
        DB::statement('UPDATE units u SET harga_default = COALESCE(u.harga_khusus, t.harga_default) FROM unit_types t WHERE t.id = u.unit_type_id AND u.harga_default IS NULL');
        Schema::table('units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_type_id');
            $table->dropColumn(['harga_khusus', 'status_ac', 'nomor_token_listrik']);
        });
        DB::statement('ALTER TABLE units ALTER COLUMN harga_default SET NOT NULL');
        foreach (['reasons', 'facility_unit', 'facilities', 'price_histories', 'services', 'unit_types'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
