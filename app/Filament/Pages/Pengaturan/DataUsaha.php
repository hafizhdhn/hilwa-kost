<?php

namespace App\Filament\Pages\Pengaturan;

use App\Models\Setting;
use App\Services\FileVault;
use App\Services\UploadProcessor;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** P25 Data usaha (FR-54): nama, alamat, kontak, email, logo. Dipakai di file Excel dan aplikasi. */
class DataUsaha extends Page
{
    use HalamanPengaturan;

    protected static ?string $slug = 'pengaturan/usaha';

    protected static ?string $navigationLabel = 'Pengaturan';

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 3;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function menuPengaturan(): string
    {
        return 'usaha';
    }

    public static function getNavigationItems(): array
    {
        return collect(parent::getNavigationItems())->map(fn ($item) => $item->isActiveWhen(fn () => request()->routeIs(
            'filament.pengurus.pages.pengaturan*', 'filament.pengurus.pages.audit', 'filament.pengurus.auth.profile',
        )))->all();
    }

    public function getSubheading(): ?string
    {
        return 'Data usaha dipakai di file Excel dan aplikasi di HP.';
    }

    public function mount(): void
    {
        $this->form->fill([
            'nama_usaha' => Setting::ambil('nama_usaha'),
            'alamat_usaha' => Setting::ambil('alamat_usaha'),
            'kontak_usaha' => Setting::ambil('kontak_usaha'),
            'email_usaha' => Setting::ambil('email_usaha'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'lg' => 3])->schema([
                Section::make('Data usaha')->columnSpan(['lg' => 2])->columns(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('nama_usaha')->label('Nama usaha')->required()->maxLength(80)->columnSpanFull(),
                    Textarea::make('alamat_usaha')->label('Alamat')->rows(4)->maxLength(300)->columnSpanFull(),
                    TextInput::make('kontak_usaha')->label('No. kontak')->tel()->maxLength(20)->prefixIcon(Heroicon::OutlinedPhone)
                        ->regex('/^\+?[0-9 ()-]{6,20}$/')->validationMessages(['regex' => 'No. kontak hanya boleh angka, spasi, +, -, atau tanda kurung.']),
                    TextInput::make('email_usaha')->label('Email usaha')->email()->maxLength(150)->placeholder('Opsional')->prefixIcon(Heroicon::OutlinedEnvelope),
                ]),
                Section::make('Logo')->description('Dipakai di file Excel.')->columnSpan(1)->schema([
                    Html::make(fn () => new HtmlString(view('filament.pengaturan.pratinjau-logo', ['ada' => (bool) Setting::ambil('logo_usaha')])->render())),
                    FileUpload::make('logo_baru')->label('Ganti logo')->storeFiles(false)->image()
                        ->acceptedFileTypes(['image/png'])->maxSize(2048)
                        ->helperText('PNG dengan latar transparan, minimal 512 px, maksimal 2 MB.'),
                ])->headerActions([$this->hapusLogoAction()]),
            ]),
        ]);
    }

    public function hapusLogoAction(): Action
    {
        return Action::make('hapusLogo')->label('Hapus logo')->link()->color('danger')
            ->visible(fn () => (bool) Setting::ambil('logo_usaha'))
            ->requiresConfirmation()->modalHeading('Hapus logo?')->modalDescription('File Excel berikutnya dibuat tanpa logo.')->modalSubmitActionLabel('Hapus')
            ->action(function () {
                $lama = Setting::ambil('logo_usaha');
                Setting::simpan('logo_usaha', null);
                if ($lama) {
                    app(FileVault::class)->hapus($lama);
                }
                Notification::make()->success()->title('Logo dihapus')->send();
            });
    }

    public function simpan(): void
    {
        $data = $this->form->getState();
        $logo = collect(Arr::wrap($data['logo_baru'] ?? null))->first(fn ($f) => $f instanceof TemporaryUploadedFile);
        $pathBaru = null;
        if ($logo) {
            $berkas = app(UploadProcessor::class)->proses($logo, 'data.logo_baru', $logo->getClientOriginalName());
            if ($berkas['mime'] !== 'image/png') {
                throw ValidationException::withMessages(['data.logo_baru' => 'Logo harus PNG.']);
            }
            [$lebar, $tinggi] = getimagesizefromstring($berkas['isi']) ?: [0, 0];
            if (min($lebar, $tinggi) < 512) {
                throw ValidationException::withMessages(['data.logo_baru' => 'Logo terlalu kecil. Minimal 512 x 512 px.']);
            }
            $pathBaru = app(FileVault::class)->simpan($berkas['isi'], 'logo');
        }

        foreach (['nama_usaha', 'alamat_usaha', 'kontak_usaha', 'email_usaha'] as $k) {
            $nilai = trim((string) ($data[$k] ?? ''));
            if ($nilai !== (string) Setting::ambil($k)) {
                Setting::simpan($k, $nilai);
            }
        }
        if ($pathBaru) {
            $lama = Setting::ambil('logo_usaha');
            Setting::simpan('logo_usaha', $pathBaru);
            if ($lama) {
                app(FileVault::class)->hapus($lama);
            }
            $this->data['logo_baru'] = [];
        }
        Notification::make()->success()->title('Data usaha tersimpan')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('simpan')->label('Simpan')->icon(Heroicon::OutlinedCheck)->action('simpan')->keyBindings(['mod+s']),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pengaturan.tab')->viewData(['aktif' => 'usaha']),
            $this->formulirKonten(),
        ]);
    }

    private function formulirKonten(): Form
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')->livewireSubmitHandler('simpan');
    }
}
