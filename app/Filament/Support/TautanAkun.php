<?php

namespace App\Filament\Support;

use App\Models\AccountLink;
use App\Models\User;
use App\Services\AkunPenghuniService;
use App\Support\NomorWa;
use Filament\Actions\Action;

/** Jendela tautan akun penghuni: pesan siap kirim lewat WhatsApp dan tombol salin (FR-58). */
trait TautanAkun
{
    public function tautanAkunAction(): Action
    {
        return Action::make('tautanAkun')
            ->authorize(fn () => auth()->user()?->isPengurus())
            ->modalHeading(fn (array $arguments) => $arguments['judul'] ?? 'Tautan Akun')
            ->modalDescription(function (array $arguments) {
                $u = User::query()->with('tenant.activeOccupancy.unit.property')->find($arguments['akun'] ?? 0);

                return $u ? implode(', ', array_filter([$u->nama, $u->tenant?->activeOccupancy?->unit->namaLengkap()])) : null;
            })
            ->modalWidth('lg')
            ->modalContent(function (array $arguments) {
                $u = User::query()->with('tenant')->findOrFail($arguments['akun'] ?? 0);
                $pesan = AkunPenghuniService::pesanWa($u, $arguments['tautan'], $arguments['jenis']);

                return view('filament.komponen.tautan-akun', [
                    'pesan' => $pesan, 'tautan' => $arguments['tautan'], 'undangan' => $arguments['jenis'] === AccountLink::UNDANGAN,
                    'wa' => NomorWa::tautan($u->tenant->no_hp, $pesan),
                ]);
            })
            ->modalSubmitAction(false)->modalCancelActionLabel('Selesai')->closeModalByClickingAway(false);
    }
}
