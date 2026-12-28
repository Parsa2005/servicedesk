<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;

class PanelTicketPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        return null;
    }

    protected function canAccessTicket(User $user, Ticket $ticket): bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        $isManager = $user->roles()->where('slug', 'company-manager')->exists();
        if ($isManager && $user->company) {
            $allowedIds = $user->company->getDescendantCompanyIds();
            return in_array((int) $ticket->company_id, $allowedIds, true)
                || in_array((int) $ticket->target_company_id, $allowedIds, true);
        }

        return (int) $ticket->company_id === (int) $user->company_id
            || (int) $ticket->target_company_id === (int) $user->company_id;
    }

    public function viewAny(User $user): bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        return $user->roles()->where('slug', 'company-manager')->exists()
            || $user->hasPermission('tickets.index')
            || $user->hasPermission('tickets.view')
            || $user->hasPermission('tickets.manage');
    }

    public function view(User $user, Ticket $ticket): bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        if (! $this->canAccessTicket($user, $ticket)) {
            return false;
        }

        $isAuthor = ((int) $ticket->user_id === (int) $user->id);
        $isManager = $user->roles()->where('slug', 'company-manager')->exists();

        if ($isAuthor || $isManager) {
            return true;
        }

        if ($user->department_id && (int) $ticket->department_id !== (int) $user->department_id && ! $user->hasPermission('tickets.view-all')) {
            return false;
        }

        return true;
    }

    public function reply(User $user, Ticket $ticket): bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        if (! $this->canAccessTicket($user, $ticket)) {
            return false;
        }

        $isAuthor = ((int) $ticket->user_id === (int) $user->id);
        $isManager = $user->roles()->where('slug', 'company-manager')->exists();

        return $isAuthor || $isManager || $user->hasPermission('tickets.reply');
    }

    public function manage(User $user, Ticket $ticket): bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        if (! $this->canAccessTicket($user, $ticket)) {
            return false;
        }

        return $user->roles()->where('slug', 'company-manager')->exists()
            || $user->hasPermission('tickets.manage');
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        if (! $this->canAccessTicket($user, $ticket)) {
            return false;
        }

        return $user->roles()->where('slug', 'company-manager')->exists()
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.assign');
    }

    public function close(User $user, Ticket $ticket): bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        if (! $this->canAccessTicket($user, $ticket)) {
            return false;
        }

        $isAuthor = ((int) $ticket->user_id === (int) $user->id);
        $isManager = $user->roles()->where('slug', 'company-manager')->exists();
        $hasManagePermission = ($isManager
            || $user->hasPermission('tickets.manage')
            || $user->hasPermission('tickets.close')
            || ((int) $ticket->department_id === (int) $user->department_id));

        return $isAuthor || $hasManagePermission;
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        if ($user->level === 'creator') {
            return true;
        }

        if (! $this->canAccessTicket($user, $ticket)) {
            return false;
        }

        $isManager = $user->roles()->where('slug', 'company-manager')->exists();

        return $isManager
            || $user->hasPermission('tickets.delete')
            || $user->hasPermission('tickets.manage');
    }
}