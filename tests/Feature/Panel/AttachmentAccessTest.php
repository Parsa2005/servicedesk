<?php

namespace Tests\Feature\Panel;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttachmentAccessTest extends TestCase
{
    use RefreshDatabase;

    private function attachRoleWithPermission(User $user, string $roleSlug, string $permissionSlug): void
    {
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => $roleSlug]
        );

        $permission = Permission::firstOrCreate(
            ['slug' => $permissionSlug],
            ['name' => $permissionSlug, 'group' => 'tickets']
        );

        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    private function createTicketWithOwner(array $ticketOverrides = []): array
    {
        $company = Company::factory()->create();
        $owner = User::factory()->create([
            'level'      => 'user',
            'company_id' => $company->id,
        ]);

        $ticket = Ticket::factory()->create(array_merge([
            'user_id'    => $owner->id,
            'company_id' => $company->id,
        ], $ticketOverrides));

        return compact('company', 'owner', 'ticket');
    }

    private function createAttachmentWithFile(Ticket $ticket, string $filename = 'report.pdf'): Attachment
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->create($filename, 100);
        $path = $file->storeAs('ticket-attachments', $filename, 'local');

        return Attachment::create([
            'ticket_id'         => $ticket->id,
            'ticket_comment_id' => null,
            'file_path'         => $path,
            'file_name'         => $filename,
        ]);
    }

    public function test_guest_cannot_download_attachment(): void
    {
        ['ticket' => $ticket] = $this->createTicketWithOwner();
        $attachment = $this->createAttachmentWithFile($ticket);

        $this->get(route('ticket.attachments.download', $attachment))
            ->assertRedirect(route('login'));
    }

    public function test_ticket_owner_receives_ok_when_downloading_attachment(): void
    {
        ['owner' => $owner, 'ticket' => $ticket] = $this->createTicketWithOwner();
        $attachment = $this->createAttachmentWithFile($ticket, 'invoice.pdf');

        $response = $this->actingAs($owner)
            ->get(route('ticket.attachments.download', $attachment));

        $response->assertOk();
    }

    public function test_ticket_owner_download_uses_original_filename(): void
    {
        ['owner' => $owner, 'ticket' => $ticket] = $this->createTicketWithOwner();
        $attachment = $this->createAttachmentWithFile($ticket, 'invoice.pdf');

        $response = $this->actingAs($owner)
            ->get(route('ticket.attachments.download', $attachment));

        $response->assertDownload('invoice.pdf');
    }

    public function test_assigned_user_receives_ok_when_downloading_attachment(): void
    {
        ['company' => $company, 'ticket' => $ticket] = $this->createTicketWithOwner();
        $assigned = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $ticket->update(['assigned_to' => $assigned->id]);

        $attachment = $this->createAttachmentWithFile($ticket, 'assigned-file.pdf');

        $response = $this->actingAs($assigned)
            ->get(route('ticket.attachments.download', $attachment));

        $response->assertOk();
    }

    public function test_assigned_user_download_uses_original_filename(): void
    {
        ['company' => $company, 'ticket' => $ticket] = $this->createTicketWithOwner();
        $assigned = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $ticket->update(['assigned_to' => $assigned->id]);

        $attachment = $this->createAttachmentWithFile($ticket, 'assigned-file.pdf');

        $response = $this->actingAs($assigned)
            ->get(route('ticket.attachments.download', $attachment));

        $response->assertDownload('assigned-file.pdf');
    }

    public function test_unassigned_user_in_same_company_cannot_download_attachment(): void
    {
        ['company' => $company, 'ticket' => $ticket] = $this->createTicketWithOwner();
        $assigned = User::factory()->create(['company_id' => $company->id]);
        $ticket->update(['assigned_to' => $assigned->id]);

        $otherColleague = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);

        $attachment = $this->createAttachmentWithFile($ticket);

        $this->actingAs($otherColleague)
            ->get(route('ticket.attachments.download', $attachment))
            ->assertForbidden();
    }

    public function test_user_with_view_all_permission_cannot_download_unassigned_attachment(): void
    {
        ['company' => $company, 'ticket' => $ticket] = $this->createTicketWithOwner();
        $assigned = User::factory()->create(['company_id' => $company->id]);
        $ticket->update(['assigned_to' => $assigned->id]);

        $viewer = User::factory()->create([
            'level'      => 'admin',
            'company_id' => $company->id,
        ]);
        $this->attachRoleWithPermission($viewer, 'ticket-viewer', 'tickets.view-all');

        $attachment = $this->createAttachmentWithFile($ticket);

        $this->actingAs($viewer)
            ->get(route('ticket.attachments.download', $attachment))
            ->assertForbidden();
    }

    public function test_download_returns_404_when_file_is_missing_from_storage(): void
    {
        Storage::fake('local');

        $creator = User::factory()->create(['level' => 'creator']);
        ['ticket' => $ticket] = $this->createTicketWithOwner();

        $attachment = Attachment::create([
            'ticket_id'         => $ticket->id,
            'ticket_comment_id' => null,
            'file_path'         => 'ticket-attachments/missing-file.pdf',
            'file_name'         => 'missing-file.pdf',
        ]);

        $this->actingAs($creator)
            ->get(route('ticket.attachments.download', $attachment))
            ->assertNotFound();
    }
}