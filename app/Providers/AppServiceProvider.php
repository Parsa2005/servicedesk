<?php

namespace App\Providers;

use App\Models\Permission;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\PanelTicketPolicy;
use App\Policies\TicketPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, $ability) {
            if ($user->level === 'creator' || (method_exists($user, 'isCreator') && $user->isCreator())) {
                return true;
            }

            return null;
        });

        Gate::policy(Ticket::class, TicketPolicy::class);

        $panelAbilities = [
            'viewAny' => false,
            'view'    => true,
            'reply'   => true,
            'manage'  => true,
            'close'   => true,
            'delete'  => true,
            'assign' => true,
        ];

        foreach ($panelAbilities as $ability => $requiresTicket) {
            Gate::define("panel.tickets.{$ability}", function (User $user, ?Ticket $ticket = null) use ($ability, $requiresTicket) {
                $policy = app(PanelTicketPolicy::class);

                $before = $policy->before($user, $ability);
                if ($before !== null) {
                    return $before;
                }

                if ($requiresTicket) {
                    if (! $ticket) {
                        return false;
                    }

                    return $policy->{$ability}($user, $ticket);
                }

                return $policy->{$ability}($user);
            });
        }

        try {
            if (Schema::hasTable('permissions')) {
                foreach (Permission::all() as $permission) {
                    Gate::define($permission->slug, function ($user) use ($permission) {
                        return $user->hasPermission($permission->slug);
                    });
                }
            }
        } catch (\Exception $e) {
            //
        }
    }
}