<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use MeetMage\AbandonedCart\Model\CartStore;
use Psr\Log\LoggerInterface;

/**
 * When a tracked cart becomes an order, stop its reminders and count it as recovered
 * if at least one reminder had been sent.
 */
class MarkRecovered implements ObserverInterface
{
    /**
     * @var CartStore
     */
    private CartStore $store;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param CartStore $store
     * @param LoggerInterface $logger
     */
    public function __construct(CartStore $store, LoggerInterface $logger)
    {
        $this->store = $store;
        $this->logger = $logger;
    }

    /**
     * Handle sales_model_service_quote_submit_success.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        $quote = $observer->getEvent()->getData('quote');
        if (!$order instanceof Order || !$quote || !$quote->getId()) {
            return;
        }
        try {
            $this->store->markOrdered(
                (int) $quote->getId(),
                (int) $order->getId(),
                (string) $order->getIncrementId(),
                (float) $order->getBaseGrandTotal()
            );
        } catch (\Throwable $e) {
            // Never block an order because of reporting
            $this->logger->error('MeetMage Abandoned Cart: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
