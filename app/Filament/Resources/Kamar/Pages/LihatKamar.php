<?php

namespace App\Filament\Resources\Kamar\Pages;

use App\Filament\Resources\Kamar\KamarResource;
use App\Models\Bill;
use App\Models\Occupancy;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** P03 Detail kamar. */
class LihatKamar extends ViewRecord
{
    protected static string $resource = KamarResource::class;

    protected string $view = 'filament.halaman.lihat-kamar';

    public function getTitle(): string|Htmlable
    {
        return $this->record->namaLengkap();
    }

    public function getSubheading(): ?string
    {
        return $this->record->property->nama;
    }

    protected function getHeaderActions(): array
    {
        return [
            KamarResource::aksiPerbaikan()->record($this->record)->outlined()->color('gray'),
            Action::make('tambahPenghuni')->label('Tambah penghuni')->icon(Heroicon::OutlinedUserPlus)->outlined()->color('gray')
                ->url('/pengurus/penghuni/buat?kamar='.$this->record->id)->visible(! $this->record->perbaikan && $this->record->aktif),
            Action::make('bayar')->label('Catat pembayaran')->icon(Heroicon::OutlinedBanknotes)
                ->url(fn () => ($b = $this->record->activeLease?->bills()->whereIn('status', Bill::BELUM_LUNAS)->orderBy('jatuh_tempo')->first()) ? '/pengurus/tagihan?bayar='.$b->kode : null)
                ->visible(fn () => $this->record->activeLease?->bills()->whereIn('status', Bill::BELUM_LUNAS)->exists() ?? false),
            EditAction::make()->label('Ubah'),
        ];
    }

    protected function getViewData(): array
    {
        $u = $this->record->load(['property', 'activeLease.penanggungJawab', 'activeOccupancies.tenant']);
        $lease = $u->activeLease;

        return [
            'u' => $u,
            'lease' => $lease,
            'tagihan' => $lease ? $lease->bills()->whereIn('status', Bill::BELUM_LUNAS)->orderBy('jatuh_tempo')->get() : collect(),
            'riwayat' => Occupancy::query()->with('tenant')->where('unit_id', $u->id)->orderByDesc('mulai')->limit(20)->get(),
            'foto' => KamarResource::urlFoto($u->foto_path),
        ];
    }
}
