<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    protected function isRelatedCompany(User $user, Ticket $ticket): bool
    {
        if (is_null($ticket->company_id) && !$user->isCreator()) {
            return false;
        }

        if ($user->isCreator()) {
            return true;
        }

        $isManager = $user->roles()->where('slug', 'company-manager')->exists();
        if ($isManager && $user->company) {
            $allowedIds = $user->company->getDescendantCompanyIds();
            return in_array((int) $ticket->company_id, $allowedIds, true)
                || in_array((int) $ticket->target_company_id, $allowedIds, true);
        }

        if (empty($user->company_id)) {
            return false;
        }

        return (int) $user->company_id === (int) $ticket->company_id
            || (int) $user->company_id === (int) $ticket->target_company_id;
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

        if ((int) $ticket->user_id === (int) $user->id || (int) $ticket->assigned_to === (int) $user->id) {
            return true;
        }

        if (is_null($ticket->company_id)) {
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
        if (!$this->view($user, $ticket)) {
            return false;
        }

        if ((int) $ticket->user_id === (int) $user->id || (int) $ticket->assigned_to === (int) $user->id) {
            return true;
        }

        if (is_null($ticket->company_id)) {
            return false;
        }

        return $user->isCreator()
            || $user->roles()->where('slug', 'company-manager')->exists()
            || $user->hasPermission('tickets.reply');
    }


    public function assign(User $user, Ticket $ticket): bool
    {
        if ($user->isCreator()) {
            return true;
        }

        if (! $this->isRelatedCompany($user, $ticket)) {
            return false;
        }

        return $user->roles()->where('slug', 'company-manager')->exists()
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.assign');
    }

    

    public function close(User $user, Ticket $ticket): bool
    {
        if ((int) $ticket->user_id === (int) $user->id) {
            return true;
        }

        if (is_null($ticket->company_id) && !$user->isCreator()) {
            return false;
        }

        $hasManagePermission = $user->isCreator()
            || $user->roles()->where('slug', 'company-manager')->exists()
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.close');

        return $this->isRelatedCompany($user, $ticket) && $hasManagePermission;
    }
}