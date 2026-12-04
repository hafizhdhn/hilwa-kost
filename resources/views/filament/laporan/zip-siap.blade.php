<div class="grid gap-4 text-sm" x-data="{ tersalin: false }">
    <div class="rounded-xl bg-amber-50 p-4 text-amber-900 ring-1 ring-amber-200">
        <p class="font-semibold">Catat password ini sekarang</p>
        <p class="mt-1">Password hanya tampil sekali dan tidak disimpan. Tanpa password, ZIP tidak bisa dibuka.</p>
    </div>
    <div>
        <p class="text-gray-500">Password ZIP</p>
        <div class="mt-1 flex items-center gap-3">
            <code class="rounded-lg bg-gray-100 px-4 py-2 text-lg font-bold tracking-wider text-gray-950 select-all">{{ $sandi }}</code>
            <button type="button" class="text-sm font-semibold text-primary-700" x-on:click="navigator.clipboard.writeText(@js($sandi)); tersalin = true" x-text="tersalin ? 'Tersalin' : 'Salin'">Salin</button>
        </div>
    </div>
    <x-filament::button tag="a" :href="$url" icon="heroicon-o-arrow-down-tray" size="lg">Unduh ZIP</x-filament::button>
    <p class="text-xs text-gray-500">Tautan berlaku 5 menit dan hanya bisa dipakai sekali. Buka ZIP dengan aplikasi yang mendukung AES-256, misalnya 7-Zip di Windows atau aplikasi Files di HP.</p>
</div>
