@php($F = \App\Support\Format::class)
<x-filament-panels::page>
    @include('filament.laporan.tab', ['aktif' => 'jadi', 'kueri' => $this->kueri()])

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="grid gap-6 lg:col-span-2">
            <section class="hk-kartu" aria-labelledby="judul-periode">
                <h2 id="judul-periode" class="hk-serif mb-4 text-lg font-semibold">Periode dan filter</h2>
                @include('filament.laporan.filter', ['tanpa' => []])
            </section>
            <section class="hk-kartu" aria-labelledby="judul-isi" wire:loading.class="opacity-60">
                <h2 id="judul-isi" class="hk-serif text-lg font-semibold">Isi file</h2>
                <p class="text-sm text-gray-500">{{ $namaBerkas }}</p>
                <ol class="mt-4 divide-y divide-gray-100 rounded-xl ring-1 ring-gray-200">
                    @foreach ([
                        ['Info', 'Nama usaha, periode, filter, waktu dibuat'],
                        ['Ringkasan', 'Total pemasukan, pengeluaran, saldo, dan saldo tanpa deposit'],
                        ['Pemasukan', $r['pemasukan']->count().' transaksi dengan tautan bukti'],
                        ['Pengeluaran', $r['pengeluaran']->count().' transaksi dengan tautan bukti'],
                        ['Per Bulan', 'Pemasukan dan pengeluaran tiap bulan'],
                        ['Per Kategori', 'Jumlah dan porsi tiap kategori'],
                        ['Tunggakan', $r['tunggakan']->count().' tagihan, total '.$F::rupiah($r['total_tunggakan'])],
                    ] as $i => [$judul, $ket])
                        <li class="flex items-center gap-4 px-4 py-3">
                            <span class="w-16 shrink-0 rounded-md bg-primary-50 px-2 py-1 text-center text-xs font-medium text-primary-700">Sheet {{ $i + 1 }}</span>
                            <span class="min-w-0 flex-1"><span class="block text-sm font-semibold">{{ $judul }}</span><span class="block text-xs text-gray-500">{{ $ket }}</span></span>
                            <x-filament::icon icon="heroicon-o-check" class="size-5 text-green-600" />
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
        <aside class="hk-kartu lg:sticky lg:top-24" aria-labelledby="judul-unduh">
            <h2 id="judul-unduh" class="hk-serif text-lg font-semibold">Unduh</h2>
            <dl class="mt-4 grid gap-3 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Periode</dt><dd class="text-end font-semibold">{{ $o['label_periode'] }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Filter</dt><dd class="text-end font-semibold">{{ $this->labelFilter() }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Format</dt><dd class="font-semibold">Excel (.xlsx)</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-gray-500">Perkiraan ukuran</dt><dd class="font-semibold">sekitar {{ $ukuran }} KB</dd></div>
            </dl>
            <x-filament::button tag="a" :href="$unduh" icon="heroicon-o-arrow-down-tray" size="xl" class="mt-6 w-full">Unduh Excel</x-filament::button>
            <p class="mt-3 text-xs text-gray-500">Setiap unduhan tercatat di Riwayat Export.</p>
        </aside>
    </div>
</x-filament-panels::page>
