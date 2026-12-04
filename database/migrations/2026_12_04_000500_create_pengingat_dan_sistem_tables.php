<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained('bills')->cascadeOnDelete();
            $table->string('jenis', 12);
            $table->smallInteger('hari_telat')->default(0);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kanal', 10);
            $table->string('status', 10);
            $table->smallInteger('percobaan')->default(0);
            $table->text('error')->nullable();
            $table->date('tanggal');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->unique(['bill_id', 'jenis', 'hari_telat', 'user_id', 'kanal'], 'reminder_logs_kunci_unique');
            $table->index('tanggal');
        });
        DB::statement("ALTER TABLE reminder_logs ADD CONSTRAINT reminder_logs_jenis_check CHECK (jenis IN ('h_1_bulan', 'h_5', 'h_1', 'telat'))");
        DB::statement("ALTER TABLE reminder_logs ADD CONSTRAINT reminder_logs_kanal_check CHECK (kanal IN ('push', 'email', 'aplikasi'))");
        DB::statement("ALTER TABLE reminder_logs ADD CONSTRAINT reminder_logs_status_check CHECK (status IN ('terjadwal', 'terkirim', 'gagal', 'dilewati'))");

        Schema::create('wa_click_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained('bills')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->jsonb('data');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('export_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nama', 80);
            $table->jsonb('pengaturan');
            $table->timestampsTz();
        });

        Schema::create('export_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('jenis', 10);
            $table->date('dari');
            $table->date('sampai');
            $table->jsonb('filter')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement("ALTER TABLE export_logs ADD CONSTRAINT export_logs_jenis_check CHECK (jenis IN ('jadi', 'kustom', 'zip'))");

        Schema::create('settings', function (Blueprint $table) {
            $table->string('kunci', 60)->primary();
            $table->jsonb('nilai')->nullable();
            $table->timestampTz('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('export_logs');
        Schema::dropIfExists('export_templates');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('wa_click_logs');
        Schema::dropIfExists('reminder_logs');
    }
};
