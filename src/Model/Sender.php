<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

use Magento\Framework\App\Area;
use Magento\Framework\Escaper;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\App\Emulation;

/**
 * Builds and sends one reminder email.
 */
class Sender
{
    /**
     * @var TransportBuilder
     */
    private TransportBuilder $transportBuilder;

    /**
     * @var Emulation
     */
    private Emulation $emulation;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var ItemsRenderer
     */
    private ItemsRenderer $itemsRenderer;

    /**
     * @var Links
     */
    private Links $links;

    /**
     * @var Escaper
     */
    private Escaper $escaper;

    /**
     * @param TransportBuilder $transportBuilder
     * @param Emulation $emulation
     * @param Config $config
     * @param ItemsRenderer $itemsRenderer
     * @param Links $links
     * @param Escaper $escaper
     */
    public function __construct(
        TransportBuilder $transportBuilder,
        Emulation $emulation,
        Config $config,
        ItemsRenderer $itemsRenderer,
        Links $links,
        Escaper $escaper
    ) {
        $this->transportBuilder = $transportBuilder;
        $this->emulation = $emulation;
        $this->config = $config;
        $this->itemsRenderer = $itemsRenderer;
        $this->links = $links;
        $this->escaper = $escaper;
    }

    /**
     * Send a reminder for the cart.
     *
     * @param Quote $quote
     * @param Step $step
     * @param string $email Recipient
     * @param string $name Recipient name (may be empty)
     * @param string $token Restore/unsubscribe token
     * @param string|null $couponCode
     * @return void
     * @throws \Exception When the email can't be built or sent
     */
    public function send(
        Quote $quote,
        Step $step,
        string $email,
        string $name,
        string $token,
        ?string $couponCode
    ): void {
        $storeId = (int) $quote->getStoreId();
        $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            $vars = [
                'store' => $quote->getStore(),
                'subject' => $step->getSubject(),
                'greeting' => $name !== '' ? (string) __('Hi %1,', $name) : (string) __('Hi,'),
                'message' => $step->getMessage(),
                'items_html' => $this->itemsRenderer->render($quote),
                'restore_url' => $this->links->restore($token, $storeId),
                'unsubscribe_url' => $this->links->unsubscribe($token, $storeId),
                'coupon_code' => (string) $couponCode,
                'coupon_html' => $couponCode ? $this->couponHtml($couponCode) : '',
            ];
            $this->transportBuilder
                ->setTemplateIdentifier($step->getTemplateId())
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars($vars)
                ->setFromByScope($this->config->getIdentity($storeId), $storeId)
                ->addTo($email, $name !== '' ? $name : $email)
                ->getTransport()
                ->sendMessage();
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }
    }

    /**
     * Discount code box.
     *
     * @param string $code
     * @return string
     */
    private function couponHtml(string $code): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0">'
            . '<tr><td style="padding:14px;border:2px dashed #1979c3;text-align:center">'
            . '<span style="display:block;color:#555;font-size:13px">'
            . $this->escaper->escapeHtml((string) __('Your discount code')) . '</span>'
            . '<strong style="display:block;font-size:20px;letter-spacing:2px;margin-top:4px">'
            . $this->escaper->escapeHtml($code) . '</strong>'
            . '<span style="display:block;color:#555;font-size:13px;margin-top:4px">'
            . $this->escaper->escapeHtml((string) __('It is applied for you when you go back to your cart.'))
            . '</span></td></tr></table>';
    }
}
