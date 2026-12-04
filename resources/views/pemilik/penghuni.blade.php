@extends('layouts.pemilik')
@section('judul', $tenant->nama)
@section('isi')
@php($F = \App\Support\Format::class)
@php($o = $tenant->activeOccupancy)
<a href="{{ $o ? route('pemilik.kamar.detail', $o->unit) : route('pemilik.kamar') }}" class="inline-flex min-h-12 items-center gap-2 font-semibold text-emas-700">
    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg> Kembali
</a>
<div class="mt-4 flex items-center gap-5">
    @include('pemilik._avatar', ['t' => $tenant, 'besar' => true])
    <div>
        <h1 class="font-serif text-3xl font-semibold">{{ $tenant->nama }}</h1>
        <p class="mt-1 text-lg text-redup">{{ $o ? $o->unit->namaLengkap().', masuk '.$F::tanggal($o->mulai) : 'Sudah keluar' }}</p>
    </div>
</div>

<dl class="kartu mt-6 grid gap-5 sm:grid-cols-2">
    <div><dt class="text-sm text-redup">No. HP</dt><dd class="text-lg font-semibold tabular-nums">{{ $F::hpLokal($tenant->no_hp) }}</dd></div>
    <div><dt class="text-sm text-redup">Kontak darurat</dt><dd class="text-lg font-semibold">{{ $tenant->labelKontakDarurat() }}</dd></div>
    <div><dt class="text-sm text-redup">Lama tinggal</dt><dd class="text-lg font-semibold">{{ $o ? $F::lamaTinggal($o->mulai) : '-' }}</dd></div>
    <div><dt class="text-sm text-redup">Pekerjaan</dt><dd class="text-lg font-semibold">{{ $tenant->pekerjaan ?: '-' }}</dd></div>
</dl>
@if ($tenant->no_hp)
    <div class="mt-4 grid grid-cols-2 gap-3">
        <a href="tel:+{{ $tenant->no_hp }}" class="tombol-garis min-h-[3.25rem]">Telepon</a>
        <a href="{{ \App\Support\NomorWa::tautan($tenant->no_hp) }}" target="_blank" rel="noopener" class="tombol-wa min-h-[3.25rem]">WhatsApp</a>
    </div>
@endif

<h2 class="mt-10 mb-4 font-serif text-2xl font-semibold">Dokumen</h2>
<div class="grid gap-4 sm:grid-cols-2">
    @forelse ($tenant->activeDocuments as $d)
        <a href="{{ \App\Http\Controllers\BerkasController::tautanDokumen($d) }}" target="_blank" rel="noopener" class="kartu flex min-h-28 items-center gap-4 hover:ring-emas-300">
            <span class="grid size-14 shrink-0 place-items-center rounded-xl bg-teal-900 text-emas-300" aria-hidden="true">
                <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Zm6-10.125a1.875 1.875 0 1 1-3.75 0 1.875 1.875 0 0 1 3.75 0Zm1.294 6.336a6.721 6.721 0 0 1-3.17.789 6.721 6.721 0 0 1-3.168-.789 3.376 3.376 0 0 1 6.338 0Z"/></svg>
            </span>
            <span>
                <span class="block text-xl font-bold">{{ $d->type->nama }}</span>
                <span class="block text-redup">Ketuk untuk lihat</span>
            </span>
        </a>
    @empty
        <p class="kartu text-redup sm:col-span-2">Belum ada dokumen.</p>
    @endforelse
</div>
<p class="mt-3 text-sm text-redup">Dokumen tampil dengan tanda air nama kamu dan setiap pembukaan tercatat.</p>

<h2 class="mt-10 mb-4 font-serif text-2xl font-semibold">Riwayat tinggal</h2>
<ul class="kartu divide-y divide-garis p-0">
    @foreach ($tenant->occupancies as $h)
        <li class="px-6 py-4">
            <p class="font-semibold">{{ $h->unit->namaLengkap() }}</p>
            <p class="text-redup">{{ $F::tanggal($h->mulai) }} sampai {{ $h->selesai ? $F::tanggal($h->selesai) : 'sekarang' }}@if ($h->jenis_akhir === 'pindah'), pindah kamar @elseif ($h->jenis_akhir === 'keluar'), keluar @endif</p>
        </li>
    @endforeach
</ul>

<h2 class="mt-10 mb-4 font-serif text-2xl font-semibold">6 pembayaran terakhir</h2>
<ul class="kartu divide-y divide-garis p-0">
    @forelse ($pembayaran as $bayar)
        <li class="flex items-center justify-between gap-4 px-6 py-4">
            <span>
                <span class="block font-semibold">{{ $bayar->bill->labelPeriode() }}</span>
                <span class="block text-redup">{{ $F::tanggal($bayar->tanggal) }}, {{ \App\Models\Payment::METODE[$bayar->metode] ?? $bayar->metode }}</span>
            </span>
            <span class="text-lg font-bold tabular-nums">{{ $F::rupiah($bayar->jumlah) }}</span>
        </li>
    @empty
        <li class="px-6 py-4 text-redup">Belum ada pembayaran.</li>
    @endforelse
</ul>
@endsection
