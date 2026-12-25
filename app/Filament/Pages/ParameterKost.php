<?php

namespace App\Filament\Pages;

use App\Filament\Support\AksiSewa;
use App\Filament\Support\Jalankan;
use App\Services\ParameterService;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Html;
use Filament\Support\Icons\Heroicon;

/** P31 Parameter Kost: aturan yang dipakai di seluruh sistem (FR-68, BR-43). */
class ParameterKost extends Page
{
    protected string $view = 'filament.sistem.parameter';

    protected static ?string $slug = 'parameter-kost';

    protected static ?string $title = 'Parameter Kost';

    protected static ?string $navigationLabel = 'Parameter Kost';

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?int $navigationSort = 4;

    public const IKON = [
        'Sewa dan tagihan' => 'heroicon-o-receipt-percent', 'Akun penghuni' => 'heroicon-o-lock-closed',
        'Deposit sewa' => 'heroicon-o-banknotes', 'Dokumen penghuni' => 'heroicon-o-document-text',
        'Pengingat jatuh tempo' => 'heroicon-o-clock',
    ];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isPengurus();
    }

    public function getSubheading(): ?string
    {
        return 'Aturan yang dipakai di seluruh sistem. Setiap perubahan tercatat.';
    }

    public function ubahAction(): Action
    {
        $d = fn (array $a) => ParameterService::DAFTAR[$a['kunci'] ?? ''] ?? abort(404);
        $pengingat = fn (array $a) => ($d($a)['jenis'] ?? 'angka') === 'pengingat';

        return Action::make('ubah')->iconButton()->icon('heroicon-o-pencil-square')->color('gray')->label(fn (array $arguments) => 'Ubah '.$d($arguments)['label'])
            ->extraAttributes(['class' => 'hk-tombol-bulat'])
            ->authorize(fn () => auth()->user()?->isPengurus())
            ->modalHeading('Ubah Parameter')
            ->modalDescription(fn (array $arguments) => $d($arguments)['kelompok'].', '.$d($arguments)['label'])
            ->modalWidth('lg')->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (array $arguments) => $pengingat($arguments)
                ? ['pilihan' => array_map(strval(...), ParameterService::ambil($arguments['kunci']))]
                : ['nilai' => ParameterService::ambil($arguments['kunci'])])
            ->schema(fn (array $arguments) => [
                Html::make(AksiSewa::daftar(['Nilai sekarang' => ParameterService::teks($arguments['kunci'], ParameterService::ambil($arguments['kunci']))])),
                $pengingat($arguments)
                    ? CheckboxList::make('pilihan')->label('Kirim pengingat')->required()->columns(['default' => 2, 'sm' => 4])
                        ->options(self::opsiPengingat($arguments['kunci']))->maxItems($d($arguments)['pilihan_maks'])
                        ->helperText(ParameterService::batasTeks($arguments['kunci']))
                    : TextInput::make('nilai')->label('Nilai baru')->required()->integer()->minValue($d($arguments)['min'])->maxValue($d($arguments)['maks'])
                        ->suffix($d($arguments)['satuan'] === 'persen' ? '%' : $d($arguments)['satuan'])
                        ->helperText(ParameterService::batasTeks($arguments['kunci'])),
                TextInput::make('alasan')->label('Alasan')->maxLength(200)->placeholder('Opsional'),
                Callout::make($d($arguments)['berlaku'])->description($d($arguments)['penjelasan'])->info(),
            ])
            ->action(function (array $data, array $arguments) {
                Jalankan::aman(fn () => app(ParameterService::class)->ubah($arguments['kunci'], $data['pilihan'] ?? $data['nilai'] ?? null, $data['alasan'] ?? null, auth()->user()));
                Notification::make()->title('Parameter disimpan')->success()->send();
            });
    }

    /** @return array<string, string> */
    private static function opsiPengingat(string $kunci): array
    {
        $d = ParameterService::DAFTAR[$kunci];
        $opsi = isset($d['sebulan']) ? [ParameterService::SEBULAN => ParameterService::labelPilihan(ParameterService::SEBULAN)] : [];
        foreach (range($d['maks'], $d['min']) as $h) {
            $opsi[(string) $h] = ParameterService::labelPilihan($h);
        }

        return $opsi;
    }

    protected function getViewData(): array
    {
        return ['kelompok' => app(ParameterService::class)->semua()];
    }
}
