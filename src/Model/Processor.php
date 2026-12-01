<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Finds abandoned carts and sends the reminders that are due. Run by cron and the CLI.
 */
class Processor
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var CartStore
     */
    private CartStore $store;

    /**
     * @var Scheduler
     */
    private Scheduler $scheduler;

    /**
     * @var Sender
     */
    private Sender $sender;

    /**
     * @var CouponIssuer
     */
    private CouponIssuer $couponIssuer;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param Config $config
     * @param CartStore $store
     * @param Scheduler $scheduler
     * @param Sender $sender
     * @param CouponIssuer $couponIssuer
     * @param CartRepositoryInterface $cartRepository
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        Config $config,
        CartStore $store,
        Scheduler $scheduler,
        Sender $sender,
        CouponIssuer $couponIssuer,
        CartRepositoryInterface $cartRepository,
        StoreManagerInterface $storeManager,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->store = $store;
        $this->scheduler = $scheduler;
        $this->sender = $sender;
        $this->couponIssuer = $couponIssuer;
        $this->cartRepository = $cartRepository;
        $this->storeManager = $storeManager;
        $this->logger = $logger;
    }

    /**
     * Send every reminder that is due.
     *
     * @param bool $dryRun Only report what would be sent
     * @param callable|null $log Receives one line per cart handled
     * @return array{checked:int,sent:int,failed:int,skipped:int}
     */
    public function run(bool $dryRun = false, ?callable $log = null): array
    {
        $result = ['checked' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        $settings = $this->storeSettings();
        if ($settings === []) {
            $this->write($log, 'No store view has reminders enabled.');
            return $result;
        }
        $minIdle = min(array_map(fn (array $s) => $s['steps'][0]->getDelayHours(), $settings));
        $maxAge = max(array_column($settings, 'max_age'));
        $now = time();
        $seenEmails = [];

        foreach ($this->store->getCandidates($minIdle, $maxAge) as $row) {
            $result['checked']++;
            $storeId = (int) $row['store_id'];
            $email = trim((string) $row['customer_email']);
            $key = strtolower($email);
            if (!isset($settings[$storeId]) || isset($seenEmails[$key])) {
                $result['skipped']++;
                continue;
            }
            // Only the most recent cart per address gets a reminder in a run
            $seenEmails[$key] = true;
            $outcome = $this->handle($row, $settings[$storeId], $now, $dryRun, $log);
            $result[$outcome]++;
        }
        return $result;
    }

    /**
     * Handle one candidate cart. Returns sent, failed or skipped.
     *
     * @param array<string,mixed> $row
     * @param array{steps:Step[],max_age:int,min_subtotal:float,subscribers_only:bool} $settings
     * @param int $now
     * @param bool $dryRun
     * @param callable|null $log
     * @return string
     */
    private function handle(array $row, array $settings, int $now, bool $dryRun, ?callable $log): string
    {
        $quoteId = (int) $row['quote_id'];
        $storeId = (int) $row['store_id'];
        $email = trim((string) $row['customer_email']);
        $trackingId = $row['ac_id'] !== null ? (int) $row['ac_id'] : null;
        $emailsSent = (int) ($row['ac_emails_sent'] ?? 0);
        $updatedAt = $this->toTime((string) $row['updated_at']);
        $label = sprintf('Cart %d (%s)', $quoteId, $email);

        if ((float) $row['base_subtotal'] < $settings['min_subtotal']) {
            return 'skipped';
        }
        if ($this->store->isUnsubscribed($email)) {
            if ($trackingId !== null) {
                $this->store->setStatus($trackingId, CartStore::STATUS_UNSUBSCRIBED);
            }
            return 'skipped';
        }
        if ($settings['subscribers_only'] && !$this->store->isNewsletterSubscriber($email, $storeId)) {
            return 'skipped';
        }
        if ($this->store->hasOrderSince($email, (string) $row['updated_at'])) {
            // Bought with another cart after this one went quiet
            if ($trackingId !== null) {
                $this->store->setStatus($trackingId, CartStore::STATUS_CLOSED);
            }
            return 'skipped';
        }
        $lastSent = $row['ac_last_sent_at'] ? $this->toTime((string) $row['ac_last_sent_at']) : null;
        $step = $this->scheduler->dueStep(
            $settings['steps'],
            $emailsSent,
            $updatedAt,
            $lastSent,
            $now,
            $settings['max_age']
        );
        if ($step === null) {
            if ($trackingId !== null && ($now - $updatedAt) > $settings['max_age'] * 86400) {
                $this->store->setStatus($trackingId, CartStore::STATUS_CLOSED);
            }
            return 'skipped';
        }
        if ($dryRun) {
            $this->write($log, sprintf('%s: would send email %d', $label, $step->getNumber()));
            return 'sent';
        }

        $name = trim($row['customer_firstname'] . ' ' . $row['customer_lastname']);
        $customerId = $row['customer_id'] ? (int) $row['customer_id'] : null;
        $tracking = $trackingId !== null
            ? (array) $this->store->getByQuoteId($quoteId)
            : $this->store->create($quoteId, $storeId, $customerId, $email, $name);

        try {
            /** @var Quote $quote */
            $quote = $this->cartRepository->get($quoteId);
            $coupon = $this->coupon($step, $storeId, (string) ($tracking['coupon_code'] ?? ''));
            $this->sender->send($quote, $step, $email, $name, (string) $tracking['token'], $coupon);
            $this->store->markSent(
                (int) $tracking['entity_id'],
                $emailsSent + 1,
                (float) $row['base_grand_total'],
                $coupon
            );
            $this->write($log, sprintf('%s: sent email %d', $label, $step->getNumber()));
            return 'sent';
        } catch (\Throwable $e) {
            $this->logger->error('MeetMage Abandoned Cart: ' . $label . ': ' . $e->getMessage(), ['exception' => $e]);
            $this->write($log, sprintf('%s: failed: %s', $label, $e->getMessage()));
            return 'failed';
        }
    }

    /**
     * Discount code for a step: the cart's existing code, a new one, or null.
     *
     * @param Step $step
     * @param int $storeId
     * @param string $existing
     * @return string|null
     */
    private function coupon(Step $step, int $storeId, string $existing): ?string
    {
        if (!$step->withCoupon()) {
            return $existing !== '' ? $existing : null;
        }
        if ($existing !== '') {
            return $existing;
        }
        $ruleId = $this->config->getCouponRuleId($storeId);
        if ($ruleId <= 0) {
            return null;
        }
        try {
            return $this->couponIssuer->issue(
                $ruleId,
                $this->config->getCouponPrefix($storeId),
                $this->config->getCouponLength($storeId)
            );
        } catch (\Throwable $e) {
            // Send the reminder without a code rather than not at all
            $this->logger->warning('MeetMage Abandoned Cart: no discount code: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Settings of every store view with reminders enabled and at least one step.
     *
     * @return array<int,array{steps:Step[],max_age:int,min_subtotal:float,subscribers_only:bool}>
     */
    private function storeSettings(): array
    {
        $settings = [];
        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();
            if (!$this->config->isEnabled($storeId)) {
                continue;
            }
            $steps = $this->config->getSteps($storeId);
            if ($steps === []) {
                continue;
            }
            $settings[$storeId] = [
                'steps' => $steps,
                'max_age' => $this->config->getMaxAgeDays($storeId),
                'min_subtotal' => $this->config->getMinSubtotal($storeId),
                'subscribers_only' => $this->config->isSubscribersOnly($storeId),
            ];
        }
        return $settings;
    }

    /**
     * UTC database time to Unix time.
     *
     * @param string $value
     * @return int
     */
    private function toTime(string $value): int
    {
        return (int) strtotime($value . ' UTC');
    }

    /**
     * Pass a line to the optional logger callback.
     *
     * @param callable|null $log
     * @param string $line
     * @return void
     */
    private function write(?callable $log, string $line): void
    {
        if ($log !== null) {
            $log($line);
        }
    }
}
