@php($K = \App\Exports\ExportKustom::class)
<x-filament-panels::page>
    @include('filament.laporan.tab', ['aktif' => 'kustom', 'kueri' => $this->kueri()])

    <section class="hk-kartu" aria-labelledby="judul-periode">
        <h2 id="judul-periode" class="hk-serif mb-4 text-lg font-semibold">Periode dan filter</h2>
        @include('filament.laporan.filter')
    </section>

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <section class="hk-kartu" aria-labelledby="judul-kolom">
            <h2 id="judul-kolom" class="hk-serif text-lg font-semibold">Kolom</h2>
            <p class="text-sm text-gray-500">Centang lalu seret untuk mengatur urutan.</p>
            <ul class="mt-4 divide-y divide-gray-100 rounded-xl ring-1 ring-gray-200"
                x-sortable x-on:end.stop="$wire.urutkan($event.target.sortable.toArray())" data-sortable-animation-duration="200">
                @foreach ($this->urutan as $i => $k)
                    @php($aktif = in_array($k, $this->dipilih, true))
                    <li x-sortable-item="{{ $k }}" wire:key="kolom-{{ $k }}" @class(['flex items-center gap-3 px-3 py-2.5 text-sm', 'bg-gray-50' => ! $aktif])>
                        <button type="button" x-sortable-handle class="cursor-grab text-gray-400 hover:text-gray-600" aria-label="Seret {{ $K::KOLOM[$k] }}">
                            <x-filament::icon icon="heroicon-o-bars-3" class="size-5" />
                        </button>
                        <label class="flex flex-1 items-center gap-3">
                            <x-filament::input.checkbox wire:model.live="dipilih" value="{{ $k }}" :disabled="$k === 'jumlah'" />
                            <span @class(['font-medium text-gray-950' => $aktif, 'text-gray-500' => ! $aktif])>{{ $k === 'bukti' ? 'Tautan bukti' : $K::KOLOM[$k] }}</span>
                            @if ($k === 'jumlah')<span class="text-xs text-gray-400">selalu ada</span>@endif
                        </label>
                        <span class="flex">
                            <x-filament::icon-button icon="heroicon-m-chevron-up" color="gray" size="sm" label="Naikkan {{ $K::KOLOM[$k] }}" wire:click="geser('{{ $k }}', -1)" :disabled="$i === 0" />
                            <x-filament::icon-button icon="heroicon-m-chevron-down" color="gray" size="sm" label="Turunkan {{ $K::KOLOM[$k] }}" wire:click="geser('{{ $k }}', 1)" :disabled="$loop->last" />
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="grid gap-6">
            <section class="hk-kartu" aria-labelledby="judul-kelompok">
                <h2 id="judul-kelompok" class="hk-serif text-lg font-semibold">Pengelompokan dan isi</h2>
                <p class="mt-3 text-sm font-medium text-gray-700">Kelompokkan</p>
                <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Pengelompokan">
                    @foreach ($K::KELOMPOK as $k => $label)
                        <button type="button" role="radio" aria-checked="{{ $this->kelompok === $k ? 'true' : 'false' }}" wire:click="$set('kelompok', '{{ $k }}')" @class([
                            'inline-flex items-center gap-1.5 rounded-full px-4 py-1.5 text-sm font-medium ring-1 transition',
                            'bg-primary-50 text-primary-700 ring-primary-600' => $this->kelompok === $k,
                            'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $this->kelompok !== $k,
                        ])>@if ($this->kelompok === $k)<x-filament::icon icon="heroicon-m-check" class="size-4" />@endif{{ $k === 'tanpa' ? 'Tanpa' : $label }}</button>
                    @endforeach
                </div>
                <p class="mt-5 text-sm font-medium text-gray-700">Isi</p>
                <div class="mt-2 grid gap-3 text-sm">
                    @foreach ($K::SUMBER as $k => $label)
                        <label class="flex items-center gap-3"><x-filament::input.checkbox wire:model.live="sumber" value="{{ $k }}" /> Sheet {{ $label }}</label>
                    @endforeach
                    <label class="flex items-center gap-3"><x-filament::input.checkbox wire:model.live="sheetRingkasan" /> Sertakan Ringkasan</label>
                    <label class="flex items-center gap-3"><x-filament::input.checkbox wire:model.live="sheetTunggakan" /> Sertakan Tunggakan</label>
                    <label class="flex items-center gap-3"><x-filament::input.checkbox wire:model.live="hyperlink" /> Sertakan hyperlink bukti</label>
                </div>
                <div class="mt-5 border-t border-gray-100 pt-4">
                    {{ $this->zipBuktiAction }}
                    <p class="mt-2 text-xs text-gray-500">Semua foto bukti periode ini dalam satu ZIP ber-password.</p>
                </div>
            </section>

            <section class="hk-kartu" aria-labelledby="judul-template">
                <h2 id="judul-template" class="hk-serif text-lg font-semibold">Template tersimpan</h2>
                <ul class="mt-4 divide-y divide-gray-100 rounded-xl ring-1 ring-gray-200">
                    @forelse ($template as $t)
                        @php($ta = \App\Exports\ExportKustom::normalisasi((array) $t->pengaturan))
                        <li class="flex items-center gap-3 px-4 py-3" wire:key="tpl-{{ $t->id }}">
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary-50 text-primary-700"><x-filament::icon icon="heroicon-o-document-text" class="size-5" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold">{{ $t->nama }}</span>
                                <span class="block text-xs text-gray-500">{{ $K::KELOMPOK[$ta['kelompok']] }}, {{ count($ta['kolom']) }} kolom</span>
                            </span>
                            <x-filament::button size="sm" color="gray" wire:click="pakaiTemplate({{ $t->id }})">Pakai</x-filament::button>
                            <x-filament::icon-button icon="heroicon-o-pencil-square" color="gray" label="Ganti nama {{ $t->nama }}" wire:click="mountAction('ubahNamaTemplate', { id: {{ $t->id }} })" />
                            <x-filament::icon-button icon="heroicon-o-trash" color="danger" label="Hapus {{ $t->nama }}" wire:click="mountAction('hapusTemplate', { id: {{ $t->id }} })" />
                        </li>
                    @empty
                        <li class="px-4 py-3 text-sm text-gray-500">Belum ada template.</li>
                    @endforelse
                </ul>
                <form wire:submit="simpanTemplate" class="mt-4 grid gap-2">
                    <label for="nama-template" class="text-sm font-medium text-gray-700">Nama template baru</label>
                    <div class="flex gap-2">
                        <x-filament::input.wrapper class="flex-1" :valid="! $errors->has('namaTemplate')"><x-filament::input id="nama-template" type="text" wire:model="namaTemplate" maxlength="80" placeholder="Contoh: Laporan Desember per kategori" /></x-filament::input.wrapper>
                        <x-filament::button type="submit" color="gray">Simpan</x-filament::button>
                    </div>
                    @error('namaTemplate')<p class="text-sm text-danger-600">{{ $message }}</p>@enderror
                </form>
            </section>
        </div>
    </div>

    <section class="hk-kartu" aria-labelledby="judul-pratinjau" wire:loading.class="opacity-60">
        <h2 id="judul-pratinjau" class="hk-serif text-lg font-semibold">Pratinjau</h2>
        <p class="text-sm text-gray-500">10 baris pertama tiap sheet{{ $a['kelompok'] !== 'tanpa' ? ', dikelompokkan '.mb_strtolower($K::KELOMPOK[$a['kelompok']]) : '' }}, sama dengan isi file.</p>
        @foreach ($pratinjau as $sumber => $baris)
            <h3 class="mt-5 text-sm font-semibold text-gray-700">Sheet {{ $K::SUMBER[$sumber] }}</h3>
            <div class="mt-2 overflow-x-auto rounded-xl ring-1 ring-gray-200">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-600"><tr>
                        @foreach ($a['kolom'] as $k)<th class="whitespace-nowrap px-4 py-2.5 font-medium {{ $k === 'jumlah' ? 'text-end' : 'text-start' }}">{{ $K::KOLOM[$k] }}</th>@endforeach
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($baris as $b)
                            <tr>@foreach ($a['kolom'] as $k)
                                <td @class(['px-4 py-2.5', 'text-end tabular-nums' => $k === 'jumlah', 'whitespace-nowrap' => $k !== 'keterangan', 'min-w-56' => $k === 'keterangan', 'text-primary-700' => $k === 'bukti' && $b[$k] === 'Lihat bukti' && $a['hyperlink']])>{{ $b[$k] }}</td>
                            @endforeach</tr>
                        @empty
                            <tr><td colspan="{{ count($a['kolom']) }}" class="px-4 py-4 text-gray-500">Tidak ada data pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endforeach
    </section>
</x-filament-panels::page>
