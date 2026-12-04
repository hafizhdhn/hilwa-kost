{{-- Sub-menu Laporan (P18 sampai P21). Parameter periode dan filter ikut dibawa. --}}
@php($menu = [
    'laporan' => ['Laporan', \App\Filament\Pages\Laporan\Laporan::getUrl($kueri)],
    'jadi' => ['Unduh Laporan Jadi', \App\Filament\Pages\Laporan\UnduhLaporanJadi::getUrl($kueri)],
    'kustom' => ['Export Kustom', \App\Filament\Pages\Laporan\ExportKustomPage::getUrl($kueri)],
    'riwayat' => ['Riwayat Export', \App\Filament\Pages\Laporan\RiwayatExport::getUrl()],
])
<nav aria-label="Menu laporan" class="flex flex-wrap gap-x-8 gap-y-2 border-b border-gray-200 text-base">
    @foreach ($menu as $kunci => [$label, $url])
        <a href="{{ $url }}" @class([
            '-mb-px border-b-2 pb-3 font-medium transition',
            'border-primary-600 text-primary-700' => $aktif === $kunci,
            'border-transparent text-gray-600 hover:text-gray-900' => $aktif !== $kunci,
        ]) @if ($aktif === $kunci) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
