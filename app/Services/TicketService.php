<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Sla;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use Illuminate\Http\Request;

class TicketService
{
    public function createTicket(Request $request, User $user): Ticket
    {
        $now = now();

        $hoursToAdd = $this->resolveSlaHours(
            $request->target_company_id,
            $user->company_id,
            $request->priority
        );

        $ticket = Ticket::create([
            'company_id'        => $user->company_id,
            'target_company_id' => $request->target_company_id,
            'user_id'           => $user->id,
            'department_id'     => $request->department_id,
            'assigned_to'       => $request->assigned_to,
            'category_id'       => $request->category_id,
            'priority'          => $request->priority,
            'subject'           => $request->subject,
            'description'       => $request->message,
            'status'            => 'open',
            'sla_started_at'    => $now,
            'sla_due_at'        => $now->copy()->addHours($hoursToAdd),
        ]);

        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('ticket-attachments', 'local');

                $ticket->attachments()->create([
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                ]);
            }
        }

        return $ticket;
    }

    public function updateTicket(Request $request, Ticket $ticket): Ticket
    {
        $now = now();

        $hoursToAdd = $this->resolveSlaHours(
            $request->target_company_id,
            $ticket->company_id,
            $request->priority
        );

        $ticket->update([
            'target_company_id'      => $request->target_company_id,
            'department_id'          => $request->department_id,
            'assigned_to'            => $request->assigned_to,
            'category_id'            => $request->category_id,
            'priority'               => $request->priority,
            'subject'                => $request->subject,
            'description'            => $request->message,
            'sla_started_at'         => $now,
            'sla_due_at'             => $now->copy()->addHours($hoursToAdd),
            'last_sla_reminder_step' => -1,
            'last_sla_reminder_at'   => null,
        ]);

        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('ticket-attachments', 'local');

                $ticket->attachments()->create([
                    'file_path' => $path,
                    'file_name' => $file->getClientOriginalName(),
                ]);
            }
        }

        return $ticket;
    }

    public function addComment(Request $request, Ticket $ticket, User $authUser): array
    {
        $canAssign = $authUser->can('assign', $ticket);
        $newAssigneeId = $canAssign ? $request->input('assigned_to') : null;
        $message = $request->body;
        $previousAssigneeId = $ticket->assigned_to;
        $isInternal = $request->boolean('is_internal');

        if ($newAssigneeId && (int) $newAssigneeId !== (int) $previousAssigneeId) {
            $newAssignee = User::find($newAssigneeId);
            if ($newAssignee) {
                $message .= "\n\n[🔄 ارجاع سیستم: این تیکت توسط " . $authUser->name . " به " . $newAssignee->name . " (" . optional($newAssignee->department)->name . " - " . optional($newAssignee->company)->name . ") ارجاع داده شد.]";
            }
        }

        $comment = $ticket->comments()->create([
            'user_id'     => $authUser->id,
            'message'     => $message,
            'is_internal' => $isInternal,
        ]);

        if ($newAssigneeId && (int) $newAssigneeId !== (int) $previousAssigneeId) {
            $ticket->update(['assigned_to' => $newAssigneeId]);
        }

        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $path = $file->store('ticket-comment-attachments', 'local');

                $comment->attachments()->create([
                    'ticket_id'         => $ticket->id,
                    'ticket_comment_id' => $comment->id,
                    'file_path'         => $path,
                    'file_name'         => $file->getClientOriginalName(),
                ]);
            }
        }

        if (! $isInternal && (int) $ticket->user_id !== (int) $authUser->id && $ticket->first_responded_at === null) {
            $ticket->forceFill(['first_responded_at' => now()])->save();
        }

        if (! $isInternal && $ticket->status === 'open' && (int) $ticket->user_id !== (int) $authUser->id) {
            $ticket->update(['status' => 'in_progress']);
        }

        if ((int) $ticket->user_id !== (int) $authUser->id && $ticket->user) {
            $ticket->user->notify(new TicketNotification($ticket, 'کاربر ' . $authUser->name . ' به تیکت شما پاسخ داد.'));
        }

        if ($newAssigneeId && (int) $newAssigneeId !== (int) $previousAssigneeId && (int) $newAssigneeId !== (int) $authUser->id) {
            $newAssigneeUser = User::find($newAssigneeId);
            if ($newAssigneeUser) {
                $newAssigneeUser->notify(new TicketNotification($ticket, 'تیکت "' . $ticket->subject . '" به شما ارجاع داده شد.'));
            }
        }

        return [$ticket, $comment];
    }

    protected function resolveSlaHours(?int $targetCompanyId, ?int $fallbackCompanyId, string $priority): int
    {
        $companyId = $targetCompanyId ?? $fallbackCompanyId;

        if ($companyId) {
            $company = Company::find($companyId);

            while ($company) {
                $sla = Sla::where('company_id', $company->id)
                    ->where('priority', $priority)
                    ->first();

                if ($sla) {
                    return (int) $sla->hours;
                }

                $company = $company->parent;
            }
        }

        return match ($priority) {
            'critical' => 2,
            'high'     => 12,
            'normal'   => 48,
            'low'      => 72,
            default    => 48,
        };
    }
}