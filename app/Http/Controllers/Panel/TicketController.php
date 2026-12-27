<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Services\PanelTicketService;
use App\Services\SlaReminderService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TicketController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        protected PanelTicketService $panelTicketService
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('panel.tickets.viewAny');

        $tickets = $this->panelTicketService->getFilteredTickets($request, $request->user());

        return view('panel.tickets.index', compact('tickets'));
    }

    public function show(Ticket $ticket)
    {
        Gate::authorize('panel.tickets.view', $ticket);

        $companyStaff = User::where('company_id', $ticket->company_id)->get();

        $ticket->load([
            'comments.user.roles',
            'comments.user.company',
            'user.company',
            'user.department',
            'category',
            'assigned',
        ]);

        return view('panel.tickets.show', compact('ticket', 'companyStaff'));
    }

    public function reply(Request $request, Ticket $ticket)
    {
        Gate::authorize('panel.tickets.reply', $ticket);

        $request->validate([
            'message'     => ['required', 'string'],
            'is_internal' => ['nullable', 'boolean'],
        ]);

        $result = $this->panelTicketService->handleReply($request, $ticket, $request->user());

        if (! $result['status']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    public function status(Request $request, Ticket $ticket)
    {
        Gate::authorize('panel.tickets.manage', $ticket);

        $request->validate([
            'status' => ['required', 'in:open,pending,in_progress,resolved,closed'],
        ]);

        $ticket->update([
            'status' => $request->status,
        ]);

        return back()->with('success', 'وضعیت تیکت با موفقیت بروزرسانی شد.');
    }

    public function close(Ticket $ticket)
    {
        Gate::authorize('panel.tickets.close', $ticket);

        if ($ticket->status === 'closed') {
            return back()->with('error', 'این تیکت از قبل بسته شده است.');
        }

        $ticket->update(['status' => 'closed']);

        if ($ticket->user_id !== auth()->id() && $ticket->user) {
            $ticket->user->notify(
                new TicketNotification($ticket, 'تیکت شماره #' . $ticket->id . ' بسته شد.')
            );
        }

        return back()->with('success', 'تیکت با موفقیت بسته شد.');
    }

    public function assign(Request $request, Ticket $ticket)
    {
        Gate::authorize('panel.tickets.manage', $ticket);

        $request->validate([
            'assigned_to' => ['required', 'exists:users,id'],
        ]);

        $result = $this->panelTicketService->assignExpert($request, $ticket, $request->user());

        if (! $result['status']) {
            return back()->with('error', $result['message']);
        }

        $freshTicket = $ticket->fresh();
        if ($freshTicket && $freshTicket->assigned_to && $freshTicket->sla_due_at) {
            app(SlaReminderService::class)->sendInitialReminder($freshTicket);
        }

        return back()->with('success', $result['message']);
    }

    public function storeComment(Request $request, Ticket $ticket)
    {
        Gate::authorize('panel.tickets.reply', $ticket);

        $request->validate([
            'body'       => ['required', 'string'],
            'attachment' => ['nullable', 'file', 'max:20480'],
        ]);

        $this->panelTicketService->storeComment($request, $ticket, $request->user());

        return back()->with('success', 'پاسخ شما با موفقیت ثبت شد.');
    }

    public function edit(Ticket $ticket)
    {
        Gate::authorize('panel.tickets.view', $ticket);

        $requestUser = auth()->user();

        if ($requestUser->level !== 'creator' && ! $ticket->canBeEditedBy($requestUser)) {
            return redirect()->route('user.tickets.show', $ticket)
                ->with('error', 'به دلیل ثبت پاسخ از سوی طرف مقابل، امکان ویرایش این تیکت وجود ندارد.');
        }

        $senderCompany = $requestUser->company;
        $allowedCompanies = $requestUser->level === 'creator'
            ? \App\Models\Company::all()
            : ($senderCompany ? $senderCompany->getGroupCompanies() : collect());
        $allowedCompanyIds = $allowedCompanies->pluck('id');

        $targetDepartments = Department::whereIn('company_id', $allowedCompanyIds)->get();
        $categories = TicketCategory::where('company_id', $requestUser->company_id)->get();

        return view('user.tickets.edit', compact(
            'ticket',
            'categories',
            'allowedCompanies',
            'targetDepartments'
        ));
    }

    public function update(Request $request, Ticket $ticket)
    {
        Gate::authorize('panel.tickets.view', $ticket);

        $requestUser = $request->user();

        if ($requestUser->level !== 'creator' && ! $ticket->canBeEditedBy($requestUser)) {
            return redirect()->route('user.tickets.show', $ticket)
                ->with('error', 'امکان ویرایش این تیکت وجود ندارد.');
        }

        $request->validate([
            'subject'           => ['required', 'string', 'max:255'],
            'target_company_id' => ['required', 'exists:companies,id'],
            'department_id'     => ['required', 'exists:departments,id'],
            'category_id'       => ['required', 'exists:ticket_categories,id'],
            'priority'          => ['required', 'in:low,normal,high,critical'],
            'message'           => ['required', 'string'],
            'attachment'        => ['nullable', 'file', 'max:20480'],
        ]);

        $this->panelTicketService->updateTicket($request, $ticket);

        return redirect()->route('user.tickets.show', $ticket)
            ->with('success', 'تیکت با موفقیت ویرایش شد.');
    }
}