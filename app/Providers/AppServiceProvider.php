<?php

namespace App\Providers;

use App\Models\Bill;
use App\Models\Category;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Actions\LogActivityAction;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Model::preventLazyLoading(false);

        Relation::enforceMorphMap([
            'user' => User::class,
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
        ]);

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
            if ($user->isPemilik() && ! in_array($ability, ['viewAny', 'view', 'viewDokumen', 'unduhLaporanJadi', 'ingatkanWa'], true)) {
                return false;
            }

            return null;
        });

        // SEC-04: rate limit unggah dan export.
        RateLimiter::for('export', fn (Request $r) => Limit::perMinute(10)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('unggah', fn (Request $r) => Limit::perMinute(30)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('berkas', fn (Request $r) => Limit::perMinute(60)->by($r->user()?->id ?: $r->ip()));

        // FR-52: data sensitif disamarkan dan IP serta perangkat dicatat di setiap jejak audit.
        LogActivityAction::beforeLogging(function ($activity) {
            foreach (['attribute_changes', 'properties'] as $kolom) {
                $nilai = $activity->{$kolom};
                if ($nilai instanceof \Illuminate\Support\Collection) {
                    $nilai = $nilai->toArray();
                }
                if (is_array($nilai)) {
                    $activity->{$kolom} = collect(Audit::samarkan($nilai));
                }
            }
            if (! $this->app->runningInConsole() || $this->app->runningUnitTests()) {
                $req = request();
                $props = $activity->properties instanceof \Illuminate\Support\Collection ? $activity->properties : collect($activity->properties ?? []);
                $activity->properties = $props->merge(['ip' => $req->ip(), 'perangkat' => mb_substr((string) $req->userAgent(), 0, 255)]);
            }
        });
    }
}
