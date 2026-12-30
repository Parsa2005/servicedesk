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
            return array_map('intval', $user->company->getDescendantCompanyIds());
        }

        return [(int) $user->company_id];
    }

    protected function groupCompanyIds(User $user): array
    {
        if ($user->company && method_exists($user->company, 'getGroupCompanies')) {
            return $user->company->getGroupCompanies()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return $this->allowedCompanyIds($user);
    }

    protected function hasTicketViewPermission(User $user): bool
    {
        return $this->isCompanyManager($user)
            || $user->hasPermission('tickets.view')
            || $user->hasPermission('tickets.view-all')
            || $user->hasPermission('tickets.manage');
    }

    protected function isRelatedCompany(User $user, Ticket $ticket): bool
    {
        if ($user->isCreator()) {
            return true;
        }

        if (is_null($ticket->company_id)) {
            return false;
        }

        if (! $this->hasTicketViewPermission($user)) {
            return false;
        }

        $ticketCompanies = array_values(array_filter([
            $ticket->company_id !== null ? (int) $ticket->company_id : null,
            $ticket->target_company_id !== null ? (int) $ticket->target_company_id : null,
        ]));

        if (empty($ticketCompanies)) {
            return false;
        }

        $allowedIds = $this->allowedCompanyIds($user);
        if (! empty($allowedIds) && ! empty(array_intersect($ticketCompanies, $allowedIds))) {
            return true;
        }

        $groupIds = $this->groupCompanyIds($user);

        return ! empty($groupIds) && ! empty(array_intersect($ticketCompanies, $groupIds));
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Ticket $ticket): bool
    {
        if ($user->isCreator()) {
            return true;
        }

        if ((int) $ticket->user_id === (int) $user->id || (int) $ticket->assigned_to === (int) $user->id) {
            return true;
        }

        if (is_null($ticket->company_id) || ! $this->hasTicketViewPermission($user)) {
            return false;
        }

        return $this->isRelatedCompany($user, $ticket);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Ticket $ticket): bool
    {
        if ((int) $ticket->user_id !== (int) $user->id && (int) $ticket->assigned_to !== (int) $user->id) {
            return false;
        }

        return $ticket->canBeEditedBy($user);
    }

    public function reply(User $user, Ticket $ticket): bool
    {
        if (! $this->view($user, $ticket)) {
            return false;
        }

        if ((int) $ticket->user_id === (int) $user->id || (int) $ticket->assigned_to === (int) $user->id) {
            return true;
        }

        if (is_null($ticket->company_id)) {
            return false;
        }

        return $this->isCompanyManager($user)
            || $user->hasPermission('tickets.reply')
            || $user->hasPermission('tickets.manage');
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        if ($user->isCreator()) {
            return true;
        }

        if (! $this->isRelatedCompany($user, $ticket)) {
            return false;
        }

        return $this->isCompanyManager($user)
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.assign');
    }

    public function close(User $user, Ticket $ticket): bool
    {
        if ((int) $ticket->user_id === (int) $user->id) {
            return true;
        }

        if (is_null($ticket->company_id) && ! $user->isCreator()) {
            return false;
        }

        $hasManagePermission = $user->isCreator()
            || $this->isCompanyManager($user)
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.close');

        return $this->isRelatedCompany($user, $ticket) && $hasManagePermission;
    }
}