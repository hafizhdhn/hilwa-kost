@extends('layouts.pemilik')
@section('judul', 'Kamar')
@section('isi')
<h1 class="font-serif text-3xl font-semibold">Kamar</h1>
<div class="mt-6 grid grid-cols-2 gap-2 rounded-full bg-garis p-1.5" role="tablist">
    @foreach (['kost' => 'Kost', 'kontrakan' => 'Kontrakan'] as $k => $label)
        <a href="{{ route('pemilik.kamar', ['jenis' => $k]) }}" role="tab" aria-selected="{{ $jenis === $k ? 'true' : 'false' }}"
           class="grid min-h-[3.25rem] place-items-center rounded-full text-lg font-semibold {{ $jenis === $k ? 'bg-white text-judul shadow-sm' : 'text-redup' }}">{{ $label }}</a>
    @endforeach
</div>

<div class="mt-6 grid gap-4 sm:grid-cols-2">
    @forelse ($units as $u)
        @php($status = $u->status())
        <a href="{{ route('pemilik.kamar.detail', $u) }}" class="kartu block hover:ring-emas-300">
            <div class="flex items-start justify-between gap-3">
                <p class="text-2xl font-bold text-judul">{{ $u->namaLengkap() }}</p>
                @if ($status === 'perbaikan')
                    <span class="lencana-abu">Perbaikan</span>
                @elseif ($status === 'terisi')
                    <span class="lencana-hijau">Terisi</span>
                @else
                    <span class="lencana-kuning">Kosong</span>
                @endif
            </div>
            @if ($u->active_occupancies_count)
                <p class="mt-3 text-lg">{{ $u->activeOccupancies->pluck('tenant.nama')->take(2)->implode(', ') }}@if ($u->active_occupancies_count > 2) +{{ $u->active_occupancies_count - 2 }}@endif</p>
                <p class="mt-1 text-redup">{{ $u->active_occupancies_count }} dari {{ $u->kapasitas }} orang</p>
                <p class="mt-4">
                    @if ($u->ada_telat)
                        <span class="lencana-merah">Belum bayar</span>
                    @else
                        <span class="lencana-hijau">Sudah bayar</span>
                    @endif
                </p>
            @else
                <p class="mt-3 text-redup">Belum ada penghuni. {{ $u->labelHarga() }}</p>
            @endif
        </a>
    @empty
        <p class="kartu text-redup">Belum ada kamar.</p>
    @endforelse
</div>
@endsection
