<?php

namespace App\Filament\Support;

use App\Models\Lease;
use App\Models\Service;
use App\Models\Unit;
use App\Models\UnitType;
use App\Services\BillingService;
use App\Services\HargaService;
use App\Services\LayananService;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;

/** Jendela yang dipakai halaman kamar (P03) dan halaman penghuni (P07). */
final class AksiSewa
{
    /** FR-67, BR-42: 11 atau 12 angka. Nomor yang sama di kamar lain hanya diberi peringatan. */
    public static function kolomToken(?int $unitId = null): TextInput
    {
        return TextInput::make('nomor_token_listrik')->label('Nomor token listrik')->inputMode('numeric')->maxLength(20)->autocomplete('off')
            ->live(onBlur: true)
            ->formatStateUsing(fn ($state) => $state ? implode(' ', str_split((string) $state, 4)) : null)
            ->dehydrateStateUsing(fn ($state) => preg_replace('/[\s.\-]+/', '', (string) $state) ?: null)
            ->rule(fn () => function (string $attr, $value, $fail) {
                if (filled($value) && ! preg_match('/^\d{11,12}$/', (string) preg_replace('/[\s.\-]+/', '', (string) $value))) {
                    $fail('Nomor token listrik harus 11 atau 12 angka.');
                }
            })
            ->helperText('11 atau 12 angka di meteran. Boleh dikosongkan dan diisi nanti.')
            ->hint(function ($state) use ($unitId) {
                $n = preg_replace('/\D+/', '', (string) $state);
                $lain = $n ? Unit::query()->with('property')->where('nomor_token_listrik', $n)->when($unitId, fn ($q) => $q->whereKeyNot($unitId))->first() : null;

                return $lain ? 'Sudah dipakai '.$lain->namaLengkap().'. Periksa lagi.' : null;
            })->hintColor('warning');
    }

    public static function token(string $nama, Unit $unit): Action
    {
        return self::tombolUbah($nama, 'Ubah nomor token')
            ->authorize('update', $unit)
            ->modalHeading('Ubah Nomor Token')
            ->modalDescription($unit->namaLengkap().', '.$unit->property->nama)
            ->modalWidth('lg')->modalSubmitActionLabel('Simpan nomor')
            ->fillForm(['nomor_token_listrik' => $unit->nomor_token_listrik])
            ->schema([
                self::kolomToken($unit->id),
                Text::make('Nomor lama dan baru tercatat di log aktivitas.'),
            ])
            ->action(function (array $data) use ($unit) {
                $unit->update(['nomor_token_listrik' => $data['nomor_token_listrik'] ?? null]);
                Notification::make()->title('Nomor token listrik disimpan')->success()->send();
            });
    }

    /** FR-76: harga kamar mengikuti status AC. */
    public static function statusAc(string $nama, Unit $unit): Action
    {
        return self::tombolUbah($nama, 'Ubah status AC')
            ->authorize('update', $unit)
            ->modalHeading('Ubah Status AC')
            ->modalDescription(function () use ($unit) {
                $pj = $unit->activeLease?->penanggungJawab?->nama;

                return $unit->namaLengkap().($pj ? ', '.$pj : '');
            })
            ->modalWidth('lg')
            ->fillForm(fn () => ['status_ac' => $unit->status_ac])
            ->schema(fn () => $unit->sewaAcAktif()
                ? [Callout::make('Penghuni masih menyewa AC')->description('Status AC bisa diubah setelah sewanya selesai. AC sewaan tetap terpasang di kamar saat penghuni keluar.')->warning()]
                : [
                    Radio::make('status_ac')->label('Status AC')->required()->options(Unit::STATUS_AC)->descriptions(self::keteranganAc($unit)),
                    Callout::make('Harga berubah mulai tagihan berikutnya')->description('Tagihan yang sudah dibuat tidak berubah. Status AC bisa diubah lagi kapan saja.')->info(),
                ])
            ->modalSubmitAction(fn () => $unit->sewaAcAktif() ? false : null)
            ->action(function (array $data) use ($unit) {
                Jalankan::aman(fn () => app(HargaService::class)->ubahStatusAc($unit, $data['status_ac'], auth()->user()));
                Notification::make()->title('Status AC disimpan')->success()->send();
            });
    }

    /** @return array<string, string> */
    public static function keteranganAc(?Unit $unit = null): array
    {
        $hari = CarbonImmutable::today('Asia/Jakarta');
        $bawaan = UnitType::sistem(UnitType::AC_BAWAAN);
        $biasa = $unit && $unit->type->kunci_sistem !== UnitType::AC_BAWAAN ? $unit->type : UnitType::sistem(UnitType::NON_AC);
        $harga = Format::rupiah($unit?->harga_khusus ?? $biasa->hargaPada($hari));
        $sendiri = $unit?->harga_khusus ?? $bawaan->hargaPada($hari);
        $berdua = $unit?->harga_khusus ?? $bawaan->hargaPada($hari, 2);
        $sewa = Format::rupiah(Service::sistem(Service::SEWA_AC)->biayaPada($hari)['biaya_periode']);

        return [
            'tanpa' => $harga.' per bulan',
            'bawaan' => $sendiri === $berdua ? Format::rupiah($sendiri).' per bulan' : Format::rupiah($sendiri).' sendiri, '.Format::rupiah($berdua).' berdua',
            'sewaan' => $harga.' ditambah sewa AC '.$sewa.' per bulan untuk penghuni berikutnya',
            'penghuni' => $harga.' per bulan, tanpa biaya tambahan',
        ];
    }

    /** FR-74: harga khusus untuk satu sewa, mulai dari periode yang tagihannya belum dibuat. */
    public static function ubahHarga(string $nama, Lease $lease): Action
    {
        $satuan = $lease->unit->property->labelHarga();
        $pilihan = fn () => collect(app(HargaService::class)->pilihanMulaiHarga($lease))
            ->mapWithKeys(fn (CarbonImmutable $p) => [$p->toDateString() => 'Tagihan '.($lease->isTahunan() ? Format::tanggal($p) : Format::bulanTahun($p))])->all();

        return self::tombolUbah($nama, 'Ubah harga sewa')
            ->authorize('update', $lease->unit)
            ->modalHeading('Ubah Harga Sewa')
            ->modalDescription($lease->penanggungJawab->nama.', '.$lease->unit->namaLengkap())
            ->modalWidth('lg')->modalSubmitActionLabel('Simpan harga')
            ->schema([
                Html::make(fn () => self::daftar([
                    'Harga sewa sekarang' => Format::rupiah($lease->hargaSekarang()).' '.$satuan,
                    'Harga kamar' => Format::rupiah($lease->unit->hargaPada(null, $lease->jumlahOrang())).' '.$satuan,
                ])),
                Grid::make(2)->schema([
                    TextInput::make('harga')->label('Harga sewa baru')->required()->numeric()->minValue(1)->maxValue(HargaService::MAKS_HARGA)->prefix('Rp'),
                    Select::make('mulai')->label('Berlaku mulai')->required()->native(false)->selectablePlaceholder(false)->options($pilihan)->default(fn () => array_key_first($pilihan())),
                ]),
                TextInput::make('alasan')->label('Alasan')->maxLength(200)->placeholder('Opsional'),
                Callout::make('Tagihan yang sudah dibuat tidak berubah')
                    ->description('Harga ini menjadi harga khusus '.explode(' ', $lease->penanggungJawab->nama)[0].', jadi tidak ikut berubah saat harga kamar diubah. Isi sama dengan harga kamar supaya ikut lagi.')->info(),
            ])
            ->action(function (array $data) use ($lease) {
                Jalankan::aman(fn () => app(HargaService::class)->ubahHargaSewa($lease, (int) $data['harga'], CarbonImmutable::parse($data['mulai'], 'Asia/Jakarta'), $data['alasan'] ?? null, auth()->user()));
                Notification::make()->title('Harga sewa disimpan')->success()->send();
            });
    }

    public static function bisaTambahAc(?Lease $lease): bool
    {
        return $lease && ! $lease->isTahunan() && $lease->unit->status_ac !== 'bawaan' && $lease->unit->status_ac !== 'penghuni'
            && ! $lease->leaseServices()->aktif()->whereHas('service', fn ($q) => $q->where('kunci_sistem', Service::SEWA_AC))->exists();
    }

    /** FR-71: sewa AC untuk penghuni yang sudah tinggal. */
    public static function tambahAc(string $nama, Lease $lease): Action
    {
        return self::tambahLayanan($nama, $lease, fn () => Service::sistem(Service::SEWA_AC))
            ->label('Tambah sewa AC')->modalHeading('Tambah Sewa AC')->modalSubmitActionLabel('Tambah sewa AC');
    }

    /** @return array<int, string> Layanan selain AC yang belum dipakai sewa ini. */
    public static function opsiLayanan(?Lease $lease): array
    {
        return ! $lease ? [] : Service::query()->aktif()->whereNull('kunci_sistem')->where('jenis_properti', $lease->unit->property->jenis)
            ->whereNotIn('id', $lease->leaseServices()->aktif()->select('service_id'))->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /** Layanan tambahan masuk mulai periode yang tagihannya belum dibuat. */
    public static function tambahLayanan(string $nama, Lease $lease, ?Closure $tetap = null): Action
    {
        $pilihan = fn () => collect(app(BillingService::class)->periodeBelumDitagih($lease))
            ->mapWithKeys(fn (CarbonImmutable $p) => [$p->toDateString() => 'Tagihan '.($lease->isTahunan() ? Format::tanggal($p) : Format::bulanTahun($p))])->all();
        $ambil = fn (mixed $id) => $tetap ? $tetap() : Service::query()->aktif()->whereNull('kunci_sistem')->find($id);

        return Action::make($nama)->label('Tambah layanan')->outlined()->color('gray')
            ->authorize('update', $lease->unit)
            ->modalHeading('Tambah Layanan')
            ->modalDescription($lease->penanggungJawab->nama.', '.$lease->unit->namaLengkap())
            ->modalWidth('lg')->modalSubmitActionLabel('Tambah layanan')
            ->schema([
                Select::make('service_id')->label('Layanan')->required()->native(false)->live()->options(fn () => self::opsiLayanan($lease))->visible($tetap === null),
                Select::make('mulai')->label('Mulai ditagih')->required()->native(false)->live()->selectablePlaceholder(false)
                    ->options($pilihan)->default(fn () => array_key_first($pilihan())),
                Html::make(function (Get $get) use ($lease, $ambil) {
                    $layanan = $ambil($get('service_id'));
                    if (! $get('mulai') || ! $layanan) {
                        return '';
                    }
                    $mulai = CarbonImmutable::parse($get('mulai'), 'Asia/Jakarta');
                    $terpasang = $layanan->isSewaAc() && $lease->unit->status_ac === 'sewaan';
                    $biaya = $layanan->biayaPada($mulai);
                    $lama = array_map(fn ($k) => ['nama' => $k['nama'], 'jumlah' => $k['jumlah'], 'tetap' => in_array($k['jenis'], ['sewa', 'layanan'], true)], app(BillingService::class)->komponen($lease, $mulai));
                    $pertama = array_values(array_filter([...$lama,
                        ['nama' => $layanan->namaKomponen('layanan'), 'jumlah' => $biaya['biaya_periode'], 'tetap' => true],
                        ['nama' => $layanan->namaKomponen('biaya_awal'), 'jumlah' => $terpasang ? 0 : $biaya['biaya_awal'], 'tetap' => false],
                        ['nama' => $layanan->namaKomponen('deposit'), 'jumlah' => $biaya['deposit'], 'tetap' => false],
                    ], fn ($k) => $k['jumlah'] > 0));
                    $berikutnya = array_sum(array_column(array_filter($pertama, fn ($k) => $k['tetap']), 'jumlah'));

                    return new HtmlString(self::rincian('Tagihan '.($lease->isTahunan() ? Format::tanggal($mulai) : Format::bulanTahun($mulai)), $pertama, array_sum(array_column($pertama, 'jumlah')))
                        .'<p class="mt-3 text-sm text-gray-500">Periode berikutnya '.e(Format::rupiah($berikutnya)).' '.e($lease->unit->property->labelHarga()).'. Biaya diambil dari Master Data.</p>');
                }),
            ])
            ->action(function (array $data) use ($lease, $ambil) {
                $layanan = $ambil($data['service_id'] ?? 0) ?? abort(404);
                Jalankan::aman(fn () => app(LayananService::class)->tambahKeSewaBerjalan($lease, $layanan, CarbonImmutable::parse($data['mulai'], 'Asia/Jakarta'), auth()->user()));
                Notification::make()->title($layanan->nama.' ditambahkan')->success()->send();
            });
    }

    /** @param list<array{nama: string, jumlah: int}> $baris */
    public static function rincian(string $judul, array $baris, int $total, bool $emas = true): string
    {
        $html = '<div class="rounded-xl '.($emas ? 'bg-primary-50' : 'bg-gray-100').' p-4 text-sm"><p class="font-semibold text-gray-950">'.e($judul).'</p><dl class="mt-3 grid gap-2">';
        foreach ($baris as $b) {
            $html .= '<div class="flex justify-between gap-4"><dt class="text-gray-500">'.e($b['nama']).'</dt><dd class="font-semibold tabular-nums">'.e(Format::rupiah($b['jumlah'])).'</dd></div>';
        }

        return $html.'<div class="mt-1 flex items-baseline justify-between gap-4 border-t border-gray-200 pt-3"><dt class="font-semibold">Total tagihan</dt><dd class="text-lg font-bold tabular-nums text-gray-950">'.e(Format::rupiah($total)).'</dd></div></dl></div>';
    }

    /** @param array<string, string> $baris */
    public static function daftar(array $baris): HtmlString
    {
        $html = '<dl class="grid gap-3 text-sm">';
        foreach ($baris as $k => $v) {
            $html .= '<div class="flex justify-between gap-4"><dt class="text-gray-500">'.e($k).'</dt><dd class="text-right font-semibold text-gray-950">'.e($v).'</dd></div>';
        }

        return new HtmlString($html.'</dl>');
    }

    private static function tombolUbah(string $nama, string $label): Action
    {
        return Action::make($nama)->label($label)->iconButton()->icon('heroicon-o-pencil-square')->color('gray')->tooltip($label);
    }
}
