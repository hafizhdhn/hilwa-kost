<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->string('jenis', 10);
            $table->text('alamat')->nullable();
            $table->text('catatan')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_jenis_check CHECK (jenis IN ('kost', 'kontrakan'))");

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('nomor', 30);
            $table->smallInteger('lantai')->nullable();
            $table->smallInteger('kapasitas')->default(1);
            $table->bigInteger('harga_default');
            $table->text('fasilitas')->nullable();
            $table->string('foto_path', 255)->nullable();
            $table->boolean('perbaikan')->default(false);
            $table->boolean('aktif')->default(true);
            $table->timestampsTz();
            $table->unique(['property_id', 'nomor']);
        });
        DB::statement('ALTER TABLE units ADD CONSTRAINT units_kapasitas_check CHECK (kapasitas >= 1)');
        DB::statement('ALTER TABLE units ADD CONSTRAINT units_harga_check CHECK (harga_default > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
        Schema::dropIfExists('properties');
    }
};
