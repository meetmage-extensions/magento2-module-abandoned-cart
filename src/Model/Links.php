<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

use Magento\Framework\Url;

/**
 * Storefront links that go into the reminder emails.
 */
class Links
{
    /**
     * @var Url
     */
    private Url $url;

    /**
     * @param Url $url Frontend URL builder (works from cron and the CLI)
     */
    public function __construct(Url $url)
    {
        $this->url = $url;
    }

    /**
     * Link that brings the cart back.
     *
     * @param string $token
     * @param int $storeId
     * @return string
     */
    public function restore(string $token, int $storeId): string
    {
        return $this->build('meetmage_abandonedcart/cart/restore', $token, $storeId);
    }

    /**
     * Link to the unsubscribe page.
     *
     * @param string $token
     * @param int $storeId
     * @return string
     */
    public function unsubscribe(string $token, int $storeId): string
    {
        return $this->build('meetmage_abandonedcart/unsubscribe/index', $token, $storeId);
    }

    /**
     * Build a storefront URL with the token as a path parameter.
     *
     * @param string $route
     * @param string $token
     * @param int $storeId
     * @return string
     */
    private function build(string $route, string $token, int $storeId): string
    {
        return $this->url->setScope($storeId)->getUrl($route, [
            'token' => $token,
            '_nosid' => true,
            '_scope' => $storeId,
            '_scope_to_url' => true,
        ]);
    }
}
