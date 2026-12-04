<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Formulir Persetujuan Penyimpanan Data | {{ \App\Models\Setting::ambil('nama_usaha') }}</title>
    @vite('resources/css/app.css')
    <style>@page { size: A4; margin: 18mm; } @media print { .no-print { display: none !important; } body { background: #fff; } }</style>
</head>
<body class="bg-krem">
@php($usaha = \App\Models\Setting::ambil('nama_usaha'))
@php($alamat = \App\Models\Setting::ambil('alamat_usaha'))
<main class="mx-auto my-8 max-w-3xl bg-white p-10 text-[15px] leading-relaxed shadow-sm print:my-0 print:p-0 print:shadow-none">
    <div class="no-print mb-8 flex justify-end"><button type="button" onclick="window.print()" class="tombol-utama">Cetak formulir</button></div>
    <header class="flex items-center gap-4 border-b border-garis pb-6">
        <img src="/ikon/favicon.svg" alt="" width="56" height="56">
        <div>
            <p class="font-serif text-2xl font-semibold">{{ $usaha }}</p>
            @if ($alamat)<p class="text-redup">{{ $alamat }}</p>@endif
        </div>
    </header>
    <h1 class="mt-8 text-center font-serif text-2xl font-semibold">Formulir Persetujuan Penyimpanan Data Pribadi Penghuni</h1>

    <section class="mt-8 space-y-4">
        <p>Saya yang bertanda tangan di bawah ini menyatakan setuju data pribadi saya disimpan dan diproses oleh {{ $usaha }} dengan ketentuan berikut, sesuai Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi.</p>
        <ol class="list-decimal space-y-3 pl-6">
            <li><strong>Tujuan.</strong> Data dipakai hanya untuk administrasi sewa: identitas penghuni, kontak, tagihan, pembayaran, dan keamanan lingkungan kost atau kontrakan.</li>
            <li><strong>Data yang disimpan.</strong> Nama, NIK, No. KK (bila diberikan), tempat dan tanggal lahir, jenis kelamin, No. HP, alamat asal, pekerjaan, kontak darurat, foto, salinan KTP dan dokumen pendukung, serta riwayat tinggal dan pembayaran.</li>
            <li><strong>Keamanan.</strong> NIK, No. KK, No. HP, alamat, kontak darurat, dan berkas dokumen disimpan terenkripsi. Hanya Pengurus dan Pemilik yang bisa melihat, dan setiap pembukaan dokumen tercatat.</li>
            <li><strong>Masa simpan.</strong> Dokumen identitas disimpan paling lama 2 (dua) tahun sejak tanggal keluar, lalu dihapus permanen, kecuali diperpanjang dengan alasan yang dicatat.</li>
            <li><strong>Hak penghuni.</strong> Saya berhak meminta salinan data saya, meminta perbaikan data yang salah, dan meminta penghapusan data setelah tidak lagi tinggal, dengan menghubungi Pengurus.</li>
            <li><strong>Tidak dibagikan.</strong> Data tidak dijual atau dibagikan ke pihak lain, kecuali diwajibkan oleh hukum atau diminta aparat yang berwenang.</li>
        </ol>
    </section>

    <section class="mt-10 grid gap-6">
        @foreach (['Nama lengkap', 'NIK', 'Kamar atau unit', 'No. HP', 'Tanggal persetujuan'] as $baris)
            <div class="grid grid-cols-[12rem_1fr] items-end gap-4"><span>{{ $baris }}</span><span class="border-b border-dotted border-[#8B857B] pb-1">&nbsp;</span></div>
        @endforeach
    </section>

    <section class="mt-16 grid grid-cols-2 gap-10 text-center">
        <div><p>Penghuni</p><div class="mt-20 border-b border-[#8B857B]"></div><p class="mt-2 text-redup">Nama dan tanda tangan</p></div>
        <div><p>Pengurus {{ $usaha }}</p><div class="mt-20 border-b border-[#8B857B]"></div><p class="mt-2 text-redup">Nama dan tanda tangan</p></div>
    </section>
</main>
@if (request()->boolean('cetak'))
    <script>addEventListener('load', () => window.print());</script>
@endif
</body>
</html>
