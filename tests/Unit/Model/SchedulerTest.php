<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Test\Unit\Model;

use MeetMage\AbandonedCart\Model\Scheduler;
use MeetMage\AbandonedCart\Model\Step;
use PHPUnit\Framework\TestCase;

class SchedulerTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const HOUR = 3600;

    private Scheduler $scheduler;

    /** @var Step[] */
    private array $steps;

    protected function setUp(): void
    {
        $this->scheduler = new Scheduler();
        $this->steps = [
            new Step(1, 1, 't1', 'a', '', false),
            new Step(2, 24, 't2', 'b', '', false),
            new Step(3, 72, 't3', 'c', '', true),
        ];
    }

    public function testNothingDueBeforeFirstDelay(): void
    {
        $this->assertNull($this->due(0, self::NOW - 30 * 60, null));
    }

    public function testFirstEmailDueAfterFirstDelay(): void
    {
        $this->assertSame(1, $this->due(0, self::NOW - 2 * self::HOUR, null)?->getNumber());
    }

    public function testSecondEmailWaitsForItsDelay(): void
    {
        $this->assertNull($this->due(1, self::NOW - 10 * self::HOUR, self::NOW - 9 * self::HOUR));
    }

    public function testSecondEmailDueAfterItsDelay(): void
    {
        $step = $this->due(1, self::NOW - 25 * self::HOUR, self::NOW - 24 * self::HOUR);
        $this->assertSame(2, $step?->getNumber());
    }

    public function testOldCartDoesNotGetTheWholeSequenceAtOnce(): void
    {
        // Idle for 4 days, first email just went out: the second waits the 23-hour gap
        $this->assertNull($this->due(1, self::NOW - 96 * self::HOUR, self::NOW - 15 * 60));
    }

    public function testCartChangedAfterAnEmailPushesTheNextOneBack(): void
    {
        // Email 1 two days ago, shopper edited the cart 5 hours ago: email 2 is 24h after that edit
        $this->assertNull($this->due(1, self::NOW - 5 * self::HOUR, self::NOW - 48 * self::HOUR));
    }

    public function testNothingAfterTheLastStep(): void
    {
        $this->assertNull($this->due(3, self::NOW - 100 * self::HOUR, self::NOW - 30 * self::HOUR));
    }

    public function testNothingForCartsOlderThanMaxAge(): void
    {
        $this->assertNull($this->due(0, self::NOW - 8 * 86400, null));
    }

    public function testNothingWhenNoStepsAreEnabled(): void
    {
        $this->assertNull($this->scheduler->dueStep([], 0, self::NOW - 10 * self::HOUR, null, self::NOW, 7));
    }

    public function testDisabledMiddleStepIsSkipped(): void
    {
        $steps = [$this->steps[0], $this->steps[2]];
        $step = $this->scheduler->dueStep($steps, 1, self::NOW - 73 * self::HOUR, self::NOW - 72 * self::HOUR, self::NOW, 7);
        $this->assertSame(3, $step?->getNumber());
    }

    private function due(int $sent, int $updatedAt, ?int $lastSentAt): ?Step
    {
        return $this->scheduler->dueStep($this->steps, $sent, $updatedAt, $lastSentAt, self::NOW, 7);
    }
}
