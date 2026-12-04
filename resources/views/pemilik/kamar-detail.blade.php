@extends('layouts.pemilik')
@section('judul', $unit->namaLengkap())
@section('isi')
@php($F = \App\Support\Format::class)
@php($foto = \App\Filament\Resources\Kamar\KamarResource::urlFoto($unit->foto_path))
@php($kembali = route('pemilik.kamar', ['jenis' => $unit->property->jenis]))
<a href="{{ $kembali }}" class="inline-flex min-h-12 items-center gap-2 font-semibold text-emas-700 lg:hidden">
    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg> Kembali
</a>
<div class="mt-2 flex flex-wrap items-start justify-between gap-4 lg:mt-0">
    <div>
        <h1 class="font-serif text-3xl font-semibold lg:text-4xl">{{ $unit->namaLengkap() }}</h1>
        <p class="mt-1 text-lg text-redup">{{ $unit->property->nama }}{{ $unit->lantai ? ', Lantai '.$unit->lantai : '' }}</p>
    </div>
    <a href="{{ $kembali }}" class="tombol-garis hidden min-h-[3.25rem] lg:inline-flex">
        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg> Kembali ke Kamar
    </a>
</div>

@if ($foto)
    <img src="{{ $foto }}" alt="Foto {{ $unit->namaLengkap() }}" class="mt-6 aspect-[16/9] w-full rounded-2xl object-cover lg:aspect-[21/8]" loading="lazy">
@endif

<div class="mt-6 grid gap-6 lg:mt-8 lg:grid-cols-3">
    <section class="kartu lg:order-2 lg:self-start" aria-labelledby="judul-sewa">
        <h2 id="judul-sewa" class="text-xl font-semibold">Sewa</h2>
        <p class="mt-2 text-2xl font-bold">{{ $unit->labelHarga() }}</p>
        <div class="mt-4 rounded-xl p-4 {{ $tagihan?->isTerlambat() ? 'bg-merah-muda' : ($tagihan ? 'bg-kuning-muda' : 'bg-hijau-muda') }}">
            @if ($tagihan)
                <p class="font-semibold {{ $tagihan->isTerlambat() ? 'text-merah' : 'text-kuning' }}">Jatuh tempo berikutnya</p>
                <p class="mt-1 text-lg font-bold">{{ $F::tanggal($tagihan->jatuh_tempo) }}</p>
                <p class="text-lg tabular-nums">{{ $F::rupiah($tagihan->sisa()) }}</p>
                <p class="mt-3">
                    @if ($tagihan->isTerlambat()) <span class="lencana-merah">Belum bayar, telat {{ $tagihan->hariTelat() }} hari</span>
                    @else <span class="lencana-kuning">Belum bayar, {{ $tagihan->hariLagi() === 0 ? 'hari ini' : $tagihan->hariLagi().' hari lagi' }}</span> @endif
                </p>
            @elseif ($unit->activeLease)
                <p class="text-lg font-semibold text-hijau">Sudah bayar</p>
            @else
                <p class="text-lg text-redup">Kamar kosong.</p>
            @endif
        </div>
    </section>

    <div class="grid content-start gap-6 lg:order-1 lg:col-span-2">
        <section class="kartu" aria-labelledby="judul-sekarang">
            <h2 id="judul-sekarang" class="text-xl font-semibold">Penghuni sekarang</h2>
            <div class="mt-4 space-y-6">
                @forelse ($unit->activeOccupancies as $o)
                    @php($t = $o->tenant)
                    <article>
                        <a href="{{ route('pemilik.penghuni', $t) }}" class="flex items-center justify-between gap-4 rounded-xl hover:bg-krem">
                            <span class="flex items-center gap-4">
                                @include('pemilik._avatar', ['t' => $t, 'besar' => true])
                                <span>
                                    <span class="block text-xl font-bold text-judul">{{ $t->nama }}</span>
                                    <span class="block text-redup">Masuk {{ $F::tanggal($o->mulai) }}@if ($unit->activeLease?->penanggung_jawab_id === $t->id), penanggung jawab @endif</span>
                                    @if ($t->no_hp)<span class="block font-semibold tabular-nums">{{ $F::hpLokal($t->no_hp) }}</span>@endif
                                </span>
                            </span>
                            <svg class="size-6 shrink-0 text-redup" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
                        </a>
                        @if ($t->no_hp)
                            <div class="mt-4 grid grid-cols-2 gap-3">
                                <a href="tel:+{{ $t->no_hp }}" class="tombol-garis min-h-[3.25rem]">Telepon</a>
                                <a href="{{ \App\Support\NomorWa::tautan($t->no_hp) }}" target="_blank" rel="noopener" class="tombol-wa min-h-[3.25rem]">WhatsApp</a>
                            </div>
                        @endif
                    </article>
                @empty
                    <p class="text-redup">Belum ada penghuni.</p>
                @endforelse
            </div>
        </section>

        <section class="kartu" aria-labelledby="judul-sebelumnya">
            <h2 id="judul-sebelumnya" class="text-xl font-semibold">Penghuni sebelumnya</h2>
            <ul class="mt-4 divide-y divide-garis rounded-xl ring-1 ring-garis">
                @forelse ($riwayat as $o)
                    <li class="flex items-center gap-4 px-5 py-4">
                        @include('pemilik._avatar', ['t' => $o->tenant])
                        <span>
                            <span class="block font-semibold">{{ $o->tenant->nama }}</span>
                            <span class="block text-redup">{{ $F::tanggal($o->mulai) }} sampai {{ $F::tanggal($o->selesai) }}, {{ $o->jenis_akhir === 'pindah' ? 'pindah kamar' : 'keluar' }}{{ $o->alasan ? ', '.mb_strtolower($o->alasan) : '' }}</span>
                        </span>
                    </li>
                @empty
                    <li class="px-5 py-4 text-redup">Belum ada riwayat.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
@endsection
