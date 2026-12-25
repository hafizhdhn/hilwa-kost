{{-- Isian kata sandi dengan tombol lihat. $id, $label, $auto, $bantuan (opsional). --}}
<div>
    <label for="{{ $id }}" class="label">{{ $label }} <span class="text-merah" aria-hidden="true">*</span></label>
    <div class="relative">
        <x-heroicon-o-lock-closed class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-redup" aria-hidden="true" />
        <input id="{{ $id }}" name="{{ $id }}" type="password" autocomplete="{{ $auto }}" required maxlength="200" class="isian pl-12 pr-14" @isset($bantuan) aria-describedby="{{ $id }}-bantuan" @endisset @error($id) aria-invalid="true" @enderror>
        <button type="button" data-lihat-sandi="{{ $id }}" class="absolute inset-y-0 right-0 grid w-12 place-items-center rounded-r-xl text-judul" aria-label="Tampilkan kata sandi" aria-pressed="false"><x-heroicon-o-eye class="size-5" aria-hidden="true" /></button>
    </div>
    @isset($bantuan)<p id="{{ $id }}-bantuan" class="mt-2 text-sm text-redup" aria-live="polite">{{ $bantuan }}</p>@endisset
    @error($id)<p class="mt-2 text-sm text-merah">{{ $message }}</p>@enderror
</div>
