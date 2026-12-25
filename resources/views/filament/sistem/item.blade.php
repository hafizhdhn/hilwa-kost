<button type="button" wire:click="pilih('{{ $jenis }}', {{ $id }})" wire:key="{{ $jenis }}-item-{{ $id }}" aria-pressed="{{ $dipilih ? 'true' : 'false' }}"
    @class(['flex w-full items-center gap-3 rounded-xl p-4 text-left ring-1 transition', 'bg-primary-50 ring-primary-600' => $dipilih, 'bg-white ring-gray-200 hover:bg-gray-50' => ! $dipilih])>
    <span @class(['grid size-10 shrink-0 place-items-center rounded-lg text-primary-700', 'bg-white' => $dipilih, 'bg-primary-50' => ! $dipilih])><x-filament::icon :icon="$ikon" class="size-5" /></span>
    <span class="min-w-0 flex-1"><span @class(['block text-sm font-semibold', 'text-primary-700' => $dipilih, 'text-gray-950' => ! $dipilih])>{{ $nama }}{{ $aktif ? '' : ', nonaktif' }}</span><span class="block text-xs text-gray-600">{{ $ket }}</span></span>
    <x-filament::icon icon="heroicon-o-chevron-right" class="size-4 shrink-0 text-gray-500" />
</button>
