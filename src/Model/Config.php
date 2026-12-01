<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Typed access to Stores > Configuration > MeetMage > Abandoned Cart Emails (store-view scope).
 */
class Config
{
    public const XML_PATH_ENABLED = 'meetmage_abandonedcart/general/enabled';
    public const XML_PATH_IDENTITY = 'meetmage_abandonedcart/general/identity';
    public const XML_PATH_MIN_SUBTOTAL = 'meetmage_abandonedcart/general/min_subtotal';
    public const XML_PATH_MAX_AGE_DAYS = 'meetmage_abandonedcart/general/max_age_days';
    public const XML_PATH_AUDIENCE = 'meetmage_abandonedcart/general/audience';
    public const XML_PATH_GUEST_CAPTURE = 'meetmage_abandonedcart/guest_capture/enabled';
    public const XML_PATH_GUEST_NOTICE = 'meetmage_abandonedcart/guest_capture/notice';
    public const XML_PATH_COUPON_RULE = 'meetmage_abandonedcart/coupon/rule_id';
    public const XML_PATH_COUPON_PREFIX = 'meetmage_abandonedcart/coupon/prefix';
    public const XML_PATH_COUPON_LENGTH = 'meetmage_abandonedcart/coupon/length';

    public const AUDIENCE_ALL = 'all';
    public const AUDIENCE_SUBSCRIBERS = 'subscribers';
    public const MAX_STEPS = 3;

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Whether reminders are sent for the given store (current store when null).
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isEnabled(int|string|null $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Sender identity code (general, sales, support, custom1, custom2).
     *
     * @param int|string|null $storeId
     * @return string
     */
    public function getIdentity(int|string|null $storeId = null): string
    {
        return (string) ($this->value(self::XML_PATH_IDENTITY, $storeId) ?: 'sales');
    }

    /**
     * Carts below this base subtotal get no reminders.
     *
     * @param int|string|null $storeId
     * @return float
     */
    public function getMinSubtotal(int|string|null $storeId = null): float
    {
        return max(0.0, (float) $this->value(self::XML_PATH_MIN_SUBTOTAL, $storeId));
    }

    /**
     * Carts idle for longer than this get no more reminders.
     *
     * @param int|string|null $storeId
     * @return int
     */
    public function getMaxAgeDays(int|string|null $storeId = null): int
    {
        $days = (int) $this->value(self::XML_PATH_MAX_AGE_DAYS, $storeId);
        return $days > 0 ? min($days, 60) : 7;
    }

    /**
     * Whether only newsletter subscribers receive reminders.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isSubscribersOnly(int|string|null $storeId = null): bool
    {
        return $this->value(self::XML_PATH_AUDIENCE, $storeId) === self::AUDIENCE_SUBSCRIBERS;
    }

    /**
     * Whether guest emails are saved to the cart as they are typed at checkout.
     *
     * @param int|string|null $storeId
     * @return bool
     */
    public function isGuestCaptureEnabled(int|string|null $storeId = null): bool
    {
        return $this->isEnabled($storeId)
            && $this->scopeConfig->isSetFlag(self::XML_PATH_GUEST_CAPTURE, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Notice shown under the checkout email field when guest emails are saved.
     *
     * @param int|string|null $storeId
     * @return string
     */
    public function getGuestNotice(int|string|null $storeId = null): string
    {
        return trim((string) $this->value(self::XML_PATH_GUEST_NOTICE, $storeId));
    }

    /**
     * The enabled reminder steps, in order, with their delays sorted ascending.
     *
     * A step whose delay is not more than the previous step's delay is skipped, so a
     * misconfigured sequence can never send two emails at once.
     *
     * @param int|string|null $storeId
     * @return Step[]
     */
    public function getSteps(int|string|null $storeId = null): array
    {
        $steps = [];
        $previousDelay = 0;
        for ($number = 1; $number <= self::MAX_STEPS; $number++) {
            $path = 'meetmage_abandonedcart/email_' . $number . '/';
            if (!$this->scopeConfig->isSetFlag($path . 'enabled', ScopeInterface::SCOPE_STORE, $storeId)) {
                continue;
            }
            $delay = (int) $this->value($path . 'delay_hours', $storeId);
            if ($delay <= $previousDelay) {
                continue;
            }
            $previousDelay = $delay;
            $steps[] = new Step(
                $number,
                $delay,
                (string) ($this->value($path . 'template', $storeId)
                    ?: 'meetmage_abandonedcart_email_' . $number . '_template'),
                trim((string) $this->value($path . 'subject', $storeId)),
                trim((string) $this->value($path . 'message', $storeId)),
                $this->scopeConfig->isSetFlag($path . 'coupon', ScopeInterface::SCOPE_STORE, $storeId)
            );
        }
        return $steps;
    }

    /**
     * Cart price rule that discount codes are generated from (0 when none).
     *
     * @param int|string|null $storeId
     * @return int
     */
    public function getCouponRuleId(int|string|null $storeId = null): int
    {
        return (int) $this->value(self::XML_PATH_COUPON_RULE, $storeId);
    }

    /**
     * Prefix for generated discount codes.
     *
     * @param int|string|null $storeId
     * @return string
     */
    public function getCouponPrefix(int|string|null $storeId = null): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $this->value(
            self::XML_PATH_COUPON_PREFIX,
            $storeId
        )) ?? '');
    }

    /**
     * Length of the random part of generated discount codes.
     *
     * @param int|string|null $storeId
     * @return int
     */
    public function getCouponLength(int|string|null $storeId = null): int
    {
        $length = (int) $this->value(self::XML_PATH_COUPON_LENGTH, $storeId);
        return $length >= 6 ? min($length, 32) : 10;
    }

    /**
     * Read a store-scoped value.
     *
     * @param string $path
     * @param int|string|null $storeId
     * @return mixed
     */
    private function value(string $path, int|string|null $storeId): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
    }
}
