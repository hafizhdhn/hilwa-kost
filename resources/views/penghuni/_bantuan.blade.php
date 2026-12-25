@php($bantuan = app(\App\Services\PenghuniService::class)->profil(auth()->user()))
<section class="kartu">
    <h2 class="text-lg font-semibold">Ada yang kurang jelas?</h2>
    <p class="mt-3 text-sm leading-relaxed text-redup">Tanyakan ke Pengurus soal tagihan atau data kamu.</p>
    @if ($bantuan['kontak_pengurus'])
        <a href="{{ \App\Support\NomorWa::tautan($bantuan['kontak_pengurus'], 'Assalamualaikum, saya '.$bantuan['depan'].($bantuan['kamar'] ? ' dari '.$bantuan['kamar']['nama'] : '').'. Saya mau tanya soal tagihan kost.') }}" target="_blank" rel="noopener noreferrer" class="tombol mt-4 w-full border border-[#8B857B] bg-white text-judul hover:bg-krem">
            @include('penghuni._ikon-wa')Hubungi Pengurus
        </a>
    @endif
</section>
