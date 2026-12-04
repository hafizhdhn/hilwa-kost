<?php

namespace App\Filament\Resources\Kategori\Pages;

use App\Filament\Resources\Kategori\KategoriResource;
use App\Filament\Support\TabKeuangan;
use App\Models\Category;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class KelolaKategori extends ManageRecords
{
    use TabKeuangan;

    protected static string $resource = KategoriResource::class;

    protected static ?string $title = 'Kategori';

    public function getSubheading(): ?string
    {
        return 'Kategori yang sudah dipakai tidak bisa dihapus, hanya dinonaktifkan. Kategori sistem terkunci.';
    }

    protected function menuKeuangan(): string
    {
        return 'kategori';
    }

    public function getTabs(): array
    {
        $n = Category::query()->selectRaw('jenis, count(*) as n')->groupBy('jenis')->pluck('n', 'jenis');

        return collect(['pemasukan' => 'Pemasukan', 'pengeluaran' => 'Pengeluaran'])->mapWithKeys(fn ($label, $jenis) => [
            $jenis => Tab::make($label.' ('.($n[$jenis] ?? 0).')')->modifyQueryUsing(fn (Builder $query) => $query->where('jenis', $jenis)),
        ])->all();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'pengeluaran';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Kategori')->icon(Heroicon::OutlinedPlus)->modalHeading('Tambah kategori')->modalWidth('md')
                ->createAnother(false)->modalSubmitActionLabel('Simpan')
                ->schema(fn () => [KategoriResource::fieldNama(fn () => $this->jenisAktif())
                    ->helperText('Kategori '.$this->jenisAktif().'. Pindah tab untuk menambah kategori jenis lain.')])
                ->mutateDataUsing(fn (array $data) => ['nama' => trim($data['nama']), 'jenis' => $this->jenisAktif(), 'sistem' => false, 'aktif' => true])
                ->successNotificationTitle('Kategori ditambahkan'),
        ];
    }

    private function jenisAktif(): string
    {
        return $this->activeTab === 'pemasukan' ? 'pemasukan' : 'pengeluaran';
    }
}
