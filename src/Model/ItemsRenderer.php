<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\Escaper;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\UrlInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Renders the cart items as an email-safe HTML table (inline styles, no external CSS).
 */
class ItemsRenderer
{
    private const MAX_ITEMS = 10;

    /**
     * @var Escaper
     */
    private Escaper $escaper;

    /**
     * @var PriceCurrencyInterface
     */
    private PriceCurrencyInterface $priceCurrency;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var ProductResource
     */
    private ProductResource $productResource;

    /**
     * @param Escaper $escaper
     * @param PriceCurrencyInterface $priceCurrency
     * @param StoreManagerInterface $storeManager
     * @param ProductResource $productResource
     */
    public function __construct(
        Escaper $escaper,
        PriceCurrencyInterface $priceCurrency,
        StoreManagerInterface $storeManager,
        ProductResource $productResource
    ) {
        $this->escaper = $escaper;
        $this->priceCurrency = $priceCurrency;
        $this->storeManager = $storeManager;
        $this->productResource = $productResource;
    }

    /**
     * HTML table of the visible cart items.
     *
     * @param Quote $quote
     * @return string
     */
    public function render(Quote $quote): string
    {
        $storeId = (int) $quote->getStoreId();
        $store = $this->storeManager->getStore($storeId);
        $mediaUrl = rtrim((string) $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/') . '/catalog/product';
        $currency = (string) $quote->getQuoteCurrencyCode();
        $items = $quote->getAllVisibleItems();
        $rows = [];
        $subtotal = 0.0;
        foreach ($items as $index => $item) {
            // Carts whose totals were never collected still show real prices
            $rowTotal = (float) $item->getRowTotal() ?: (float) $item->getPrice() * (float) $item->getQty();
            $subtotal += $rowTotal;
            if ($index >= self::MAX_ITEMS) {
                continue;
            }
            $image = $this->imagePath((int) $item->getProductId(), $storeId);
            $imageCell = '';
            if ($image !== '') {
                $imageCell = '<img src="' . $this->escaper->escapeUrl($mediaUrl . '/' . ltrim($image, '/'))
                    . '" width="72" height="72" alt="' . $this->escaper->escapeHtmlAttr((string) $item->getName())
                    . '" style="display:block;width:72px;height:72px;object-fit:contain;border:0">';
            }
            $rows[] = $this->row(
                $imageCell,
                $this->escaper->escapeHtml((string) $item->getName()),
                (string) __('Qty: %1', (float) $item->getQty()),
                $this->format($rowTotal, $currency, $storeId)
            );
        }
        $subtotal = (float) $quote->getSubtotal() ?: $subtotal;
        $more = count($items) - self::MAX_ITEMS;
        $footer = $more > 0
            ? '<tr><td colspan="3" style="padding:8px 0;color:#555">'
                . $this->escaper->escapeHtml((string) __('And %1 more item(s)', $more)) . '</td></tr>'
            : '';
        $total = '<tr><td colspan="2" style="padding:12px 0 0;font-weight:bold;text-align:right">'
            . $this->escaper->escapeHtml((string) __('Subtotal')) . '</td>'
            . '<td style="padding:12px 0 0 12px;font-weight:bold;text-align:right;white-space:nowrap">'
            . $this->format($subtotal, $currency, $storeId) . '</td></tr>';

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" '
            . 'style="border-collapse:collapse;margin:16px 0">' . implode('', $rows) . $footer . $total . '</table>';
    }

    /**
     * Thumbnail, small image or base image path of a product in a store ('' when none).
     *
     * @param int $productId
     * @param int $storeId
     * @return string
     */
    private function imagePath(int $productId, int $storeId): string
    {
        try {
            $values = $this->productResource->getAttributeRawValue(
                $productId,
                ['thumbnail', 'small_image', 'image'],
                $storeId
            );
        } catch (\Exception $e) {
            return '';
        }
        $values = is_array($values) ? $values : ['thumbnail' => $values];
        foreach (['thumbnail', 'small_image', 'image'] as $code) {
            $path = (string) ($values[$code] ?? '');
            if ($path !== '' && $path !== 'no_selection') {
                return $path;
            }
        }
        return '';
    }

    /**
     * One item row.
     *
     * @param string $imageCell
     * @param string $name Escaped
     * @param string $qty
     * @param string $price Escaped
     * @return string
     */
    private function row(string $imageCell, string $name, string $qty, string $price): string
    {
        return '<tr style="border-bottom:1px solid #e5e5e5">'
            . '<td style="padding:10px 12px 10px 0;width:72px;vertical-align:top">' . $imageCell . '</td>'
            . '<td style="padding:10px 0;vertical-align:top"><strong>' . $name . '</strong><br>'
            . '<span style="color:#555">' . $this->escaper->escapeHtml($qty) . '</span></td>'
            . '<td style="padding:10px 0 10px 12px;vertical-align:top;text-align:right;white-space:nowrap">'
            . $price . '</td></tr>';
    }

    /**
     * Price in the cart's currency, escaped.
     *
     * @param float $amount
     * @param string $currency
     * @param int $storeId
     * @return string
     */
    private function format(float $amount, string $currency, int $storeId): string
    {
        return $this->escaper->escapeHtml($this->priceCurrency->format(
            $amount,
            false,
            PriceCurrencyInterface::DEFAULT_PRECISION,
            $storeId,
            $currency !== '' ? $currency : null
        ));
    }
}
