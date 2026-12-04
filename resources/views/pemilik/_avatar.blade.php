@php($ukuranKelas = $besar ?? false ? 'size-20 text-2xl' : 'size-12 text-base')
@if ($t->foto_path)
    <img src="{{ route('berkas.foto-penghuni', $t) }}" alt="" class="{{ $ukuranKelas }} shrink-0 rounded-full object-cover" loading="lazy">
@else
    <span class="{{ $ukuranKelas }} grid shrink-0 place-items-center rounded-full bg-emas-100 font-bold text-emas-700" aria-hidden="true">{{ \App\Support\Format::inisial($t->nama) }}</span>
@endif
