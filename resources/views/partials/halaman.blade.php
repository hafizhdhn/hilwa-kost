{{-- Nomor halaman untuk Mode Pemilik dan Mode Penghuni. $h: paginator, $satuan: sebutan isi daftar, $jangkar: id bagian (opsional). --}}
@php
    $h = isset($jangkar) ? $h->fragment($jangkar) : $h;
    $bulat = 'grid size-11 place-items-center rounded-full ';
    $panah = $bulat.'border border-[#8B857B] bg-white text-judul hover:bg-krem';
    $mati = $bulat.'border border-garis text-garis';
@endphp
<div class="mt-6 flex flex-wrap items-center justify-between gap-4">
    <p class="text-sm text-redup">Menampilkan {{ $h->count() }} dari {{ $h->total() }} {{ $satuan }}</p>
    @if ($h->hasPages())
        <nav class="flex items-center gap-1" aria-label="Halaman {{ $satuan }}">
            @if ($h->onFirstPage())<span class="{{ $mati }}" aria-hidden="true"><x-heroicon-o-chevron-left class="size-4" /></span>
            @else<a href="{{ $h->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya" class="{{ $panah }}"><x-heroicon-o-chevron-left class="size-4" aria-hidden="true" /></a>@endif
            @foreach (range(max(1, $h->currentPage() - 1), min($h->lastPage(), $h->currentPage() + 1)) as $n)
                <a href="{{ $h->url($n) }}" @if ($n === $h->currentPage()) aria-current="page" @endif aria-label="Halaman {{ $n }}" class="{{ $bulat }} text-sm font-semibold {{ $n === $h->currentPage() ? 'bg-emas-600 text-white' : 'text-judul hover:bg-white' }}">{{ $n }}</a>
            @endforeach
            @if ($h->hasMorePages())<a href="{{ $h->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya" class="{{ $panah }}"><x-heroicon-o-chevron-right class="size-4" aria-hidden="true" /></a>
            @else<span class="{{ $mati }}" aria-hidden="true"><x-heroicon-o-chevron-right class="size-4" /></span>@endif
        </nav>
    @endif
</div>
