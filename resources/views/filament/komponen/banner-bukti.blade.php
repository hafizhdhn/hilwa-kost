@if ($jumlah > 0)
    <div class="flex items-start gap-3 rounded-xl bg-amber-50 p-4 text-amber-900 ring-1 ring-amber-200">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="mt-0.5 size-5 shrink-0 text-amber-600" />
        <div class="text-sm">
            <p class="font-semibold">{{ $jumlah }} transaksi bulan ini belum ada bukti</p>
            <p class="mt-0.5">Foto struk atau nota supaya laporan lengkap.
                <a href="{{ \App\Filament\Resources\Pengeluaran\PengeluaranResource::getUrl('index', ['filters' => ['bukti' => ['value' => 0]]]) }}" class="font-semibold underline underline-offset-2">Lihat yang belum ada bukti</a>
            </p>
        </div>
    </div>
@endif
