<x-filament-panels::page>
    @include('filament.pengaturan.tab', ['aktif' => 'dokumen'])
    {{ $this->table }}
    <p class="text-sm text-gray-500">Jenis yang sudah dipakai tidak bisa dihapus, hanya dinonaktifkan, supaya dokumen lama tetap terbaca.</p>
</x-filament-panels::page>
