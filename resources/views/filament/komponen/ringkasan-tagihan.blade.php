@php($F = \App\Support\Format::class)
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ([
        ['Terlambat', $r['terlambat'], $r['terlambat_n'].' tagihan', 'heroicon-o-exclamation-triangle', 'bg-red-50 text-red-700'],
        ['Belum bayar', $r['belum'], $r['belum_n'].' tagihan sampai akhir bulan', 'heroicon-o-receipt-percent', 'bg-amber-50 text-amber-700'],
        ['Sebagian', $r['sebagian'], $r['sebagian_n'].' tagihan, sisa yang belum dibayar', 'heroicon-o-banknotes', 'bg-sky-50 text-sky-700'],
        ['Lunas bulan ini', $r['lunas'], $r['lunas_n'].' tagihan', 'heroicon-o-check', 'bg-green-50 text-green-700'],
    ] as [$judul, $nilai, $ket, $ikon, $warna])
        <div class="hk-kartu">
            <p class="flex items-center gap-3 text-sm font-medium text-gray-700">
                <span class="grid size-9 place-items-center rounded-lg {{ $warna }}"><x-filament::icon :icon="$ikon" class="size-5" /></span>
                {{ $judul }}
            </p>
            <p class="mt-3 text-2xl font-bold tabular-nums text-gray-950">{{ $F::rupiah($nilai) }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ $ket }}</p>
        </div>
    @endforeach
</div>
