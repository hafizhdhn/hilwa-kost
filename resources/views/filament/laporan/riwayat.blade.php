<x-filament-panels::page>
    @include('filament.laporan.tab', ['aktif' => 'riwayat', 'kueri' => []])
    {{ $this->table }}
</x-filament-panels::page>
