<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Cron;

use MeetMage\AbandonedCart\Model\Processor;

/**
 * Every 15 minutes: send the reminders that are due.
 */
class SendReminders
{
    /**
     * @var Processor
     */
    private Processor $processor;

    /**
     * @param Processor $processor
     */
    public function __construct(Processor $processor)
    {
        $this->processor = $processor;
    }

    /**
     * Run the queue.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->processor->run();
    }
}
