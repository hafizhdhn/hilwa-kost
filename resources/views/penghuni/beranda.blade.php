@extends('layouts.penghuni')
@section('judul', 'Beranda')
@section('isi')
@php
    $F = \App\Support\Format::class;
    $t = $d['tagihan'][0] ?? null;
    $lunas = $d['terakhir_lunas'];
    $lain = count($d['tagihan']) - 1;
@endphp
<p class="text-xs font-semibold uppercase tracking-[0.14em] text-emas-700">{{ $F::tanggalPanjang(now('Asia/Jakarta')) }}</p>
<h1 class="mt-2 font-serif text-3xl font-semibold lg:text-4xl">Halo, {{ explode(' ', trim($d['nama']))[0] }}</h1>
@if ($d['kamar'])<p class="mt-2 text-redup">{{ $d['kamar']['nama'] }}, {{ $d['kamar']['properti'] }}</p>@endif

<div class="mt-6 grid gap-6 lg:mt-8 lg:grid-cols-[minmax(0,1fr)_23rem] lg:items-start lg:gap-8">
    <div class="space-y-6">
        @if ($t)
            @if ($t['telat'] > 0)
                <div role="alert" class="flex gap-3 rounded-2xl bg-merah-muda px-5 py-4">
                    <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0 text-merah" aria-hidden="true" />
                    <div><p class="font-semibold text-judul">Tagihan terlambat {{ $t['telat'] }} hari</p><p class="mt-0.5 text-sm text-[#5E5952]">Lakukan pembayaran lalu kabari Pengurus agar statusnya diperbarui.</p></div>
                </div>
            @endif
            @include('penghuni._kartu-tagihan', [
                'judul' => 'Tagihan '.$t['periode'], 'angka' => $t['sisa'], 't' => $t, 'tujuan' => route('penghuni.tagihan.detail', $t['kode']),
                'keterangan' => ($t['terbayar'] > 0 ? 'Sisa dari '.$F::rupiah($t['jumlah']).'. ' : '').($t['telat'] > 0 ? 'Sudah lewat jatuh tempo '.$t['telat'].' hari' : 'Dibayar paling lambat '.$F::tanggalBulan($t['jatuh_tempo'])),
                'kolom' => [
                    ['Jatuh tempo', $F::hariTanggal($t['jatuh_tempo'])],
                    $t['telat'] > 0 ? ['Terlambat', $t['telat'].' hari'] : ['Sisa waktu', ucfirst($t['sisa_hari'])],
                    ['Kamar', preg_replace('/^(Kamar|Unit) /', '', $t['kamar'])],
                ],
            ])
            @if ($lain > 0)
                <a href="{{ route('penghuni.tagihan') }}" class="kartu flex min-h-12 items-center justify-between gap-4 py-4 hover:ring-emas-300">
                    <span>Ada {{ $lain }} tagihan lain yang belum lunas. Total semuanya <strong class="text-judul">{{ $F::rupiah($d['total_sisa']) }}</strong>.</span><span class="shrink-0 font-semibold text-emas-700">Lihat</span>
                </a>
            @endif
        @elseif ($d['penanggung_jawab'] === false)
            @include('penghuni._kosong', ['ikon' => 'heroicon-o-information-circle', 'judul' => 'Tagihan kamar diurus penanggung jawab',
                'teks' => 'Tagihan '.$d['kamar']['nama'].' dibayar oleh penanggung jawab kamar, jadi rinciannya tidak ditampilkan di akun kamu.'])
        @elseif ($lunas)
            @include('penghuni._kartu-tagihan', [
                'judul' => 'Tagihan '.$lunas['periode'], 'angka' => $lunas['jumlah'], 't' => $lunas, 'tujuan' => route('penghuni.tagihan.detail', $lunas['kode']),
                'keterangan' => 'Terima kasih, pembayaran sudah diterima',
                'kolom' => array_values(array_filter([
                    ['Tanggal bayar', $lunas['tanggal_bayar'] ? $F::hariTanggal($lunas['tanggal_bayar']) : '-'],
                    ['Cara bayar', $lunas['metode'] ?? '-'],
                    $lunas['jatuh_tempo_berikutnya'] ? ['Jatuh tempo berikutnya', $F::hariTanggal($lunas['jatuh_tempo_berikutnya'])] : null,
                ])),
            ])
        @else
            @include('penghuni._kosong', ['ikon' => 'heroicon-o-receipt-percent', 'judul' => 'Belum ada tagihan', 'teks' => 'Tagihan pertama akan muncul di sini setelah dibuat oleh Pengurus.'])
        @endif

        @if ($d['pembayaran_terakhir'])
            <section>
                <div class="mb-3 flex items-center justify-between gap-4">
                    <h2 class="text-xl font-semibold">Pembayaran terakhir</h2>
                    <a href="{{ route('penghuni.tagihan') }}" class="inline-flex min-h-12 items-center px-3 text-sm font-semibold text-emas-700 hover:underline">Lihat semua</a>
                </div>
                <ul class="divide-y divide-garis rounded-2xl bg-white shadow-sm ring-1 ring-black/5">
                    @foreach ($d['pembayaran_terakhir'] as $p)
                        @include('penghuni._pembayaran', ['atas' => $p['periode'], 'bawah' => 'Dibayar '.$F::tanggal($p['tanggal']).', '.$p['metode'], 'jumlah' => $p['jumlah']])
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
    @include('penghuni._bantuan')
</div>

@if ($p = $d['popup'])
    @php($telat = $p['telat'] > 0)
    <dialog open id="popup" class="jendela max-w-[30rem]" aria-labelledby="popup-judul" aria-describedby="popup-teks">
        <form method="POST" action="{{ route('penghuni.popup.tutup', $p['kode']) }}" class="p-6 text-center sm:p-8">
            @csrf
            <span class="mx-auto grid size-15 place-items-center rounded-full {{ $telat ? 'bg-merah-muda text-merah' : 'bg-kuning-muda text-kuning' }}"><x-dynamic-component :component="$telat ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-calendar-days'" class="size-7" aria-hidden="true" /></span>
            <h2 id="popup-judul" class="mt-5 font-serif text-2xl font-semibold sm:text-[1.75rem]">{{ $telat ? 'Tagihan terlambat '.$p['telat'].' hari' : 'Tagihan jatuh tempo '.$p['sisa_hari'] }}</h2>
            <p id="popup-teks" class="mt-2 text-redup">{{ $telat ? 'Segera lakukan pembayaran atau hubungi Pengurus.' : 'Siapkan pembayaran sebelum tanggal jatuh tempo, ya.' }}</p>
            <dl class="mt-6 space-y-4 rounded-2xl bg-krem p-5 text-left text-sm">
                @foreach (['Tagihan' => $p['periode'], ($p['terbayar'] > 0 ? 'Sisa' : 'Jumlah') => $F::rupiah($p['sisa']), 'Jatuh tempo' => $F::hariTanggal($p['jatuh_tempo']), 'Kamar' => preg_replace('/^(Kamar|Unit) /', '', $p['kamar']).', '.$p['properti']] as $label => $nilai)
                    <div class="flex justify-between gap-4"><dt class="text-redup">{{ $label }}</dt><dd class="text-right font-semibold text-judul">{{ $nilai }}</dd></div>
                @endforeach
            </dl>
            @if ($p['lainnya'] > 0)<p class="mt-4 text-sm text-redup">Masih ada {{ $p['lainnya'] }} tagihan lain yang perlu dibayar.</p>@endif
            <button name="lihat" value="1" class="tombol-utama mt-6 w-full" autofocus>Lihat tagihan</button>
            <button id="popup-nanti" class="tombol mt-3 w-full text-emas-700 hover:bg-krem">Nanti saja</button>
        </form>
    </dialog>
    <script>
    (function () {
        var d = document.getElementById('popup');
        d.removeAttribute('open'); d.showModal();
        // Esc sama dengan Nanti saja, supaya dicatat sudah ditutup hari ini.
        d.addEventListener('cancel', function (e) { e.preventDefault(); document.getElementById('popup-nanti').click(); });
    })();
    </script>
@endif
@endsection
