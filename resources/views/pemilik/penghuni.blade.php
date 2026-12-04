@extends('layouts.pemilik')
@section('judul', $tenant->nama)
@section('isi')
@php($F = \App\Support\Format::class)
@php($o = $tenant->activeOccupancy)
@php($kembali = $o ? route('pemilik.kamar.detail', $o->unit) : route('pemilik.kamar'))
@php($panggilan = explode(' ', $tenant->nama)[0])
<a href="{{ $kembali }}" class="inline-flex min-h-12 items-center gap-2 font-semibold text-emas-700 lg:hidden">
    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg> Kembali
</a>
<div class="mt-2 flex flex-wrap items-start justify-between gap-4 lg:mt-0">
    <div>
        <h1 class="font-serif text-3xl font-semibold lg:text-4xl">{{ $tenant->nama }}</h1>
        <p class="mt-1 text-lg text-redup">{{ $o ? $o->unit->namaLengkap().', '.$o->unit->property->nama : 'Sudah keluar' }}</p>
    </div>
    <a href="{{ $kembali }}" class="tombol-garis hidden min-h-[3.25rem] lg:inline-flex">
        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg> Kembali
    </a>
</div>

<div class="kartu mt-6 flex flex-col gap-5 sm:flex-row sm:items-center lg:mt-8">
    @include('pemilik._avatar', ['t' => $tenant, 'besar' => true])
    <dl class="grid flex-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
        <div><dt class="text-sm text-redup">Masuk</dt><dd class="text-lg font-semibold">{{ $o ? $F::tanggal($o->mulai) : '-' }}</dd></div>
        <div><dt class="text-sm text-redup">Lama tinggal</dt><dd class="text-lg font-semibold">{{ $o ? $F::lamaTinggal($o->mulai) : '-' }}</dd></div>
        <div><dt class="text-sm text-redup">No. HP</dt><dd class="text-lg font-semibold tabular-nums">{{ $F::hpLokal($tenant->no_hp) }}</dd></div>
        <div><dt class="text-sm text-redup">Kontak darurat</dt><dd class="text-lg font-semibold">{{ $tenant->labelKontakDarurat() }}</dd></div>
    </dl>
</div>
@if ($tenant->no_hp)
    <div class="mt-4 grid grid-cols-2 gap-3 lg:gap-6">
        <a href="tel:+{{ $tenant->no_hp }}" class="tombol-garis min-h-[3.25rem]">Telepon {{ $panggilan }}</a>
        <a href="{{ \App\Support\NomorWa::tautan($tenant->no_hp) }}" target="_blank" rel="noopener" class="tombol-wa min-h-[3.25rem]">WhatsApp {{ $panggilan }}</a>
    </div>
@endif

<h2 class="mt-10 font-serif text-2xl font-semibold">Dokumen</h2>
<p class="mt-1 mb-4 text-redup">Ketuk kartu untuk melihat. Dokumen tampil dengan tanda air nama kamu dan setiap pembukaan tercatat.</p>
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
    @forelse ($tenant->activeDocuments as $d)
        <a href="{{ \App\Http\Controllers\BerkasController::tautanDokumen($d) }}" target="_blank" rel="noopener" class="kartu flex min-h-28 items-center gap-4 hover:ring-emas-300 lg:flex-col lg:justify-center lg:text-center">
            <span class="grid size-14 shrink-0 place-items-center rounded-xl bg-emas-100 text-emas-700" aria-hidden="true">
                <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Zm6-10.125a1.875 1.875 0 1 1-3.75 0 1.875 1.875 0 0 1 3.75 0Zm1.294 6.336a6.721 6.721 0 0 1-3.17.789 6.721 6.721 0 0 1-3.168-.789 3.376 3.376 0 0 1 6.338 0Z"/></svg>
            </span>
            <span>
                <span class="block text-xl font-bold">{{ $d->type->nama }}</span>
                <span class="mt-1 inline-flex items-center gap-2 font-semibold text-emas-700">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                    Lihat
                </span>
            </span>
        </a>
    @empty
        <p class="kartu text-redup sm:col-span-2 lg:col-span-3">Belum ada dokumen.</p>
    @endforelse
</div>

<div class="mt-10 grid gap-6 lg:grid-cols-2">
    <section class="kartu" aria-labelledby="judul-riwayat">
        <h2 id="judul-riwayat" class="text-xl font-semibold">Riwayat tinggal</h2>
        <ul class="mt-4 divide-y divide-garis rounded-xl ring-1 ring-garis">
            @foreach ($tenant->occupancies as $h)
                <li class="flex items-start gap-4 px-5 py-4">
                    <span class="mt-0.5 grid size-10 shrink-0 place-items-center rounded-lg bg-emas-100 text-emas-700" aria-hidden="true">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                    </span>
                    <span>
                        <span class="block font-semibold">{{ $h->unit->namaLengkap() }}</span>
                        <span class="block text-redup">{{ $F::tanggal($h->mulai) }} sampai {{ $h->selesai ? $F::tanggal($h->selesai) : 'sekarang' }}@if ($h->jenis_akhir === 'pindah'), pindah kamar @elseif ($h->jenis_akhir === 'keluar'), keluar @endif</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="kartu" aria-labelledby="judul-bayar">
        <h2 id="judul-bayar" class="text-xl font-semibold">Riwayat bayar</h2>
        <p class="text-redup">6 terakhir</p>
        <ul class="mt-3 divide-y divide-garis">
            @forelse ($pembayaran as $bayar)
                <li class="flex items-center justify-between gap-4 py-3">
                    <span>
                        <span class="block font-semibold">{{ $bayar->bill->labelPeriode() }}</span>
                        <span class="block text-redup">{{ $F::tanggal($bayar->tanggal) }}, {{ \App\Models\Payment::METODE[$bayar->metode] ?? $bayar->metode }}</span>
                    </span>
                    <span class="text-lg font-bold tabular-nums">{{ $F::rupiah($bayar->jumlah) }}</span>
                </li>
            @empty
                <li class="py-3 text-redup">Belum ada pembayaran.</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
