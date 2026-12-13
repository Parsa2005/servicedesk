<?php

namespace Tests\Unit\Services;

use App\Models\Ticket;
use App\Services\SlaReminderService;
use Carbon\Carbon;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class SlaReminderServiceTest extends TestCase
{
    private SlaReminderService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SlaReminderService();
    }

    private function invokeProtected(string $method, array $args = []): mixed
    {
        $reflection = new ReflectionMethod($this->service, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($this->service, $args);
    }

    private function getProtectedProperty(string $property): mixed
    {
        $reflection = new ReflectionProperty($this->service, $property);
        $reflection->setAccessible(true);

        return $reflection->getValue($this->service);
    }

    public function test_format_duration_formats_minutes_and_hours_correctly(): void
    {
        $this->assertSame('1 دقیقه', $this->invokeProtected('formatDuration', [0]));
        $this->assertSame('45 دقیقه', $this->invokeProtected('formatDuration', [45]));
        $this->assertSame('2 ساعت', $this->invokeProtected('formatDuration', [120]));
        $this->assertSame('1 ساعت و 30 دقیقه', $this->invokeProtected('formatDuration', [90]));
    }

    public function test_resolve_start_time_prefers_sla_started_at_over_created_at(): void
    {
        $createdAt = Carbon::parse('2026-12-13 08:00:00');
        $startedAt = Carbon::parse('2026-12-13 09:30:00');

        $ticketWithStart = new Ticket([
            'sla_started_at' => $startedAt,
        ]);
        $ticketWithStart->created_at = $createdAt;

        $ticketWithoutStart = new Ticket([
            'sla_started_at' => null,
        ]);
        $ticketWithoutStart->created_at = $createdAt;

        $this->assertSame(
            '2026-12-13 09:30:00',
            $this->invokeProtected('resolveStartTime', [$ticketWithStart])->format('Y-m-d H:i:s')
        );

        $this->assertSame(
            '2026-12-13 08:00:00',
            $this->invokeProtected('resolveStartTime', [$ticketWithoutStart])->format('Y-m-d H:i:s')
        );
    }

    public function test_step_schedule_math_and_minimum_remaining_threshold(): void
    {
        $startAt = Carbon::parse('2026-12-13 10:00:00');
        $dueAt = Carbon::parse('2026-12-13 14:00:00'); // 240 دقیقه
        $totalMinutes = $startAt->diffInMinutes($dueAt, false);
        $minRemaining = (float) $this->getProtectedProperty('minRemainingMinutes');

        $this->assertSame(240.0, (float) $totalMinutes);
        $this->assertSame(5.0, $minRemaining);

        $remainingStep1 = $totalMinutes / (2 ** 1); // 120 دقیقه
        $triggerStep1 = $dueAt->copy()->subMinutes($remainingStep1);

        $this->assertSame(120.0, (float) $remainingStep1);
        $this->assertGreaterThanOrEqual($minRemaining, (float) $remainingStep1);
        $this->assertSame('2026-12-13 12:00:00', $triggerStep1->format('Y-m-d H:i:s'));
    }
}

