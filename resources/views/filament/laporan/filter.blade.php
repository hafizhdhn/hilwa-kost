{{-- Pemilih periode dan filter laporan (FR-42). $o: opsiFilter(); $tanpa: daftar filter yang disembunyikan. --}}
@php($tanpa = $tanpa ?? [])
<div class="grid gap-4">
    <div class="flex flex-wrap items-start gap-3">
        <div class="inline-flex rounded-xl bg-gray-100 p-1" role="group" aria-label="Periode cepat">
            @foreach ($o['cepat'] as $kode => $label)
                <button type="button" wire:click="pilihCepat('{{ $kode }}')" @class([
                    'rounded-lg px-4 py-2 text-sm font-medium transition',
                    'bg-white text-primary-700 shadow-sm' => $this->cepat === $kode,
                    'text-gray-600 hover:text-gray-900' => $this->cepat !== $kode,
                ]) aria-pressed="{{ $this->cepat === $kode ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-600">Dari
            <x-filament::input.wrapper class="w-44"><x-filament::input type="date" wire:model.live.debounce.600ms="dari" max="{{ now('Asia/Jakarta')->addYear()->toDateString() }}" /></x-filament::input.wrapper>
        </label>
        <label class="flex items-center gap-2 text-sm text-gray-600">Sampai
            <x-filament::input.wrapper class="w-44"><x-filament::input type="date" wire:model.live.debounce.600ms="sampai" /></x-filament::input.wrapper>
        </label>
    </div>
    @if ($this->galatPeriode)
        <p class="text-sm font-medium text-danger-600" role="alert">{{ $this->galatPeriode }} Periode 1 Bulan dipakai sementara.</p>
    @else
        <p class="text-xs text-gray-500">Periode aktif: {{ $o['label_periode'] }}</p>
    @endif
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="property_id" aria-label="Properti">
                <option value="">Properti: semua</option>
                @foreach ($o['properti'] as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="jenis" aria-label="Jenis properti">
                <option value="">Jenis: keduanya</option>
                @foreach ($o['jenis'] as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        @unless (in_array('kategori', $tanpa, true))
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="category_id" aria-label="Kategori">
                    <option value="">Semua kategori</option>
                    @foreach ($o['kategori'] as $jenis => $daftar)
                        <optgroup label="{{ ucfirst($jenis) }}">
                            @foreach ($daftar as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        @endunless
        <x-filament::input.wrapper>
            <x-filament::input.select wire:model.live="unit_id" aria-label="Kamar atau unit">
                <option value="">Semua kamar/unit</option>
                @foreach ($o['kamar'] as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>
</div>
