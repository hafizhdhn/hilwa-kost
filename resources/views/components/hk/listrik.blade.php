@props(['unit', 'aksi' => null])
{{-- FR-67: nomor token hanya untuk Pengurus. --}}
<section class="hk-kartu" x-data="{ tersalin: false, gagal: false }">
    <div class="flex items-center justify-between gap-3">
        <h2 class="hk-judul">Listrik kamar</h2>
        {{ $aksi }}
    </div>
    <p class="mt-4 text-sm text-gray-500">Nomor token listrik</p>
    @if ($unit->nomor_token_listrik)
        <p class="mt-1 text-lg font-bold tabular-nums text-gray-950">{{ $unit->labelToken() }}</p>
        <p class="mt-1 text-sm text-gray-500">Nomor meter {{ $unit->namaLengkap() }}, dipakai saat membeli token.</p>
        <button type="button" class="hk-tombol-garis mt-4"
            x-on:click="navigator.clipboard.writeText('{{ $unit->nomor_token_listrik }}').then(() => { tersalin = true; setTimeout(() => tersalin = false, 2000) }).catch(() => gagal = true)">
            <span x-text="gagal ? 'Salin manual, izin ditolak' : (tersalin ? 'Nomor tersalin' : 'Salin nomor')" aria-live="polite">Salin nomor</span>
        </button>
    @else
        <p class="mt-1 text-lg font-bold text-gray-950">Belum diisi</p>
        <p class="mt-1 text-sm text-gray-500">Isi nomor meter supaya mudah disalin saat membeli token.</p>
    @endif
</section>
