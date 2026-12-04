@props(['data' => [], 'tinggi' => 220, 'besar' => false])
{{--
    Grafik batang berkelompok uang masuk dan keluar per bulan (SVG dari server, tanpa JavaScript).
    Warna lolos validasi palet (CVD dan kontras): masuk #B8862E, keluar #00918C.
    Legenda selalu ada, label nilai hanya di batang terakhir, tabel tersembunyi untuk pembaca layar.
--}}
@php
    $w = 640; $h = (int) $tinggi; $kiri = 56; $bawah = 28; $atas = 12; $kanan = 8;
    $maks = max(1, collect($data)->flatMap(fn ($d) => [$d['masuk'], $d['keluar']])->max());
    $pangkat = 10 ** max(0, strlen((string) (int) $maks) - 1);
    $maks = (int) (ceil($maks / $pangkat) * $pangkat);
    $n = max(1, count($data));
    $lebarKelompok = ($w - $kiri - $kanan) / $n;
    $lebarBatang = min(28, ($lebarKelompok - 18) / 2);
    $y = fn ($v) => $atas + ($h - $atas - $bawah) * (1 - $v / $maks);
    $singkat = function ($v) {
        if ($v >= 1_000_000) { return rtrim(rtrim(number_format($v / 1_000_000, 1, ',', '.'), '0'), ',').' jt'; }
        if ($v >= 1_000) { return number_format($v / 1_000, 0, ',', '.').' rb'; }
        return (string) $v;
    };
    $batang = function ($x, $nilai, $warna) use ($y, $h, $bawah, $lebarBatang) {
        $top = $y($nilai); $dasar = $h - $bawah; $tinggi = max(0, $dasar - $top);
        if ($tinggi < 1) { return ''; }
        $r = min(4, $tinggi, $lebarBatang / 2);
        return sprintf('<path d="M%1$.1f %2$.1f V%3$.1f Q%1$.1f %4$.1f %5$.1f %4$.1f H%6$.1f Q%7$.1f %4$.1f %7$.1f %3$.1f V%2$.1f Z" fill="%8$s"/>',
            $x, $dasar, $top + $r, $top, $x + $r, $x + $lebarBatang - $r, $x + $lebarBatang, $warna);
    };
@endphp
<figure {{ $attributes->merge(['class' => 'w-full']) }}>
    <div class="mb-3 flex flex-wrap items-center gap-5 {{ $besar ? 'text-base' : 'text-sm' }} text-[#55524C]">
        <span class="inline-flex items-center gap-2"><span class="inline-block size-3 rounded-sm" style="background:#B8862E"></span>Uang masuk</span>
        <span class="inline-flex items-center gap-2"><span class="inline-block size-3 rounded-sm" style="background:#00918C"></span>Uang keluar</span>
    </div>
    <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-auto w-full" role="img" aria-label="Grafik uang masuk dan keluar per bulan">
        @foreach ([0, 0.5, 1] as $t)
            @php($gy = $y($maks * $t))
            <line x1="{{ $kiri }}" x2="{{ $w - $kanan }}" y1="{{ $gy }}" y2="{{ $gy }}" stroke="{{ $t == 0 ? '#D6CFC3' : '#EFEAE2' }}" stroke-width="1"/>
            <text x="{{ $kiri - 8 }}" y="{{ $gy + 4 }}" text-anchor="end" font-size="11" fill="#6F6A62">{{ $singkat($maks * $t) }}</text>
        @endforeach
        @foreach ($data as $i => $d)
            @php($x0 = $kiri + $i * $lebarKelompok + ($lebarKelompok - 2 * $lebarBatang - 2) / 2)
            <g>
                <title>{{ $d['label'] }}: masuk {{ \App\Support\Format::rupiah($d['masuk']) }}, keluar {{ \App\Support\Format::rupiah($d['keluar']) }}</title>
                <rect x="{{ $kiri + $i * $lebarKelompok }}" y="{{ $atas }}" width="{{ $lebarKelompok }}" height="{{ $h - $atas - $bawah }}" fill="transparent" class="hover:fill-[#F6F3EE]"/>
                {!! $batang($x0, $d['masuk'], '#B8862E') !!}
                {!! $batang($x0 + $lebarBatang + 2, $d['keluar'], '#00918C') !!}
                <text x="{{ $kiri + ($i + 0.5) * $lebarKelompok }}" y="{{ $h - 8 }}" text-anchor="middle" font-size="12" fill="#55524C">{{ explode(' ', $d['label'])[0] }}</text>
                @if ($loop->last && $d['masuk'] > 0)
                    <text x="{{ $x0 + $lebarBatang / 2 }}" y="{{ $y($d['masuk']) - 6 }}" text-anchor="middle" font-size="11" font-weight="600" fill="#232828">{{ $singkat($d['masuk']) }}</text>
                @endif
            </g>
        @endforeach
    </svg>
    <table class="sr-only">
        <caption>Uang masuk dan keluar per bulan</caption>
        <thead><tr><th scope="col">Bulan</th><th scope="col">Masuk</th><th scope="col">Keluar</th></tr></thead>
        <tbody>
        @foreach ($data as $d)
            <tr><th scope="row">{{ $d['label'] }}</th><td>{{ \App\Support\Format::rupiah($d['masuk']) }}</td><td>{{ \App\Support\Format::rupiah($d['keluar']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
</figure>
