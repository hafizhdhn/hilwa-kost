@props(['terang' => false, 'ukuran' => 40])
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-3']) }}>
    <img src="/ikon/favicon.svg" alt="" width="{{ $ukuran }}" height="{{ $ukuran }}" class="shrink-0">
    <span class="leading-tight">
        <span class="block font-serif text-xl font-semibold {{ $terang ? 'text-white' : 'text-judul' }}">Hilwa Kost</span>
        <span class="block text-[0.625rem] font-semibold tracking-[0.2em] {{ $terang ? 'text-emas-300' : 'text-emas-600' }}">KOST &amp; KONTRAKAN</span>
    </span>
</span>
