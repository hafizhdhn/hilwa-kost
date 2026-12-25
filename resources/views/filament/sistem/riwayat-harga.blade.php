@php
    $F = \App\Support\Format::class;
    $hari = \Carbon\CarbonImmutable::today('Asia/Jakarta');
    $berlaku = \App\Models\PriceHistory::berlakuPada($induk->riwayatHarga, $hari);
    $riwayat = \App\Support\Halaman::bagi($induk->riwayatHarga()->with('pengubah'), 'harga-'.$induk->getMorphClass().'-'.$induk->id);
@endphp
<div class="grid gap-4">
    <ul class="divide-y divide-gray-200 text-sm">
        @foreach ($riwayat as $r)
            <li class="flex flex-wrap items-start justify-between gap-3 py-4">
                <div>
                    @if (isset($r->nilai['harga_default']))
                        <p class="font-semibold text-gray-950">{{ $F::rupiah($r->nilai['harga_default']) }} {{ $satuan }}{{ ! empty($r->nilai['harga_berdua']) ? ', '.$F::rupiah($r->nilai['harga_berdua']).' berdua' : '' }}</p>
                    @else
                        <p class="font-semibold text-gray-950">{{ $F::rupiah($r->nilai['biaya_periode']) }} {{ $satuan }}</p>
                        <p class="text-gray-500">Deposit {{ $F::rupiah($r->nilai['deposit'] ?? 0) }}, pemasangan {{ $F::rupiah($r->nilai['biaya_awal'] ?? 0) }}</p>
                    @endif
                    <p class="mt-1 text-gray-500">Dicatat {{ $r->pengubah?->nama ?? 'Sistem' }}, {{ $F::waktu($r->created_at) }}</p>
                </div>
                <div class="text-right">
                    <p class="font-semibold">Berlaku {{ $F::tanggal($r->berlaku_sejak) }}</p>
                    @if ($berlaku && $berlaku->is($r))<x-filament::badge color="success">Sekarang</x-filament::badge>
                    @elseif ($r->berlaku_sejak->greaterThan($hari))<x-filament::badge color="warning">Akan berlaku</x-filament::badge>@endif
                </div>
            </li>
        @endforeach
    </ul>
    @include('filament.komponen.halaman', ['daftar' => $riwayat])
    <p class="text-sm text-gray-500">Riwayat tidak bisa diubah atau dihapus.</p>
</div>
