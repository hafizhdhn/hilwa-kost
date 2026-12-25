<?php

namespace App\Filament\Support;

use App\Exceptions\KonflikException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;

/** Menjalankan layanan dari tombol di panel. Penolakan aturan tampil sebagai pesan, dan isian di jendela tidak hilang. */
final class Jalankan
{
    public static function aman(Closure $kerja): mixed
    {
        try {
            return $kerja();
        } catch (KonflikException $e) {
            $pesan = $e->getMessage();
        } catch (ValidationException $e) {
            $pesan = collect($e->errors())->flatten()->implode(' ');
        }
        Notification::make()->title('Belum bisa disimpan')->body($pesan)->danger()->send();

        throw new Halt;
    }
}
