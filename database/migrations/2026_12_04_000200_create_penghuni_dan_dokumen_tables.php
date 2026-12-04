<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kode_counters', function (Blueprint $table) {
            $table->string('prefix', 8)->primary();
            $table->integer('terakhir')->default(0);
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 12)->unique();
            $table->string('nama', 100);
            $table->text('nik')->nullable();
            $table->char('nik_hash', 64)->nullable()->unique();
            $table->text('no_kk')->nullable();
            $table->string('tempat_lahir', 60)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->char('jenis_kelamin', 1)->nullable();
            $table->text('no_hp')->nullable();
            $table->text('alamat_asal')->nullable();
            $table->string('pekerjaan', 100)->nullable();
            $table->text('kontak_darurat')->nullable();
            $table->string('foto_path', 255)->nullable();
            $table->date('persetujuan_at');
            $table->date('simpan_sampai')->nullable();
            $table->text('alasan_perpanjang')->nullable();
            $table->text('catatan')->nullable();
            $table->timestampsTz();
            $table->index('nama');
        });
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_jk_check CHECK (jenis_kelamin IS NULL OR jenis_kelamin IN ('L', 'P'))");

        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 50)->unique();
            $table->boolean('wajib')->default(false);
            $table->boolean('aktif')->default(true);
            $table->smallInteger('urutan')->default(0);
            $table->timestampsTz();
        });

        Schema::create('tenant_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained('document_types')->restrictOnDelete();
            $table->smallInteger('versi')->default(1);
            $table->string('status', 10)->default('aktif');
            $table->string('path', 255)->nullable();
            $table->string('mime', 50);
            $table->integer('ukuran');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'document_type_id']);
        });
        DB::statement("ALTER TABLE tenant_documents ADD CONSTRAINT tenant_documents_status_check CHECK (status IN ('aktif', 'diganti', 'diarsip', 'dihapus'))");

        Schema::create('document_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_document_id')->nullable()->constrained('tenant_documents')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('aksi', 15);
            $table->ipAddress('ip')->nullable();
            $table->string('perangkat', 255)->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement("ALTER TABLE document_access_logs ADD CONSTRAINT dal_aksi_check CHECK (aksi IN ('lihat', 'unduh', 'tampil_nik'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('document_access_logs');
        Schema::dropIfExists('tenant_documents');
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('kode_counters');
    }
};
