@php($F = \App\Support\Format::class)
<x-filament-panels::page>
<div class="grid gap-6 xl:grid-cols-3">
    <section class="hk-kartu xl:col-span-1">
        @if ($foto)
            <img src="{{ $foto }}" alt="Foto {{ $u->namaLengkap() }}" class="mb-5 aspect-[4/3] w-full rounded-xl object-cover" loading="lazy">
        @endif
        <div class="flex items-center justify-between gap-3">
            <p class="hk-label">Info kamar</p>
            @php($st = $u->status())
            <x-filament::badge :color="\App\Filament\Support\Lencana::WARNA_KAMAR[$st]">{{ \App\Filament\Support\Lencana::LABEL_KAMAR[$st] }}</x-filament::badge>
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-4 text-sm">
            <div><dt class="text-gray-500">Properti</dt><dd class="font-semibold">{{ $u->property->nama }}</dd></div>
            <div><dt class="text-gray-500">Lantai</dt><dd class="font-semibold">{{ $u->lantai ?? '-' }}</dd></div>
            <div><dt class="text-gray-500">Kapasitas</dt><dd class="font-semibold">{{ $u->activeOccupancies->count() }}/{{ $u->kapasitas }} orang</dd></div>
            <div><dt class="text-gray-500">Harga</dt><dd class="font-semibold">{{ $u->labelHarga() }}</dd></div>
            <div class="col-span-2"><dt class="text-gray-500">Fasilitas</dt><dd class="whitespace-pre-line">{{ $u->fasilitas ?: '-' }}</dd></div>
            @unless ($u->aktif)<div class="col-span-2"><x-filament::badge color="gray">Nonaktif</x-filament::badge></div>@endunless
        </dl>
    </section>

    <div class="grid content-start gap-6 xl:col-span-2">
        <section class="hk-kartu">
            <p class="hk-label">Penghuni saat ini</p>
            @forelse ($u->activeOccupancies as $o)
                <a href="/pengurus/penghuni/{{ $o->tenant_id }}" class="mt-3 flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 hover:bg-gray-50">
                    <span class="flex items-center gap-3">
                        <span class="grid size-10 place-items-center rounded-full bg-primary-50 text-sm font-bold text-primary-700">{{ $F::inisial($o->tenant->nama) }}</span>
                        <span><span class="block font-semibold text-gray-900">{{ $o->tenant->nama }}</span><span class="block text-sm text-gray-500">Masuk {{ $F::tanggal($o->mulai) }}, {{ $F::lamaTinggal($o->mulai) }}</span></span>
                    </span>
                    @if ($lease?->penanggung_jawab_id === $o->tenant_id)<x-filament::badge color="primary">Penanggung jawab</x-filament::badge>@endif
                </a>
            @empty
                <p class="mt-3 text-sm text-gray-500">Kamar kosong.</p>
            @endforelse
        </section>

        @if ($lease)
            <section class="hk-kartu">
                <p class="hk-label">Sewa aktif</p>
                <dl class="mt-4 grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                    <div><dt class="text-gray-500">Siklus</dt><dd class="font-semibold">{{ $lease->labelSiklus() }}</dd></div>
                    <div><dt class="text-gray-500">Harga</dt><dd class="font-semibold">{{ $F::rupiah($lease->harga) }}</dd></div>
                    <div><dt class="text-gray-500">Mulai</dt><dd class="font-semibold">{{ $F::tanggal($lease->mulai) }}</dd></div>
                    <div><dt class="text-gray-500">Jatuh tempo tiap</dt><dd class="font-semibold">tanggal {{ $lease->tanggal_jatuh_tempo->day }}</dd></div>
                    <div><dt class="text-gray-500">Deposit</dt><dd class="font-semibold">{{ $lease->deposit_jumlah ? $F::rupiah($lease->deposit_jumlah) : '-' }}</dd></div>
                    <div><dt class="text-gray-500">Cara bayar</dt><dd class="font-semibold">{{ \App\Models\Lease::CARA_BAYAR[$lease->cara_bayar] ?? '-' }}</dd></div>
                </dl>
            </section>
            <section class="hk-kartu">
                <p class="hk-label">Tagihan berjalan dan tunggakan</p>
                @forelse ($tagihan as $b)
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-3 text-sm last:border-0">
                        <span><span class="font-semibold">{{ $b->labelPeriode() }}</span><span class="block text-gray-500">Jatuh tempo {{ $F::tanggal($b->jatuh_tempo) }}</span></span>
                        <span class="flex items-center gap-3">
                            <span class="font-semibold tabular-nums">{{ $F::rupiah($b->sisa()) }}</span>
                            <x-filament::badge :color="\App\Filament\Support\Lencana::WARNA_TAGIHAN[$b->statusTampil()]">{{ \App\Models\Bill::STATUS[$b->statusTampil()] }}</x-filament::badge>
                            <a href="/pengurus/tagihan?bayar={{ $b->kode }}" class="font-semibold text-primary-700 hover:underline">Catat</a>
                        </span>
                    </div>
                @empty
                    <p class="mt-3 text-sm text-gray-500">Tidak ada tagihan yang belum lunas.</p>
                @endforelse
            </section>
        @endif

        <section class="hk-kartu">
            <p class="hk-label">Riwayat penghuni kamar ini</p>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @forelse ($riwayat as $o)
                    <li class="flex flex-wrap justify-between gap-2 py-2.5">
                        <a href="/pengurus/penghuni/{{ $o->tenant_id }}" class="font-semibold text-gray-900 hover:underline">{{ $o->tenant->nama }}</a>
                        <span class="text-gray-500">{{ $F::tanggal($o->mulai) }} sampai {{ $o->selesai ? $F::tanggal($o->selesai) : 'sekarang' }}@if ($o->jenis_akhir), {{ ['pindah' => 'pindah kamar', 'keluar' => 'keluar', 'koreksi' => 'koreksi'][$o->jenis_akhir] }}@endif</span>
                    </li>
                @empty
                    <li class="py-2.5 text-gray-500">Belum ada riwayat.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
</x-filament-panels::page>
