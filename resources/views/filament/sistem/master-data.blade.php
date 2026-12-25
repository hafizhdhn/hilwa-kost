@php($F = \App\Support\Format::class)
<x-filament-panels::page>
<nav class="flex gap-6 overflow-x-auto border-b border-gray-200" role="tablist" aria-label="Bagian Master Data">
    @foreach (\App\Filament\Pages\MasterData::TAB as $k => $label)
        <button type="button" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" wire:click="pindahTab('{{ $k }}')" wire:key="tab-{{ $k }}"
            @class(['-mb-px min-h-11 whitespace-nowrap border-b-[3px] px-1 py-2 font-semibold', 'border-primary-600 text-primary-700' => $tab === $k, 'border-transparent text-gray-500 hover:text-gray-800' => $tab !== $k])>{{ $label }}</button>
    @endforeach
</nav>

@if ($tab === 'harga')
<div class="grid items-start gap-6 xl:grid-cols-3" wire:key="isi-harga">
    <section class="hk-kartu" aria-labelledby="judul-daftar">
        <h2 id="judul-daftar" class="hk-judul">Tipe kamar</h2>
        <p class="mt-1 text-sm text-gray-500">{{ \App\Models\UnitType::query()->count() }} tipe, {{ $jumlahKamar }} kamar dan unit</p>
        @include('filament.sistem.cari', ['label' => 'Cari tipe kamar'])
        <div class="mt-4 grid gap-3">
            @forelse ($daftar as $d)
                @php([$s, $b] = [$d->hargaPada($hari), $d->hargaPada($hari, 2)])
                @include('filament.sistem.item', ['jenis' => 'tipe', 'id' => $d->id, 'dipilih' => $d->id === $t->id, 'nama' => $d->nama, 'aktif' => $d->aktif, 'ikon' => $d->jenis_properti === 'kost' ? 'heroicon-o-home-modern' : 'heroicon-o-home',
                    'ket' => $s === $b ? $d->units_count.($d->jenis_properti === 'kost' ? ' kamar, ' : ' unit, ').$F::rupiah($s).' '.\App\Filament\Pages\MasterData::satuan($d->jenis_properti) : $F::rupiah($s).' sendiri, '.$F::rupiah($b).' berdua'])
            @empty
                <p class="text-sm text-gray-500">Tidak ada tipe yang cocok.</p>
            @endforelse
        </div>
        @include('filament.komponen.halaman', ['daftar' => $daftar])
        <div class="mt-4">{{ $this->tambahTipeAction }}</div>
    </section>

    <section class="hk-kartu xl:col-span-2" aria-labelledby="judul-tipe" wire:key="tipe-{{ $t->id }}">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-3"><h2 id="judul-tipe" class="text-xl font-bold text-gray-950">{{ $t->nama }}</h2>
                    <x-filament::badge :color="$t->aktif ? 'success' : 'gray'">{{ $t->aktif ? 'Aktif' : 'Nonaktif' }}</x-filament::badge></div>
                <p class="mt-1 text-sm text-gray-500">Berlaku untuk {{ $properti ?: 'semua properti' }}, sewa {{ $t->jenis_properti === 'kost' ? 'bulanan' : 'tahunan' }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @unless ($t->isSistem())
                    {{ ($this->gantiNamaAction)(['kelas' => 'tipe', 'id' => $t->id]) }}
                    @if ($t->aktif){{ ($this->hapusAction)(['kelas' => 'tipe', 'id' => $t->id]) }}@else{{ ($this->aktifkanAction)(['kelas' => 'tipe', 'id' => $t->id]) }}@endif
                @endunless
                {{ $this->riwayatHargaAction }}{{ $this->ubahHargaAction }}
            </div>
        </div>
        @php([$s, $b] = [$t->hargaPada($hari), $t->hargaPada($hari, 2)])
        @php($sejak = \App\Models\PriceHistory::berlakuPada($t->riwayatHarga, $hari)?->berlaku_sejak ?? $t->berlaku_sejak)
        <dl class="mt-6 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl bg-gray-100 p-4"><dt class="text-sm text-gray-500">{{ $s === $b ? 'Harga default' : 'Harga sendiri' }} {{ \App\Filament\Pages\MasterData::satuan($t->jenis_properti) }}</dt><dd class="mt-1 text-xl font-bold tabular-nums text-gray-950">{{ $F::rupiah($s) }}</dd></div>
            @if ($s === $b)
                <div class="rounded-xl bg-gray-100 p-4"><dt class="text-sm text-gray-500">Kapasitas</dt><dd class="mt-1 text-lg font-semibold text-gray-950">{{ $t->kapasitas === 2 ? '1 atau 2 orang' : ($t->kapasitas > 2 ? '1 sampai '.$t->kapasitas.' orang' : '1 orang') }}</dd></div>
            @else
                <div class="rounded-xl bg-gray-100 p-4"><dt class="text-sm text-gray-500">Harga berdua per bulan</dt><dd class="mt-1 text-xl font-bold tabular-nums text-gray-950">{{ $F::rupiah($b) }}</dd></div>
            @endif
            <div class="rounded-xl bg-gray-100 p-4"><dt class="text-sm text-gray-500">Berlaku sejak</dt><dd class="mt-1 text-lg font-semibold text-gray-950">{{ $F::tanggal($sejak) }}</dd></div>
        </dl>

        <h3 class="mt-6 font-semibold text-gray-950">{{ $t->jenis_properti === 'kost' ? 'Kamar' : 'Unit' }} dengan tipe ini</h3>
        @if ($kamar->isEmpty())
            <div class="mt-3 rounded-xl bg-gray-100 p-8 text-center"><p class="font-semibold text-gray-950">Belum ada kamar dengan tipe ini</p>
                <p class="mt-1 text-sm text-gray-500">{{ $t->kunci_sistem === \App\Models\UnitType::AC_BAWAAN ? 'Buka halaman kamar, lalu ubah Status AC menjadi AC bawaan kost.' : 'Pilih tipe ini saat menambah atau mengubah kamar.' }}</p>
                <a href="/pengurus/kamar" class="hk-tombol-garis mt-4">Buka Kamar & Unit</a></div>
        @else
            <div class="mt-3 overflow-x-auto rounded-xl ring-1 ring-gray-200">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="bg-gray-100 text-gray-600"><tr><th class="px-4 py-3 font-medium">Kamar</th><th class="px-4 py-3 font-medium">Penghuni</th><th class="px-4 py-3 text-right font-medium">Harga sekarang</th><th class="px-4 py-3 font-medium">Keterangan</th></tr></thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($kamar as $u)
                            @php($sewa = $u->activeLease)
                            <tr wire:key="u-{{ $u->id }}">
                                <td class="px-4 py-3 font-semibold"><a href="/pengurus/kamar/{{ $u->id }}" class="hover:underline">{{ $u->nomor }}</a></td>
                                <td class="px-4 py-3">{{ $u->activeOccupancies->pluck('tenant.nama')->implode(', ') ?: 'Kosong' }}</td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ $F::rupiah($sewa ? $sewa->hargaSekarang() : $u->hargaPada($hari)) }}</td>
                                <td class="px-4 py-3">{{ $sewa?->harga_khusus ? 'Harga khusus sewa' : ($u->harga_khusus ? 'Harga khusus kamar' : ($sewa ? 'Mulai tagihan berikutnya' : 'Langsung berlaku')) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($kamar->hasPages())@include('filament.komponen.halaman', ['daftar' => $kamar])
            @else<p class="mt-3 text-sm text-gray-500">{{ $kamar->total() }} {{ $t->jenis_properti === 'kost' ? 'kamar' : 'unit' }}</p>@endif
        @endif
        <div class="mt-5 flex gap-3 rounded-xl bg-sky-50 p-4 text-sm text-sky-950">
            <x-filament::icon icon="heroicon-o-information-circle" class="size-5 shrink-0 text-sky-700" />
            <div><p class="font-semibold">Harga berlaku untuk semua {{ \Illuminate\Support\Str::lcfirst($t->nama) }}</p>
                <p class="mt-1">Penghuni lama ikut harga ini mulai tagihan berikutnya. Tagihan yang sudah dibuat tidak berubah, dan harga bisa diubah lagi kapan saja.</p></div>
        </div>
    </section>
</div>
@elseif ($tab === 'layanan')
<div class="grid items-start gap-6 xl:grid-cols-3" wire:key="isi-layanan">
    <section class="hk-kartu" aria-labelledby="judul-daftar">
        <h2 id="judul-daftar" class="hk-judul">Layanan</h2>
        <p class="mt-1 text-sm text-gray-500">{{ $jumlahAktif }} layanan aktif</p>
        @include('filament.sistem.cari', ['label' => 'Cari layanan'])
        <div class="mt-4 grid gap-3">
            @forelse ($daftar as $d)
                @include('filament.sistem.item', ['jenis' => 'layanan', 'id' => $d->id, 'dipilih' => $d->id === $l->id, 'nama' => $d->nama, 'aktif' => $d->aktif, 'ikon' => $d->isSewaAc() ? 'heroicon-o-cloud' : 'heroicon-o-sparkles', 'ket' => $F::rupiah($d->biayaPada($hari)['biaya_periode']).' per bulan'])
            @empty
                <p class="text-sm text-gray-500">Tidak ada layanan yang cocok.</p>
            @endforelse
        </div>
        @include('filament.komponen.halaman', ['daftar' => $daftar])
        <div class="mt-4">{{ $this->tambahLayananAction }}</div>
    </section>
    <section class="hk-kartu xl:col-span-2" aria-labelledby="judul-layanan" wire:key="layanan-{{ $l->id }}">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-3"><h2 id="judul-layanan" class="text-xl font-bold text-gray-950">{{ $l->nama }}</h2>
                    <x-filament::badge :color="$l->aktif ? 'success' : 'gray'">{{ $l->aktif ? 'Aktif' : 'Nonaktif' }}</x-filament::badge></div>
                <p class="mt-1 text-sm text-gray-500">Pilihan tambahan untuk kamar kost{{ $l->isSewaAc() ? ' non AC' : '' }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @unless ($l->isSistem())
                    {{ ($this->gantiNamaAction)(['kelas' => 'layanan', 'id' => $l->id]) }}
                    @if ($l->aktif){{ ($this->hapusAction)(['kelas' => 'layanan', 'id' => $l->id]) }}@else{{ ($this->aktifkanAction)(['kelas' => 'layanan', 'id' => $l->id]) }}@endif
                @endunless
                {{ $this->riwayatBiayaAction }}{{ $this->ubahBiayaAction }}
            </div>
        </div>
        <div class="mt-6 overflow-x-auto rounded-xl ring-1 ring-gray-200">
            <table class="w-full min-w-[34rem] text-left text-sm">
                <thead class="bg-gray-100 text-gray-600"><tr><th class="px-4 py-3 font-medium">Komponen biaya</th><th class="px-4 py-3 text-right font-medium">Nominal</th><th class="px-4 py-3 font-medium">Ditagih</th><th class="px-4 py-3 font-medium">Dikembalikan</th></tr></thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ([[$l->namaKomponen('deposit'), $biaya['deposit'], 'Sekali, di bulan pertama', 'Ya, saat keluar'], [$l->namaKomponen('layanan'), $biaya['biaya_periode'], 'Tiap bulan', 'Tidak'], ['Pemasangan', $biaya['biaya_awal'], 'Sekali, di bulan pertama', 'Tidak']] as [$n, $j, $kapan, $kembali])
                        <tr><td class="px-4 py-3 font-semibold">{{ $n }}</td><td class="px-4 py-3 text-right font-semibold tabular-nums">{{ $F::rupiah($j) }}</td><td class="px-4 py-3">{{ $kapan }}</td><td class="px-4 py-3">{{ $kembali }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <h3 class="mt-6 font-semibold text-gray-950">Contoh untuk kamar non AC</h3>
        <div class="mt-3 grid items-start gap-4 md:grid-cols-2">
            {!! \App\Filament\Support\AksiSewa::rincian('Bulan pertama', $pertama, array_sum(array_column($pertama, 'jumlah'))) !!}
            {!! \App\Filament\Support\AksiSewa::rincian('Bulan berikutnya', $berikutnya, array_sum(array_column($berikutnya, 'jumlah')), false) !!}
        </div>
        <p class="mt-5 text-sm text-gray-500">{{ $l->isSewaAc() ? 'Kamar yang sudah ada AC sewaan tidak kena biaya pemasangan. ' : '' }}Biaya bulanan yang baru ikut berlaku untuk penyewa sekarang mulai tagihan berikutnya.{{ $terakhir ? ' Terakhir diubah '.($terakhir->pengubah?->nama ?? 'Sistem').', '.$F::waktu($terakhir->created_at).'.' : '' }}</p>
    </section>
</div>
@elseif ($tab === 'fasilitas')
<section class="hk-kartu" aria-labelledby="judul-fasilitas" wire:key="isi-fasilitas">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h2 id="judul-fasilitas" class="hk-judul">Fasilitas kamar</h2><p class="mt-1 text-sm text-gray-500">Pilihan saat mengisi data kamar</p></div>
        {{ ($this->tambahItemAction)(['kelas' => 'fasilitas']) }}
    </div>
    <div class="max-w-sm">@include('filament.sistem.cari', ['label' => 'Cari fasilitas'])</div>
    <div class="mt-5 overflow-x-auto rounded-xl ring-1 ring-gray-200">
        <table class="w-full min-w-[30rem] text-left text-sm">
            <thead class="bg-gray-100 text-gray-600"><tr><th class="px-4 py-3 font-medium">Fasilitas</th><th class="px-4 py-3 font-medium">Dipakai di</th><th class="px-4 py-3 font-medium">Status</th><th class="px-4 py-3 text-right font-medium">Aksi</th></tr></thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($fasilitas as $i)
                    <tr wire:key="f-{{ $i->id }}"><td class="px-4 py-3 font-semibold">{{ $i->nama }}</td><td class="px-4 py-3">{{ $i->units_count ? $i->units_count.' kamar' : 'Belum dipakai' }}</td>
                        <td class="px-4 py-3"><x-filament::badge class="w-fit" :color="$i->aktif ? 'success' : 'gray'">{{ $i->aktif ? 'Aktif' : 'Nonaktif' }}</x-filament::badge></td>
                        <td class="px-4 py-2"><div class="flex justify-end gap-3">{{ ($this->gantiNamaAction)(['kelas' => 'fasilitas', 'id' => $i->id]) }}@if ($i->aktif){{ ($this->hapusAction)(['kelas' => 'fasilitas', 'id' => $i->id]) }}@else{{ ($this->aktifkanAction)(['kelas' => 'fasilitas', 'id' => $i->id]) }}@endif</div></td></tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-gray-500">Tidak ada fasilitas yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('filament.komponen.halaman', ['daftar' => $fasilitas])
</section>
@else
<div class="grid items-start gap-6 xl:grid-cols-2" wire:key="isi-alasan">
    @foreach ([\App\Models\Reason::PINDAH => ['Alasan pindah kamar', 'Pilihan saat memindahkan penghuni'], \App\Models\Reason::KELUAR => ['Alasan keluar', 'Pilihan saat penghuni keluar']] as $j => [$judul, $ket])
        <section class="hk-kartu" wire:key="alasan-{{ $j }}">
            <div class="flex items-center justify-between gap-3">
                <div><h2 class="hk-judul">{{ $judul }}</h2><p class="mt-1 text-sm text-gray-500">{{ $ket }}</p></div>
                {{ ($this->tambahItemAction)(['kelas' => 'alasan', 'jenis' => $j]) }}
            </div>
            <ul class="mt-3 divide-y divide-gray-200">
                @foreach ($alasan[$j] as $i)
                    <li class="flex min-h-16 items-center justify-between gap-3 py-2 text-sm" wire:key="r-{{ $i->id }}">
                        <span><span class="font-semibold text-gray-950">{{ $i->nama }}</span>
                            @if ($i->sistem)<span class="block text-gray-500">Bawaan sistem, wajib isi keterangan</span>@elseif (! $i->aktif)<span class="block text-gray-500">Nonaktif</span>@endif</span>
                        @if ($i->sistem)<x-filament::icon icon="heroicon-o-lock-closed" class="size-5 text-gray-500" aria-label="Terkunci" />
                        @else<span class="flex items-center gap-3">{{ ($this->gantiNamaAction)(['kelas' => 'alasan', 'id' => $i->id]) }}@if ($i->aktif){{ ($this->hapusAction)(['kelas' => 'alasan', 'id' => $i->id]) }}@else{{ ($this->aktifkanAction)(['kelas' => 'alasan', 'id' => $i->id]) }}@endif</span>@endif
                    </li>
                @endforeach
            </ul>
            @include('filament.komponen.halaman', ['daftar' => $alasan[$j]])
        </section>
    @endforeach
</div>
@endif
</x-filament-panels::page>
