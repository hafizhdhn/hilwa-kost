<?php

namespace App\Filament\Support;

use App\Models\Deposit;
use App\Models\Payment;
use App\Models\User;
use App\Services\DepositService;
use App\Support\Format;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Centang "Sudah dikembalikan" per deposit (FR-73). Dipakai saat penghuni keluar (P09) dan sesudahnya (P10). */
final class FormDeposit
{
    /**
     * @param  Collection<int, Deposit>  $daftar  deposit yang uangnya sudah diterima dan belum kembali
     * @return list<Component>
     */
    public static function kolom(Collection $daftar): array
    {
        $kartu = $daftar->map(function (Deposit $d) {
            $total = $d->terkumpul();
            $p = 'deposit.'.$d->id.'.';
            $aktif = fn (Get $get) => (bool) $get($p.'kembali');

            return Section::make($d->nama().', '.Format::rupiah($total))->compact()->schema([
                Checkbox::make($p.'kembali')->label('Sudah dikembalikan')->live()
                    ->helperText(fn (Get $get) => $aktif($get) ? null : 'Belum dikembalikan. Muncul di Perlu tindakan sampai dicentang.'),
                Grid::make(['default' => 1, 'sm' => 3])->visible($aktif)->schema([
                    TextInput::make($p.'dikembalikan')->label('Dikembalikan')->required()->numeric()->prefix('Rp')->minValue(0)->maxValue($total)->default($total)
                        ->live(onBlur: true)->afterStateUpdated(fn ($state, Set $set) => $set($p.'potongan', max(0, $total - (int) $state))),
                    TextInput::make($p.'potongan')->label('Potongan')->numeric()->prefix('Rp')->minValue(0)->maxValue($total)->default(0)
                        ->live(onBlur: true)->afterStateUpdated(fn ($state, Set $set) => $set($p.'dikembalikan', max(0, $total - (int) $state))),
                    DatePicker::make($p.'tanggal')->label('Tanggal kembali')->required()->native(false)->displayFormat('j M Y')->default(now('Asia/Jakarta')->toDateString())->maxDate(now('Asia/Jakarta')->toDateString()),
                    TextInput::make($p.'alasan_potongan')->label('Alasan potongan')->maxLength(200)->columnSpanFull()
                        ->visible(fn (Get $get) => (int) $get($p.'potongan') > 0)->required(fn (Get $get) => (int) $get($p.'potongan') > 0),
                    Select::make($p.'metode')->label('Cara pengembalian')->options(Payment::METODE)->default('tunai')->native(false)->selectablePlaceholder(false)->columnSpanFull(),
                    Unggah::field($p.'bukti', 'Bukti pengembalian', banyak: true)->columnSpanFull(),
                ]),
            ]);
        })->values()->all();

        return $kartu ? [Text::make('Pengembalian deposit')->weight('bold'), ...$kartu] : [];
    }

    /**
     * Mencatat deposit yang dicentang. Mengembalikan jumlah deposit yang dicatat.
     *
     * @param  Collection<int, Deposit>  $boleh
     */
    public static function simpan(Collection $boleh, array $data, ?User $oleh): int
    {
        return Jalankan::aman(fn () => DB::transaction(function () use ($boleh, $data, $oleh) {
            $n = 0;
            foreach (self::tercentang($data) as $id => $d) {
                $deposit = $boleh->firstWhere('id', $id);
                abort_unless($deposit, 404);
                app(DepositService::class)->kembalikan($deposit, $d, $d['bukti'], $oleh);
                $n++;
            }

            return $n;
        }));
    }

    /** @return array<int, array<string, mixed>> */
    public static function tercentang(array $data): array
    {
        return collect($data['deposit'] ?? [])->filter(fn ($d) => ! empty($d['kembali']))
            ->map(fn ($d) => ['potongan' => (int) ($d['potongan'] ?? 0), 'dikembalikan' => (int) ($d['dikembalikan'] ?? 0), 'tanggal' => $d['tanggal'],
                'alasan_potongan' => (int) ($d['potongan'] ?? 0) > 0 ? ($d['alasan_potongan'] ?? null) : null, 'metode' => $d['metode'] ?? 'tunai',
                'bukti' => array_values(array_filter((array) ($d['bukti'] ?? [])))])->all();
    }
}
