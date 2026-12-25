@php($F = \App\Support\Format::class)
<x-filament-panels::page>
    @include('filament.pengaturan.tab', ['aktif' => 'privasi'])

    <div class="flex items-start gap-3 rounded-xl bg-sky-50 p-4 text-sky-950 ring-1 ring-sky-200" role="note">
        <x-filament::icon icon="heroicon-o-information-circle" class="mt-0.5 size-5 shrink-0 text-sky-700" />
        <div class="text-sm">
            <p class="font-semibold">Masa simpan dokumen {{ $tahun }} tahun</p>
            <p class="mt-0.5">Dokumen identitas, NIK, dan No. KK penghuni disimpan {{ $tahun }} tahun setelah penghuni keluar, lalu dihapus otomatis kecuali diperpanjang. Nama dan riwayat tinggal serta pembayaran tetap ada. Pengurus diberi tahu {{ $peringatan }} hari sebelumnya.</p>
        </div>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="grid gap-6 lg:col-span-2">
            <section class="hk-kartu" aria-labelledby="judul-perpanjang">
                <h2 id="judul-perpanjang" class="hk-serif text-lg font-semibold">Masa simpan diperpanjang</h2>
                @if ($diperpanjang->isEmpty())
                    <p class="mt-2 text-sm text-gray-500">Belum ada perpanjangan. Perpanjang dari daftar "Akan dihapus otomatis" bila data masih diperlukan, mis. masih ada tunggakan.</p>
                @else
                    <div class="mt-4 overflow-x-auto rounded-xl ring-1 ring-gray-200">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-gray-600"><tr>
                                <th class="px-4 py-3 text-start font-medium">Penghuni</th>
                                <th class="px-4 py-3 text-start font-medium">Keluar</th>
                                <th class="px-4 py-3 text-start font-medium">Sampai</th>
                                <th class="px-4 py-3 text-start font-medium">Alasan</th>
                                <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
                            </tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($diperpanjang as $t)
                                    <tr wire:key="p-{{ $t->id }}">
                                        <td class="px-4 py-3 font-medium text-gray-950">{{ $t->nama }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">{{ $F::tanggal($t->tanggalKeluar()) }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">{{ $F::tanggal($t->simpan_sampai) }}</td>
                                        <td class="px-4 py-3 text-gray-700">{{ $t->alasan_perpanjang }}</td>
                                        <td class="px-4 py-3 text-end"><button type="button" wire:click="mountAction('perpanjang', { id: {{ $t->id }} })" class="text-sm font-semibold text-primary-700 hover:underline">Ubah</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @include('filament.komponen.halaman', ['daftar' => $diperpanjang])
                @endif
            </section>

            <section class="hk-kartu" aria-labelledby="judul-akan-hapus">
                <h2 id="judul-akan-hapus" class="hk-serif text-lg font-semibold">Akan dihapus otomatis</h2>
                <p class="text-sm text-gray-500">{{ $peringatan }} hari ke depan</p>
                @if ($akanDihapus->isEmpty())
                    <p class="mt-3 text-sm text-gray-500">Tidak ada data yang akan dihapus dalam {{ $peringatan }} hari ke depan.</p>
                @else
                    <div class="mt-4 overflow-x-auto rounded-xl ring-1 ring-gray-200">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-gray-600"><tr>
                                <th class="px-4 py-3 text-start font-medium">Penghuni</th>
                                <th class="px-4 py-3 text-start font-medium">Keluar</th>
                                <th class="px-4 py-3 text-start font-medium">Dihapus</th>
                                <th class="px-4 py-3 text-end font-medium">Dokumen</th>
                                <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
                            </tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($akanDihapus as $t)
                                    <tr wire:key="h-{{ $t->id }}">
                                        <td class="px-4 py-3 font-medium text-gray-950">{{ $t->nama }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">{{ $F::tanggal($t->tanggalKeluar()) }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">{{ $F::tanggal($t->simpan_sampai) }}</td>
                                        <td class="px-4 py-3 text-end">{{ $t->documents_count }}</td>
                                        <td class="px-4 py-3 text-end"><button type="button" wire:click="mountAction('perpanjang', { id: {{ $t->id }} })" class="text-sm font-semibold text-primary-700 hover:underline">Perpanjang</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @include('filament.komponen.halaman', ['daftar' => $akanDihapus])
                @endif
            </section>
        </div>

        <div class="grid gap-6">
            <section class="hk-kartu" aria-labelledby="judul-formulir">
                <h2 id="judul-formulir" class="hk-serif text-lg font-semibold">Formulir persetujuan penghuni</h2>
                <p class="mt-1 text-sm text-gray-500">Ditandatangani penghuni sebelum datanya disimpan. Untuk PDF, pilih Simpan sebagai PDF saat mencetak.</p>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <x-filament::button tag="a" :href="route('formulir.persetujuan')" target="_blank" color="gray" outlined icon="heroicon-o-document-text">Buka formulir</x-filament::button>
                    <x-filament::button tag="a" :href="route('formulir.persetujuan', ['cetak' => 1])" target="_blank" color="gray" icon="heroicon-o-printer">Cetak</x-filament::button>
                </div>
            </section>

            <section class="hk-kartu" aria-labelledby="judul-satu">
                <h2 id="judul-satu" class="hk-serif text-lg font-semibold">Data satu penghuni</h2>
                <label for="pilih-penghuni" class="mt-4 block text-sm font-medium text-gray-950">Pilih penghuni</label>
                <x-filament::input.wrapper class="mt-2">
                    <x-filament::input.select id="pilih-penghuni" wire:model.live="penghuni">
                        <option value="">Pilih penghuni</option>
                        @foreach ($opsi as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <p class="mt-2 text-xs text-gray-500">Ekspor berisi data diri dan dokumen milik penghuni ini saja, dalam satu file ZIP.</p>
                <div class="mt-4">
                    @if ($pilih)
                        <x-filament::button tag="a" :href="route('penghuni.ekspor', $pilih)" color="gray" icon="heroicon-o-arrow-down-tray" class="w-full">Ekspor data penghuni</x-filament::button>
                    @else
                        <x-filament::button color="gray" icon="heroicon-o-arrow-down-tray" class="w-full" disabled>Ekspor data penghuni</x-filament::button>
                    @endif
                </div>
            </section>

            <section class="hk-kartu ring-2! ring-danger-300!" aria-labelledby="judul-hapus">
                <h2 id="judul-hapus" class="hk-serif text-lg font-semibold">Hapus permanen data penghuni</h2>
                <p class="text-sm font-medium text-danger-700">Tidak bisa dibatalkan</p>
                <p class="mt-3 text-sm text-gray-600">Untuk penghuni yang sudah keluar dan meminta datanya dihapus. Perlu konfirmasi 2 kali dan mengetik nama lengkap penghuni.</p>
                @if ($pilih?->isAktif())
                    <p class="mt-3 text-sm text-warning-700">{{ $pilih->nama }} masih tinggal. Catat keluar terlebih dahulu.</p>
                @elseif (! $pilih)
                    <p class="mt-3 text-sm text-gray-500">Pilih penghuni di kartu Data satu penghuni.</p>
                @endif
                <div class="mt-4 [&_.fi-btn]:w-full">{{ $this->hapusPermanenAction }}</div>
            </section>
        </div>
    </div>
</x-filament-panels::page>
