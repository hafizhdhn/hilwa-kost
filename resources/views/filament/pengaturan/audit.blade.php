<x-filament-panels::page>
    @include('filament.pengaturan.tab', ['aktif' => 'audit'])
    {{ $this->table }}
    <p class="text-xs text-gray-500">Log tidak bisa diubah atau dihapus dari aplikasi dan disimpan minimal 1 tahun. NIK, No. KK, No. HP, alamat, kontak darurat, dan kata sandi selalu disamarkan.</p>
</x-filament-panels::page>
