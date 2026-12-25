<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v2.3 bagian 2: layanan per sewa, deposit per jenis, rincian tagihan, dan penanggung jawab tiap tagihan
 * (FR-65, FR-71 sampai FR-74). Jumlah, terbayar, dan status tagihan lama tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        $kini = now();

        // Sewa: harga khusus dan salinan aturan cicilan.
        Schema::table('leases', function (Blueprint $table) {
            $table->bigInteger('harga_khusus')->nullable();
            $table->date('harga_khusus_mulai')->nullable();
            $table->smallInteger('cicilan_jumlah')->default(4);
            $table->smallInteger('cicilan_jarak_bulan')->default(3);
        });
        DB::statement('ALTER TABLE leases ALTER COLUMN harga DROP NOT NULL');
        DB::statement('ALTER TABLE leases ADD CONSTRAINT leases_harga_khusus_check CHECK (harga_khusus IS NULL OR harga_khusus > 0)');
        DB::statement('ALTER TABLE leases ADD CONSTRAINT leases_cicilan_check CHECK (cicilan_jumlah BETWEEN 1 AND 12 AND cicilan_jarak_bulan BETWEEN 1 AND 12)');
        DB::statement('ALTER TABLE leases DROP CONSTRAINT leases_cara_bayar_check');
        DB::statement("UPDATE leases SET cara_bayar = 'cicil' WHERE cara_bayar = 'cicil_25'");
        DB::statement("ALTER TABLE leases ADD CONSTRAINT leases_cara_bayar_check CHECK (cara_bayar IN ('lunas', 'cicil'))");
        // Sewa kost mengikuti harga kamar (K-21); kontrakan yang harganya disepakati berbeda tetap memakai harganya.
        DB::statement("UPDATE leases l SET harga_khusus = l.harga, harga_khusus_mulai = l.mulai
            FROM units u JOIN unit_types t ON t.id = u.unit_type_id
            WHERE u.id = l.unit_id AND l.siklus = 'tahunan' AND l.harga <> COALESCE(u.harga_khusus, t.harga_default)");

        Schema::create('lease_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained('leases')->restrictOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->date('mulai_periode');
            $table->bigInteger('biaya_periode')->nullable();
            $table->bigInteger('biaya_awal')->default(0);
            $table->date('selesai')->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('lease_id');
        });
        DB::statement('CREATE UNIQUE INDEX lease_services_satu_aktif ON lease_services (lease_id, service_id) WHERE selesai IS NULL');

        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lease_id')->constrained('leases')->restrictOnDelete();
            $table->foreignId('lease_service_id')->nullable()->constrained('lease_services')->restrictOnDelete();
            $table->bigInteger('jumlah');
            $table->decimal('persen', 5, 2)->nullable();
            $table->bigInteger('dikembalikan')->nullable();
            $table->bigInteger('potongan')->nullable();
            $table->string('alasan_potongan', 255)->nullable();
            $table->date('dikembalikan_tanggal')->nullable();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('lease_id');
        });
        DB::statement('ALTER TABLE deposits ADD CONSTRAINT deposits_jumlah_check CHECK (jumlah > 0)');
        DB::statement('ALTER TABLE deposits ADD CONSTRAINT deposits_kembali_check CHECK (dikembalikan IS NULL OR (dikembalikan >= 0 AND COALESCE(potongan, 0) >= 0 AND dikembalikan + COALESCE(potongan, 0) = jumlah))');

        $kategoriKembali = DB::table('categories')->where('kunci_sistem', 'pengembalian_deposit')->value('id');
        foreach (DB::table('leases')->where('deposit_jumlah', '>', 0)->orderBy('id')->get() as $l) {
            $sudah = $l->deposit_dikembalikan !== null;
            $kembali = $sudah ? (int) $l->deposit_dikembalikan : null;
            // Versi lama mengizinkan kembali + potongan kurang dari deposit; selisihnya dicatat sebagai potongan.
            $potongan = $sudah ? (int) $l->deposit_jumlah - $kembali : null;
            $alasan = $l->alasan_potongan;
            if ($sudah && $potongan !== (int) $l->deposit_potongan) {
                $alasan = trim(($alasan ?? '').' Selisih data lama tanpa keterangan.');
            }
            $expense = $sudah ? DB::table('expenses')->where('lease_id', $l->id)->where('category_id', $kategoriKembali)->whereNull('deleted_at')->orderBy('id')->first(['id', 'tanggal']) : null;
            DB::table('deposits')->insert([
                'lease_id' => $l->id,
                'jumlah' => $l->deposit_jumlah,
                'persen' => $l->deposit_persen,
                'dikembalikan' => $kembali,
                'potongan' => $potongan,
                'alasan_potongan' => $alasan ? mb_substr($alasan, 0, 255) : null,
                'dikembalikan_tanggal' => $sudah ? ($expense->tanggal ?? $l->selesai) : null,
                'expense_id' => $expense?->id,
                'created_at' => $l->created_at ?? $kini,
                'updated_at' => $kini,
            ]);
        }

        // Tagihan: penanggung jawab saat ini dan rincian biaya.
        Schema::table('bills', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->index()->constrained('tenants')->restrictOnDelete();
        });
        DB::statement('UPDATE bills b SET tenant_id = l.penanggung_jawab_id FROM leases l WHERE l.id = b.lease_id');
        DB::statement('ALTER TABLE bills ALTER COLUMN tenant_id SET NOT NULL');
        DB::statement('ALTER TABLE bills DROP CONSTRAINT bills_cicilan_check');
        DB::statement('ALTER TABLE bills ADD CONSTRAINT bills_cicilan_check CHECK (cicilan_ke IS NULL OR cicilan_ke BETWEEN 1 AND 12)');

        Schema::create('bill_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained('bills')->cascadeOnDelete();
            $table->string('jenis', 15);
            $table->string('nama', 80);
            $table->foreignId('lease_service_id')->nullable()->constrained('lease_services')->restrictOnDelete();
            $table->bigInteger('jumlah');
            $table->bigInteger('terbayar')->default(0);
            $table->index('bill_id');
        });
        DB::statement("ALTER TABLE bill_items ADD CONSTRAINT bill_items_jenis_check CHECK (jenis IN ('sewa', 'layanan', 'biaya_awal', 'deposit'))");
        DB::statement('ALTER TABLE bill_items ADD CONSTRAINT bill_items_jumlah_check CHECK (jumlah > 0 AND terbayar >= 0 AND terbayar <= jumlah)');
        DB::statement("INSERT INTO bill_items (bill_id, jenis, nama, jumlah, terbayar)
            SELECT b.id, 'sewa', CASE WHEN l.siklus = 'tahunan' THEN 'Sewa kontrakan' ELSE 'Sewa kamar' END, b.jumlah, LEAST(b.terbayar, b.jumlah)
            FROM bills b JOIN leases l ON l.id = b.lease_id ORDER BY b.id");

        // Satu pembayaran bisa terbagi ke pendapatan dan Deposit (titipan).
        Schema::table('incomes', function (Blueprint $table) {
            $table->foreignId('payment_id')->nullable()->index()->constrained('payments')->nullOnDelete();
        });
        DB::statement('UPDATE incomes i SET payment_id = p.id FROM payments p WHERE p.income_id = i.id');
    }

    public function down(): void
    {
        Schema::table('incomes', fn (Blueprint $t) => $t->dropConstrainedForeignId('payment_id'));
        Schema::dropIfExists('bill_items');
        Schema::table('bills', fn (Blueprint $t) => $t->dropConstrainedForeignId('tenant_id'));
        Schema::dropIfExists('deposits');
        Schema::dropIfExists('lease_services');
        DB::statement('ALTER TABLE leases DROP CONSTRAINT leases_cara_bayar_check');
        DB::statement("UPDATE leases SET cara_bayar = 'cicil_25' WHERE cara_bayar = 'cicil'");
        DB::statement("ALTER TABLE leases ADD CONSTRAINT leases_cara_bayar_check CHECK (cara_bayar IN ('lunas', 'cicil_25'))");
        DB::statement('UPDATE leases l SET harga = COALESCE(l.harga_khusus, u.harga_khusus, t.harga_default) FROM units u JOIN unit_types t ON t.id = u.unit_type_id WHERE u.id = l.unit_id AND l.harga IS NULL');
        DB::statement('ALTER TABLE leases ALTER COLUMN harga SET NOT NULL');
        Schema::table('leases', fn (Blueprint $t) => $t->dropColumn(['harga_khusus', 'harga_khusus_mulai', 'cicilan_jumlah', 'cicilan_jarak_bulan']));
    }
};
