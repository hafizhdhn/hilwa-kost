<?php

namespace App\Providers;

use App\Http\Responses\KeluarResponse;
use App\Models\Bill;
use App\Models\Category;
use App\Models\Deposit;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\ExportLog;
use App\Models\ExportTemplate;
use App\Models\Facility;
use App\Models\Income;
use App\Models\Lease;
use App\Models\LeaseService;
use App\Models\Occupancy;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Reason;
use App\Models\ReminderLog;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantDocument;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Models\Vehicle;
use App\Policies\BasisPolicy;
use App\Policies\BillPolicy;
use App\Policies\TanpaHapusPolicy;
use App\Policies\TenantPolicy;
use App\Services\Audit;
use App\Support\Halaman;
use App\Support\ParserHtmlLama;
use Dom\HTMLDocument;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Actions\LogActivityAction;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LogoutResponse::class, KeluarResponse::class);

        // PHP di bawah 8.4 belum punya Dom\HTMLDocument; pakai parser DOMDocument agar sanitasi HTML tetap jalan.
        if (! class_exists(HTMLDocument::class)) {
            $this->app->booted(fn () => $this->app->scoped(
                HtmlSanitizerInterface::class,
                fn () => new HtmlSanitizer(
                    $this->app->make(HtmlSanitizerConfig::class),
                    new ParserHtmlLama,
                ),
            ));
        }
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Model::preventLazyLoading(false);

        Relation::enforceMorphMap([
            'user' => User::class,
            'occupancy' => Occupancy::class,
            'tenant_document' => TenantDocument::class,
            'reminder_log' => ReminderLog::class,
            'property' => Property::class,
            'unit' => Unit::class,
            'tenant' => Tenant::class,
            'lease' => Lease::class,
            'bill' => Bill::class,
            'payment' => Payment::class,
            'income' => Income::class,
            'expense' => Expense::class,
            'category' => Category::class,
            'document_type' => DocumentType::class,
            'unit_type' => UnitType::class,
            'service' => Service::class,
            'facility' => Facility::class,
            'reason' => Reason::class,
            'lease_service' => LeaseService::class,
            'deposit' => Deposit::class,
            'vehicle' => Vehicle::class,
        ]);

        // Semua tabel panel: 15 data per halaman, tanpa pilihan jumlah lain.
        Table::configureUsing(fn (Table $table) => $table->paginated([Halaman::UKURAN])->defaultPaginationPageOption(Halaman::UKURAN)->enforcePaginationPageOptions());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // SEC-02: minimal 10 karakter dan tidak ada di daftar kata sandi bocor.
        Password::defaults(function () {
            $aturan = Password::min(10)->letters()->numbers();

            return $this->app->runningUnitTests() ? $aturan : $aturan->uncompromised();
        });

        // SEC-06 dan BR-25: Pemilik tidak pernah boleh mengubah data.
        Gate::before(function (User $user, string $ability) {
            if (! $user->aktif) {
                return false;
            }
            // BR-37: Penghuni tidak memakai Policy sama sekali; datanya hanya lewat PenghuniService.
            if (! in_array($user->peran, User::STAF, true)) {
                return false;
            }
            if ($user->isPemilik() && ! in_array($ability, ['viewAny', 'view', 'viewDokumen', 'unduhLaporanJadi', 'ingatkanWa'], true)) {
                return false;
            }

            return null;
        });

        // Policy per model. Data yang tidak boleh dihapus memakai TanpaHapusPolicy.
        foreach ([Property::class, Unit::class, Income::class, Expense::class, Category::class, DocumentType::class, ExportTemplate::class, UnitType::class, Service::class, Facility::class, Reason::class, Vehicle::class] as $model) {
            Gate::policy($model, BasisPolicy::class);
        }
        foreach ([User::class, Payment::class, Lease::class, Occupancy::class, ReminderLog::class, ExportLog::class, TenantDocument::class, Deposit::class, LeaseService::class, Activity::class] as $model) {
            Gate::policy($model, TanpaHapusPolicy::class);
        }
        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(Bill::class, BillPolicy::class);
        Gate::define('unduhLaporanJadi', fn (User $user) => $user->aktif);

        // SEC-04: rate limit unggah dan export.
        RateLimiter::for('export', fn (Request $r) => Limit::perMinute(10)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('unggah', fn (Request $r) => Limit::perMinute(30)->by($r->user()?->id ?: $r->ip()));
        // SEC-04: Mode Penghuni 60 kali per menit per akun, tautan undangan 10 kali per menit per alamat.
        RateLimiter::for('penghuni', fn (Request $r) => Limit::perMinute(60)->by('penghuni:'.($r->user()?->id ?: $r->ip())));
        RateLimiter::for('undangan', fn (Request $r) => Limit::perMinute(10)->by('undangan:'.$r->ip()));
        RateLimiter::for('berkas', fn (Request $r) => Limit::perMinute(60)->by($r->user()?->id ?: $r->ip()));

        // FR-52: data sensitif disamarkan dan IP serta perangkat dicatat di setiap jejak audit.
        LogActivityAction::beforeLogging(function ($activity) {
            foreach (['attribute_changes', 'properties'] as $kolom) {
                $nilai = $activity->{$kolom};
                if ($nilai instanceof Collection) {
                    $nilai = $nilai->toArray();
                }
                if (is_array($nilai)) {
                    $activity->{$kolom} = collect(Audit::samarkan($nilai));
                }
            }
            if (! $this->app->runningInConsole() || $this->app->runningUnitTests()) {
                $req = request();
                $props = $activity->properties instanceof Collection ? $activity->properties : collect($activity->properties ?? []);
                $activity->properties = $props->merge(['ip' => $req->ip(), 'perangkat' => mb_substr((string) $req->userAgent(), 0, 255)]);
            }
        });
    }
}
