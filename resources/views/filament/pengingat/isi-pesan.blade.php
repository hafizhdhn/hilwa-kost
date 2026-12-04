@php($F = \App\Support\Format::class)
<div class="grid gap-4 text-sm">
    <dl class="grid grid-cols-2 gap-3">
        <div><dt class="text-gray-500">Tagihan</dt><dd class="font-semibold">{{ $log->bill->kode }}, {{ $log->bill->lease->unit->namaLengkap() }}</dd></div>
        <div><dt class="text-gray-500">Kanal</dt><dd class="font-semibold">{{ \App\Models\ReminderLog::KANAL[$log->kanal] ?? $log->kanal }}</dd></div>
        <div><dt class="text-gray-500">Tanggal kirim</dt><dd class="font-semibold">{{ $F::tanggal($log->tanggal) }}</dd></div>
        <div><dt class="text-gray-500">Percobaan</dt><dd class="font-semibold">{{ $log->percobaan }} kali</dd></div>
    </dl>
    <div class="rounded-xl bg-gray-50 p-4 text-base leading-relaxed text-gray-900 ring-1 ring-gray-200">{{ $isi }}</div>
    @if ($log->error)
        <p class="text-danger-600">Alasan gagal: {{ $log->error }}</p>
    @endif
</div>
