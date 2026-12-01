<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\ViewModel;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use MeetMage\AbandonedCart\Model\CartStore;
use MeetMage\AbandonedCart\Model\Config;

/**
 * Data for the admin report.
 */
class Report implements ArgumentInterface
{
    /**
     * @var CartStore
     */
    private CartStore $store;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var PriceCurrencyInterface
     */
    private PriceCurrencyInterface $priceCurrency;

    /**
     * @var UrlInterface
     */
    private UrlInterface $url;

    /**
     * @param CartStore $store
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param PriceCurrencyInterface $priceCurrency
     * @param UrlInterface $url Backend URL builder
     */
    public function __construct(
        CartStore $store,
        Config $config,
        StoreManagerInterface $storeManager,
        PriceCurrencyInterface $priceCurrency,
        UrlInterface $url
    ) {
        $this->store = $store;
        $this->config = $config;
        $this->storeManager = $storeManager;
        $this->priceCurrency = $priceCurrency;
        $this->url = $url;
    }

    /**
     * Totals for the last 30 days and all time.
     *
     * @return array{recent:array<string,float|int>,all:array<string,float|int>}
     */
    public function getTotals(): array
    {
        return [
            'recent' => $this->store->getTotals(gmdate('Y-m-d H:i:s', time() - 30 * 86400)),
            'all' => $this->store->getTotals(),
        ];
    }

    /**
     * Latest carts that got reminders.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getRecent(): array
    {
        return $this->store->getRecent(50);
    }

    /**
     * Whether any store view has reminders enabled.
     *
     * @return bool
     */
    public function isEnabledAnywhere(): bool
    {
        foreach ($this->storeManager->getStores() as $store) {
            if ($this->config->isEnabled((int) $store->getId())) {
                return true;
            }
        }
        return false;
    }

    /**
     * Amount in the base currency of the default website.
     *
     * @param float $amount
     * @return string
     */
    public function formatBase(float $amount): string
    {
        /** @var \Magento\Store\Model\Store $store */
        $store = $this->storeManager->getStore();
        return $this->priceCurrency->format(
            $amount,
            false,
            PriceCurrencyInterface::DEFAULT_PRECISION,
            null,
            (string) $store->getBaseCurrencyCode()
        );
    }

    /**
     * Status value of recovered carts.
     *
     * @return string
     */
    public function getRecoveredStatus(): string
    {
        return CartStore::STATUS_RECOVERED;
    }

    /**
     * Percentage text, or a dash when there is nothing to divide by.
     *
     * @param int|float $part
     * @param int|float $whole
     * @return string
     */
    public function percent(int|float $part, int|float $whole): string
    {
        return $whole > 0 ? number_format($part / $whole * 100, 1) . '%' : '–';
    }

    /**
     * Store view name.
     *
     * @param int $storeId
     * @return string
     */
    public function getStoreName(int $storeId): string
    {
        try {
            return (string) $this->storeManager->getStore($storeId)->getName();
        } catch (\Exception $e) {
            return (string) $storeId;
        }
    }

    /**
     * Admin link to an order.
     *
     * @param int $orderId
     * @return string
     */
    public function getOrderUrl(int $orderId): string
    {
        return $this->url->getUrl('sales/order/view', ['order_id' => $orderId]);
    }

    /**
     * Settings page.
     *
     * @return string
     */
    public function getSettingsUrl(): string
    {
        return $this->url->getUrl('adminhtml/system_config/edit', ['section' => 'meetmage_abandonedcart']);
    }

    /**
     * "Send due reminders now" action.
     *
     * @return string
     */
    public function getRunUrl(): string
    {
        return $this->url->getUrl('meetmage_abandonedcart/report/run');
    }

    /**
     * Status label.
     *
     * @param string $status
     * @return string
     */
    public function getStatusLabel(string $status): string
    {
        $labels = [
            CartStore::STATUS_ACTIVE => __('Waiting'),
            CartStore::STATUS_RECOVERED => __('Recovered'),
            CartStore::STATUS_UNSUBSCRIBED => __('Unsubscribed'),
            CartStore::STATUS_CLOSED => __('Closed'),
        ];
        return (string) ($labels[$status] ?? $status);
    }
}
