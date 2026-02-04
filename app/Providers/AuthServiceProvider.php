<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\Teacher;
use App\Models\TrainingProgram;
use App\Models\Credit;
use App\Models\Promotion;
use App\Policies\TeacherPolicy;
use App\Policies\TrainingProgramPolicy;
use App\Policies\CreditPolicy;
use App\Policies\PromotionPolicy;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Teacher::class => TeacherPolicy::class,
        TrainingProgram::class => TrainingProgramPolicy::class,
        Credit::class => CreditPolicy::class,
        Promotion::class => PromotionPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        // Implicitly grant Super Admin all abilities
        // But still audit all actions
        Gate::before(function ($user, $ability) {
            if ($user->hasRole('SADM')) {
                // Log that Super Admin is bypassing (for audit)
                \Log::info("Super Admin {$user->id} exercising {$ability}");
                return true;
            }
        });
    }
}