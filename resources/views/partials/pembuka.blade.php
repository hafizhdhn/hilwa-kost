{{-- U00 Onboarding (pembuka) sebelum halaman Masuk. Urutan dan waktu mengikuti Figma U00 v2; logika di resources/js/pembuka.js. --}}
@php
    $jumlah = cache()->remember('pembuka:jumlah-unit', 600, fn () => \App\Models\Unit::query()->aktif()
        ->join('properties', 'properties.id', '=', 'units.property_id')
        ->selectRaw("count(*) filter (where properties.jenis = 'kost') as kost, count(*) filter (where properties.jenis = 'kontrakan') as kontrakan")
        ->first()?->only(['kost', 'kontrakan']) ?? ['kost' => 0, 'kontrakan' => 0]);
@endphp
<div id="pembuka" class="pembuka">
    <div class="pembuka-latar" aria-hidden="true"><span class="pembuka-cahaya-teal"></span><span class="pembuka-cahaya-emas"></span><span class="pembuka-terang"></span></div>
    <div class="pembuka-isi" aria-hidden="true">
        <x-logo terang :ukuran="44" class="pembuka-brand" />
        <p class="pembuka-meta">Panel kost dan kontrakan</p>
        <div class="pembuka-bar"><span class="pembuka-bar-isi"></span></div>
        <p class="pembuka-kata">Menyiapkan</p>
        <p class="pembuka-angka">@foreach ([0, 0, 0] as $d)<span class="pembuka-digit"><span class="pembuka-kolom">@foreach (range(0, 9) as $n)<span>{{ $n }}</span>@endforeach</span></span>@endforeach</p>
        <p class="pembuka-ticker"><span>{{ (int) $jumlah['kost'] }} kamar kost</span><span>{{ (int) $jumlah['kontrakan'] }} unit kontrakan</span><span>Pengingat otomatis</span></p>
        <p class="pembuka-caption">Menyiapkan panel kost dan kontrakan Hilwa.</p>
        <span class="pembuka-tirai"></span>
        <div class="pembuka-nama">
            <p class="pembuka-label">KOST DAN KONTRAKAN</p>
            <p class="pembuka-teks"><span>Hilwa Kost</span></p>
        </div>
        <img src="/ikon/favicon.svg" alt="" class="pembuka-mark" width="112" height="112">
    </div>
    <button type="button" class="pembuka-lewati">Lewati</button>
    <p class="sr-only" role="status">Membuka halaman Masuk Hilwa Kost.</p>
</div>
