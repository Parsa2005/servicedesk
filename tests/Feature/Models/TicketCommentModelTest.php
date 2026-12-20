<?php

namespace Tests\Feature\Models;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketCommentModelTest extends TestCase
{
    use RefreshDatabase;

    private function createCommentGraph(): array
    {
        $company = Company::factory()->create();
        $department = Department::create([
            'company_id' => $company->id,
            'name'       => 'پشتیبانی',
            'slug'       => 'support-' . uniqid(),
        ]);
        $category = TicketCategory::create([
            'name' => 'عمومی',
            'slug' => 'general-' . uniqid(),
        ]);
        $author = User::factory()->create(['company_id' => $company->id]);
        $commenter = User::factory()->create(['company_id' => $company->id]);

        $ticket = Ticket::create([
            'company_id'        => $company->id,
            'target_company_id' => $company->id,
            'department_id'     => $department->id,
            'category_id'       => $category->id,
            'user_id'           => $author->id,
            'assigned_to'       => null,
            'subject'           => 'تیکت با کامنت',
            'description'       => 'توضیحات',
            'priority'          => 'normal',
            'status'            => 'open',
        ]);

        $comment = TicketComment::create([
            'ticket_id'   => $ticket->id,
            'user_id'     => $commenter->id,
            'message'     => 'متن کامنت',
            'is_internal' => false,
        ]);

        $attachment = Attachment::create([
            'ticket_id'         => $ticket->id,
            'ticket_comment_id' => $comment->id,
            'file_path'         => 'attachments/comment.png',
            'file_name'         => 'comment.png',
        ]);

        return compact('ticket', 'commenter', 'comment', 'attachment');
    }

    public function test_ticket_comment_uses_ticket_comments_table(): void
    {
        ['comment' => $comment] = $this->createCommentGraph();

        $this->assertSame('ticket_comments', $comment->getTable());
    }

    public function test_ticket_comment_belongs_to_ticket(): void
    {
        ['ticket' => $ticket, 'comment' => $comment] = $this->createCommentGraph();

        $this->assertTrue($comment->ticket->is($ticket));
    }

    public function test_ticket_comment_belongs_to_user(): void
    {
        ['commenter' => $commenter, 'comment' => $comment] = $this->createCommentGraph();

        $this->assertTrue($comment->user->is($commenter));
    }

    public function test_ticket_comment_has_many_attachments(): void
    {
        ['comment' => $comment, 'attachment' => $attachment] = $this->createCommentGraph();

        $this->assertTrue($comment->attachments->contains('id', $attachment->id));
    }
}