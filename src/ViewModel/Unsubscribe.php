<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use MeetMage\AbandonedCart\Model\CartStore;

/**
 * Data for the unsubscribe page.
 */
class Unsubscribe implements ArgumentInterface
{
    /**
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * @var CartStore
     */
    private CartStore $store;

    /**
     * @var UrlInterface
     */
    private UrlInterface $url;

    /**
     * @var bool
     */
    private bool $loaded = false;

    /**
     * @var array<string,mixed>|null
     */
    private ?array $row = null;

    /**
     * @param RequestInterface $request
     * @param CartStore $store
     * @param UrlInterface $url
     */
    public function __construct(RequestInterface $request, CartStore $store, UrlInterface $url)
    {
        $this->request = $request;
        $this->store = $store;
        $this->url = $url;
    }

    /**
     * Whether the link points to a known cart.
     *
     * @return bool
     */
    public function isValid(): bool
    {
        return $this->row() !== null;
    }

    /**
     * Whether the address has opted out.
     *
     * @return bool
     */
    public function isUnsubscribed(): bool
    {
        $row = $this->row();
        return $row !== null && $this->store->isUnsubscribed((string) $row['customer_email']);
    }

    /**
     * The address, partly hidden (j***@example.com).
     *
     * @return string
     */
    public function getMaskedEmail(): string
    {
        $row = $this->row();
        if ($row === null) {
            return '';
        }
        $email = (string) $row['customer_email'];
        $at = strpos($email, '@');
        if ($at === false || $at < 1) {
            return $email;
        }
        return substr($email, 0, 1) . str_repeat('*', max(3, $at - 1)) . substr($email, $at);
    }

    /**
     * Form action.
     *
     * @return string
     */
    public function getConfirmUrl(): string
    {
        return $this->url->getUrl('meetmage_abandonedcart/unsubscribe/confirm');
    }

    /**
     * Token from the link.
     *
     * @return string
     */
    public function getToken(): string
    {
        return (string) $this->request->getParam('token');
    }

    /**
     * Tracking row for the token.
     *
     * @return array<string,mixed>|null
     */
    private function row(): ?array
    {
        if (!$this->loaded) {
            $this->row = $this->store->getByToken($this->getToken());
            $this->loaded = true;
        }
        return $this->row;
    }
}
