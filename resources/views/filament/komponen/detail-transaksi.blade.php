@php
    $F = \App\Support\Format::class;
    $B = \App\Http\Controllers\BerkasController::class;
    $riwayat = \App\Support\Halaman::bagi(\Spatie\Activitylog\Models\Activity::query()->with('causer')
        ->where('subject_type', $t->getMorphClass())->where('subject_id', $t->getKey())->latest('id'), 'riwayat-'.$t->getKey());
    $label = ['tanggal' => 'Tanggal', 'jumlah' => 'Jumlah', 'metode' => 'Metode', 'category_id' => 'Kategori', 'property_id' => 'Properti', 'unit_id' => 'Kamar', 'tenant_id' => 'Penghuni', 'dibayar_ke' => 'Dibayar ke', 'keterangan' => 'Keterangan'];
    $nilai = function (string $k, $v) use ($F) {
        if (! is_scalar($v) || $v === '') {
            return '-';
        }

        return match ($k) {
            'jumlah' => $F::rupiah((int) $v),
            'tanggal' => $F::tanggal($v),
            'metode' => \App\Models\Payment::METODE[$v] ?? $v,
            'category_id' => \App\Models\Category::query()->whereKey($v)->value('nama') ?? '-',
            'property_id' => \App\Models\Property::query()->whereKey($v)->value('nama') ?? '-',
            'unit_id' => \App\Models\Unit::query()->with('property')->find($v)?->namaLengkap() ?? '-',
            'tenant_id' => \App\Models\Tenant::query()->whereKey($v)->value('nama') ?? '-',
            default => (string) $v,
        };
    };
@endphp
<div class="grid gap-6 text-sm">
    <dl class="grid grid-cols-2 gap-4">
        @foreach ($baris as $k => $v)
            <div class="{{ in_array($k, ['Keterangan'], true) ? 'col-span-2' : '' }}"><dt class="text-gray-500">{{ $k }}</dt><dd class="font-semibold whitespace-pre-line">{{ filled($v) ? $v : '-' }}</dd></div>
        @endforeach
    </dl>

    <section>
        <p class="hk-label">Bukti</p>
        @if ($bukti->isEmpty())
            <p class="mt-2"><x-filament::badge color="warning" icon="heroicon-o-exclamation-triangle">Bukti belum ada</x-filament::badge></p>
        @else
            <div class="mt-2 grid grid-cols-2 gap-3">
                @foreach ($bukti as $i => $a)
                    <a href="{{ $B::tautanLampiran($a) }}" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-lg p-3 ring-1 ring-gray-200 hover:bg-gray-50">
                        <x-filament::icon :icon="$a->isGambar() ? 'heroicon-o-photo' : 'heroicon-o-document-text'" class="size-6 text-primary-600" />
                        <span class="min-w-0"><span class="block truncate font-semibold">{{ $a->nama_asli ?: 'Bukti '.($i + 1) }}</span><span class="block text-xs text-gray-500">{{ number_format($a->ukuran / 1024, 0, ',', '.') }} KB</span></span>
                    </a>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-gray-500">Pratinjau gambar diberi watermark. Tautan berlaku 5 menit.</p>
        @endif
    </section>

    <section>
        <p class="hk-label">Riwayat perubahan</p>
        <ul class="mt-2 divide-y divide-gray-100">
            @forelse ($riwayat as $a)
                @php($baru = (array) ($a->attribute_changes['attributes'] ?? []))
                @php($lama = (array) ($a->attribute_changes['old'] ?? []))
                <li class="py-2.5">
                    <p class="flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ ['created' => 'Dibuat', 'updated' => 'Diubah', 'deleted' => 'Diarsipkan', 'restored' => 'Dipulihkan'][$a->event] ?? $a->description }}{{ $a->causer ? ' oleh '.$a->causer->nama : '' }}</span><span class="text-gray-500">{{ $F::waktu($a->created_at) }}</span></p>
                    @if ($a->event === 'updated')
                        <ul class="mt-1 text-gray-600">
                            @foreach ($baru as $k => $v)
                                @continue(! isset($label[$k]))
                                <li>{{ $label[$k] }}: {{ $nilai($k, $lama[$k] ?? null) }} menjadi {{ $nilai($k, $v) }}</li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @empty
                <li class="py-2.5 text-gray-500">Belum ada riwayat.</li>
            @endforelse
        </ul>
        @include('filament.komponen.halaman', ['daftar' => $riwayat])
    </section>
</div>
