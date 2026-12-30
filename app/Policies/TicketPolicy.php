<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    protected function isCompanyManager(User $user): bool
    {
        return $user->roles()->where('slug', 'company-manager')->exists();
    }

    protected function allowedCompanyIds(User $user): array
    {
        if (empty($user->company_id)) {
            return [];
        }

        if ($this->isCompanyManager($user) && $user->company && method_exists($user->company, 'getDescendantCompanyIds')) {
            return array_values(array_unique(array_filter(
                array_map(fn ($id) => (string) $id, $user->company->getDescendantCompanyIds()),
                fn ($id) => $id !== ''
            )));
        }

        return [(string) $user->company_id];
    }

    protected function groupCompanyIds(User $user): array
    {
        if ($user->company && method_exists($user->company, 'getGroupCompanies')) {
            return $user->company->getGroupCompanies()
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->filter(fn ($id) => $id !== '')
                ->unique()
                ->values()
                ->all();
        }

        return $this->allowedCompanyIds($user);
    }

    protected function hasTicketManagementPermission(User $user): bool
    {
        return $this->isCompanyManager($user)
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.view-all');
    }

    protected function isRelatedCompany(User $user, Ticket $ticket, bool $includeGroupForPrivileged = true): bool
    {
        if ($user->isCreator()) {
            return true;
        }

        if (is_null($ticket->company_id) || empty($user->company_id)) {
            return false;
        }

        $ticketCompanies = array_values(array_filter([
            $ticket->company_id !== null ? (string) $ticket->company_id : null,
            $ticket->target_company_id !== null ? (string) $ticket->target_company_id : null,
        ], fn ($id) => $id !== null && $id !== ''));

        if (empty($ticketCompanies)) {
            return false;
        }

        $allowedIds = $this->allowedCompanyIds($user);
        if (! empty($allowedIds) && ! empty(array_intersect($ticketCompanies, $allowedIds))) {
            return true;
        }

        if ($includeGroupForPrivileged && $this->hasTicketManagementPermission($user)) {
            $groupIds = $this->groupCompanyIds($user);
            if (! empty($groupIds) && ! empty(array_intersect($ticketCompanies, $groupIds))) {
                return true;
            }
        }

        return false;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Ticket $ticket): bool
    {
        if ($user->isCreator() || $user->hasPermission('tickets.view-all')) {
            return true;
        }

        if ((string) $ticket->user_id === (string) $user->id || (string) $ticket->assigned_to === (string) $user->id) {
            return true;
        }

        // هم‌شرکتیِ تیکت (در محدوده شرکت/گروه مجاز) در بخش عمومی می‌تواند view کند
        return $this->isRelatedCompany($user, $ticket, true);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Ticket $ticket): bool
    {
        if ((string) $ticket->user_id !== (string) $user->id && (string) $ticket->assigned_to !== (string) $user->id) {
            return false;
        }

        return $ticket->canBeEditedBy($user);
    }

    public function reply(User $user, Ticket $ticket): bool
    {
        if (! $this->view($user, $ticket)) {
            return false;
        }

        if ((string) $ticket->user_id === (string) $user->id || (string) $ticket->assigned_to === (string) $user->id) {
            return true;
        }

        if (is_null($ticket->company_id)) {
            return false;
        }

        return $this->isRelatedCompany($user, $ticket, true)
            && (
                $this->isCompanyManager($user)
                || $user->hasPermission('tickets.reply')
                || $user->hasPermission('tickets.manage')
            );
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        if ($user->isCreator()) {
            return true;
        }

        if (! $this->isRelatedCompany($user, $ticket, true)) {
            return false;
        }

        return $this->isCompanyManager($user)
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.assign');
    }

    public function close(User $user, Ticket $ticket): bool
    {
        if ((string) $ticket->user_id === (string) $user->id) {
            return true;
        }

        if (is_null($ticket->company_id) && ! $user->isCreator()) {
            return false;
        }

        $hasManagePermission = $user->isCreator()
            || $this->isCompanyManager($user)
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.close');

        return $this->isRelatedCompany($user, $ticket, true) && $hasManagePermission;
    }
}