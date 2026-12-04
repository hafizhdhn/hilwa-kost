<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 12);
            $table->string('nama', 60);
            $table->string('kunci_sistem', 30)->nullable()->unique();
            $table->boolean('sistem')->default(false);
            $table->boolean('aktif')->default(true);
            $table->timestampsTz();
            $table->unique(['jenis', 'nama']);
        });
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_jenis_check CHECK (jenis IN ('pemasukan', 'pengeluaran'))");

        Schema::create('incomes', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 12)->unique();
            $table->date('tanggal')->index();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('lease_id')->nullable()->constrained('leases')->nullOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('sumber', 12);
            $table->string('metode', 10);
            $table->bigInteger('jumlah');
            $table->text('keterangan')->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletesTz();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE incomes ADD CONSTRAINT incomes_sumber_check CHECK (sumber IN ('pembayaran', 'manual', 'deposit'))");
        DB::statement("ALTER TABLE incomes ADD CONSTRAINT incomes_metode_check CHECK (metode IN ('tunai', 'transfer', 'qris', 'lainnya'))");
        DB::statement('ALTER TABLE incomes ADD CONSTRAINT incomes_jumlah_check CHECK (jumlah > 0)');

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 12)->unique();
            $table->foreignId('bill_id')->constrained('bills')->restrictOnDelete();
            $table->date('tanggal');
            $table->bigInteger('jumlah');
            $table->string('metode', 10);
            $table->string('status', 10)->default('aktif');
            $table->text('alasan_batal')->nullable();
            $table->text('keterangan')->nullable();
            $table->foreignId('income_id')->nullable()->constrained('incomes')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_jumlah_check CHECK (jumlah > 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_metode_check CHECK (metode IN ('tunai', 'transfer', 'qris', 'lainnya'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('aktif', 'dibatalkan'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_alasan_check CHECK (status = 'aktif' OR alasan_batal IS NOT NULL)");

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 12)->unique();
            $table->date('tanggal')->index();
            $table->foreignId('property_id')->nullable()->constrained('properties')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('lease_id')->nullable()->constrained('leases')->nullOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->string('dibayar_ke', 100)->nullable();
            $table->string('metode', 10);
            $table->bigInteger('jumlah');
            $table->text('keterangan')->nullable();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletesTz();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_jumlah_check CHECK (jumlah > 0)');
        DB::statement("ALTER TABLE expenses ADD CONSTRAINT expenses_metode_check CHECK (metode IN ('tunai', 'transfer', 'qris', 'lainnya'))");

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('attachable_type', 50);
            $table->unsignedBigInteger('attachable_id');
            $table->string('path', 255);
            $table->string('nama_asli', 150)->nullable();
            $table->string('mime', 50);
            $table->integer('ukuran');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['attachable_type', 'attachable_id']);
        });

        // Penyimpanan cadangan berkas terenkripsi bila R2 belum diaktifkan (FILE_VAULT_DRIVER=database).
        Schema::create('berkas_blobs', function (Blueprint $table) {
            $table->string('path', 255)->primary();
            $table->binary('isi');
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('berkas_blobs');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('incomes');
        Schema::dropIfExists('categories');
    }
};
