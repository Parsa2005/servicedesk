<?php

namespace Tests\Unit\Models;

use App\Models\Ticket;
use PHPUnit\Framework\TestCase;

class TicketModelTest extends TestCase
{
    public function test_ticket_guarded_and_casts_configuration(): void
    {
        $ticket = new Ticket();

        $this->assertContains('id', $ticket->getGuarded());

        $casts = $ticket->getCasts();
        $this->assertArrayHasKey('sla_due_at', $casts);
    }

    public function test_ticket_status_and_priority_accessors(): void
    {
        $ticket = new Ticket();
        $ticket->status = 'in_progress';
        $ticket->priority = 'critical';

        $this->assertSame('در حال بررسی', $ticket->status_label);
        $this->assertSame('bg-info text-dark', $ticket->status_badge);
        $this->assertSame('بحرانی / فوری', $ticket->priority_label);
        $this->assertSame('bg-danger', $ticket->priority_badge_class);

        $ticket->status = 'unknown_value';
        $ticket->priority = 'unknown_value';

        $this->assertSame('نامشخص', $ticket->status_label);
        $this->assertSame('bg-secondary', $ticket->status_badge);
        $this->assertSame('عادی', $ticket->priority_label);
        $this->assertSame('bg-secondary', $ticket->priority_badge_class);
    }
}