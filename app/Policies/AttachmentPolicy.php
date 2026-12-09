<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;

class AttachmentPolicy
{
    public function download(User $user, Attachment $attachment): bool
    {
        $ticket = $attachment->ticket ?? optional($attachment->comment)->ticket;

        if (!$ticket) {
            return false;
        }

        if ($user->isCreator()) {
            return true;
        }

        $userId = (int) $user->id;
        $isOwner = (int) $ticket->user_id === $userId;
        $isAssigned = $ticket->assigned_to !== null && (int) $ticket->assigned_to === $userId;

        return $isOwner || $isAssigned;
    }
}