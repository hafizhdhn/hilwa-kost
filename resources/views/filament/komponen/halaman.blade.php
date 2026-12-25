{{-- Nomor halaman untuk daftar di luar tabel Filament. Halaman Livewire harus memakai WithPagination. --}}
@if ($daftar->hasPages())
    <div class="mt-4 border-t border-gray-100 pt-4"><x-filament::pagination :paginator="$daftar->onEachSide(0)" /></div>
@endif
