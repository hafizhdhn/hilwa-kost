<?php

namespace App\Filament\Resources\Penghuni\Schemas;

use App\Filament\Support\Unggah;
use App\Models\Vehicle;
use App\Support\NomorWa;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;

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

    /** FR-66: kendaraan bisa lebih dari satu. Nomor polisi yang sama dengan penghuni lain hanya diberi peringatan. */
    public static function kendaraan(?int $tenantId = null): Repeater
    {
        return Repeater::make('kendaraan')->label('Kendaraan')->defaultItems(0)->maxItems(10)->reorderable(false)->columnSpanFull()
            ->columns(['default' => 1, 'sm' => 6])
            ->itemNumbers()->itemLabel('Kendaraan')
            ->addActionLabel('Tambah kendaraan')
            ->schema([
                Hidden::make('id'),
                Select::make('jenis')->label('Jenis')->required()->options(Vehicle::JENIS)->default('motor')->native(false)->selectablePlaceholder(false)->live()->columnSpan(['sm' => 3]),
                TextInput::make('nomor_polisi')->label('Nomor polisi')->maxLength(15)->placeholder('B 1234 XYZ')->autocomplete('off')->columnSpan(['sm' => 3])
                    ->required(fn (Get $get) => in_array($get('jenis'), Vehicle::WAJIB_NOPOL, true))
                    ->live(onBlur: true)->afterStateUpdated(fn ($state, Set $set) => $set('nomor_polisi', Vehicle::rapikanNopol($state)))
                    ->hint(fn ($state) => ($n = Vehicle::pemilikLain($state, $tenantId))->isNotEmpty() ? 'Sudah tercatat atas nama '.$n->implode(', ').'. Periksa lagi.' : null)->hintColor('warning'),
                TextInput::make('merek_tipe')->label('Merek dan tipe')->maxLength(60)->placeholder('Honda Beat')->columnSpan(['sm' => 2])
                    ->required(fn (Get $get) => in_array($get('jenis'), Vehicle::WAJIB_NOPOL, true)),
                TextInput::make('warna')->label('Warna')->maxLength(30)->columnSpan(['sm' => 2]),
                TextInput::make('catatan')->label('Catatan')->maxLength(255)->placeholder('Opsional')->columnSpan(['sm' => 2]),
            ]);
    }

    /** @return list<Component|Field> */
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
                ->helperText(new HtmlString('Wajib (UU PDP). <a href="/formulir-persetujuan" target="_blank" class="font-semibold text-primary-700 underline">Cetak formulir persetujuan</a>')),
        ];
    }
}
