@extends('layouts.penghuni')
@section('judul', 'Kamu tidak punya akses')
@section('isi')
@php($khusus = request()->is('pemilik', 'pemilik/*') ? 'Halaman ini khusus untuk Pemilik. ' : (request()->is('penghuni', 'penghuni/*') ? '' : 'Halaman ini khusus untuk Pengurus. '))
@include('penghuni._kosong', ['tag' => 'h1', 'ikon' => 'heroicon-o-shield-check', 'judul' => 'Kamu tidak punya akses', 'teks' => $khusus.'Akun kamu hanya bisa melihat tagihan sendiri.', 'tombol' => 'Kembali ke Beranda', 'tujuan' => route('penghuni.beranda')])
@endsection
