<?php

namespace App\Filament\Resources\Kamar\Pages;

use App\Filament\Resources\Kamar\KamarResource;
use App\Filament\Support\AksiSewa;
use App\Models\Bill;
use App\Models\Occupancy;
use App\Support\Halaman;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\WithPagination;

/** P03 Detail kamar. */
class LihatKamar extends ViewRecord
{
    use WithPagination;

    protected static string $resource = KamarResource::class;

    protected string $view = 'filament.halaman.lihat-kamar';

    public function getTitle(): string|Htmlable
    {
        return $this->record->namaLengkap();
    }

    public function getSubheading(): ?string
    {
        $u = $this->record;

        return implode(', ', array_filter([$u->property->nama, $u->lantai !== null ? 'Lantai '.$u->lantai : null, 'tipe '.$u->type->nama]));
    }

    protected function getHeaderActions(): array
    {
        return [
            KamarResource::aksiPerbaikan()->record($this->record)->outlined()->color('gray'),
            EditAction::make()->label('Ubah kamar')->outlined()->color('gray'),
            Action::make('bayar')->label('Catat pembayaran')->icon(Heroicon::OutlinedPlus)
                ->url(fn () => ($b = $this->record->activeLease?->bills()->whereIn('status', Bill::BELUM_LUNAS)->orderBy('jatuh_tempo')->first()) ? '/pengurus/tagihan?bayar='.$b->kode : null)
                ->visible(fn () => $this->record->activeLease?->bills()->whereIn('status', Bill::BELUM_LUNAS)->exists() ?? false),
        ];
    }

    public function ubahHargaAction(): Action
    {
        return AksiSewa::ubahHarga('ubahHarga', $this->record->activeLease);
    }

    public function statusAcAction(): Action
    {
        return AksiSewa::statusAc('statusAc', $this->record);
    }

    public function tokenAction(): Action
    {
        return AksiSewa::token('token', $this->record);
    }

    public function tambahAcAction(): Action
    {
        return AksiSewa::tambahAc('tambahAc', $this->record->activeLease)->link()->outlined(false)->color('primary');
    }

    protected function getViewData(): array
    {
        $u = $this->record->refresh()->load(['property', 'type.riwayatHarga', 'facilities', 'activeLease.penanggungJawab', 'activeLease.deposits.leaseService.service', 'activeOccupancies.tenant']);
        $lease = $u->activeLease;
        $tagihan = $lease ? $lease->bills()->whereIn('status', Bill::BELUM_LUNAS)->reorder()->orderBy('jatuh_tempo')->orderBy('cicilan_ke')->get() : collect();
        $berjalan = $lease ? ($tagihan->first(fn (Bill $b) => ! $b->isTerlambat()) ?? $tagihan->last() ?? $lease->bills()->where('status', 'lunas')->reorder()->orderByDesc('jatuh_tempo')->first()) : null;

        return [
            'u' => $u,
            'lease' => $lease,
            'deposit' => $lease?->deposits->firstWhere('lease_service_id', null),
            'depositAc' => $lease?->deposits->first(fn ($d) => $d->lease_service_id !== null),
            'sewaAc' => $u->sewaAcAktif(),
            'bisaTambahAc' => $lease && AksiSewa::bisaTambahAc($lease),
            'berjalan' => $berjalan,
            'tunggakan' => $tagihan->filter(fn (Bill $b) => $b->isTerlambat()),
            'riwayat' => Halaman::bagi(Occupancy::query()->with('tenant')->where('unit_id', $u->id)->orderByDesc('mulai')->orderByDesc('id'), 'riwayat'),
            'foto' => KamarResource::urlFoto($u->foto_path),
        ];
    }
}
