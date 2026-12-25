<li class="flex items-center gap-4 px-5 py-4 lg:px-6">
    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-hijau-muda text-hijau"><x-heroicon-o-check-circle class="size-5" aria-hidden="true" /></span>
    <div class="min-w-0 flex-1"><p class="font-semibold text-judul">{{ $atas }}</p><p class="mt-0.5 text-sm text-redup">{{ $bawah }}</p></div>
    <p class="shrink-0 font-semibold tabular-nums text-judul">{{ \App\Support\Format::rupiah($jumlah) }}</p>
</li>
