<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zona waktu bawaan database disamakan dengan aplikasi (WIB). Eloquent menulis waktu tanpa offset,
 * dan koneksi pooled (Neon) tidak selalu menjaga SET TIME ZONE per sesi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $db = str_replace('"', '""', DB::getDatabaseName());
        DB::statement('ALTER DATABASE "'.$db.'" SET timezone TO '.DB::getPdo()->quote(config('app.timezone')));
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $db = str_replace('"', '""', DB::getDatabaseName());
        DB::statement('ALTER DATABASE "'.$db.'" RESET timezone');
    }
};
