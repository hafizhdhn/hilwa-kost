<?php

namespace App\Filament\Resources\Penghuni\Pages;

use App\Filament\Resources\Penghuni\PenghuniResource;
use App\Filament\Resources\Penghuni\Schemas\DataDiri;
use App\Filament\Support\Unggah;
use App\Models\Tenant;
use App\Services\FileVault;
use App\Support\Format;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class UbahPenghuni extends EditRecord
{
    protected static string $resource = PenghuniResource::class;

    protected static ?string $title = 'Ubah data penghuni';

    public function form(Schema $schema): Schema
    {
        return $schema->components([Section::make('Data diri')->columns(2)->schema(DataDiri::komponen(ubah: true))]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['nik'] = $this->record->nik;
        $data['no_kk'] = $this->record->no_kk;
        $data['no_hp'] = $this->record->no_hp ? Format::hpLokal($this->record->no_hp) : null;
        $data['alamat_asal'] = $this->record->alamat_asal;
        $data['kontak_darurat'] = $this->record->kontak_darurat ?? [];

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $nik = preg_replace('/\D+/', '', (string) ($data['nik'] ?? ''));
        $lain = Tenant::query()->where('nik_hash', Tenant::hashNik($nik))->whereKeyNot($this->record->id)->first();
        if ($lain) {
            throw ValidationException::withMessages(['data.nik' => 'NIK ini sudah dipakai '.$lain->nama.'.']);
        }
        $data['nik'] = $nik;
        if ($baru = Unggah::simpanSatu($data['foto_baru'] ?? null, 'foto')) {
            if ($this->record->foto_path) {
                app(FileVault::class)->hapus($this->record->foto_path);
            }
            $data['foto_path'] = $baru;
        }
        unset($data['foto_baru']);

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
