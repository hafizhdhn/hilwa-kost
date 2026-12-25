@php
    $F = \App\Support\Format::class;
    $L = \App\Filament\Support\Lencana::class;
    $B = \App\Http\Controllers\BerkasController::class;
    $bolehUbah = auth()->user()->can('update', $t);
    $kd = (array) ($t->kontak_darurat ?? []);
@endphp
<x-filament-panels::page>
<div x-data="{ tab: 'profil' }" class="grid gap-6">
    {{-- Kepala profil --}}
    <section class="hk-kartu flex flex-wrap items-center gap-5">
        <img src="{{ \App\Filament\Resources\Penghuni\PenghuniResource::avatar($t) }}" alt="Foto {{ $t->nama }}" class="size-20 rounded-full object-cover ring-2 ring-primary-100">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                @if ($occ)
                    <x-filament::badge color="success">Aktif</x-filament::badge>
                @else
                    <x-filament::badge color="gray">Sudah keluar</x-filament::badge>
                @endif
                @if ($lease && $lease->penanggung_jawab_id === $t->id)
                    <x-filament::badge color="primary">Penanggung jawab</x-filament::badge>
                @endif
                @unless ($t->punyaKtp())
                    <x-filament::badge color="danger" icon="heroicon-o-exclamation-triangle">KTP belum ada</x-filament::badge>
                @endunless
            </div>
            <dl class="mt-3 grid grid-cols-2 gap-x-8 gap-y-3 text-sm md:grid-cols-4">
                <div><dt class="text-gray-500">Kamar</dt><dd class="font-semibold">
                    @if ($occ)<a href="/pengurus/kamar/{{ $occ->unit_id }}" class="hover:underline">{{ $occ->unit->namaLengkap() }}</a> <span class="font-normal text-gray-500">{{ $occ->unit->property->nama }}</span>@else - @endif
                </dd></div>
                <div><dt class="text-gray-500">Masuk</dt><dd class="font-semibold">{{ $F::tanggal($occ?->mulai ?? $t->tanggalMasukPertama()) }}</dd></div>
                <div><dt class="text-gray-500">Lama tinggal</dt><dd class="font-semibold">{{ $occ ? $F::lamaTinggal($occ->mulai) : '-' }}</dd></div>
                <div><dt class="text-gray-500">No. HP</dt><dd class="font-semibold">
                    @if ($t->no_hp)<a href="{{ \App\Support\NomorWa::tautan($t->no_hp, '') }}" target="_blank" rel="noopener" class="hover:underline">{{ $F::hpLokal($t->no_hp) }}</a>@else - @endif
                </dd></div>
            </dl>
        </div>
    </section>

    {{-- Tab --}}
    <nav class="flex gap-1 overflow-x-auto border-b border-gray-200" role="tablist" aria-label="Bagian detail penghuni">
        @foreach (['profil' => 'Profil', 'dokumen' => 'Dokumen', 'riwayat' => 'Riwayat hunian', 'tagihan' => 'Tagihan dan pembayaran'] as $k => $label)
            <button type="button" role="tab" x-on:click="tab = '{{ $k }}'" :aria-selected="tab === '{{ $k }}'"
                :class="tab === '{{ $k }}' ? 'border-primary-600 text-primary-700' : 'border-transparent text-gray-500 hover:text-gray-800'"
                class="-mb-px whitespace-nowrap border-b-2 px-4 py-3 text-sm font-semibold">{{ $label }}</button>
        @endforeach
    </nav>

    {{-- Profil --}}
    <div x-show="tab === 'profil'" role="tabpanel" class="grid items-start gap-6 xl:grid-cols-3">
        <div class="grid gap-6 xl:col-span-2">
        <section class="hk-kartu">
            <div class="flex items-center justify-between gap-3">
                <h2 class="hk-judul">Data diri</h2>
                @if ($t->nik)
                    @if ($nikTerlihat)
                        <button type="button" wire:click="sembunyikanNik" class="min-h-11 text-sm font-semibold text-primary-700 hover:underline">Sembunyikan</button>
                    @else
                        {{ $this->tampilkanNikAction }}
                    @endif
                @endif
            </div>
            <dl class="mt-4 grid grid-cols-1 gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">NIK</dt><dd class="font-semibold tabular-nums">{{ $nikTerlihat ? ($t->nik ?: '-') : $F::samarkanNik($t->nik) }}</dd></div>
                <div><dt class="text-gray-500">No. KK</dt><dd class="font-semibold tabular-nums">{{ $nikTerlihat ? ($t->no_kk ?: '-') : $F::samarkanNik($t->no_kk) }}</dd></div>
                <div><dt class="text-gray-500">Tempat, tanggal lahir</dt><dd class="font-semibold">{{ implode(', ', array_filter([$t->tempat_lahir, $t->tanggal_lahir ? $F::tanggal($t->tanggal_lahir) : null])) ?: '-' }}</dd></div>
                <div><dt class="text-gray-500">Jenis kelamin</dt><dd class="font-semibold">{{ ['L' => 'Laki-laki', 'P' => 'Perempuan'][$t->jenis_kelamin] ?? '-' }}</dd></div>
                <div><dt class="text-gray-500">Pekerjaan</dt><dd class="font-semibold">{{ $t->pekerjaan ?: '-' }}</dd></div>
                <div><dt class="text-gray-500">Data disimpan sampai</dt><dd class="font-semibold">{{ $t->simpan_sampai ? $F::tanggal($t->simpan_sampai) : 'Selama masih tinggal' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-gray-500">Alamat asal</dt><dd class="whitespace-pre-line font-semibold">{{ $t->alamat_asal ?: '-' }}</dd></div>
                @if ($t->catatan)
                    <div class="sm:col-span-2"><dt class="text-gray-500">Catatan</dt><dd class="whitespace-pre-line">{{ $t->catatan }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="hk-kartu">
            <h2 class="hk-judul">Kontak darurat</h2>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-4 text-sm">
                <p class="font-semibold text-gray-950">{{ $t->labelKontakDarurat() }}</p>
                @if (! empty($kd['no_hp']) && ($hpDarurat = \App\Support\NomorWa::normalisasi($kd['no_hp'])))
                    <a href="{{ \App\Support\NomorWa::tautan($hpDarurat, '') }}" target="_blank" rel="noopener noreferrer" class="hk-tombol-garis">WhatsApp</a>
                @endif
            </div>
        </section>

        <section class="hk-kartu">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="hk-judul">Kendaraan</h2>
                @if ($bolehUbah){{ $this->kendaraanAction }}@endif
            </div>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @forelse ($t->vehicles as $v)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <span><span class="block font-semibold text-gray-950">{{ $v->merek_tipe ?: \App\Models\Vehicle::JENIS[$v->jenis] }}</span>
                            <span class="text-gray-500">{{ implode(', ', array_filter([\App\Models\Vehicle::JENIS[$v->jenis], $v->warna, $v->catatan])) }}</span></span>
                        <span class="font-semibold tabular-nums text-gray-950">{{ $v->nomor_polisi ?: 'Tanpa nomor polisi' }}</span>
                    </li>
                @empty
                    <li class="py-3 text-gray-500">Belum ada kendaraan yang dicatat.</li>
                @endforelse
            </ul>
        </section>
        </div>

        <div class="grid gap-6">
        <section class="hk-kartu">
            <h2 class="hk-judul">Akun penghuni</h2>
            @if ($akun)
                @php($sa = $akun->statusAkun())
                <dl class="mt-4 grid gap-3 text-sm">
                    <x-hk.baris label="Status"><x-filament::badge :color="['aktif' => 'success', 'menunggu' => 'warning'][$sa] ?? 'gray'">{{ ucfirst($sa) }}</x-filament::badge></x-hk.baris>
                    <x-hk.baris label="Masuk pakai" :nilai="'Nomor HP '.$F::hpLokal($t->no_hp)" />
                    <x-hk.baris label="Login terakhir" :nilai="$akun->login_terakhir_at ? $F::waktu($akun->login_terakhir_at) : 'Belum pernah'" />
                    @if ($sa === 'nonaktif' && $akun->alasan_nonaktif)<x-hk.baris label="Alasan" :nilai="$akun->alasan_nonaktif" />@endif
                </dl>
                @if ($bolehUbah)
                    <div class="mt-5 flex flex-wrap gap-3">
                        @if ($sa === 'menunggu'){{ $this->kirimUlangAction }}@endif
                        @if ($sa === 'aktif'){{ $this->aturUlangAction }}@endif
                        @if ($sa !== 'nonaktif'){{ $this->nonaktifkanAkunAction }}@elseif ($occ){{ $this->aktifkanAkunAction }}@endif
                    </div>
                @endif
            @else
                <p class="mt-3 text-sm text-gray-500">{{ $occ ? 'Belum punya akun. Dengan akun, penghuni bisa melihat tagihan dan tanggal pembayarannya sendiri.' : 'Tidak punya akun.' }}</p>
                @if ($bolehUbah && $occ)<div class="mt-4">{{ $this->buatAkunAction }}</div>@endif
            @endif
        </section>

        @if ($lease)
            <section class="hk-kartu">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="hk-judul">Sewa aktif</h2>
                    @if ($bolehUbah){{ $this->ubahHargaAction }}@endif
                </div>
                <dl class="mt-4 grid gap-3 text-sm">
                    <x-hk.baris label="Harga sewa" :nilai="$F::rupiah($lease->hargaSekarang()).' '.$occ->unit->property->labelHarga()" />
                    @if ($lease->pakaiHargaKhusus(\Carbon\CarbonImmutable::today('Asia/Jakarta')))<x-hk.baris label="Keterangan" nilai="Harga khusus" />@endif
                    <x-hk.baris label="Siklus" :nilai="$lease->labelSiklus()" />
                    <x-hk.baris label="Mulai sewa" :nilai="$F::tanggal($lease->mulai)" />
                    <x-hk.baris label="Jatuh tempo tiap" :nilai="'Tanggal '.$lease->tanggal_jatuh_tempo->day" />
                    <x-hk.baris label="Penanggung jawab" :nilai="$lease->penanggungJawab?->nama ?? '-'" />
                    @if ($lease->isTahunan())<x-hk.baris label="Cara bayar" :nilai="\App\Models\Lease::CARA_BAYAR[$lease->cara_bayar] ?? '-'" />@endif
                </dl>
            </section>

            @if ($pj)
                <section class="hk-kartu">
                    <h2 class="hk-judul">Deposit dan layanan</h2>
                    <dl class="mt-4 grid gap-3 text-sm">
                        @forelse ($lease->deposits as $d)
                            @php($sd = $d->status())
                            <x-hk.baris :label="$d->nama()"><span class="flex flex-wrap items-center justify-end gap-2">{{ $F::rupiah($d->jumlah) }}<x-filament::badge :color="$L::WARNA_DEPOSIT[$sd]">{{ \App\Models\Deposit::STATUS[$sd] }}</x-filament::badge></span></x-hk.baris>
                        @empty
                            <x-hk.baris label="Deposit" nilai="Tanpa deposit" />
                        @endforelse
                        @unless ($lease->isTahunan())
                            <x-hk.baris label="Sewa AC" :nilai="$sewaAc ? 'Aktif sejak '.$F::tanggal($sewaAc->mulai_periode) : ($occ->unit->status_ac === 'bawaan' ? 'Tidak perlu, AC bawaan kost' : ($occ->unit->status_ac === 'penghuni' ? 'Memakai AC sendiri' : 'Tidak ada'))" />
                        @endunless
                        @foreach ($layananLain as $ls)<x-hk.baris :label="$ls->service->nama" :nilai="'Aktif sejak '.$F::tanggal($ls->mulai_periode)" />@endforeach
                    </dl>
                    @if ($bolehUbah && ($bisaTambahAc || $bisaTambahLayanan))
                        <div class="mt-4 flex flex-wrap gap-3">
                            @if ($bisaTambahAc){{ $this->tambahAcAction }}@endif
                            @if ($bisaTambahLayanan){{ $this->tambahLayananAction }}@endif
                        </div>
                    @endif
                </section>
            @endif

            <x-hk.listrik :unit="$occ->unit"><x-slot:aksi>@if ($bolehUbah){{ $this->tokenAction }}@endif</x-slot:aksi></x-hk.listrik>
        @endif

        <section class="hk-kartu">
            <h2 class="hk-judul">Persetujuan data</h2>
            <p class="mt-3 text-sm text-gray-700">{{ $t->persetujuan_at ? 'Disetujui '.$F::tanggal($t->persetujuan_at).'.' : 'Belum ada persetujuan.' }}</p>
            <a href="/formulir-persetujuan" target="_blank" rel="noopener" class="hk-tombol-garis mt-4">Lihat formulir</a>
        </section>
        </div>
    </div>

    {{-- Dokumen --}}
    <div x-show="tab === 'dokumen'" x-cloak role="tabpanel" class="grid gap-6">
        <section class="hk-kartu">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="hk-label">Dokumen aktif</p>
                @if ($bolehUbah){{ $this->unggahDokumenAction }}@endif
            </div>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @foreach ($jenis as $j)
                    @php($d = $dokumenAktif->get($j->id))
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <span>
                            <span class="font-semibold text-gray-900">{{ $j->nama }}</span>
                            @if ($j->wajib)<span class="ml-1 text-xs text-gray-500">wajib</span>@endif
                            <span class="block text-gray-500">
                                @if ($d) Versi {{ $d->versi }}, diunggah {{ $F::waktu($d->created_at) }}{{ $d->uploader ? ' oleh '.$d->uploader->nama : '' }}
                                @else Belum diunggah @endif
                            </span>
                        </span>
                        <span class="flex items-center gap-4">
                            @if ($d)
                                <a href="{{ $B::tautanDokumen($d, 'lihat') }}" target="_blank" rel="noopener" class="font-semibold text-primary-700 hover:underline">Lihat</a>
                                @if ($bolehUbah)
                                    <a href="{{ $B::tautanDokumen($d, 'unduh') }}" class="font-semibold text-primary-700 hover:underline">Unduh</a>
                                    {{ ($this->gantiDokumenAction)(['jenis' => $j->id]) }}
                                    {{ ($this->arsipkanDokumenAction)(['id' => $d->id]) }}
                                @endif
                            @elseif ($j->wajib)
                                <x-filament::badge color="danger">Belum ada</x-filament::badge>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-3 text-xs text-gray-500">Pratinjau diberi watermark nama pengguna dan waktu. Tautan berlaku 5 menit dan setiap akses dicatat.</p>
        </section>

        <div class="grid gap-6 xl:grid-cols-2">
            <section class="hk-kartu">
                <p class="hk-label">Versi sebelumnya dan arsip</p>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @forelse ($dokumenLama as $d)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                            <span><span class="font-semibold">{{ $d->type->nama }} v{{ $d->versi }}</span>
                                <span class="block text-gray-500">{{ \App\Models\TenantDocument::STATUS[$d->status] }}, {{ $F::waktu($d->created_at) }}</span></span>
                            @if ($d->path)<a href="{{ $B::tautanDokumen($d, 'lihat') }}" target="_blank" rel="noopener" class="font-semibold text-primary-700 hover:underline">Lihat</a>@endif
                        </li>
                    @empty
                        <li class="py-2.5 text-gray-500">Belum ada versi lama.</li>
                    @endforelse
                </ul>
                @include('filament.komponen.halaman', ['daftar' => $dokumenLama])
            </section>
            <section class="hk-kartu">
                <p class="hk-label">Log akses dokumen</p>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @forelse ($logAkses as $log)
                        <li class="flex flex-wrap justify-between gap-2 py-2.5">
                            <span><span class="font-semibold">{{ $log->user?->nama ?? 'Sistem' }}</span>
                                <span class="text-gray-500">{{ ['lihat' => 'melihat', 'unduh' => 'mengunduh', 'tampil_nik' => 'menampilkan NIK dan No. KK'][$log->aksi] ?? $log->aksi }}{{ $log->document ? ' '.$log->document->type->nama.' v'.$log->document->versi : '' }}</span></span>
                            <span class="text-gray-500">{{ $F::waktu($log->created_at) }}</span>
                        </li>
                    @empty
                        <li class="py-2.5 text-gray-500">Belum ada akses.</li>
                    @endforelse
                </ul>
                @include('filament.komponen.halaman', ['daftar' => $logAkses])
            </section>
        </div>
    </div>

    {{-- Riwayat hunian --}}
    <div x-show="tab === 'riwayat'" x-cloak role="tabpanel">
        <section class="hk-kartu">
            <p class="hk-label">Riwayat hunian</p>
            <ol class="mt-4 grid gap-4">
                @forelse ($riwayat as $o)
                    <li class="flex gap-4">
                        <span class="mt-1.5 size-3 shrink-0 rounded-full {{ $o->selesai ? 'bg-gray-300' : 'bg-primary-600' }}"></span>
                        <div class="text-sm">
                            <p class="font-semibold text-gray-900">{{ $o->unit->namaLengkap() }} <span class="font-normal text-gray-500">{{ $o->unit->property->nama }}</span></p>
                            <p class="text-gray-500">{{ $F::tanggal($o->mulai) }} sampai {{ $o->selesai ? $F::tanggal($o->selesai) : 'sekarang' }}, {{ $F::lamaTinggal($o->mulai, $o->selesai) }}</p>
                            @if ($o->jenis_akhir)
                                <p class="text-gray-700">{{ ['pindah' => 'Pindah kamar', 'keluar' => 'Keluar', 'koreksi' => 'Dikoreksi'][$o->jenis_akhir] ?? $o->jenis_akhir }}{{ $o->alasan ? ': '.$o->alasan : '' }}{{ $o->keterangan ? '. '.$o->keterangan : '' }}</p>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-gray-500">Belum ada riwayat.</li>
                @endforelse
            </ol>
            @include('filament.komponen.halaman', ['daftar' => $riwayat])
        </section>
    </div>

    {{-- Tagihan dan pembayaran --}}
    <div x-show="tab === 'tagihan'" x-cloak role="tabpanel" class="grid gap-6">
        <section class="hk-kartu overflow-x-auto">
            <p class="hk-label">Tagihan</p>
            <table class="mt-3 w-full min-w-[640px] text-left text-sm">
                <thead class="text-gray-500"><tr><th class="py-2 font-medium">Periode</th><th class="py-2 font-medium">Kamar</th><th class="py-2 font-medium">Jatuh tempo</th><th class="py-2 text-right font-medium">Jumlah</th><th class="py-2 text-right font-medium">Sisa</th><th class="py-2 pl-4 font-medium">Status</th><th></th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($tagihan as $b)
                        @php($st = $b->statusTampil())
                        <tr>
                            <td class="py-2.5 font-semibold">{{ $b->labelPeriode() }}<span class="block text-xs font-normal text-gray-500">{{ $b->kode }}</span></td>
                            <td class="py-2.5">{{ $b->lease->unit->namaLengkap() }}</td>
                            <td class="py-2.5">{{ $F::tanggal($b->jatuh_tempo) }}</td>
                            <td class="py-2.5 text-right tabular-nums">{{ $F::rupiah($b->jumlah) }}</td>
                            <td class="py-2.5 text-right tabular-nums">{{ $F::rupiah($b->sisa()) }}</td>
                            <td class="py-2.5 pl-4"><x-filament::badge :color="$L::WARNA_TAGIHAN[$st] ?? 'gray'">{{ \App\Models\Bill::STATUS[$st] ?? $st }}</x-filament::badge></td>
                            <td class="py-2.5 text-right">
                                @if (in_array($b->status, \App\Models\Bill::BELUM_LUNAS, true) && $bolehUbah)
                                    <a href="/pengurus/tagihan?bayar={{ $b->kode }}" class="font-semibold text-primary-700 hover:underline">Catat</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-3 text-gray-500">Belum ada tagihan.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @include('filament.komponen.halaman', ['daftar' => $tagihan])
        </section>

        <div class="grid gap-6 xl:grid-cols-2">
            <section class="hk-kartu">
                <p class="hk-label">Pembayaran</p>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @forelse ($pembayaran as $p)
                        <li class="flex flex-wrap items-start justify-between gap-3 py-2.5">
                            <span>
                                <span class="font-semibold {{ $p->status === 'dibatalkan' ? 'line-through text-gray-400' : '' }}">{{ $F::rupiah($p->jumlah) }}</span>
                                <span class="text-gray-500">{{ \App\Models\Payment::METODE[$p->metode] ?? $p->metode }}, {{ $p->bill->labelPeriode() }}</span>
                                @if ($p->status === 'dibatalkan')<span class="block text-xs text-red-700">Dibatalkan: {{ $p->alasan_batal }}</span>@endif
                                @if ($p->attachments->isNotEmpty())
                                    <span class="mt-1 flex flex-wrap gap-3">
                                        @foreach ($p->attachments as $i => $a)
                                            <a href="{{ $B::tautanLampiran($a, 'lihat') }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline">Bukti {{ $i + 1 }}</a>
                                        @endforeach
                                    </span>
                                @endif
                            </span>
                            <span class="text-gray-500">{{ $F::tanggal($p->tanggal) }}</span>
                        </li>
                    @empty
                        <li class="py-2.5 text-gray-500">Belum ada pembayaran.</li>
                    @endforelse
                </ul>
                @include('filament.komponen.halaman', ['daftar' => $pembayaran])
            </section>
            <section class="hk-kartu">
                <p class="hk-label">Pengingat terkirim</p>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @forelse ($pengingat as $r)
                        <li class="flex flex-wrap justify-between gap-2 py-2.5">
                            <span><span class="font-semibold">{{ \App\Support\JadwalPengingat::label($r->jenis, (int) $r->hari) }}</span>
                                <span class="block text-gray-500">{{ $r->bill->labelPeriode() }}, ke {{ $r->user?->nama ?? '-' }} lewat {{ \App\Models\ReminderLog::KANAL[$r->kanal] ?? $r->kanal }}</span></span>
                            <span class="text-right"><x-filament::badge :color="['terkirim' => 'success', 'gagal' => 'danger', 'terjadwal' => 'warning'][$r->status] ?? 'gray'">{{ \App\Models\ReminderLog::STATUS[$r->status] ?? $r->status }}</x-filament::badge>
                                <span class="block text-xs text-gray-500">{{ $F::tanggal($r->tanggal) }}</span></span>
                        </li>
                    @empty
                        <li class="py-2.5 text-gray-500">Belum ada pengingat.</li>
                    @endforelse
                </ul>
                @include('filament.komponen.halaman', ['daftar' => $pengingat])
            </section>
        </div>
    </div>
</div>
</x-filament-panels::page>
