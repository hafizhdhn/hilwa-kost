<?php

namespace App\Providers\Filament;

use App\Filament\AvatarInisial;
use App\Filament\Livewire\LaciNotifikasi;
use App\Filament\Pages\ProfilSaya;
use App\Http\Middleware\AlihkanPemilik;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class PengurusPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('pengurus')
            ->path('pengurus')
            ->brandName('Hilwa Kost')
            ->brandLogo(fn () => view('filament.merek'))
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('ikon/favicon.svg'))
            ->colors([
                'primary' => [
                    50 => '#FAF6EF', 100 => '#F3EADB', 200 => '#E6D3B5', 300 => '#D3B587', 400 => '#BF9C69',
                    500 => '#A98552', 600 => '#8A6A3A', 700 => '#735730', 800 => '#5C4527', 900 => '#47361F', 950 => '#2A2012',
                ],
                'gray' => [
                    50 => '#FBFAF7', 100 => '#F6F3EE', 200 => '#E9E3D8', 300 => '#D6CFC3', 400 => '#A39C91',
                    500 => '#6F6A62', 600 => '#55524C', 700 => '#3F3D39', 800 => '#232828', 900 => '#141A1A', 950 => '#0B0F0F',
                ],
                'success' => [
                    50 => '#EEF7F1', 100 => '#D5ECDD', 200 => '#ADD8BC', 300 => '#7DBE95', 400 => '#4E9E6C',
                    500 => '#2F7F4C', 600 => '#25693E', 700 => '#1F5E33', 800 => '#1A4A2A', 900 => '#143A21', 950 => '#0B2113',
                ],
                'warning' => [
                    50 => '#FDF5EC', 100 => '#FAE6CF', 200 => '#F3C99A', 300 => '#E8A563', 400 => '#D98637',
                    500 => '#C06A1C', 600 => '#A65712', 700 => '#8F4508', 800 => '#733807', 900 => '#5C2D06', 950 => '#361A03',
                ],
                'danger' => [
                    50 => '#FDF0EF', 100 => '#FBDCDA', 200 => '#F5B5B1', 300 => '#EC8780', 400 => '#E05A52',
                    500 => '#D43F37', 600 => '#C9302C', 700 => '#A82723', 800 => '#86201D', 900 => '#6B1A18', 950 => '#3D0E0D',
                ],
                'info' => [
                    50 => '#EEF4FB', 100 => '#D7E5F5', 200 => '#AFCBEB', 300 => '#80ABDE', 400 => '#5089CD',
                    500 => '#336DB5', 600 => '#285A98', 700 => '#214B7E', 800 => '#1C3E68', 900 => '#173255', 950 => '#0E1F35',
                ],
            ])
            ->font('Plus Jakarta Sans', provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/pengurus/theme.css')
            ->darkMode(false)
            ->maxContentWidth(Width::Full)
            ->sidebarWidth('15rem')
            ->navigationGroups([
                NavigationGroup::make('Hunian'),
                NavigationGroup::make('Uang'),
                NavigationGroup::make('Sistem'),
            ])
            ->databaseNotifications(livewireComponent: LaciNotifikasi::class)
            ->databaseNotificationsPolling('60s')
            ->globalSearch()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->breadcrumbs(true)
            ->unsavedChangesAlerts()
            ->spa()
            // Unduhan dan berkas harus dibuka sebagai permintaan biasa, bukan navigasi SPA.
            ->spaUrlExceptions(fn (): array => [url('/laporan/*'), url('/bukti/*'), url('/berkas/*'), url('/tagihan/*'), url('/data-penghuni/*'), url('/formulir-persetujuan')])
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable()->regenerableRecoveryCodes()->brandName('Hilwa Kost'),
            ], isRequired: true)
            ->profile(ProfilSaya::class, isSimple: false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => Blade::render('<link rel="manifest" href="/manifest.webmanifest"><meta name="theme-color" content="#06292A"><link rel="apple-touch-icon" href="/ikon/apple-touch-icon.png">'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('partials.pwa'))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                AlihkanPemilik::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->defaultAvatarProvider(AvatarInisial::class);
    }
}
