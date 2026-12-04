{{-- Sub-menu Keuangan (IA P13, P15, P17). $aktif: pemasukan, pengeluaran, atau kategori. --}}
@php($menu = [
    'pemasukan' => ['Pemasukan', \App\Filament\Resources\Pemasukan\PemasukanResource::getUrl('index')],
    'pengeluaran' => ['Pengeluaran', \App\Filament\Resources\Pengeluaran\PengeluaranResource::getUrl('index')],
    'kategori' => ['Kategori', \App\Filament\Resources\Kategori\KategoriResource::getUrl('index')],
])
<nav aria-label="Menu keuangan" class="flex gap-8 border-b border-gray-200 text-base">
    @foreach ($menu as $kunci => [$label, $url])
        <a href="{{ $url }}" @class([
            '-mb-px border-b-2 pb-3 font-medium transition',
            'border-primary-600 text-primary-700' => $aktif === $kunci,
            'border-transparent text-gray-600 hover:text-gray-900' => $aktif !== $kunci,
        ]) @if ($aktif === $kunci) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
