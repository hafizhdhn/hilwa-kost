<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Livewire\Livewire;

/** Semua daftar yang bisa bertambah dibagi per halaman dengan ukuran yang sama. */
final class Halaman
{
    public const UKURAN = 15;

    /**
     * Satu halaman daftar. Tiap daftar di layar yang sama memakai $nama berbeda supaya halamannya tidak saling memengaruhi.
     * Halaman yang sudah lewat (mis. isinya baru saja dihapus) diganti halaman terakhir yang masih ada.
     */
    public static function bagi(Builder|Relation|QueryBuilder $kueri, string $nama = 'page'): LengthAwarePaginator
    {
        $h = $kueri->paginate(self::UKURAN, pageName: $nama);
        if ($h->currentPage() > $h->lastPage()) {
            $h = $kueri->paginate(self::UKURAN, pageName: $nama, page: $h->lastPage());
            $layar = Livewire::current();
            if ($layar && method_exists($layar, 'setPage')) {
                $layar->setPage($h->lastPage(), $nama);
            }
        }

        return $h->withQueryString();
    }
}
