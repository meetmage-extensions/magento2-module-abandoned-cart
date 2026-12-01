<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Plugin\Checkout;

use Magento\Checkout\Block\Checkout\LayoutProcessor;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\UrlInterface;
use MeetMage\AbandonedCart\Model\Config;

/**
 * Adds the guest-email notice and saver to the checkout email field, only when the
 * store has "Save Guest Email at Checkout" on.
 */
class AddGuestNotice
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var CustomerSession
     */
    private CustomerSession $customerSession;

    /**
     * @var UrlInterface
     */
    private UrlInterface $url;

    /**
     * @param Config $config
     * @param CustomerSession $customerSession
     * @param UrlInterface $url
     */
    public function __construct(Config $config, CustomerSession $customerSession, UrlInterface $url)
    {
        $this->config = $config;
        $this->customerSession = $customerSession;
        $this->url = $url;
    }

    /**
     * Add the component under the shipping step's email field.
     *
     * @param LayoutProcessor $subject
     * @param array<string,mixed> $jsLayout
     * @return array<string,mixed>
     */
    public function afterProcess(LayoutProcessor $subject, array $jsLayout): array
    {
        if (!$this->config->isGuestCaptureEnabled() || $this->customerSession->isLoggedIn()) {
            return $jsLayout;
        }
        $path = ['components', 'checkout', 'children', 'steps', 'children', 'shipping-step', 'children',
            'shippingAddress', 'children', 'customer-email'];
        $node = &$jsLayout;
        foreach ($path as $key) {
            if (!isset($node[$key]) || !is_array($node[$key])) {
                return $jsLayout;
            }
            $node = &$node[$key];
        }
        $node['children']['meetmage-abandoned-cart-notice'] = [
            'component' => 'MeetMage_AbandonedCart/js/checkout/guest-email',
            'displayArea' => 'before-login-form',
            'config' => [
                'notice' => $this->config->getGuestNotice(),
                'saveUrl' => $this->url->getUrl('meetmage_abandonedcart/capture/email'),
                'emailComponent' => 'checkout.steps.shipping-step.shippingAddress.customer-email',
            ],
        ];
        return $jsLayout;
    }
}
