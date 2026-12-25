@php
    $F = \App\Support\Format::class;
    $kiri = ['Sewa dan tagihan', 'Deposit sewa', 'Pengingat jatuh tempo'];
    $kanan = ['Akun penghuni', 'Dokumen penghuni'];
@endphp
<x-filament-panels::page>
<div class="grid items-start gap-6 xl:grid-cols-2">
    @foreach ([$kiri, $kanan] as $kolom)
        <div class="grid gap-6">
            @foreach ($kolom as $nama)
                <section class="hk-kartu" aria-labelledby="judul-{{ \Illuminate\Support\Str::slug($nama) }}">
                    <div class="flex items-center gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary-50 text-primary-700"><x-filament::icon :icon="\App\Filament\Pages\ParameterKost::IKON[$nama]" class="size-5" /></span>
                        <h2 id="judul-{{ \Illuminate\Support\Str::slug($nama) }}" class="hk-judul">{{ $nama }}</h2>
                    </div>
                    <ul class="mt-3 divide-y divide-gray-200">
                        @foreach ($kelompok[$nama] as $p)
                            <li class="flex items-center gap-4 py-4" wire:key="p-{{ $p['kunci'] }}">
                                <div class="grid min-w-0 flex-1 gap-1 sm:flex sm:items-center sm:justify-between sm:gap-4">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-gray-950">{{ $p['label'] }}</p>
                                        <p class="text-xs text-gray-500">{{ $p['diubah_at'] ? 'Diubah '.$p['pengubah'].', '.$F::waktu($p['diubah_at']) : 'Nilai awal, belum pernah diubah' }}</p>
                                    </div>
                                    <p class="text-sm font-semibold text-gray-950 sm:text-right">{{ $p['nilai_teks'] }}</p>
                                </div>
                                {{ ($this->ubahAction)(['kunci' => $p['kunci']]) }}
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            @if ($loop->last)
                <section class="hk-kartu bg-primary-50!">
                    <div class="flex items-center gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white text-primary-700"><x-filament::icon icon="heroicon-o-circle-stack" class="size-5" /></span>
                        <h2 class="hk-judul">Harga dan biaya</h2>
                    </div>
                    <p class="mt-4 text-sm text-gray-600">Harga kamar dan biaya sewa AC diatur di Master Data, supaya aturan dan harga tidak tercampur.</p>
                    <a href="{{ \App\Filament\Pages\MasterData::getUrl() }}" class="hk-tombol-garis mt-4">Buka Master Data</a>
                </section>
            @endif
        </div>
    @endforeach
</div>
</x-filament-panels::page>
