@php($L = \App\Filament\Pages\Pengaturan\LogAktivitas::class)
@php($F = \App\Support\Format::class)
<dl class="grid gap-4 text-sm">
    @foreach ([
        'Waktu' => $F::waktu($a->created_at),
        'Pengguna' => $a->causer?->nama ?? 'Sistem',
        'Aksi' => $L::aksi($a)[0],
        'Keterangan' => in_array($a->description, ['created', 'updated', 'deleted', 'restored'], true) ? '-' : $a->description,
        'Objek' => $L::objek($a),
        'IP' => $F::samarkanIp($a->properties?->get('ip')),
        'Perangkat' => $F::perangkat($a->properties?->get('perangkat')),
    ] as $k => $v)
        <div><dt class="text-gray-500">{{ $k }}</dt><dd class="mt-0.5 font-medium text-gray-950">{{ $v }}</dd></div>
    @endforeach
    @php($baris = $L::perubahan($a))
    @if ($baris)
        <div>
            <dt class="text-gray-500">{{ $a->event === 'created' ? 'Data yang dicatat' : 'Nilai lama dan baru' }}</dt>
            <dd class="mt-1"><ul class="list-disc space-y-1 ps-5 text-gray-800">@foreach ($baris as $b)<li>{{ $b }}</li>@endforeach</ul></dd>
        </div>
    @endif
    @php($lain = collect($a->properties?->all() ?? [])->except(['ip', 'perangkat']))
    @if ($lain->isNotEmpty())
        <div>
            <dt class="text-gray-500">Data tambahan</dt>
            <dd class="mt-1"><ul class="list-disc space-y-1 ps-5 text-gray-800">@foreach ($lain as $k => $v)<li>{{ ucfirst(str_replace('_', ' ', $k)) }}: {{ is_scalar($v) ? (is_bool($v) ? ($v ? 'ya' : 'tidak') : $v) : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</li>@endforeach</ul></dd>
        </div>
    @endif
</dl>
