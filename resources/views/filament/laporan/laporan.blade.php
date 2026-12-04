@php
    $F = \App\Support\Format::class;
    $B = \App\Http\Controllers\BerkasController::class;
@endphp
<x-filament-panels::page>
    @include('filament.laporan.tab', ['aktif' => 'laporan', 'kueri' => $this->kueri()])

    <section class="hk-kartu" aria-label="Periode dan filter">
        @include('filament.laporan.filter')
    </section>

    <div class="grid gap-4 md:grid-cols-3" wire:loading.class="opacity-60">
        <div class="hk-kartu">
            <p class="flex items-center gap-3 text-sm font-medium text-gray-700"><span class="grid size-9 place-items-center rounded-lg bg-green-50 text-green-700"><x-filament::icon icon="heroicon-o-arrow-trending-up" class="size-5" /></span>Total pemasukan</p>
            <p class="mt-3 text-2xl font-bold tabular-nums text-gray-950">{{ $F::rupiah($r['masuk']) }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $r['pemasukan']->count() }} transaksi</p>
        </div>
        <div class="hk-kartu">
            <p class="flex items-center gap-3 text-sm font-medium text-gray-700"><span class="grid size-9 place-items-center rounded-lg bg-red-50 text-red-700"><x-filament::icon icon="heroicon-o-arrow-trending-down" class="size-5" /></span>Total pengeluaran</p>
            <p class="mt-3 text-2xl font-bold tabular-nums text-gray-950">{{ $F::rupiah($r['keluar']) }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $r['pengeluaran']->count() }} transaksi{{ $tanpaBukti ? ', '.$tanpaBukti.' tanpa bukti' : '' }}</p>
        </div>
        <div class="hk-kartu hk-kartu-gelap">
            <p class="flex items-center gap-3 text-sm font-medium"><span class="grid size-9 place-items-center rounded-lg bg-white/10"><x-filament::icon icon="heroicon-o-wallet" class="size-5" /></span>Saldo bersih</p>
            <p class="mt-3 text-2xl font-bold tabular-nums">{{ $F::rupiah($r['saldo']) }}</p>
            <p class="mt-1 text-xs opacity-80">Pemasukan dikurangi pengeluaran</p>
        </div>
    </div>
    <div class="grid gap-4 md:grid-cols-2">
        <div class="hk-kartu flex items-center justify-between gap-4">
            <div><p class="text-sm font-medium text-gray-700">Saldo tanpa deposit</p><p class="mt-1 text-xs text-gray-500">Deposit masuk dan pengembalian deposit tidak dihitung</p></div>
            <p class="text-xl font-bold tabular-nums text-gray-950">{{ $F::rupiah($r['saldo_tanpa_deposit']) }}</p>
        </div>
        <div class="hk-kartu flex items-center justify-between gap-4">
            <div><p class="text-sm font-medium text-gray-700">Deposit dipegang</p><p class="mt-1 text-xs text-gray-500">Titipan penghuni aktif, dikembalikan saat keluar</p></div>
            <p class="text-xl font-bold tabular-nums text-gray-950">{{ $F::rupiah($r['deposit_dipegang']) }}</p>
        </div>
    </div>

    <section class="hk-kartu" aria-labelledby="judul-properti">
        <h2 id="judul-properti" class="hk-serif text-lg font-semibold">Per properti</h2>
        <div class="mt-4 overflow-x-auto rounded-xl ring-1 ring-gray-200">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600"><tr>
                    <th class="px-4 py-3 text-start font-medium">Properti</th><th class="px-4 py-3 text-end font-medium">Pemasukan</th><th class="px-4 py-3 text-end font-medium">Pengeluaran</th><th class="px-4 py-3 text-end font-medium">Saldo</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100 tabular-nums">
                    @foreach ($r['per_properti'] as $x)
                        <tr><td class="px-4 py-3">{{ $x['nama'] }}</td><td class="px-4 py-3 text-end">{{ $F::rupiah($x['masuk']) }}</td><td class="px-4 py-3 text-end">{{ $F::rupiah($x['keluar']) }}</td><td class="px-4 py-3 text-end font-semibold">{{ $F::rupiah($x['saldo']) }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 font-semibold tabular-nums"><tr>
                    <td class="px-4 py-3">Total</td><td class="px-4 py-3 text-end">{{ $F::rupiah(collect($r['per_properti'])->sum('masuk')) }}</td><td class="px-4 py-3 text-end">{{ $F::rupiah(collect($r['per_properti'])->sum('keluar')) }}</td><td class="px-4 py-3 text-end">{{ $F::rupiah(collect($r['per_properti'])->sum('saldo')) }}</td>
                </tr></tfoot>
            </table>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach (['pengeluaran' => 'Per kategori pengeluaran', 'pemasukan' => 'Per kategori pemasukan'] as $jenis => $judul)
            @php($daftar = collect($r['per_kategori'])->where('jenis', $jenis)->values())
            <section class="hk-kartu" aria-label="{{ $judul }}">
                <h2 class="hk-serif text-lg font-semibold">{{ $judul }}</h2>
                <div class="mt-4 overflow-x-auto rounded-xl ring-1 ring-gray-200">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-gray-600"><tr><th class="px-4 py-3 text-start font-medium">Kategori</th><th class="px-4 py-3 text-end font-medium">Jumlah</th><th class="px-4 py-3 text-end font-medium">Porsi</th></tr></thead>
                        <tbody class="divide-y divide-gray-100 tabular-nums">
                            @forelse ($daftar as $k)
                                <tr><td class="px-4 py-3">{{ $k['nama'] }}</td><td class="px-4 py-3 text-end">{{ $F::rupiah($k['total']) }}</td><td class="px-4 py-3 text-end">{{ $k['persen'] > 0 && $k['persen'] < 1 ? '<1' : number_format(round($k['persen']), 0, ',', '.') }}%</td></tr>
                            @empty
                                <tr><td colspan="3" class="px-4 py-3 text-gray-500">Belum ada {{ $jenis }} pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        <section class="hk-kartu lg:col-span-3" aria-labelledby="judul-bulan">
            <h2 id="judul-bulan" class="hk-serif text-lg font-semibold">Per bulan</h2>
            <p class="mb-4 text-sm text-gray-500">Pemasukan dan pengeluaran tiap bulan dalam periode.</p>
            <x-grafik-batang :data="$r['per_bulan']" />
        </section>
        <section class="hk-kartu lg:col-span-2" aria-labelledby="judul-tunggakan">
            <h2 id="judul-tunggakan" class="hk-serif text-lg font-semibold">Tunggakan</h2>
            <p class="text-sm text-gray-500">Total {{ $F::rupiah($r['total_tunggakan']) }}</p>
            <ul class="mt-4 divide-y divide-gray-100 rounded-xl ring-1 ring-gray-200">
                @forelse ($r['tunggakan']->take(8) as $b)
                    <li class="flex items-center gap-3 px-4 py-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-red-50 text-red-600"><x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-5" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold">{{ $b->lease->unit->namaLengkap() }}, {{ $b->lease->penanggungJawab?->nama }}</span>
                            <span class="block text-xs text-gray-500">Jatuh tempo {{ $F::tanggal($b->jatuh_tempo) }}{{ $b->isTerlambat() ? ', terlambat '.$b->hariTelat().' hari' : '' }}</span>
                        </span>
                        <span class="text-sm font-semibold tabular-nums">{{ $F::rupiah($b->sisa()) }}</span>
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm text-gray-500">Tidak ada tunggakan.</li>
                @endforelse
            </ul>
            @if ($r['tunggakan']->count() > 8)
                <a href="{{ \App\Filament\Resources\Tagihan\TagihanResource::getUrl('index') }}" class="mt-3 inline-block text-sm font-semibold text-primary-700">Lihat semua {{ $r['tunggakan']->count() }} tunggakan</a>
            @endif
        </section>
    </div>

    <section class="hk-kartu" aria-labelledby="judul-transaksi">
        <h2 id="judul-transaksi" class="hk-serif text-lg font-semibold">Transaksi</h2>
        <p class="text-sm text-gray-500">Ikon bukti bisa diklik untuk melihat foto.</p>
        <div class="mt-4 overflow-x-auto rounded-xl ring-1 ring-gray-200">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600"><tr>
                    <th class="px-4 py-3 text-start font-medium">Tanggal</th><th class="px-4 py-3 text-start font-medium">Jenis</th><th class="px-4 py-3 text-start font-medium">Keterangan</th><th class="px-4 py-3 text-start font-medium">Kategori</th><th class="px-4 py-3 text-end font-medium">Jumlah</th><th class="px-4 py-3 text-center font-medium">Bukti</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($transaksi as $t)
                        @php($masuk = $t instanceof \App\Models\Income)
                        @php($lampiran = $masuk ? $t->attachments->concat($t->payment?->attachments ?? collect()) : $t->attachments)
                        <tr wire:key="tr-{{ $masuk ? 'm' : 'k' }}-{{ $t->id }}">
                            <td class="whitespace-nowrap px-4 py-3">{{ $F::tanggal($t->tanggal) }}</td>
                            <td class="px-4 py-3"><x-filament::badge :color="$masuk ? 'success' : 'danger'">{{ $masuk ? 'Pemasukan' : 'Pengeluaran' }}</x-filament::badge></td>
                            <td class="px-4 py-3">
                                @if ($masuk)
                                    {{ collect([$t->unit?->nomor, $t->tenant?->nama])->filter()->implode(', ') ?: ($t->keterangan ?: '-') }}
                                @else
                                    {{ collect([$t->dibayar_ke, $t->keterangan])->filter()->implode(', ') ?: '-' }}
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $t->category?->nama }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-end font-semibold tabular-nums">{{ $F::rupiah($t->jumlah) }}</td>
                            <td class="px-4 py-3 text-center">
                                @if ($lampiran->isNotEmpty())
                                    <a href="{{ $B::tautanLampiran($lampiran->first()) }}" target="_blank" rel="noopener" class="inline-flex text-primary-700" title="Lihat bukti {{ $t->kode }}"><x-filament::icon icon="heroicon-o-document-text" class="size-5" /><span class="sr-only">Lihat bukti {{ $t->kode }}</span></a>
                                @else
                                    <span class="inline-flex text-amber-600" title="Bukti belum ada"><x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-5" /><span class="sr-only">Bukti belum ada</span></span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">Belum ada transaksi pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($totalTransaksi > 0)
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-gray-600">
                <p>Menampilkan {{ ($this->hal - 1) * $perHal + 1 }} sampai {{ min($this->hal * $perHal, $totalTransaksi) }} dari {{ $totalTransaksi }} transaksi</p>
                @if ($jumlahHal > 1)
                    <div class="flex items-center gap-2">
                        <x-filament::icon-button icon="heroicon-o-chevron-left" color="gray" label="Sebelumnya" wire:click="keHalaman({{ $this->hal - 1 }})" :disabled="$this->hal <= 1" />
                        <span class="tabular-nums">Halaman {{ $this->hal }} dari {{ $jumlahHal }}</span>
                        <x-filament::icon-button icon="heroicon-o-chevron-right" color="gray" label="Berikutnya" wire:click="keHalaman({{ $this->hal + 1 }})" :disabled="$this->hal >= $jumlahHal" />
                    </div>
                @endif
            </div>
        @endif
    </section>
</x-filament-panels::page>
