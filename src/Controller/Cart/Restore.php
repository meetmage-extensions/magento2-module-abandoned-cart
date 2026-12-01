<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Controller\Cart;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use MeetMage\AbandonedCart\Model\CartStore;
use Psr\Log\LoggerInterface;

/**
 * Restore link from a reminder: brings the cart back (and applies the discount code).
 * Guests get the cart in their session; registered customers sign in first.
 */
class Restore implements HttpGetActionInterface
{
    /**
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * @var RedirectFactory
     */
    private RedirectFactory $redirectFactory;

    /**
     * @var CartStore
     */
    private CartStore $store;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @var CheckoutSession
     */
    private CheckoutSession $checkoutSession;

    /**
     * @var CustomerSession
     */
    private CustomerSession $customerSession;

    /**
     * @var ManagerInterface
     */
    private ManagerInterface $messageManager;

    /**
     * @var UrlInterface
     */
    private UrlInterface $url;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param RequestInterface $request
     * @param RedirectFactory $redirectFactory
     * @param CartStore $store
     * @param CartRepositoryInterface $cartRepository
     * @param CheckoutSession $checkoutSession
     * @param CustomerSession $customerSession
     * @param ManagerInterface $messageManager
     * @param UrlInterface $url
     * @param LoggerInterface $logger
     */
    public function __construct(
        RequestInterface $request,
        RedirectFactory $redirectFactory,
        CartStore $store,
        CartRepositoryInterface $cartRepository,
        CheckoutSession $checkoutSession,
        CustomerSession $customerSession,
        ManagerInterface $messageManager,
        UrlInterface $url,
        LoggerInterface $logger
    ) {
        $this->request = $request;
        $this->redirectFactory = $redirectFactory;
        $this->store = $store;
        $this->cartRepository = $cartRepository;
        $this->checkoutSession = $checkoutSession;
        $this->customerSession = $customerSession;
        $this->messageManager = $messageManager;
        $this->url = $url;
        $this->logger = $logger;
    }

    /**
     * @inheritdoc
     */
    public function execute(): Redirect
    {
        $redirect = $this->redirectFactory->create();
        $row = $this->store->getByToken((string) $this->request->getParam('token'));
        if ($row === null) {
            $this->messageManager->addNoticeMessage((string) __('This cart link is no longer valid.'));
            return $redirect->setPath('checkout/cart');
        }
        $this->store->recordClick((int) $row['entity_id']);

        try {
            /** @var Quote $quote */
            $quote = $this->cartRepository->get((int) $row['quote_id']);
        } catch (\Exception $e) {
            $this->messageManager->addNoticeMessage((string) __('This cart is no longer available.'));
            return $redirect->setPath('checkout/cart');
        }
        if (!$quote->getIsActive()) {
            $this->messageManager->addNoticeMessage((string) __('This cart has already been ordered.'));
            return $redirect->setPath('checkout/cart');
        }
        $this->applyCoupon($quote, (string) $row['coupon_code']);

        $customerId = (int) $quote->getCustomerId();
        if ($customerId > 0) {
            if ($this->customerSession->isLoggedIn()
                && (int) $this->customerSession->getCustomerId() === $customerId
            ) {
                return $redirect->setPath('checkout/cart');
            }
            // The cart belongs to an account: it loads automatically after signing in
            $this->customerSession->setBeforeAuthUrl($this->url->getUrl('checkout/cart'));
            $this->messageManager->addNoticeMessage((string) __('Sign in to see your saved cart.'));
            return $redirect->setPath('customer/account/login');
        }
        $this->checkoutSession->setQuoteId((int) $quote->getId());
        return $redirect->setPath('checkout/cart');
    }

    /**
     * Refresh the cart's prices and apply the reminder's discount code.
     *
     * The code is only applied when the reminder has one and the cart has no code yet.
     *
     * @param Quote $quote
     * @param string $code
     * @return void
     */
    private function applyCoupon(Quote $quote, string $code): void
    {
        $applyCode = $code !== '' && !$quote->getCouponCode();
        try {
            $quote->getShippingAddress()->setCollectShippingRates(true);
            if ($applyCode) {
                $quote->setCouponCode($code);
            }
            $quote->collectTotals();
            $this->cartRepository->save($quote);
            if ($applyCode && $quote->getCouponCode() === $code) {
                $this->messageManager->addSuccessMessage(
                    (string) __('Your discount code %1 has been applied.', $code)
                );
            }
        } catch (\Exception $e) {
            $this->logger->warning('MeetMage Abandoned Cart: cart not refreshed: ' . $e->getMessage());
        }
    }
}
