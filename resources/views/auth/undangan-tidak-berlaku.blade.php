@extends('layouts.tamu')
@section('judul', 'Tautan tidak berlaku')
@include('auth._panel-penghuni')
@section('isi')
<h1 class="font-serif text-4xl font-semibold">Tautan tidak berlaku</h1>
<p class="mt-3 text-redup">Tautan ini sudah dipakai atau sudah lewat {{ $batas }}. Minta tautan baru ke Pengurus, ya.</p>
@if ($kontak)
    <a href="{{ \App\Support\NomorWa::tautan($kontak, 'Assalamualaikum, tautan akun Hilwa Kost saya sudah tidak berlaku. Boleh minta tautan baru?') }}" target="_blank" rel="noopener noreferrer" class="tombol-utama mt-8 w-full">@include('penghuni._ikon-wa')Hubungi Pengurus</a>
@endif
<a href="{{ route('login') }}" class="tombol mt-3 w-full text-emas-700 hover:bg-white">Kembali ke halaman Masuk</a>
@endsection
