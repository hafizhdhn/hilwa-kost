<?php

namespace App\Filament\Support;

use App\Models\AccountLink;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AkunPenghuniService;
use App\Services\Audit;
use App\Services\ParameterService;
use App\Support\Format;
use App\Support\NomorWa;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Html;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/**
 * Tombol akun Penghuni (FR-57 sampai FR-59), dipakai P26 dan P07.
 * $akun atau $penghuni berupa closure supaya selalu memakai data terbaru.
 */
final class AksiAkun
{
    private const PENJELASAN = '<dl class="grid gap-3 text-sm"><div class="flex justify-between gap-6"><dt class="text-gray-500">Peran</dt><dd class="text-right font-semibold">Penghuni</dd></div>'
        .'<div class="flex justify-between gap-6"><dt class="shrink-0 text-gray-500">Bisa dilihat</dt><dd class="text-right font-semibold">Tagihan dan tanggal pembayaran sendiri</dd></div>'
        .'<div class="flex justify-between gap-6"><dt class="shrink-0 text-gray-500">Tidak bisa dilihat</dt><dd class="text-right font-semibold">Data penghuni lain, kendaraan, nomor token listrik, dan laporan</dd></div></dl>';

    public static function buat(string $nama, ?Closure $penghuni = null): Action
    {
        return Action::make($nama)->label('Buat akun penghuni')
            ->authorize(fn () => auth()->user()?->isPengurus())
            ->modalHeading('Buat Akun Penghuni')->modalWidth('lg')->modalSubmitActionLabel('Buat dan lihat undangan')
            ->modalDescription('Penghuni membuat kata sandinya sendiri lewat tautan undangan.')
            ->schema(fn () => [
                Select::make('tenant_id')->label('Penghuni')->required()->searchable()->native(false)->live()
                    ->visible($penghuni === null)
                    ->options(fn () => Tenant::query()->aktif()->whereDoesntHave('user')->with('activeOccupancy.unit.property')->orderBy('nama')->get()
                        ->mapWithKeys(fn (Tenant $t) => [$t->id => $t->nama.', '.$t->activeOccupancy->unit->namaLengkap()])->all())
                    ->helperText('Hanya penghuni yang masih tinggal dan belum punya akun.'),
                Html::make(function ($get) use ($penghuni) {
                    $t = $penghuni ? $penghuni() : Tenant::query()->find($get('tenant_id'));
                    $hp = $t ? '<p class="mb-4 rounded-xl bg-gray-100 p-4 text-sm"><span class="block text-gray-500">Nomor HP untuk masuk</span><span class="font-semibold">'
                        .e(NomorWa::valid($t->no_hp) ? Format::hpLokal($t->no_hp) : 'Belum ada nomor HP yang benar. Perbaiki dulu di data penghuni.').'</span></p>' : '';

                    return new HtmlString($hp.self::PENJELASAN);
                }),
            ])
            ->action(function (array $data, $livewire) use ($penghuni) {
                $t = $penghuni ? $penghuni() : Tenant::query()->findOrFail($data['tenant_id']);
                $hasil = Jalankan::aman(fn () => app(AkunPenghuniService::class)->buat($t, auth()->user()));
                self::tampilkan($livewire, $hasil['user'], $hasil['tautan'], AccountLink::UNDANGAN, 'Akun Sudah Dibuat');
            });
    }

    public static function kirimUlang(string $nama, ?Closure $akun = null): Action
    {
        return self::dasar($nama, 'Kirim ulang undangan', $akun, 'menunggu')->icon(Heroicon::OutlinedPaperAirplane)
            ->modalHeading('Buat undangan baru?')
            ->modalDescription(fn () => 'Tautan lama langsung mati. Tautan baru berlaku '.ParameterService::ambil(ParameterService::UNDANGAN).' jam dan hanya bisa dipakai sekali.')
            ->modalSubmitActionLabel('Buat undangan')
            ->action(function (mixed $record, $livewire) use ($akun) {
                $u = self::akun($record, $akun);
                $tautan = Jalankan::aman(fn () => app(AkunPenghuniService::class)->kirimUlang($u, auth()->user()));
                self::tampilkan($livewire, $u, $tautan, AccountLink::UNDANGAN, 'Undangan Baru');
            });
    }

    public static function aturUlang(string $nama, ?Closure $akun = null): Action
    {
        return self::dasar($nama, 'Atur ulang kata sandi', $akun, 'aktif')->icon(Heroicon::OutlinedLockClosed)
            ->modalHeading('Buat tautan atur ulang kata sandi?')
            ->modalDescription(fn () => 'Tautan berlaku '.ParameterService::ambil(ParameterService::RESET).' menit dan dikirim lewat WhatsApp. Kata sandi lama tetap berlaku sampai diganti.')
            ->modalSubmitActionLabel('Buat tautan')
            ->action(function (mixed $record, $livewire) use ($akun) {
                $u = self::akun($record, $akun);
                $tautan = Jalankan::aman(fn () => app(AkunPenghuniService::class)->aturUlang($u, auth()->user()));
                self::tampilkan($livewire, $u, $tautan, AccountLink::RESET, 'Tautan Atur Ulang');
            });
    }

    public static function nonaktifkan(string $nama, ?Closure $akun = null): Action
    {
        return self::dasar($nama, 'Nonaktifkan akun', $akun, 'aktif', 'menunggu')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
            ->modalHeading('Nonaktifkan Akun')
            ->modalDescription('Akun langsung keluar dari semua perangkat dan tidak bisa masuk. Data tagihannya tetap tersimpan, dan akun bisa diaktifkan lagi.')
            ->schema([Textarea::make('alasan')->label('Alasan')->required()->rows(2)->maxLength(255)])
            ->modalSubmitActionLabel('Nonaktifkan')
            ->action(function (mixed $record, array $data) use ($akun) {
                $u = self::akun($record, $akun);
                Jalankan::aman(fn () => app(AkunPenghuniService::class)->nonaktifkan($u, $data['alasan'], auth()->user()));
                Notification::make()->title('Akun '.$u->nama.' dinonaktifkan')->success()->send();
            });
    }

    public static function aktifkan(string $nama, ?Closure $akun = null): Action
    {
        return self::dasar($nama, 'Aktifkan lagi', $akun, 'nonaktif')->icon(Heroicon::OutlinedArrowPath)
            ->modalHeading('Aktifkan lagi akun ini?')->modalDescription('Hanya untuk penghuni yang masih tinggal. Kata sandi lamanya tetap berlaku.')
            ->modalSubmitActionLabel('Aktifkan')
            ->action(function (mixed $record, $livewire) use ($akun) {
                $u = self::akun($record, $akun);
                $tautan = Jalankan::aman(fn () => app(AkunPenghuniService::class)->aktifkan($u, auth()->user()));
                if ($tautan) {
                    self::tampilkan($livewire, $u, $tautan, AccountLink::UNDANGAN, 'Undangan Baru');

                    return;
                }
                Notification::make()->title('Akun '.$u->nama.' aktif lagi')->success()->send();
            });
    }

    public static function keluarkan(string $nama, ?Closure $akun = null): Action
    {
        return self::dasar($nama, 'Keluarkan dari semua perangkat', $akun, 'aktif')->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->modalHeading('Keluarkan dari semua perangkat?')->modalDescription('Semua sesi akun ini ditutup. Pemiliknya perlu masuk lagi dengan kata sandi.')
            ->modalSubmitActionLabel('Keluarkan')
            ->action(function (mixed $record) use ($akun) {
                $u = self::akun($record, $akun);
                AkunPenghuniService::akhiriSesi($u);
                Audit::catat('keamanan', 'Dikeluarkan dari semua perangkat', $u, [], auth()->user());
                Notification::make()->success()->title($u->nama.' sudah dikeluarkan dari semua perangkat')->send();
            });
    }

    /** Jendela berisi tautan yang hanya tampil sekali. Halaman pemakai memasang trait TautanAkun. */
    public static function tampilkan(object $livewire, User $u, string $tautan, string $jenis, string $judul): void
    {
        $livewire->replaceMountedAction('tautanAkun', ['akun' => $u->id, 'tautan' => $tautan, 'jenis' => $jenis, 'judul' => $judul]);
    }

    private static function akun(mixed $record, ?Closure $akun): User
    {
        $u = $akun ? $akun() : $record;
        abort_unless($u instanceof User && $u->isPenghuni(), 404);

        return $u;
    }

    private static function dasar(string $nama, string $label, ?Closure $akun, string ...$status): Action
    {
        return Action::make($nama)->label($label)->color('gray')
            ->authorize(fn () => auth()->user()?->isPengurus())
            ->visible(fn (mixed $record = null) => ($u = $akun ? $akun() : $record) && $u->isPenghuni() && in_array($u->statusAkun(), $status, true))
            ->requiresConfirmation();
    }
}
