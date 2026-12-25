@php($V = \App\Support\TemplatePesan::VARIABEL)
<x-filament-panels::page>
    @include('filament.pengingat.tab', ['aktif' => 'pengaturan'])

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="grid gap-6 lg:col-span-2">
            <section class="hk-kartu" aria-labelledby="judul-penerima">
                <h2 id="judul-penerima" class="hk-serif text-lg font-semibold">Penerima</h2>
                <p class="text-sm text-gray-500">Centang kanal untuk tiap orang. Akun penghuni punya pengingat sendiri, dan pesan WA tetap dikirim lewat tombol.</p>
                <div class="mt-4 overflow-x-auto rounded-xl ring-1 ring-gray-200">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-gray-600"><tr>
                            <th class="px-4 py-3 text-start font-medium">Nama</th>
                            @foreach (\App\Models\ReminderLog::KANAL as $label)<th class="px-3 py-3 text-center font-medium">{{ $label }}</th>@endforeach
                            <th class="px-4 py-3 text-start font-medium">Perangkat push</th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($pengguna as $u)
                                <tr wire:key="u-{{ $u->id }}">
                                    <td class="px-4 py-3">
                                        <span class="flex items-center gap-3">
                                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-primary-50 text-xs font-semibold text-primary-700" aria-hidden="true">{{ collect(explode(' ', $u->nama))->take(2)->map(fn ($k) => mb_strtoupper(mb_substr($k, 0, 1)))->implode('') }}</span>
                                            <span><span class="block font-semibold text-gray-950">{{ $u->nama }}, {{ ucfirst($u->peran) }}</span><span class="block text-xs text-gray-500">{{ \App\Filament\Pages\Pengingat\PengaturanPengingat::samarkanEmail($u->email) }}</span></span>
                                        </span>
                                    </td>
                                    @foreach (\App\Models\ReminderLog::KANAL as $k => $label)
                                        <td class="px-3 py-3 text-center"><x-filament::input.checkbox wire:model="kanal.{{ $u->id }}.{{ $k }}" aria-label="{{ $label }} untuk {{ $u->nama }}" /></td>
                                    @endforeach
                                    <td class="px-4 py-3 text-gray-700">{{ $u->push_subscriptions_count ? $u->push_subscriptions_count.' perangkat' : 'Belum ada' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div x-data="{ status: '', pesan: '' }" x-init="$nextTick(async () => { status = window.hilwaPush ? await window.hilwaPush.status() : 'tidak-didukung' })" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                    <p class="text-gray-600" aria-live="polite">
                        <span x-show="status === 'belum'" x-cloak>Notifikasi di perangkat ini belum aktif.</span>
                        <span x-show="status === 'aktif'" x-cloak class="text-success-700">Notifikasi aktif di perangkat ini.</span>
                        <span x-show="status === 'ditolak'" x-cloak class="text-danger-600">Notifikasi diblokir browser. Izinkan dari pengaturan situs.</span>
                        <span x-show="status === 'tidak-didukung'" x-cloak>Browser ini tidak mendukung notifikasi push.</span>
                        <span x-text="pesan"></span>
                    </p>
                    <button type="button" x-show="status === 'belum'" x-cloak
                            x-on:click="window.hilwaPush.aktifkan().then(() => { status = 'aktif'; pesan = ''; $wire.$refresh() }).catch(e => pesan = e.message)"
                            class="inline-flex items-center gap-2 rounded-full bg-primary-50 px-4 py-2 font-semibold text-primary-700 hover:bg-primary-100">
                        <x-filament::icon icon="heroicon-o-bell" class="size-4" /> Aktifkan notifikasi di HP ini
                    </button>
                </div>
            </section>

            <section class="hk-kartu" aria-labelledby="judul-template">
                <h2 id="judul-template" class="hk-serif text-lg font-semibold">Template pesan</h2>
                <p class="text-sm text-gray-500">Variabel: @foreach ($V as $v)<code class="text-xs">{{ '{'.$v.'}' }}</code>{{ $loop->last ? '' : ', ' }}@endforeach</p>
                <div class="mt-4 inline-flex rounded-xl bg-gray-100 p-1" role="tablist">
                    @foreach (['notifikasi' => 'Notifikasi Pemilik dan Pengurus', 'wa' => 'Pesan WA ke penghuni'] as $k => $label)
                        <button type="button" role="tab" aria-selected="{{ $this->tabTemplate === $k ? 'true' : 'false' }}" wire:click="$set('tabTemplate', '{{ $k }}')" @class([
                            'rounded-lg px-4 py-2 text-sm font-medium transition',
                            'bg-white text-primary-700 shadow-sm' => $this->tabTemplate === $k,
                            'text-gray-600 hover:text-gray-900' => $this->tabTemplate !== $k,
                        ])>{{ $label }}</button>
                    @endforeach
                </div>
                @php($bidang = $this->tabTemplate === 'wa'
                    ? [['templateWa', 'Isi pesan WA', 'wa', 'heroicon-o-chat-bubble-left-ellipsis', 'Pratinjau ke '.$nilai['nama']]]
                    : [['templatePush', 'Pengingat sebelum jatuh tempo', 'push', 'heroicon-o-bell', 'Pratinjau notifikasi'], ['templateTelat', 'Pengingat telat bayar', 'telat', 'heroicon-o-exclamation-triangle', 'Pratinjau notifikasi telat']])
                @foreach ($bidang as [$model, $label, $kunci, $ikon, $judulPratinjau])
                    <div class="mt-5" wire:key="tpl-{{ $model }}">
                        <label for="{{ $model }}" class="text-sm font-medium text-gray-700">{{ $label }}</label>
                        <x-filament::input.wrapper class="mt-1" :valid="! $errors->has($model)">
                            <textarea id="{{ $model }}" wire:model.live.debounce.500ms="{{ $model }}" rows="3" maxlength="{{ $kunci === 'wa' ? 1000 : 500 }}" class="block w-full resize-y border-none bg-transparent px-3 py-2 text-base text-gray-950 focus:ring-0"></textarea>
                        </x-filament::input.wrapper>
                        @error($model)<p class="mt-1 text-sm text-danger-600">{{ $message }}</p>@enderror
                        @if (! $errors->has($model) && ($asing = \App\Support\TemplatePesan::variabelTakDikenal($this->{$model})))
                            <p class="mt-1 text-sm text-danger-600">Variabel tidak dikenal: {{ '{'.implode('}, {', $asing).'}' }}</p>
                        @endif
                        <div @class(['mt-3 rounded-xl p-4', 'bg-green-50 ring-1 ring-green-200' => $kunci === 'wa', 'bg-gray-50 ring-1 ring-gray-200' => $kunci !== 'wa'])>
                            <p class="flex items-center gap-2 text-sm font-semibold {{ $kunci === 'wa' ? 'text-green-800' : 'text-gray-700' }}"><x-filament::icon :icon="$ikon" class="size-4" />{{ $judulPratinjau }}</p>
                            <p class="mt-2 text-base leading-relaxed text-gray-900">{{ $pratinjau[$kunci] }}</p>
                        </div>
                    </div>
                @endforeach
            </section>
        </div>

        <div class="grid gap-6">
            <section class="hk-kartu" aria-labelledby="judul-jadwal">
                <h2 id="judul-jadwal" class="hk-serif text-lg font-semibold">Jadwal</h2>
                <p class="text-sm text-gray-500">Ubah di <a href="/pengurus/parameter-kost" class="font-semibold text-primary-700 hover:underline">Parameter Kost</a></p>
                <ul class="mt-4 divide-y divide-gray-100 rounded-xl ring-1 ring-gray-200">
                    @foreach ([
                        ['heroicon-o-building-office-2', 'Kost', $jadwal['pengingat_kost'].' sebelum jatuh tempo'],
                        ['heroicon-o-home', 'Kontrakan, termasuk tiap cicilan', $jadwal['pengingat_kontrakan'].' sebelum jatuh tempo'],
                        ['heroicon-o-clock', 'Jika belum bayar', $jadwal['interval_telat_hari']],
                    ] as [$ikon, $judul, $ket])
                        <li class="flex items-start gap-3 px-4 py-3">
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary-50 text-primary-700"><x-filament::icon :icon="$ikon" class="size-5" /></span>
                            <span><span class="block text-sm font-semibold">{{ $judul }}</span><span class="block text-xs text-gray-500">{{ $ket }}</span></span>
                        </li>
                    @endforeach
                </ul>
            </section>
            <section class="hk-kartu" aria-labelledby="judul-jam">
                <h2 id="judul-jam" class="hk-serif text-lg font-semibold">Jam kirim</h2>
                <p class="text-sm text-gray-500">Tampilan saja</p>
                <dl class="mt-4 grid gap-3 text-sm">
                    <div><dt class="text-gray-500">Jadwal utama</dt><dd class="font-semibold">08.00 sampai 08.59 WIB, sekali sehari</dd></div>
                    <div><dt class="text-gray-500">Pemicu cadangan</dt><dd class="font-semibold">09.30 dan 12.00 WIB</dd></div>
                </dl>
                <p class="mt-3 text-xs text-gray-500">Pemicu cadangan hanya mengirim yang belum terkirim, jadi tidak ada pengingat ganda.</p>
            </section>
        </div>
    </div>
</x-filament-panels::page>
