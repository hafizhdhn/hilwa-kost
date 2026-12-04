<nav aria-label="Menu pengingat" class="flex gap-8 border-b border-gray-200 text-base">
    @foreach (['log' => ['Log Pengingat', \App\Filament\Pages\Pengingat\LogPengingat::getUrl()], 'pengaturan' => ['Pengaturan Pengingat', \App\Filament\Pages\Pengingat\PengaturanPengingat::getUrl()]] as $kunci => [$label, $url])
        <a href="{{ $url }}" @class([
            '-mb-px border-b-2 pb-3 font-medium transition',
            'border-primary-600 text-primary-700' => $aktif === $kunci,
            'border-transparent text-gray-600 hover:text-gray-900' => $aktif !== $kunci,
        ]) @if ($aktif === $kunci) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
