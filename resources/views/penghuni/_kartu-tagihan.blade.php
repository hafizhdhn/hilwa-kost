{{-- Kartu tagihan gelap untuk Beranda dan rincian. $kolom: daftar [label, nilai]. --}}
<section class="rounded-3xl bg-teal-950 p-6 text-white lg:p-8" aria-label="{{ $judul }}">
    <div class="flex items-start justify-between gap-4">
        <p class="font-medium text-emas-300">{{ $judul }}</p>
        @include('penghuni._lencana', ['t' => $t])
    </div>
    <p class="mt-4 text-4xl font-bold tabular-nums">{{ \App\Support\Format::rupiah($angka) }}</p>
    <p class="mt-2 text-white/80">{{ $keterangan }}</p>
    <dl class="mt-6 grid gap-3 border-t border-white/15 pt-5 sm:grid-cols-3 sm:gap-6">
        @foreach ($kolom as [$label, $nilai])
            <div class="flex items-baseline justify-between gap-4 sm:block"><dt class="text-sm text-white/75">{{ $label }}</dt><dd class="text-right font-semibold sm:mt-1 sm:text-left">{{ $nilai }}</dd></div>
        @endforeach
    </dl>
    @isset($tujuan)
        <a href="{{ $tujuan }}" class="tombol-utama mt-6 w-full sm:w-auto">Lihat rincian</a>
    @endisset
</section>
