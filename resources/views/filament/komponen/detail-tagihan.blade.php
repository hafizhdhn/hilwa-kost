@php($F = \App\Support\Format::class)
<div class="grid gap-6 text-sm">
    <dl class="grid grid-cols-2 gap-4">
        <div><dt class="text-gray-500">Jatuh tempo</dt><dd class="font-semibold">{{ $F::tanggal($b->jatuh_tempo) }}</dd></div>
        <div><dt class="text-gray-500">Status</dt><dd><x-filament::badge :color="\App\Filament\Support\Lencana::WARNA_TAGIHAN[$b->statusTampil()] ?? 'gray'">{{ \App\Models\Bill::STATUS[$b->statusTampil()] ?? $b->status }}</x-filament::badge></dd></div>
        <div><dt class="text-gray-500">Jumlah</dt><dd class="font-semibold tabular-nums">{{ $F::rupiah($b->jumlah) }}</dd></div>
        <div><dt class="text-gray-500">Terbayar</dt><dd class="font-semibold tabular-nums">{{ $F::rupiah($b->terbayar) }}</dd></div>
        <div><dt class="text-gray-500">Sisa</dt><dd class="font-semibold tabular-nums">{{ $F::rupiah($b->status === 'dibatalkan' ? 0 : $b->sisa()) }}</dd></div>
        <div><dt class="text-gray-500">Periode</dt><dd class="font-semibold">{{ $F::tanggal($b->periode_mulai) }} sampai {{ $F::tanggal($b->periode_selesai) }}</dd></div>
        @if ($b->alasan_batal)
            <div class="col-span-2"><dt class="text-gray-500">Alasan dibatalkan</dt><dd>{{ $b->alasan_batal }}</dd></div>
        @endif
    </dl>

    <section>
        <p class="hk-label">Rincian biaya</p>
        <dl class="mt-2 grid gap-2">
            @foreach ($b->items as $i)
                <div class="flex flex-wrap justify-between gap-2"><dt>{{ $i->nama }}@if ($b->status === 'sebagian')<span class="text-gray-500">, terbayar {{ $F::rupiah($i->terbayar) }}</span>@endif</dt><dd class="font-semibold tabular-nums">{{ $F::rupiah($i->jumlah) }}</dd></div>
            @endforeach
            <div class="flex justify-between gap-2 border-t border-gray-200 pt-2 font-semibold"><dt>Total tagihan</dt><dd class="tabular-nums">{{ $F::rupiah($b->jumlah) }}</dd></div>
        </dl>
    </section>

    <section>
        <p class="hk-label">Pembayaran</p>
        <ul class="mt-2 divide-y divide-gray-100">
            @forelse ($b->payments as $p)
                <li class="py-2.5">
                    <div class="flex flex-wrap justify-between gap-2">
                        <span class="font-semibold tabular-nums {{ $p->status === 'dibatalkan' ? 'text-gray-400 line-through' : '' }}">{{ $F::rupiah($p->jumlah) }}</span>
                        <span class="text-gray-500">{{ $F::tanggal($p->tanggal) }}, {{ \App\Models\Payment::METODE[$p->metode] ?? $p->metode }}</span>
                    </div>
                    <p class="text-gray-500">{{ $p->kode }}{{ $p->pencatat ? ', dicatat '.$p->pencatat->nama : '' }}{{ $p->keterangan ? '. '.$p->keterangan : '' }}</p>
                    @if ($p->status === 'dibatalkan')<p class="text-red-700">Dibatalkan: {{ $p->alasan_batal }}</p>@endif
                    @if ($p->attachments->isNotEmpty())
                        <p class="mt-1 flex flex-wrap gap-3">
                            @foreach ($p->attachments as $i => $a)
                                <a href="{{ \App\Http\Controllers\BerkasController::tautanLampiran($a) }}" target="_blank" rel="noopener" class="font-semibold text-primary-700 hover:underline">Bukti {{ $i + 1 }}</a>
                            @endforeach
                        </p>
                    @endif
                </li>
            @empty
                <li class="py-2.5 text-gray-500">Belum ada pembayaran.</li>
            @endforelse
        </ul>
    </section>

    <section>
        <p class="hk-label">Pengingat</p>
        <ul class="mt-2 divide-y divide-gray-100">
            @forelse ($pengingat as $r)
                <li class="flex flex-wrap justify-between gap-2 py-2.5">
                    <span>{{ \App\Support\JadwalPengingat::label($r->jenis, (int) $r->hari) }} ke {{ $r->user?->nama ?? '-' }} lewat {{ \App\Models\ReminderLog::KANAL[$r->kanal] ?? $r->kanal }}</span>
                    <span class="text-gray-500">{{ \App\Models\ReminderLog::STATUS[$r->status] ?? $r->status }}, {{ $F::tanggal($r->tanggal) }}</span>
                </li>
            @empty
                <li class="py-2.5 text-gray-500">Belum ada pengingat.</li>
            @endforelse
        </ul>
        @include('filament.komponen.halaman', ['daftar' => $pengingat])
        <ul class="mt-4 divide-y divide-gray-100">
            @foreach ($klikWa as $w)
                <li class="flex flex-wrap justify-between gap-2 py-2.5">
                    <span>Tombol Ingatkan via WA ditekan {{ $w->user?->nama ?? '-' }}</span>
                    <span class="text-gray-500">{{ $F::waktu($w->created_at) }}</span>
                </li>
            @endforeach
        </ul>
        @include('filament.komponen.halaman', ['daftar' => $klikWa])
        <p class="mt-4 text-xs text-gray-500">Tombol WA hanya membuka WhatsApp. Tercatat sebagai diingatkan via WA, bukan bukti pesan terkirim.</p>
    </section>
</div>
