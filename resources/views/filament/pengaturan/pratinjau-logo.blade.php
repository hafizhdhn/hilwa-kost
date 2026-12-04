<div class="grid min-h-28 place-items-center rounded-xl bg-[#F4F0E8] p-6">
    @if ($ada)
        <img src="{{ route('logo.usaha') }}?v={{ substr(md5((string) \App\Models\Setting::ambil('logo_usaha')), 0, 8) }}" alt="Logo usaha" class="max-h-20 w-auto">
    @else
        <span class="flex flex-col items-center gap-2 text-sm text-gray-500">
            <x-logo :ukuran="40" />
            <span>Belum ada logo khusus, memakai logo Hilwa Kost.</span>
        </span>
    @endif
</div>
