<div class="kartu flex flex-col items-center px-6 py-12 text-center lg:py-16">
    <span class="grid size-16 place-items-center rounded-full bg-[#FAF4EA] text-emas-700"><x-dynamic-component :component="$ikon" class="size-7" aria-hidden="true" /></span>
    <{{ $tag ?? 'h2' }} class="mt-5 text-xl font-semibold text-judul">{{ $judul }}</{{ $tag ?? 'h2' }}>
    <p class="mt-2 max-w-md leading-relaxed text-redup">{{ $teks }}</p>
    @isset($tombol)<a href="{{ $tujuan }}" class="tombol-utama mt-6">{{ $tombol }}</a>@endisset
</div>
