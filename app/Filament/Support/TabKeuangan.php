<?php

namespace App\Filament\Support;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/** Halaman daftar di menu Keuangan: sub-menu Pemasukan, Pengeluaran, Kategori di atas tabel. */
trait TabKeuangan
{
    abstract protected function menuKeuangan(): string;

    /** @return list<Component> */
    protected function komponenAtasTabel(): array
    {
        return [];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.komponen.tab-keuangan')->viewData(['aktif' => $this->menuKeuangan()]),
            ...$this->komponenAtasTabel(),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }
}
