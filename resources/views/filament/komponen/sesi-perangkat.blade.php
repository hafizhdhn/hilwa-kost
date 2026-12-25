@php($nama = fn ($ua) => \App\Http\Controllers\PushController::namaPerangkat((string) $ua))
<div class="space-y-6">
    <div>
        <p class="hk-label mb-2">Sesi masuk</p>
        <ul class="divide-y divide-gray-200 rounded-xl ring-1 ring-gray-200">
            @forelse ($sesi as $s)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                    <span>
                        <span class="font-semibold">{{ $nama($s->user_agent) }}</span>
                        <span class="text-gray-500">, IP {{ $s->ip_address }}</span>
                    </span>
                    <span class="text-gray-500">
                        @if ($s->id === $sesiIni)
                            <span class="font-semibold text-success-700">Perangkat ini</span>
                        @else
                            Aktif {{ \App\Support\Format::waktu(\Illuminate\Support\Carbon::createFromTimestamp($s->last_activity)) }}
                        @endif
                    </span>
                </li>
            @empty
                <li class="px-4 py-3 text-sm text-gray-500">Tidak ada data sesi.</li>
            @endforelse
        </ul>
        @include('filament.komponen.halaman', ['daftar' => $sesi])
    </div>
    <div>
        <p class="hk-label mb-2">Penerima notifikasi push ({{ $push->total() }} perangkat)</p>
        <ul class="divide-y divide-gray-200 rounded-xl ring-1 ring-gray-200">
            @forelse ($push as $p)
                <li class="flex items-center justify-between gap-2 px-4 py-3 text-sm">
                    <span><span class="font-semibold">{{ $p->perangkat ?: 'Perangkat' }}</span> <span class="text-gray-500">, sejak {{ \App\Support\Format::tanggal($p->created_at) }}</span></span>
                    <button type="button" wire:click="hapusPush({{ $p->id }})" class="font-semibold text-danger-600 hover:underline">Hapus</button>
                </li>
            @empty
                <li class="px-4 py-3 text-sm text-gray-500">Belum ada. Buka halaman ini di HP lalu tekan tombol di bawah.</li>
            @endforelse
        </ul>
        @include('filament.komponen.halaman', ['daftar' => $push])
        <div x-data="{ status: '', pesan: '' }" x-init="$nextTick(async () => { status = window.hilwaPush ? await window.hilwaPush.status() : 'tidak-didukung' })" class="mt-3">
            <button type="button" x-show="status === 'belum'" x-cloak
                    x-on:click="window.hilwaPush.aktifkan().then(() => { pesan = 'Notifikasi aktif di perangkat ini.'; $wire.$refresh() }).catch(e => pesan = e.message)"
                    class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Aktifkan notifikasi di perangkat ini</button>
            <p x-show="status === 'aktif'" x-cloak class="text-sm text-success-700">Notifikasi aktif di perangkat ini.</p>
            <p x-show="status === 'ditolak'" x-cloak class="text-sm text-danger-600">Notifikasi diblokir browser. Izinkan dari pengaturan situs.</p>
            <p x-text="pesan" class="mt-2 text-sm text-gray-600" aria-live="polite"></p>
        </div>
    </div>
</div>
