<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

/**
 * Decides which reminder, if any, is due for a cart. Pure logic, no database.
 *
 * Every delay counts from the last change to the cart, so a shopper who comes back and
 * edits the cart pushes the next reminder back instead of getting it straight away.
 * A reminder is also never sent sooner after the previous one than the gap between their
 * delays, so carts that were idle before the module was installed don't get the whole
 * sequence in one go.
 */
class Scheduler
{
    /**
     * The step to send now, or null when nothing is due.
     *
     * @param Step[] $steps Enabled steps, delays ascending (see Config::getSteps())
     * @param int $emailsSent Reminders already sent for this cart
     * @param int $cartUpdatedAt Last change to the cart (Unix time)
     * @param int|null $lastSentAt Last reminder sent (Unix time)
     * @param int $now Unix time
     * @param int $maxAgeDays Carts idle for longer get nothing
     * @return Step|null
     */
    public function dueStep(
        array $steps,
        int $emailsSent,
        int $cartUpdatedAt,
        ?int $lastSentAt,
        int $now,
        int $maxAgeDays
    ): ?Step {
        $steps = array_values($steps);
        if (!isset($steps[$emailsSent])) {
            return null;
        }
        $idle = $now - $cartUpdatedAt;
        if ($idle > $maxAgeDays * 86400) {
            return null;
        }
        $step = $steps[$emailsSent];
        if ($idle < $step->getDelayHours() * 3600) {
            return null;
        }
        if ($emailsSent > 0 && $lastSentAt !== null) {
            $gap = ($step->getDelayHours() - $steps[$emailsSent - 1]->getDelayHours()) * 3600;
            if ($now - $lastSentAt < $gap) {
                return null;
            }
        }
        return $step;
    }
}
