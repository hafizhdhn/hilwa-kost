<?php

namespace App\Filament\Pages\Pengaturan;

use App\Filament\Support\AksiAkun;
use App\Filament\Support\TautanAkun;
use App\Models\User;
use App\Services\Audit;
use App\Support\Format;
use App\Support\NomorWa;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** P26 Akun pengguna (FR-04, FR-05): tambah, ubah, atur ulang kata sandi, keluarkan dari semua perangkat, nonaktifkan. */
class AkunPengguna extends Page implements HasTable
{
    use HalamanPengaturan, InteractsWithTable, TautanAkun;

    protected string $view = 'filament.pengaturan.akun';

    protected static ?string $slug = 'pengaturan/akun';

    protected static bool $shouldRegisterNavigation = false;

    public const PERAN = [User::PENGURUS => 'Pengurus', User::PEMILIK => 'Pemilik'];

    public const KANAL = ['push' => 'Notifikasi push di HP', 'email' => 'Email', 'aplikasi' => 'Lonceng di aplikasi'];

    public function menuPengaturan(): string
    {
        return 'akun';
    }

    public function getSubheading(): ?string
    {
        return 'Akun yang bisa masuk ke Hilwa Kost.';
    }

    /** @return list<Component|Field> */
    private function skemaAkun(?User $akun = null): array
    {
        // Akun Penghuni hanya dibuat dari data penghuni, jadi perannya tidak ada di pilihan ini (BR-34).
        $diriSendiri = $akun && $akun->is(auth()->user());

        return [
            TextInput::make('nama')->label('Nama')->required()->maxLength(100),
            TextInput::make('email')->label('Email')->required()->email()->maxLength(150)
                ->rule(fn () => Rule::unique('users', 'email')->ignore($akun?->id))
                ->validationMessages(['unique' => 'Email ini sudah dipakai akun lain.'])
                ->dehydrateStateUsing(fn (?string $state) => Str::lower(trim((string) $state))),
            ToggleButtons::make('peran')->label('Peran')->required()->inline()->options(self::PERAN)->default(User::PEMILIK)
                ->disabled($diriSendiri)->dehydrated(! $diriSendiri)
                ->helperText($diriSendiri ? 'Peran akun sendiri tidak bisa diubah.' : 'Pengurus mengelola semua data dan wajib 2FA. Pemilik hanya melihat.'),
            TextInput::make('no_wa')->label('No. WhatsApp')->tel()->maxLength(20)->placeholder('08xx atau 628xx')
                ->rule(fn () => function (string $attr, $value, $fail) {
                    if (filled($value) && ! NomorWa::valid($value)) {
                        $fail('Nomor WhatsApp tidak valid.');
                    }
                }),
            CheckboxList::make('kanal_notifikasi')->label('Kirim pengingat lewat')->options(self::KANAL)->columns(3)
                ->default(array_keys(self::KANAL))
                ->dehydrateStateUsing(fn ($state) => collect(self::KANAL)->map(fn ($l, $k) => in_array($k, (array) $state, true))->all()),
        ];
    }

    /** FR-05: minimal satu Pengurus aktif harus tersisa. */
    private static function adaPengurusLain(User $akun): bool
    {
        if (User::query()->aktif()->where('peran', User::PENGURUS)->whereKeyNot($akun->id)->exists()) {
            return true;
        }
        Notification::make()->danger()->title('Tidak bisa disimpan')->body('Minimal satu Pengurus aktif harus tersisa.')->send();

        return false;
    }

    private static function kirimTautanSandi(User $akun): void
    {
        $status = Password::broker()->sendResetLink(['email' => $akun->email]);
        if ($status === Password::RESET_THROTTLED) {
            Notification::make()->warning()->title('Tunggu sebentar')->body('Tautan baru saja dikirim. Coba lagi dalam 1 menit.')->send();

            return;
        }
        Audit::catat('akun', 'Tautan atur ulang kata sandi dikirim', $akun, [], auth()->user());
        Notification::make()->success()->title('Tautan atur ulang dikirim')->body('Ke '.Format::samarkanEmail($akun->email).', berlaku 60 menit.')->send();
    }

    private static function keluarkanSemua(User $akun): void
    {
        DB::table('sessions')->where('user_id', $akun->id)->delete();
        $akun->setRememberToken(Str::random(60));
        $akun->saveQuietly();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(User::query()->with('tenant.activeOccupancy.unit'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("case peran when 'pengurus' then 0 when 'pemilik' then 1 else 2 end")->orderByDesc('aktif')->orderBy('nama'))
            ->paginated([10, 25, 50])->defaultPaginationPageOption(10)
            ->searchPlaceholder('Cari nama, nomor HP, atau kamar')
            ->filters([
                SelectFilter::make('peran')->label('Peran')->options(User::LABEL_PERAN),
                SelectFilter::make('status')->label('Status')->options(['aktif' => 'Aktif', 'menunggu' => 'Menunggu', 'nonaktif' => 'Nonaktif'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'aktif' => $query->where('aktif', true)->whereNotNull('password'),
                        'menunggu' => $query->where('aktif', true)->whereNull('password'),
                        'nonaktif' => $query->where('aktif', false),
                        default => $query,
                    }),
            ])
            ->columns([
                TextColumn::make('nama')->label('Nama')->weight('semibold')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($w) => $w->where('nama', 'ilike', '%'.$search.'%')
                        ->orWhere('email', 'ilike', '%'.$search.'%')
                        ->when(NomorWa::normalisasi($search), fn ($q, $n) => $q->orWhere('no_wa', $n)->orWhere('no_hp_hash', User::hashHp($n)))
                        ->orWhereHas('tenant.activeOccupancy.unit', fn ($u) => $u->where('nomor', 'ilike', '%'.$search.'%'))))
                    ->description(fn (User $record) => $record->isPenghuni() ? 'Masuk pakai nomor HP' : Format::samarkanEmail($record->email))
                    ->formatStateUsing(fn (User $record, $state) => $state.($record->is(auth()->user()) ? ' (kamu)' : '')),
                TextColumn::make('peran')->label('Peran')->badge()->formatStateUsing(fn ($state) => User::LABEL_PERAN[$state] ?? $state)
                    ->color(fn ($state) => [User::PENGURUS => 'primary', User::PEMILIK => 'info'][$state] ?? 'gray'),
                TextColumn::make('kamar')->label('Kamar')->state(fn (User $record) => $record->tenant?->activeOccupancy?->unit->nomor)->placeholder('-'),
                TextColumn::make('no_wa')->label('No. WA')->state(fn (User $record) => $record->isPenghuni() ? $record->tenant?->no_hp : $record->no_wa)->formatStateUsing(fn ($state) => Format::samarkanHp($state))->placeholder('-'),
                TextColumn::make('dua_langkah')->label('2FA')->badge()
                    ->state(fn (User $record) => match (true) {
                        ! $record->isPengurus() => 'Tidak wajib',
                        filled($record->getAppAuthenticationSecret()) => 'Aktif',
                        default => 'Belum diatur',
                    })
                    ->color(fn ($state) => ['Aktif' => 'success', 'Belum diatur' => 'warning'][$state] ?? 'gray')
                    ->icon(fn ($state) => $state === 'Aktif' ? Heroicon::OutlinedShieldCheck : null),
                TextColumn::make('login_terakhir_at')->label('Login terakhir')->placeholder('Belum pernah')
                    ->formatStateUsing(fn ($state) => Format::waktu($state)),
                TextColumn::make('aktif')->label('Status')->badge()
                    ->state(fn (User $record) => $record->statusAkun())
                    ->formatStateUsing(fn ($state) => ['aktif' => 'Aktif', 'menunggu' => 'Menunggu', 'nonaktif' => 'Nonaktif'][$state])
                    ->color(fn ($state) => ['aktif' => 'success', 'menunggu' => 'warning'][$state] ?? 'gray')
                    ->tooltip(fn (User $record) => $record->aktif ? null : $record->alasan_nonaktif),
            ])
            ->recordActions([
                Action::make('ubahPenghuni')->label('Ubah data penghuni')->tooltip('Ubah data penghuni')->icon(Heroicon::OutlinedPencilSquare)->iconButton()->color('gray')
                    ->visible(fn (User $record) => $record->isPenghuni())
                    ->url(fn (User $record) => '/pengurus/penghuni/'.$record->tenant_id.'/ubah'),
                AksiAkun::aturUlang('aturUlang')->iconButton()->tooltip('Atur ulang kata sandi'),
                AksiAkun::kirimUlang('kirimUlang')->iconButton()->tooltip('Kirim ulang undangan'),
                AksiAkun::keluarkan('keluarkanPenghuni')->iconButton()->tooltip('Keluarkan dari semua perangkat'),
                Action::make('ubah')->label('Ubah')->tooltip('Ubah')->icon(Heroicon::OutlinedPencilSquare)->iconButton()->color('gray')
                    ->visible(fn (User $record) => ! $record->isPenghuni())
                    ->modalHeading(fn (User $record) => 'Ubah akun '.$record->nama)->modalWidth('lg')->modalSubmitActionLabel('Simpan')
                    ->fillForm(fn (User $record) => $record->only(['nama', 'email', 'peran', 'no_wa'])
                        + ['kanal_notifikasi' => array_keys(array_filter((array) $record->kanal_notifikasi))])
                    ->schema(fn (User $record) => $this->skemaAkun($record))
                    ->action(function (User $record, array $data, Action $action) {
                        if (isset($data['peran']) && $data['peran'] !== User::PENGURUS && $record->isPengurus() && $record->aktif && ! self::adaPengurusLain($record)) {
                            $action->halt();
                        }
                        $record->update($data);
                        Notification::make()->success()->title('Perubahan tersimpan')->send();
                    }),
                Action::make('sandi')->label('Atur ulang kata sandi')->tooltip('Atur ulang kata sandi')->icon(Heroicon::OutlinedLockClosed)->iconButton()->color('gray')
                    ->visible(fn (User $record) => $record->aktif && ! $record->isPenghuni())
                    ->requiresConfirmation()->modalIcon(Heroicon::OutlinedLockClosed)
                    ->modalHeading(fn (User $record) => 'Kirim tautan atur ulang ke '.$record->nama.'?')
                    ->modalDescription(fn (User $record) => 'Tautan dikirim ke '.Format::samarkanEmail($record->email).', berlaku 60 menit dan hanya bisa dipakai sekali. Kata sandi lama tetap berlaku sampai diganti.')
                    ->modalSubmitActionLabel('Kirim tautan')
                    ->action(fn (User $record) => self::kirimTautanSandi($record)),
                Action::make('keluarkan')->label('Keluarkan dari semua perangkat')->tooltip('Keluarkan dari semua perangkat')
                    ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)->iconButton()->color('gray')
                    ->visible(fn (User $record) => ! $record->isPenghuni() && ! $record->is(auth()->user()))
                    ->requiresConfirmation()->modalHeading(fn (User $record) => 'Keluarkan '.$record->nama.' dari semua perangkat?')
                    ->modalDescription('Semua sesi akun ini ditutup. Pemiliknya perlu masuk lagi dengan kata sandi.')
                    ->modalSubmitActionLabel('Keluarkan')
                    ->action(function (User $record) {
                        self::keluarkanSemua($record);
                        Audit::catat('keamanan', 'Dikeluarkan dari semua perangkat', $record, [], auth()->user());
                        Notification::make()->success()->title($record->nama.' sudah dikeluarkan dari semua perangkat')->send();
                    }),
                ActionGroup::make([
                    AksiAkun::nonaktifkan('nonaktifkanPenghuni'),
                    AksiAkun::aktifkan('aktifkanPenghuni'),
                    Action::make('nonaktifkan')->label('Nonaktifkan')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (User $record) => ! $record->isPenghuni() && $record->aktif && ! $record->is(auth()->user()))
                        ->requiresConfirmation()->modalHeading(fn (User $record) => 'Nonaktifkan akun '.$record->nama.'?')
                        ->modalDescription('Akun tidak bisa masuk dan tidak menerima pengingat. Data dan riwayatnya tetap tersimpan, dan akun bisa diaktifkan lagi.')
                        ->modalSubmitActionLabel('Nonaktifkan')
                        ->action(function (User $record, Action $action) {
                            if ($record->isPengurus() && ! self::adaPengurusLain($record)) {
                                $action->cancel();
                            }
                            $record->update(['aktif' => false]);
                            self::keluarkanSemua($record);
                            Notification::make()->success()->title('Akun '.$record->nama.' dinonaktifkan')->send();
                        }),
                    Action::make('aktifkan')->label('Aktifkan lagi')->icon(Heroicon::OutlinedCheckCircle)
                        ->visible(fn (User $record) => ! $record->isPenghuni() && ! $record->aktif)
                        ->requiresConfirmation()->modalHeading(fn (User $record) => 'Aktifkan lagi akun '.$record->nama.'?')->modalSubmitActionLabel('Aktifkan')
                        ->action(function (User $record) {
                            $record->update(['aktif' => true]);
                            Notification::make()->success()->title('Akun '.$record->nama.' aktif lagi')->send();
                        }),
                ])->label('Lainnya')->tooltip('Lainnya')->color('gray')
                    ->visible(fn (User $record) => ! $record->is(auth()->user())),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tambah')->label('Tambah akun')->icon(Heroicon::OutlinedPlus)->outlined()->color('gray')
                ->modalHeading('Tambah akun')->modalWidth('lg')->modalSubmitActionLabel('Simpan dan kirim tautan')
                ->modalDescription('Kata sandi diatur sendiri oleh pemilik akun lewat tautan yang dikirim ke emailnya.')
                ->schema(fn () => $this->skemaAkun())
                ->action(function (array $data) {
                    $akun = User::query()->create($data + ['password' => Str::password(40), 'aktif' => true]);
                    self::kirimTautanSandi($akun);
                }),
            AksiAkun::buat('buatPenghuni')->icon(Heroicon::OutlinedPlus),
        ];
    }
}
