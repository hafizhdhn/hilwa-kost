@extends('layouts.penghuni')
@section('judul', 'Tagihan tidak ditemukan')
@section('judul_hp', 'Detail Tagihan')
@section('kembali', route('penghuni.tagihan'))
@section('isi')
@include('penghuni._kembali')
@include('penghuni._kosong', ['tag' => 'h1', 'ikon' => 'heroicon-o-magnifying-glass', 'judul' => 'Tagihan tidak ditemukan', 'teks' => 'Tagihan ini tidak ada atau bukan milik akun kamu.', 'tombol' => 'Kembali ke Tagihan Saya', 'tujuan' => route('penghuni.tagihan')])
@endsection
