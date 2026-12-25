@php
    $F = \App\Support\Format::class;
    $L = \App\Filament\Support\Lencana::class;
    $boleh = auth()->user()->can('update', $u);
    $kost = $u->property->jenis === \App\Models\Property::KOST;
    $st = $u->status();
@endphp
<x-filament-panels::page>
<div class="grid items-start gap-6 xl:grid-cols-3">
    <div class="grid min-w-0 gap-6 xl:col-span-2">
        <section class="hk-kartu overflow-hidden p-0!">
            @if ($foto)
                <img src="{{ $foto }}" alt="Foto {{ $u->namaLengkap() }}" class="aspect-video max-h-[26rem] w-full object-cover" loading="lazy">
            @endif
            <dl class="grid grid-cols-2 gap-x-6 gap-y-5 p-6 text-sm md:grid-cols-5">
                <div><dt class="mb-1 text-gray-500">Status</dt><dd class="flex flex-wrap gap-2"><x-filament::badge :color="$L::WARNA_KAMAR[$st]">{{ $L::LABEL_KAMAR[$st] }}</x-filament::badge>@unless ($u->aktif)<x-filament::badge color="gray">Nonaktif</x-filament::badge>@endunless</dd></div>
                <div><dt class="mb-1 text-gray-500">Kapasitas</dt><dd class="font-semibold">{{ $u->kapasitas }} orang</dd></div>
                <div><dt class="mb-1 text-gray-500">Terisi</dt><dd class="font-semibold">{{ $u->activeOccupancies->count() }} orang</dd></div>
                <div><dt class="mb-1 text-gray-500">Lantai</dt><dd class="font-semibold">{{ $u->lantai ?? '-' }}</dd></div>
                <div><dt class="mb-1 text-gray-500">Harga kamar</dt><dd class="font-semibold">{{ $u->labelHarga() }}@if ($u->harga_khusus !== null)<span class="block text-xs font-normal text-gray-500">Harga khusus kamar ini</span>@endif</dd></div>
            </dl>
        </section>

        <section class="hk-kartu">
            <h2 class="hk-judul">Fasilitas</h2>
            <div class="mt-4 flex flex-wrap gap-2">
                @forelse ($u->facilities as $f)<span class="hk-chip">{{ $f->nama }}</span>@empty<p class="text-sm text-gray-500">Belum dipilih. Atur lewat Ubah kamar.</p>@endforelse
            </div>
        </section>

        <section class="hk-kartu">
            <h2 class="hk-judul">Riwayat penghuni kamar ini</h2>
            <p class="mt-1 text-sm text-gray-500">{{ $riwayat->total() }} penghuni{{ $u->activeOccupancies->isNotEmpty() ? ', termasuk yang sekarang' : '' }}</p>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="bg-gray-100 text-gray-600"><tr><th class="rounded-l-lg px-4 py-3 font-medium">Nama</th><th class="px-4 py-3 font-medium">Masuk</th><th class="px-4 py-3 font-medium">Keluar/pindah</th><th class="rounded-r-lg px-4 py-3 font-medium">Alasan</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($riwayat as $o)
                            <tr>
                                <td class="px-4 py-3.5"><a href="/pengurus/penghuni/{{ $o->tenant_id }}" class="font-semibold text-gray-950 hover:underline">{{ $o->tenant->nama }}</a></td>
                                <td class="px-4 py-3.5">{{ $F::tanggal($o->mulai) }}</td>
                                <td class="px-4 py-3.5">@if ($o->selesai){{ $F::tanggal($o->selesai) }}@else<span class="font-semibold text-success-700">Masih tinggal</span>@endif</td>
                                <td class="px-4 py-3.5">{{ $o->selesai ? implode(', ', array_filter([['pindah' => 'Pindah kamar', 'keluar' => null, 'koreksi' => 'Koreksi'][$o->jenis_akhir] ?? null, $o->alasan])) ?: '-' : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-3.5 text-gray-500">Belum ada riwayat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('filament.komponen.halaman', ['daftar' => $riwayat])
        </section>
    </div>

    <div class="grid min-w-0 gap-6">
        <section class="hk-kartu">
            <div class="flex items-center justify-between gap-3">
                <h2 class="hk-judul">Penghuni saat ini</h2>
                @if ($boleh && $u->aktif && ! $u->perbaikan)<a href="/pengurus/penghuni/buat?kamar={{ $u->id }}" class="hk-chip min-h-10 items-center hover:bg-primary-100">Tambah</a>@endif
            </div>
            @forelse ($u->activeOccupancies as $o)
                <a href="/pengurus/penghuni/{{ $o->tenant_id }}" class="-mx-2 mt-4 block rounded-xl p-2 hover:bg-gray-50">
                    <span class="flex items-center gap-3">
                        <span class="grid size-12 shrink-0 place-items-center rounded-full bg-primary-100 text-sm font-bold text-primary-700">{{ $F::inisial($o->tenant->nama) }}</span>
                        <span class="min-w-0"><span class="block font-semibold text-gray-950">{{ $o->tenant->nama }}</span><span class="block text-sm text-gray-500">{{ $F::samarkanHp($o->tenant->no_hp) }}</span>
                            @if ($lease?->penanggung_jawab_id === $o->tenant_id)<span class="mt-1 inline-block text-xs font-semibold text-primary-700">Penanggung jawab</span>@endif
                        </span>
                    </span>
                    <span class="mt-3 grid grid-cols-2 gap-3 text-sm">
                        <span><span class="block text-gray-500">Tanggal masuk</span><span class="font-semibold">{{ $F::tanggal($o->mulai) }}</span></span>
                        <span><span class="block text-gray-500">Lama tinggal</span><span class="font-semibold">{{ $F::lamaTinggal($o->mulai) }}</span></span>
                    </span>
                </a>
            @empty
                <p class="mt-3 text-sm text-gray-500">Kamar kosong.</p>
            @endforelse
        </section>

        @if ($lease)
            <section class="hk-kartu">
                <div class="flex items-center justify-between gap-3"><h2 class="hk-judul">Sewa aktif</h2>@if ($boleh){{ $this->ubahHargaAction }}@endif</div>
                <dl class="mt-4 grid gap-3 text-sm">
                    <x-hk.baris label="Siklus" :nilai="$lease->labelSiklus()" />
                    <x-hk.baris label="Harga">{{ $F::rupiah($lease->hargaSekarang()) }}@if ($lease->harga_khusus !== null)<span class="block text-xs font-normal text-gray-500">{{ $lease->pakaiHargaKhusus(now('Asia/Jakarta')) ? 'Harga khusus sewa ini' : 'Menjadi '.$F::rupiah($lease->harga_khusus).' mulai '.$F::tanggal($lease->harga_khusus_mulai) }}</span>@endif</x-hk.baris>
                    <x-hk.baris label="Jatuh tempo" :nilai="$lease->isTahunan() ? 'Tiap '.$lease->tanggal_jatuh_tempo->day.' '.$F::BULAN_PANJANG[$lease->tanggal_jatuh_tempo->month] : 'Tiap tanggal '.$lease->tanggal_jatuh_tempo->day" />
                    @if ($lease->isTahunan())<x-hk.baris label="Cara bayar" :nilai="$lease->labelCaraBayar()" />@endif
                    <x-hk.baris label="Deposit" :nilai="$deposit ? $F::rupiah($deposit->jumlah).($deposit->persen ? ' ('.rtrim(rtrim(number_format($deposit->persen, 1, ',', '.'), '0'), ',').'%)' : '') : 'Tidak ada'" />
                    @if ($deposit)<x-hk.baris label="Status deposit"><x-filament::badge :color="$L::WARNA_DEPOSIT[$deposit->status()]">{{ \App\Models\Deposit::STATUS[$deposit->status()] }}</x-filament::badge></x-hk.baris>@endif
                    @if ($kost)
                        <x-hk.baris label="Sewa AC" :nilai="$sewaAc ? $F::rupiah($sewaAc->biayaPada(now('Asia/Jakarta'))).' per bulan' : 'Tidak ada'" />
                        @if ($depositAc)<x-hk.baris label="Deposit AC">{{ $F::rupiah($depositAc->jumlah) }}<span class="block text-xs font-normal text-gray-500">{{ \App\Models\Deposit::STATUS[$depositAc->status()] }}</span></x-hk.baris>@endif
                    @endif
                </dl>
                @if ($bisaTambahAc && $boleh)<div class="mt-4">{{ $this->tambahAcAction }}</div>@endif
            </section>
        @endif

        @if ($kost)
            <section class="hk-kartu">
                <div class="flex items-center justify-between gap-3"><h2 class="hk-judul">AC kamar</h2>@if ($boleh){{ $this->statusAcAction }}@endif</div>
                <dl class="mt-4 text-sm"><x-hk.baris label="Status AC" :nilai="$u->labelStatusAc()" /></dl>
                <p class="mt-3 text-sm text-gray-500">Harga kamar mengikuti status AC.</p>
            </section>
        @endif

        @if ($lease)
            <section class="hk-kartu">
                <h2 class="hk-judul">Tagihan</h2>
                @if ($berjalan)
                    @php($sb = $berjalan->statusTampil())
                    <div class="mt-4 rounded-xl bg-primary-50 p-4">
                        <span class="block text-sm text-gray-500">Periode {{ $berjalan->labelPeriode() }}</span>
                        <span class="mt-1 block text-2xl font-bold tabular-nums text-gray-950">{{ $F::rupiah($berjalan->jumlah) }}</span>
                        <span class="mt-2 flex flex-wrap items-center gap-3 text-sm"><x-filament::badge :color="$L::WARNA_TAGIHAN[$sb]">{{ \App\Models\Bill::STATUS[$sb] }}</x-filament::badge>
                            <span class="text-gray-500">Jatuh tempo {{ $F::tanggal($berjalan->jatuh_tempo) }}@if ($berjalan->status !== 'lunas'), {{ \App\Services\PopupService::sisaHari($berjalan) }}@endif</span></span>
                    </div>
                    <dl class="mt-4 text-sm"><x-hk.baris label="Tunggakan">@if ($tunggakan->isEmpty())<span class="text-success-700">Tidak ada</span>@else<span class="text-danger-700">{{ $F::rupiah($tunggakan->sum(fn ($b) => $b->sisa())) }}, {{ $tunggakan->count() }} tagihan</span>@endif</x-hk.baris></dl>
                    @if ($boleh && $berjalan->status !== 'lunas')<x-filament::button tag="a" class="mt-4 w-full" href="/pengurus/tagihan?bayar={{ ($tunggakan->first() ?? $berjalan)->kode }}">Catat pembayaran</x-filament::button>@endif
                @else
                    <p class="mt-3 text-sm text-gray-500">Belum ada tagihan.</p>
                @endif
            </section>
        @endif

        <x-hk.listrik :unit="$u"><x-slot:aksi>@if ($boleh){{ $this->tokenAction }}@endif</x-slot:aksi></x-hk.listrik>
    </div>
</div>
</x-filament-panels::page>
