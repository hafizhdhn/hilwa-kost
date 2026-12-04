@extends('layouts.pemilik')
@section('judul', $unit->namaLengkap())
@section('isi')
@php($F = \App\Support\Format::class)
<a href="{{ route('pemilik.kamar', ['jenis' => $unit->property->jenis]) }}" class="inline-flex min-h-12 items-center gap-2 font-semibold text-emas-700">
    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg> Kembali
</a>
<h1 class="mt-2 font-serif text-3xl font-semibold">{{ $unit->namaLengkap() }}</h1>
<p class="mt-1 text-lg text-redup">{{ $unit->property->nama }}, {{ $unit->labelHarga() }}</p>

<section class="kartu mt-6">
    <h2 class="text-sm font-semibold tracking-wider text-redup">JATUH TEMPO BERIKUTNYA</h2>
    @if ($tagihan)
        <p class="mt-2 text-2xl font-bold">{{ $F::tanggal($tagihan->jatuh_tempo) }}</p>
        <p class="mt-1 text-lg">{{ $F::rupiah($tagihan->sisa()) }}</p>
        <p class="mt-3">
            @if ($tagihan->isTerlambat()) <span class="lencana-merah">Belum bayar, telat {{ $tagihan->hariTelat() }} hari</span>
            @else <span class="lencana-kuning">Belum bayar</span> @endif
        </p>
    @elseif ($unit->activeLease)
        <p class="mt-2 text-lg"><span class="lencana-hijau">Sudah bayar</span></p>
    @else
        <p class="mt-2 text-lg text-redup">Kamar kosong.</p>
    @endif
</section>

<h2 class="mt-10 mb-4 font-serif text-2xl font-semibold">Penghuni sekarang</h2>
<div class="space-y-4">
    @forelse ($unit->activeOccupancies as $o)
        @php($t = $o->tenant)
        <article class="kartu">
            <a href="{{ route('pemilik.penghuni', $t) }}" class="flex items-center gap-4">
                @include('pemilik._avatar', ['t' => $t])
                <span>
                    <span class="block text-xl font-bold text-judul">{{ $t->nama }}</span>
                    <span class="block text-redup">Masuk {{ $F::tanggal($o->mulai) }}@if ($unit->activeLease?->penanggung_jawab_id === $t->id), penanggung jawab @endif</span>
                </span>
            </a>
            @if ($t->no_hp)
                <p class="mt-4 text-lg tabular-nums">{{ $F::hpLokal($t->no_hp) }}</p>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <a href="tel:+{{ $t->no_hp }}" class="tombol-garis min-h-[3.25rem]">Telepon</a>
                    <a href="{{ \App\Support\NomorWa::tautan($t->no_hp) }}" target="_blank" rel="noopener" class="tombol-wa min-h-[3.25rem]">WhatsApp</a>
                </div>
            @endif
        </article>
    @empty
        <p class="kartu text-redup">Belum ada penghuni.</p>
    @endforelse
</div>

<h2 class="mt-10 mb-4 font-serif text-2xl font-semibold">Penghuni sebelumnya</h2>
<ul class="kartu divide-y divide-garis p-0">
    @forelse ($riwayat as $o)
        <li class="px-6 py-4">
            <p class="font-semibold">{{ $o->tenant->nama }}</p>
            <p class="text-redup">{{ $F::tanggal($o->mulai) }} sampai {{ $F::tanggal($o->selesai) }}, {{ $o->jenis_akhir === 'pindah' ? 'pindah kamar' : 'keluar' }}</p>
        </li>
    @empty
        <li class="px-6 py-4 text-redup">Belum ada riwayat.</li>
    @endforelse
</ul>
@endsection
