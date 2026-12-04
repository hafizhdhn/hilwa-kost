{{-- Sub-menu Pengaturan (IA P25 sampai P30). $aktif: usaha, akun, profil, dokumen, privasi, atau audit. --}}
@php($url = [
    'usaha' => \App\Filament\Pages\Pengaturan\DataUsaha::getUrl(),
    'akun' => \App\Filament\Pages\Pengaturan\AkunPengguna::getUrl(),
    'profil' => \App\Filament\Pages\ProfilSaya::getUrl(),
    'dokumen' => \App\Filament\Pages\Pengaturan\JenisDokumen::getUrl(),
    'privasi' => \App\Filament\Pages\Pengaturan\Privasi::getUrl(),
    'audit' => \App\Filament\Pages\Pengaturan\LogAktivitas::getUrl(),
])
<nav aria-label="Menu pengaturan" class="flex gap-8 overflow-x-auto border-b border-gray-200 text-base whitespace-nowrap">
    @foreach (\App\Filament\Pages\Pengaturan\DataUsaha::MENU_PENGATURAN as $kunci => $label)
        <a href="{{ $url[$kunci] }}" @class([
            '-mb-px shrink-0 border-b-2 pb-3 font-medium transition',
            'border-primary-600 text-primary-700' => $aktif === $kunci,
            'border-transparent text-gray-600 hover:text-gray-900' => $aktif !== $kunci,
        ]) @if ($aktif === $kunci) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
