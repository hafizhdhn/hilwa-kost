@php($sisaHari = $b->hariLagi())
<article class="kartu flex flex-col {{ $b->isTerlambat() ? 'ring-merah/40!' : '' }}">
    <div class="flex items-start justify-between gap-4">
        <div>
            <p class="text-xl font-bold text-judul">{{ $b->lease->unit->namaLengkap() }}</p>
            <p class="mt-1 text-redup">{{ $b->lease->penanggungJawab->nama }}</p>
        </div>
        @if ($b->isTerlambat())
            <span class="lencana-merah">Telat {{ $b->hariTelat() }} hari</span>
        @elseif ($sisaHari === 0)
            <span class="lencana-kuning">Hari ini</span>
        @else
            <span class="lencana-kuning">{{ $sisaHari }} hari lagi</span>
        @endif
    </div>
    <dl class="mt-4 flex flex-wrap justify-between gap-x-6 gap-y-3">
        <div><dt class="text-sm text-redup">Jumlah</dt><dd class="text-2xl font-bold tabular-nums text-judul">{{ \App\Support\Format::rupiah($b->sisa()) }}</dd></div>
        <div><dt class="text-sm text-redup">Jatuh tempo</dt><dd class="text-lg font-semibold">{{ \App\Support\Format::tanggal($b->jatuh_tempo) }}</dd></div>
    </dl>
    @if ($tombol ?? true)
        <div class="mt-auto grid grid-cols-2 gap-3 pt-5 {{ ($rapat ?? false) ? 'lg:grid-cols-1' : '' }}">
            <a href="{{ route('tagihan.wa', $b->kode) }}" target="_blank" rel="noopener" class="tombol-wa min-h-[3.25rem]">
                <svg class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.9 9.9 0 0 0 4.74 1.21c5.46 0 9.91-4.45 9.91-9.91C21.95 6.45 17.5 2 12.04 2Zm5.8 14.06c-.24.68-1.42 1.3-1.95 1.34-.5.05-.97.23-3.27-.68-2.77-1.09-4.52-3.93-4.66-4.11-.13-.18-1.11-1.48-1.11-2.82 0-1.34.7-2 .95-2.27.25-.27.54-.34.72-.34l.52.01c.17 0 .39-.06.61.46.23.54.77 1.88.84 2.02.07.14.11.3.02.48-.09.18-.14.3-.27.46-.14.16-.29.36-.41.48-.14.14-.28.28-.12.56.16.27.7 1.16 1.51 1.88 1.04.93 1.92 1.21 2.19 1.35.27.14.43.11.59-.07.16-.18.68-.79.86-1.07.18-.27.36-.23.61-.14.25.09 1.58.75 1.85.88.27.14.45.2.52.32.07.11.07.66-.17 1.33Z"/></svg>
                Ingatkan via WA
            </a>
            @php($hp = $b->lease->penanggungJawab->no_hp)
            <a href="{{ $hp ? 'tel:+'.$hp : '#' }}" class="tombol-garis min-h-[3.25rem] @if (! $hp) pointer-events-none opacity-50 @endif" @if (! $hp) aria-disabled="true" @endif>
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"/></svg>
                Telepon
            </a>
        </div>
    @endif
</article>
