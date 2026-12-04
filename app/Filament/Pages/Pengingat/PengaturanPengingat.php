<?php

namespace App\Filament\Pages\Pengingat;

use App\Models\Bill;
use App\Models\ReminderLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Audit;
use App\Services\ReminderService;
use App\Support\TemplatePesan;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** P23 Pengaturan pengingat (FR-23 sampai FR-27, FR-30, FR-54): penerima, kanal, template, kirim tes. */
class PengaturanPengingat extends Page
{
    protected string $view = 'filament.pengingat.pengaturan';

    protected static ?string $slug = 'pengingat/pengaturan';

    protected static ?string $title = 'Pengaturan Pengingat';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<int, array{push: bool, email: bool, aplikasi: bool}> */
    public array $kanal = [];

    public string $templatePush = '';

    public string $templateTelat = '';

    public string $templateWa = '';

    public string $tabTemplate = 'notifikasi';

    public function mount(): void
    {
        foreach ($this->penerima() as $u) {
            $this->kanal[$u->id] = collect(array_keys(ReminderLog::KANAL))->mapWithKeys(fn ($k) => [$k => $u->kanalAktif($k)])->all();
        }
        $this->templatePush = (string) Setting::ambil('template_push');
        $this->templateTelat = (string) Setting::ambil('template_telat');
        $this->templateWa = (string) Setting::ambil('template_wa');
    }

    public function getSubheading(): ?string
    {
        return 'Jadwal dan jam kirim mengikuti aturan sistem dan hanya ditampilkan.';
    }

    public function getBreadcrumbs(): array
    {
        return [LogPengingat::getUrl() => 'Pengingat', 'Pengaturan Pengingat'];
    }

    /** @return Collection<int, User> */
    public function penerima()
    {
        return User::query()->aktif()->withCount('pushSubscriptions')
            ->orderByRaw("case when peran = 'pemilik' then 0 else 1 end")->orderBy('nama')->get();
    }

    public static function samarkanEmail(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) {
            return '-';
        }
        [$nama, $domain] = explode('@', $email, 2);

        return mb_substr($nama, 0, min(4, max(1, mb_strlen($nama) - 2))).'•••••@'.$domain;
    }

    /** Contoh tagihan nyata untuk pratinjau; bila belum ada, data contoh. */
    public function nilaiContoh(bool $telat = false): array
    {
        $hari = now('Asia/Jakarta')->toDateString();
        $bill = Bill::query()->with('lease.unit.property', 'lease.penanggungJawab')->whereIn('status', Bill::BELUM_LUNAS)
            ->whereHas('lease.penanggungJawab')
            ->when($telat, fn ($q) => $q->whereDate('jatuh_tempo', '<', $hari)->orderByDesc('jatuh_tempo'), fn ($q) => $q->whereDate('jatuh_tempo', '>=', $hari)->orderBy('jatuh_tempo'))
            ->first();

        return $bill ? TemplatePesan::nilaiTagihan($bill) : TemplatePesan::contoh();
    }

    public function simpan(): void
    {
        $this->validate([
            'templatePush' => ['required', 'string', 'max:500'],
            'templateTelat' => ['required', 'string', 'max:500'],
            'templateWa' => ['required', 'string', 'max:1000'],
        ], [], ['templatePush' => 'template pengingat', 'templateTelat' => 'template telat', 'templateWa' => 'template WA']);
        foreach (['templatePush', 'templateTelat', 'templateWa'] as $f) {
            if ($asing = TemplatePesan::variabelTakDikenal($this->{$f})) {
                $this->tabTemplate = $f === 'templateWa' ? 'wa' : 'notifikasi';
                throw ValidationException::withMessages([$f => 'Variabel tidak dikenal: {'.implode('}, {', $asing).'}.']);
            }
        }

        DB::transaction(function () {
            foreach ($this->penerima() as $u) {
                $baru = collect(array_keys(ReminderLog::KANAL))->mapWithKeys(fn ($k) => [$k => (bool) ($this->kanal[$u->id][$k] ?? false)])->all();
                if ($baru !== collect(array_keys(ReminderLog::KANAL))->mapWithKeys(fn ($k) => [$k => $u->kanalAktif($k)])->all()) {
                    $u->update(['kanal_notifikasi' => $baru]);
                }
            }
            foreach (['template_push' => $this->templatePush, 'template_telat' => $this->templateTelat, 'template_wa' => $this->templateWa] as $kunci => $isi) {
                if (trim($isi) !== (string) Setting::ambil($kunci)) {
                    Setting::simpan($kunci, trim($isi));
                }
            }
        });
        Audit::catat('pengaturan', 'Pengaturan pengingat disimpan', null, [], auth()->user());
        Notification::make()->success()->title('Pengaturan pengingat tersimpan')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kirimTes')->label('Kirim Tes')->icon(Heroicon::OutlinedArrowRight)->color('gray')->outlined()
                ->modalHeading('Kirim tes pengingat')->modalWidth('md')->modalSubmitActionLabel('Kirim tes')
                ->modalDescription('Pesan contoh dikirim sekarang memakai template yang tersimpan.')
                ->schema([
                    Select::make('user_id')->label('Penerima')->required()->native(false)
                        ->options(fn () => $this->penerima()->mapWithKeys(fn (User $u) => [$u->id => $u->nama.', '.ucfirst($u->peran)])->all())
                        ->default(auth()->id()),
                    ToggleButtons::make('kanal')->label('Kanal')->required()->inline()->options(ReminderLog::KANAL)->default('aplikasi'),
                ])
                ->action(function (array $data) {
                    $u = User::query()->aktif()->findOrFail($data['user_id']);
                    try {
                        app(ReminderService::class)->kirimTes($u, $data['kanal']);
                        Notification::make()->success()->title('Tes terkirim ke '.$u->nama.' lewat '.ReminderLog::KANAL[$data['kanal']])->send();
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Tes gagal dikirim')->body(mb_substr($e->getMessage(), 0, 300))->send();
                    }
                }),
            Action::make('simpan')->label('Simpan')->icon(Heroicon::OutlinedCheck)->action(fn () => $this->simpan()),
        ];
    }

    protected function getViewData(): array
    {
        $nilai = $this->nilaiContoh();
        $nilaiTelat = $this->nilaiContoh(telat: true);

        return [
            'pengguna' => $this->penerima(),
            'nilai' => $nilai,
            'pratinjau' => [
                'push' => TemplatePesan::render($this->templatePush, $nilai),
                'telat' => TemplatePesan::render($this->templateTelat, $nilaiTelat),
                'wa' => TemplatePesan::render($this->templateWa, $nilai),
            ],
            'interval' => (int) Setting::ambil('interval_telat_hari', 3),
        ];
    }
}
