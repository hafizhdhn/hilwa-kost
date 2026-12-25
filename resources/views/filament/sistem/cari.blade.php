<x-filament::input.wrapper class="mt-4" prefix-icon="heroicon-o-magnifying-glass">
    <x-filament::input type="search" wire:model.live.debounce.400ms="cari" :placeholder="$label" :aria-label="$label" maxlength="60" />
</x-filament::input.wrapper>
