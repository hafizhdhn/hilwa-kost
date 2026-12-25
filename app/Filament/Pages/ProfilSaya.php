<?php

namespace App\Filament\Pages;

use App\Services\Audit;
use App\Support\Halaman;
use App\Support\NomorWa;
use App\Support\PerangkatTepercaya;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

/** P27 Profil dan keamanan saya (FR-02, FR-03, FR-26, FR-53). */
class ProfilSaya extends EditProfile
{
    use WithPagination;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'profil';
    }

    public static function getLabel(): string
    {
        return 'Profil dan keamanan';
    }

    public function getTitle(): string
    {
        return 'Pengaturan';
    }

    public function getSubheading(): ?string
    {
        $u = Filament::auth()->user();

        return 'Akun '.$u->nama.', '.ucfirst($u->peran).'.';
    }

    public function getBreadcrumbs(): array
    {
        return [Pengaturan\DataUsaha::getUrl() => 'Pengaturan', 'Profil & Keamanan'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nama')->label('Nama')->required()->maxLength(100),
            $this->getEmailFormComponent()->label('Email'),
            TextInput::make('no_wa')->label('No. WhatsApp')->tel()->maxLength(20)
                ->helperText('Dipakai untuk tombol bantuan di Mode Pemilik. Format 08xx atau 628xx.')
                ->rule(fn () => function (string $attr, $value, $fail) {
                    if (filled($value) && ! NomorWa::valid($value)) {
                        $fail('Nomor WhatsApp tidak valid.');
                    }
                }),
            CheckboxList::make('kanal_notifikasi')->label('Kirim pengingat lewat')
                ->options(['push' => 'Notifikasi push di HP', 'email' => 'Email', 'aplikasi' => 'Lonceng di aplikasi'])
                ->dehydrateStateUsing(fn ($state) => ['push' => in_array('push', (array) $state, true), 'email' => in_array('email', (array) $state, true), 'aplikasi' => in_array('aplikasi', (array) $state, true)])
                ->columns(3),
            $this->getPasswordFormComponent()->label('Kata sandi baru')->helperText('Kosongkan bila tidak ingin mengganti. Minimal 10 karakter, huruf dan angka.'),
            $this->getPasswordConfirmationFormComponent()->label('Ulangi kata sandi baru'),
            $this->getCurrentPasswordFormComponent()->label('Kata sandi saat ini'),
        ]);
    }

    /** Kanal disimpan sebagai {push: bool, ...}, CheckboxList butuh daftar kunci yang dicentang. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['kanal_notifikasi'] = array_keys(array_filter((array) ($data['kanal_notifikasi'] ?? [])));

        return $data;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pengaturan.tab')->viewData(['aktif' => 'profil']),
            Section::make('Data diri')->schema([$this->getFormContentComponent()]),
            ...Arr::wrap($this->getMultiFactorAuthenticationContentComponent()),
            Section::make('Sesi aktif dan perangkat')
                ->description('Perangkat yang sedang masuk dan perangkat yang menerima notifikasi push.')
                ->schema([View::make('filament.komponen.sesi-perangkat')->viewData(fn () => $this->dataSesi())])
                ->headerActions([$this->keluarPerangkatLainAction()]),
        ]);
    }

    /** @return array<string, mixed> */
    public function dataSesi(): array
    {
        $user = Filament::auth()->user();

        return [
            'sesi' => Halaman::bagi(DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->orderBy('id'), 'sesi'),
            'sesiIni' => session()->getId(),
            'push' => Halaman::bagi($user->pushSubscriptions()->latest()->orderByDesc('id'), 'push'),
        ];
    }

    public function keluarPerangkatLainAction(): Action
    {
        return Action::make('keluarPerangkatLain')
            ->label('Keluar dari perangkat lain')
            ->color('danger')
            ->outlined()
            ->modalHeading('Keluar dari semua perangkat lain')
            ->modalDescription('Semua sesi lain dan "ingat perangkat" akan berakhir. Sesi di perangkat ini tetap aktif.')
            ->schema([
                TextInput::make('sandi')->label('Kata sandi saat ini')->password()->required()->currentPassword(),
            ])
            ->action(function (array $data) {
                $user = Filament::auth()->user();
                Auth::guard('web')->logoutOtherDevices($data['sandi']);
                DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
                PerangkatTepercaya::lupakan();
                Audit::catat('keamanan', 'Keluar dari perangkat lain', $user, [], $user);
                Notification::make()->title('Semua perangkat lain sudah dikeluarkan.')->success()->send();
            });
    }

    public function hapusPush(int $id): void
    {
        Filament::auth()->user()->pushSubscriptions()->whereKey($id)->delete();
        Notification::make()->title('Perangkat dihapus dari penerima notifikasi.')->success()->send();
    }
}
