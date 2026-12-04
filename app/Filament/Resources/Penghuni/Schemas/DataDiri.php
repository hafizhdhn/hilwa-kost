<?php

namespace App\Filament\Resources\Penghuni\Schemas;

use App\Filament\Support\Unggah;
use App\Support\NomorWa;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;

/** Kolom data diri penghuni (P06 langkah 1 dan ubah data). */
final class DataDiri
{
    public static function aturanWa(): \Closure
    {
        return fn () => function (string $attr, $value, $fail) {
            if (filled($value) && ! NomorWa::valid($value)) {
                $fail('Nomor HP tidak valid. Pakai format 08xx atau 628xx.');
            }
        };
    }

    /** @return list<\Filament\Schemas\Components\Component|\Filament\Forms\Components\Field> */
    public static function komponen(bool $ubah = false): array
    {
        return [
            TextInput::make('nama')->label('Nama lengkap')->required()->maxLength(100),
            TextInput::make('nik')->label('NIK')->required()->length(16)->regex('/^\d{16}$/')->inputMode('numeric')
                ->validationMessages(['regex' => 'NIK harus 16 digit angka.', 'size' => 'NIK harus 16 digit angka.'])
                ->live(onBlur: true)->autocomplete('off'),
            TextInput::make('no_kk')->label('No. KK')->maxLength(16)->regex('/^\d{16}$/')->inputMode('numeric')
                ->validationMessages(['regex' => 'No. KK harus 16 digit angka.'])->autocomplete('off'),
            TextInput::make('no_hp')->label('No. HP / WhatsApp')->required()->tel()->maxLength(20)->rule(self::aturanWa()),
            TextInput::make('tempat_lahir')->label('Tempat lahir')->maxLength(60),
            DatePicker::make('tanggal_lahir')->label('Tanggal lahir')->native(false)->displayFormat('j M Y')->maxDate(now()),
            Radio::make('jenis_kelamin')->label('Jenis kelamin')->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])->inline(),
            TextInput::make('pekerjaan')->label('Pekerjaan')->maxLength(60),
            Textarea::make('alamat_asal')->label('Alamat asal')->rows(2)->maxLength(500)->columnSpanFull(),
            Fieldset::make('Kontak darurat')->columns(3)->columnSpanFull()->schema([
                TextInput::make('kontak_darurat.nama')->label('Nama')->maxLength(100),
                TextInput::make('kontak_darurat.hubungan')->label('Hubungan')->maxLength(40)->placeholder('Orang tua, saudara'),
                TextInput::make('kontak_darurat.no_hp')->label('No. HP')->tel()->maxLength(20)->rule(self::aturanWa()),
            ]),
            Unggah::field('foto_baru', $ubah ? 'Ganti foto penghuni' : 'Foto penghuni', hanyaGambar: true)->image()->avatar()->columnSpanFull(),
            DatePicker::make('persetujuan_at')->label('Tanggal persetujuan penyimpanan data')->required()->native(false)->displayFormat('j M Y')
                ->default(now('Asia/Jakarta'))->maxDate(now('Asia/Jakarta'))
                ->helperText(new \Illuminate\Support\HtmlString('Wajib (UU PDP). <a href="/formulir-persetujuan" target="_blank" class="font-semibold text-primary-700 underline">Cetak formulir persetujuan</a>')),
        ];
    }
}
