<x-filament-panels::page>
    @include('filament.pengaturan.tab', ['aktif' => 'akun'])
    {{ $this->table }}
    <section class="hk-kartu p-0! overflow-hidden" aria-label="Keterangan aksi">
        <ul class="divide-y divide-gray-100">
            @foreach ([
                ['heroicon-o-pencil-square', 'Ubah', 'Nama, email, peran, No. WA, dan kanal pengingat.'],
                ['heroicon-o-lock-closed', 'Atur ulang sandi', 'Kirim tautan atur ulang ke email, berlaku 60 menit.'],
                ['heroicon-o-arrow-right-start-on-rectangle', 'Keluarkan dari semua perangkat', 'Semua sesi akun ditutup.'],
                ['heroicon-o-ellipsis-vertical', 'Nonaktifkan', 'Akun tidak bisa masuk, data tetap tersimpan. Minimal satu Pengurus aktif harus tersisa.'],
            ] as [$ikon, $judul, $isi])
                <li class="flex items-center gap-4 px-6 py-4">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-primary-50 text-primary-700" aria-hidden="true"><x-filament::icon :icon="$ikon" class="size-5" /></span>
                    <span><span class="block font-semibold text-gray-950">{{ $judul }}</span><span class="block text-sm text-gray-500">{{ $isi }}</span></span>
                </li>
            @endforeach
        </ul>
    </section>
</x-filament-panels::page>
