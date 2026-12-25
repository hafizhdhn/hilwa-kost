<div class="grid gap-4 text-sm" x-data="{ tersalin: false }">
    @if ($undangan)
        <div class="rounded-xl bg-success-50 p-4"><p class="font-semibold text-gray-950">Tinggal kirim undangan</p><p class="mt-1 text-gray-600">Status akun Menunggu sampai penghuni membuat kata sandi.</p></div>
    @endif
    <div class="rounded-xl bg-gray-100 p-4">
        <p class="text-gray-500">Pesan WhatsApp</p>
        <p class="mt-2 break-words text-gray-950">{{ $pesan }}</p>
    </div>
    <p class="text-gray-500">Tautan hanya tampil sekali di sini. Kalau hilang, buat tautan baru dan tautan lama otomatis mati.</p>
    <div class="flex flex-wrap justify-end gap-3">
        <button type="button" class="hk-tombol-garis" x-on:click="navigator.clipboard.writeText(@js($tautan)).then(() => { tersalin = true; setTimeout(() => tersalin = false, 2000) })"><span x-text="tersalin ? 'Tautan tersalin' : 'Salin tautan'">Salin tautan</span></button>
        <x-filament::button tag="a" :href="$wa" target="_blank" rel="noopener noreferrer">Kirim via WA</x-filament::button>
    </div>
</div>
