@php
    $F = \App\Support\Format::class;
    $warna = [
        'terlambat' => 'bg-red-50 text-red-700 ring-red-200',
        'belum_bayar' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'sebagian' => 'bg-sky-50 text-sky-800 ring-sky-200',
        'lunas' => 'bg-green-50 text-green-800 ring-green-200',
    ];
@endphp
<section class="hk-kartu p-0! overflow-hidden" aria-label="Kalender jatuh tempo">
    <div class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
        <div class="flex items-center gap-3">
            <x-filament::icon-button icon="heroicon-o-chevron-left" color="gray" wire:click="geserBulan(-1)" label="Bulan sebelumnya" />
            <h2 class="min-w-40 text-center text-lg font-semibold text-gray-950">{{ $F::bulanTahun($bulan) }}</h2>
            <x-filament::icon-button icon="heroicon-o-chevron-right" color="gray" wire:click="geserBulan(1)" label="Bulan berikutnya" />
        </div>
        <ul class="flex flex-wrap gap-4 text-xs text-gray-600">
            @foreach (['terlambat' => 'Terlambat', 'belum_bayar' => 'Belum bayar', 'sebagian' => 'Sebagian', 'lunas' => 'Lunas'] as $k => $l)
                <li class="flex items-center gap-1.5"><span class="size-2.5 rounded-full {{ ['terlambat' => 'bg-red-600', 'belum_bayar' => 'bg-amber-600', 'sebagian' => 'bg-sky-600', 'lunas' => 'bg-green-600'][$k] }}"></span>{{ $l }}</li>
            @endforeach
        </ul>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] table-fixed border-collapse text-sm">
            <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500">
                <tr>@foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $h)<th scope="col" class="border-t border-gray-200 px-3 py-2">{{ $h }}</th>@endforeach</tr>
            </thead>
            <tbody>
                @foreach ($minggu as $baris)
                    <tr>
                        @foreach ($baris as $hari)
                            @php($lain = $hari->month !== $bulan->month)
                            @php($isi = $tagihan->get($hari->toDateString(), collect()))
                            <td class="h-28 border border-gray-200 px-2 py-2 align-top first:border-l-0 last:border-r-0 {{ $hari->equalTo($hariIni) ? 'bg-primary-50' : '' }}">
                                <p class="mb-1.5 px-1 {{ $lain ? 'text-xs text-gray-400' : 'text-gray-700' }} {{ $hari->equalTo($hariIni) ? 'font-bold text-primary-700' : '' }}">{{ $lain ? $hari->day.' '.$F::BULAN_PENDEK[$hari->month] : $hari->day }}</p>
                                <div class="grid gap-1">
                                    @foreach ($isi as $b)
                                        @php($st = $b->statusTampil($hariIni))
                                        @php($label = $b->lease->unit->nomor.' '.explode(' ', $b->lease->penanggungJawab?->nama ?? '-')[0].($b->cicilan_ke ? ' '.$b->cicilan_ke.'/'.$b->lease->cicilan_jumlah : ''))
                                        @php($judul = $b->lease->unit->namaLengkap().', '.($b->lease->penanggungJawab?->nama ?? '-').', sisa '.$F::rupiah($b->sisa()).', '.(\App\Models\Bill::STATUS[$st] ?? $st))
                                        @if (in_array($b->status, \App\Models\Bill::BELUM_LUNAS, true) && auth()->user()->isPengurus())
                                            <button type="button" wire:click="mountAction('bayar', { kode: '{{ $b->kode }}' })" title="{{ $judul }}. Klik untuk catat pembayaran."
                                                class="truncate rounded-full px-2.5 py-1 text-left text-xs font-medium ring-1 hover:brightness-95 {{ $warna[$st] ?? '' }}">{{ $label }}</button>
                                        @else
                                            <span title="{{ $judul }}" class="truncate rounded-full px-2.5 py-1 text-xs font-medium ring-1 {{ $warna[$st] ?? '' }}">{{ $label }}</span>
                                        @endif
                                    @endforeach
                                </div>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
<p class="mt-3 text-xs text-gray-500">Klik tagihan yang belum lunas untuk mencatat pembayaran. Tagihan terlambat dari bulan sebelumnya tetap tampil di tampilan Daftar.</p>
