<?php

namespace App\Filament\Livewire;

use App\Support\Halaman;
use Filament\Livewire\DatabaseNotifications;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Notifications\DatabaseNotificationCollection;

/** Laci notifikasi di ikon lonceng, ukuran halamannya sama dengan daftar lain. */
class LaciNotifikasi extends DatabaseNotifications
{
    #[Unexposed]
    public function getNotifications(): DatabaseNotificationCollection|Paginator
    {
        return $this->getNotificationsQuery()->orderBy('id')->simplePaginate(Halaman::UKURAN, pageName: 'database-notifications-page');
    }
}
