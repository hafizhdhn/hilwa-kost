<?php

namespace App\Filament\Pages;

use App\Notifications\PemberitahuanSistem;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** P24 Notifikasi (FR-26, FR-28): semua pemberitahuan, filter belum dibaca, tandai semua dibaca. */
class Notifikasi extends Page
{
    use WithPagination;

    protected string $view = 'filament.halaman.notifikasi';

    protected static ?string $slug = 'notifikasi';

    protected static ?string $title = 'Notifikasi';

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBell;

    protected static ?int $navigationSort = 2;

    #[Url]
    public string $tampil = 'semua';

    public static function getNavigationBadge(): ?string
    {
        $n = auth()->user()?->unreadNotifications()->count() ?? 0;

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'primary';
    }

    public function getSubheading(): ?string
    {
        $n = auth()->user()->unreadNotifications()->count();

        return $n ? $n.' belum dibaca.' : 'Semua sudah dibaca.';
    }

    public function updatedTampil(): void
    {
        $this->tampil = $this->tampil === 'belum' ? 'belum' : 'semua';
        $this->resetPage();
    }

    public function buka(string $id): mixed
    {
        /** @var DatabaseNotification $n */
        $n = auth()->user()->notifications()->findOrFail($id);
        $n->markAsRead();
        $url = (string) ($n->data['url'] ?? '');

        // Hanya tautan di dalam aplikasi ini.
        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $this->redirect($url) : null;
    }

    public function tandaiDibaca(string $id): void
    {
        auth()->user()->notifications()->whereKey($id)->first()?->markAsRead();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('semuaDibaca')->label('Tandai semua dibaca')->icon(Heroicon::OutlinedCheck)->color('gray')->outlined()
                ->visible(fn () => auth()->user()->unreadNotifications()->exists())
                ->action(fn () => auth()->user()->unreadNotifications()->update(['read_at' => now()])),
        ];
    }

    /** @return array{0: string, 1: string} ikon dan warna Tailwind */
    public static function gaya(array $data): array
    {
        $jenis = $data['jenis'] ?? 'info';
        $ikon = PemberitahuanSistem::IKON[$jenis][0] ?? ($data['icon'] ?? 'heroicon-o-information-circle');
        $warna = match (PemberitahuanSistem::IKON[$jenis][1] ?? 'info') {
            'danger' => 'bg-red-50 text-red-600',
            'warning' => 'bg-amber-50 text-amber-600',
            'success' => 'bg-green-50 text-green-700',
            default => 'bg-sky-50 text-sky-700',
        };

        return [$ikon, $warna];
    }

    protected function getViewData(): array
    {
        return [
            'daftar' => auth()->user()->notifications()->when($this->tampil === 'belum', fn ($q) => $q->whereNull('read_at'))->latest()->paginate(20),
            'belum' => auth()->user()->unreadNotifications()->count(),
        ];
    }
}
