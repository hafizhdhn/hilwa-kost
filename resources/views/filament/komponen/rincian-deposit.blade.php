@php($F = \App\Support\Format::class)
<div class="grid gap-3 text-sm">
    @foreach ($daftar as $d)
        @php($st = $d->status())
        @continue($st === 'belum_kembali')
        <div class="rounded-xl border border-gray-200 p-4">
            <div class="flex items-center justify-between gap-3"><p class="font-semibold text-gray-950">{{ $d->nama() }}</p><p class="font-semibold tabular-nums">{{ $F::rupiah($d->jumlah) }}</p></div>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <x-filament::badge :color="\App\Filament\Support\Lencana::WARNA_DEPOSIT[$st]">{{ \App\Models\Deposit::STATUS[$st] }}</x-filament::badge>
                @if ($st === 'kembali')<span class="text-gray-500">{{ $F::rupiah($d->dikembalikan) }} pada {{ $F::tanggal($d->dikembalikan_tanggal) }}{{ $d->potongan ? ', dipotong '.$F::rupiah($d->potongan).': '.$d->alasan_potongan : '' }}</span>@endif
            </div>
        </div>
    @endforeach
    <p class="text-gray-500">Pengembalian tercatat otomatis di Pengeluaran, kategori Pengembalian deposit.</p>
</div>
