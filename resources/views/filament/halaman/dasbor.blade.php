@php($F = \App\Support\Format::class)
<x-filament-panels::page>
<div class="grid gap-6">
    {{-- Baris kartu ringkasan --}}
    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-4">
        <a href="/pengurus/kamar" class="hk-kartu block transition hover:shadow-md">
            <p class="hk-label">Kamar terisi</p>
            @foreach (['kost' => 'Kost', 'kontrakan' => 'Kontrakan'] as $k => $label)
                <div class="mt-4">
                    <div class="flex items-baseline justify-between text-sm"><span class="text-gray-600">{{ $label }}</span><span><span class="text-xl font-bold text-gray-900">{{ $r[$k]['terisi'] }}</span><span class="text-gray-500">/{{ $r[$k]['total'] }}</span></span></div>
                    <div class="hk-batang mt-2"><span style="width: {{ $r[$k]['total'] ? round($r[$k]['terisi'] / $r[$k]['total'] * 100) : 0 }}%"></span></div>
                </div>
            @endforeach
        </a>
        <a href="/pengurus/penghuni" class="hk-kartu block transition hover:shadow-md">
            <p class="hk-label">Penghuni aktif</p>
            <p class="hk-angka mt-4">{{ $r['penghuni_aktif'] }} <span class="text-base font-medium text-gray-500">orang</span></p>
            <p class="mt-2 text-sm text-gray-500">Kost dan kontrakan</p>
        </a>
        <a href="/pengurus/laporan" class="hk-kartu hk-kartu-gelap block transition hover:shadow-md xl:col-span-2">
            <p class="hk-label" style="color:#D3B587">Saldo bulan ini</p>
            <p class="mt-4 text-4xl font-bold tabular-nums text-white">{{ $F::rupiah($r['saldo']) }}</p>
            <div class="mt-4 grid grid-cols-2 gap-4 text-sm">
                <div><p class="text-white/60">Uang masuk</p><p class="mt-1 text-lg font-semibold tabular-nums text-white">{{ $F::rupiah($r['masuk']) }}</p></div>
                <div><p class="text-white/60">Uang keluar</p><p class="mt-1 text-lg font-semibold tabular-nums text-white">{{ $F::rupiah($r['keluar']) }}</p></div>
            </div>
        </a>
    </div>

    {{-- Aksi cepat --}}
    <div class="hk-kartu flex flex-wrap items-center gap-3">
        <p class="hk-label mr-2">Aksi cepat</p>
        @foreach ([
            ['/pengurus/penghuni/buat', 'Tambah penghuni', 'heroicon-o-user-plus'],
            ['/pengurus/pemasukan/buat', 'Catat pemasukan', 'heroicon-o-arrow-down-left'],
            ['/pengurus/pengeluaran/buat', 'Catat pengeluaran', 'heroicon-o-arrow-up-right'],
            ['/pengurus/laporan', 'Lihat laporan', 'heroicon-o-chart-bar'],
        ] as [$url, $label, $ikon])
            <a href="{{ $url }}" class="inline-flex min-h-11 items-center gap-2 rounded-full bg-gray-100 px-4 text-sm font-semibold text-gray-800 ring-1 ring-gray-200 hover:bg-primary-50 hover:ring-primary-300">
                <x-filament::icon :icon="$ikon" class="size-5 text-primary-700" /> {{ $label }}
            </a>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Jatuh tempo terdekat --}}
        <section class="hk-kartu xl:col-span-2" aria-labelledby="jt-judul">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 id="jt-judul" class="hk-serif text-xl font-semibold text-gray-900">Jatuh tempo terdekat</h2>
                <a href="/pengurus/tagihan" class="text-sm font-semibold text-primary-700 hover:underline">Lihat semua</a>
            </div>
            @if ($jatuhTempo->isEmpty())
                <p class="py-8 text-center text-gray-500">Tidak ada tagihan jatuh tempo dalam waktu dekat.</p>
            @else
                <div class="-mx-2 overflow-x-auto">
                    <table class="w-full min-w-[36rem] text-left text-sm">
                        <thead class="text-xs uppercase tracking-wider text-gray-500">
                            <tr><th class="px-2 py-2">Kamar</th><th class="px-2 py-2">Penanggung jawab</th><th class="px-2 py-2 text-right">Jumlah</th><th class="px-2 py-2">Jatuh tempo</th><th class="px-2 py-2">Status</th><th class="px-2 py-2"><span class="sr-only">Aksi</span></th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                        @foreach ($jatuhTempo as $b)
                            @php($lagi = $b->hariLagi())
                            <tr>
                                <td class="px-2 py-3 font-semibold text-gray-900">{{ $b->lease->unit->namaLengkap() }}</td>
                                <td class="px-2 py-3">{{ $b->lease->penanggungJawab->nama }}</td>
                                <td class="px-2 py-3 text-right font-semibold tabular-nums">{{ $F::rupiah($b->sisa()) }}</td>
                                <td class="px-2 py-3">{{ $F::tanggal($b->jatuh_tempo) }}<span class="block text-xs text-gray-500">{{ $lagi === 0 ? 'hari ini' : $lagi.' hari lagi' }}</span></td>
                                <td class="px-2 py-3"><x-filament::badge :color="$b->status === 'sebagian' ? 'info' : 'warning'">{{ \App\Models\Bill::STATUS[$b->status] }}</x-filament::badge></td>
                                <td class="px-2 py-3 text-right"><a href="/pengurus/tagihan?bayar={{ $b->kode }}" class="font-semibold text-primary-700 hover:underline">Catat</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="grid content-start gap-6">
            <section class="hk-kartu" aria-labelledby="telat-judul">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="telat-judul" class="hk-serif text-xl font-semibold text-gray-900">Terlambat</h2>
                    <x-filament::badge :color="$terlambat->isEmpty() ? 'success' : 'danger'">{{ $terlambat->count() }}</x-filament::badge>
                </div>
                @if ($terlambat->isEmpty())
                    <p class="mt-3 text-sm text-gray-500">Tidak ada tunggakan.</p>
                @else
                    <p class="mt-1 text-sm text-gray-600">Total {{ $F::rupiah($terlambat->sum(fn ($b) => $b->sisa())) }}</p>
                    <ul class="mt-3 divide-y divide-gray-100">
                        @foreach ($terlambat->take(6) as $b)
                            <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                                <span><span class="font-semibold text-gray-900">{{ $b->lease->unit->namaLengkap() }}</span><span class="block text-gray-500">{{ $b->lease->penanggungJawab->nama }}, telat {{ $b->hariTelat() }} hari</span></span>
                                <span class="font-semibold tabular-nums text-danger-700">{{ $F::rupiah($b->sisa()) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="hk-kartu" aria-labelledby="tindakan-judul">
                <h2 id="tindakan-judul" class="hk-serif text-xl font-semibold text-gray-900">Perlu tindakan</h2>
                @if (empty($tindakan))
                    <p class="mt-3 text-sm text-gray-500">Tidak ada yang perlu ditindaklanjuti.</p>
                @else
                    <ul class="mt-3 space-y-2">
                        @foreach ($tindakan as $t)
                            <li><a href="{{ $t['url'] }}" class="flex items-center justify-between gap-3 rounded-lg px-3 py-2.5 text-sm hover:bg-gray-50">
                                <span class="text-gray-800">{{ $t['judul'] }}</span>
                                <x-filament::badge :color="$t['warna']">{{ $t['jumlah'] }}</x-filament::badge>
                            </a></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>

    <section class="hk-kartu" aria-labelledby="grafik-judul">
        <h2 id="grafik-judul" class="hk-serif mb-4 text-xl font-semibold text-gray-900">Uang masuk dan keluar 6 bulan terakhir</h2>
        <x-grafik-batang :data="$grafik" />
    </section>
</div>
</x-filament-panels::page>
