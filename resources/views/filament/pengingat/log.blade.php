<x-filament-panels::page>
    @include('filament.pengingat.tab', ['aktif' => 'log'])
    @if ($g = $this->gagalTerbaru())
        <div class="flex items-start gap-3 rounded-xl bg-red-50 p-4 text-red-900 ring-1 ring-red-200" role="alert">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="mt-0.5 size-5 shrink-0 text-red-600" />
            <div class="text-sm">
                <p class="font-semibold">{{ $this->jumlahGagal() }} pengingat gagal terkirim dalam 7 hari terakhir</p>
                <p class="mt-0.5">Terakhir: {{ \App\Models\ReminderLog::KANAL[$g->kanal] ?? $g->kanal }} ke {{ $g->user->nama }}, {{ \App\Support\Format::waktu($g->updated_at) }}. {{ $g->error }}. Coba kirim ulang.</p>
            </div>
        </div>
    @endif
    {{ $this->table }}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <p class="text-xs text-gray-500">Ikon mata membuka isi pesan. Ikon WhatsApp membuka WA ke penghuni dengan pesan siap kirim.</p>
        @if ($this->jumlahGagal() > 0)
            {{ $this->kirimUlangGagalAction }}
        @endif
    </div>
</x-filament-panels::page>
