@extends('layouts.penghuni')
@section('judul', 'Tagihan Saya')
@section('judul_hp', 'Tagihan Saya')
@section('isi')
@php
    $F = \App\Support\Format::class;
    $h = $d['halaman'];
    $tab = 'inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold ';
    $bayar = fn (array $t) => $t['status'] === 'lunas' ? $F::tanggal($t['tanggal_bayar']) : ($t['terbayar'] > 0 ? 'Sisa '.$F::rupiah($t['sisa']) : 'Belum dibayar');
@endphp
<h1 class="font-serif text-3xl font-semibold lg:text-4xl">Tagihan Saya</h1>
<p class="mt-2 text-redup">Semua tagihan dan tanggal pembayaran kamu.</p>

@if ($d['tahun'] === [])
    <div class="mt-6 lg:mt-8">
        @if ($bukanPj)
            @include('penghuni._kosong', ['ikon' => 'heroicon-o-information-circle', 'judul' => 'Tagihan kamar diurus penanggung jawab', 'teks' => 'Tagihan kamar dibayar oleh penanggung jawab kamar, jadi rinciannya tidak ditampilkan di akun kamu.'])
        @else
            @include('penghuni._kosong', ['ikon' => 'heroicon-o-receipt-percent', 'judul' => 'Belum ada tagihan', 'teks' => 'Tagihan pertama akan muncul di sini setelah dibuat oleh Pengurus.'])
        @endif
    </div>
@else
    <dl class="mt-6 grid grid-cols-2 gap-3 lg:mt-8 lg:gap-6">
        <div class="kartu p-4 sm:p-6"><dt class="text-sm text-redup">Belum dibayar</dt><dd class="mt-1 text-lg font-bold tabular-nums text-judul sm:text-2xl lg:text-3xl">{{ $F::rupiah($d['belum']['total']) }}</dd><dd class="mt-1 text-sm text-redup">{{ $d['belum']['jumlah'] ? $d['belum']['jumlah'].' tagihan' : 'Semua sudah lunas' }}</dd></div>
        <div class="kartu p-4 sm:p-6"><dt class="text-sm text-redup">Jatuh tempo berikutnya</dt><dd class="mt-1 text-lg font-bold text-judul sm:text-2xl lg:text-3xl">{{ $F::tanggal($d['belum']['terdekat']) }}</dd><dd class="mt-1 text-sm text-redup">{{ $d['belum']['sisa_hari'] ? ucfirst($d['belum']['sisa_hari']) : 'Belum ada tagihan baru' }}</dd></div>
    </dl>

    <nav class="mt-6 inline-flex max-w-full gap-1 overflow-x-auto rounded-full p-1 ring-1 ring-garis lg:mt-8" aria-label="Saring menurut tahun">
        <a href="{{ route('penghuni.tagihan') }}" @if (! $d['dipilih']) aria-current="true" @endif class="{{ $tab }}{{ $d['dipilih'] ? 'text-redup hover:text-judul' : 'bg-white text-emas-700 shadow-sm' }}">Semua</a>
        @foreach ($d['tahun'] as $th)
            <a href="{{ route('penghuni.tagihan', ['tahun' => $th]) }}" @if ($d['dipilih'] === $th) aria-current="true" @endif class="{{ $tab }}{{ $d['dipilih'] === $th ? 'bg-white text-emas-700 shadow-sm' : 'text-redup hover:text-judul' }}">{{ $th }}</a>
        @endforeach
    </nav>

    <ul class="mt-5 space-y-4 md:hidden">
        @foreach ($h as $t)
            <li><a href="{{ route('penghuni.tagihan.detail', $t['kode']) }}" class="kartu block p-5 hover:ring-emas-300" aria-label="Rincian tagihan {{ $t['periode'] }}">
                <span class="flex items-center justify-between gap-3"><span class="font-semibold text-judul">{{ $t['periode'] }}</span>@include('penghuni._lencana', ['t' => $t])</span>
                @foreach (['Jumlah' => $F::rupiah($t['jumlah']), 'Jatuh tempo' => $F::tanggal($t['jatuh_tempo']), 'Tanggal bayar' => $bayar($t)] as $label => $nilai)
                    <span class="mt-3 flex justify-between gap-4 text-sm"><span class="text-redup">{{ $label }}</span><span class="font-semibold text-judul">{{ $nilai }}</span></span>
                @endforeach
            </a></li>
        @endforeach
    </ul>

    <div class="mt-6 hidden overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-black/5 md:block">
        <table class="w-full text-left">
            <thead class="border-b border-garis bg-[#FAF8F4] text-sm text-redup"><tr>
                @foreach (['Periode', 'Jatuh tempo', 'Jumlah', 'Status', 'Tanggal bayar'] as $k)<th scope="col" class="px-5 py-3.5 font-medium">{{ $k }}</th>@endforeach
                <th scope="col" class="px-5 py-3.5"><span class="sr-only">Aksi</span></th>
            </tr></thead>
            <tbody class="divide-y divide-garis">
                @foreach ($h as $t)
                    <tr>
                        <th scope="row" class="px-5 py-4 font-semibold text-judul">{{ $t['periode'] }}</th>
                        <td class="whitespace-nowrap px-5 py-4">{{ $F::tanggal($t['jatuh_tempo']) }}</td>
                        <td class="px-5 py-4 tabular-nums">{{ $F::rupiah($t['jumlah']) }}</td>
                        <td class="px-5 py-4">@include('penghuni._lencana', ['t' => $t])</td>
                        <td class="whitespace-nowrap px-5 py-4 {{ $t['status'] === 'lunas' ? '' : 'text-redup' }}">{{ $bayar($t) }}</td>
                        <td class="px-5 py-2 text-right"><a href="{{ route('penghuni.tagihan.detail', $t['kode']) }}" class="inline-flex min-h-11 items-center px-3 font-semibold text-emas-700 hover:underline" aria-label="Rincian tagihan {{ $t['periode'] }}">Rincian</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @include('partials.halaman', ['h' => $h, 'satuan' => 'tagihan'])
@endif
@endsection
