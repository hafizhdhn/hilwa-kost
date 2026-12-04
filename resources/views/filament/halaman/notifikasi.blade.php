@php($F = \App\Support\Format::class)
<x-filament-panels::page>
    <div x-data="{ status: '' }" x-init="$nextTick(async () => { status = window.hilwaPush ? await window.hilwaPush.status() : 'tidak-didukung' })" x-show="status === 'belum'" x-cloak
         class="hk-kartu flex flex-wrap items-center justify-between gap-6 bg-[#FAF6EF]! p-8!">
        <div class="max-w-xl">
            <p class="hk-label text-primary-700!">Notifikasi HP</p>
            <h2 class="hk-serif mt-2 text-2xl font-semibold">Aktifkan pengingat di HP ini</h2>
            <p class="mt-2 text-gray-600">Dapatkan pemberitahuan H-5 dan H-1 sebelum jatuh tempo, langsung di layar HP.</p>
            <p x-data="{ pesan: '' }" class="mt-4">
                <button type="button" x-on:click="window.hilwaPush.aktifkan().then(() => status = 'aktif').catch(e => pesan = e.message)"
                        class="inline-flex items-center gap-2 rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-gray-900 ring-1 ring-gray-300 hover:bg-gray-50">
                    Aktifkan sekarang <x-filament::icon icon="heroicon-m-arrow-right" class="size-4" />
                </button>
                <span x-text="pesan" class="ms-3 text-sm text-danger-600" aria-live="polite"></span>
            </p>
        </div>
        <span class="grid size-24 place-items-center rounded-full bg-primary-50 text-primary-700" aria-hidden="true"><x-filament::icon icon="heroicon-o-bell-alert" class="size-12" /></span>
    </div>

    <div class="inline-flex self-start rounded-xl bg-gray-100 p-1" role="tablist" aria-label="Saring notifikasi">
        @foreach (['semua' => 'Semua', 'belum' => 'Belum dibaca ('.$belum.')'] as $k => $label)
            <button type="button" role="tab" aria-selected="{{ $this->tampil === $k ? 'true' : 'false' }}" wire:click="$set('tampil', '{{ $k }}')" @class([
                'rounded-lg px-4 py-2 text-sm font-medium transition',
                'bg-white text-primary-700 shadow-sm' => $this->tampil === $k,
                'text-gray-600 hover:text-gray-900' => $this->tampil !== $k,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    <section class="hk-kartu p-0! overflow-hidden" aria-label="Daftar notifikasi">
        <ul class="divide-y divide-gray-100">
            @forelse ($daftar as $n)
                @php([$ikon, $warna] = \App\Filament\Pages\Notifikasi::gaya($n->data))
                <li wire:key="n-{{ $n->id }}" class="flex items-start gap-4 px-6 py-4 hover:bg-gray-50">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg {{ $warna }}"><x-filament::icon :icon="$ikon" class="size-5" /></span>
                    <button type="button" wire:click="buka('{{ $n->id }}')" class="min-w-0 flex-1 text-start">
                        <span @class(['block', 'font-semibold text-gray-950' => ! $n->read_at, 'font-medium text-gray-700' => $n->read_at])>{{ $n->data['judul'] ?? $n->data['title'] ?? 'Pemberitahuan' }}</span>
                        <span class="mt-0.5 block text-sm whitespace-pre-line text-gray-500">{{ \Illuminate\Support\Str::limit($n->data['isi'] ?? strip_tags((string) ($n->data['body'] ?? '')), 300) }}</span>
                    </button>
                    <span class="flex shrink-0 items-center gap-3 text-xs text-gray-500">
                        {{ $F::waktuRelatif($n->created_at) }}
                        @if (! $n->read_at)
                            <button type="button" wire:click="tandaiDibaca('{{ $n->id }}')" class="size-2.5 rounded-full bg-primary-600" title="Tandai dibaca"><span class="sr-only">Tandai dibaca</span></button>
                        @endif
                    </span>
                </li>
            @empty
                <li class="px-6 py-10 text-center text-gray-500">{{ $this->tampil === 'belum' ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi.' }}</li>
            @endforelse
        </ul>
    </section>
    @if ($daftar->hasPages())
        <x-filament::pagination :paginator="$daftar" />
    @endif
</x-filament-panels::page>
