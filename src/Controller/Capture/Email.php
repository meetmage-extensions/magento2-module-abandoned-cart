<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Controller\Capture;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Quote\Api\CartRepositoryInterface;
use MeetMage\AbandonedCart\Model\Config;

/**
 * Saves the email a guest types at checkout on their cart, so a reminder can reach them.
 * Only when "Save Guest Email at Checkout" is on (it is off by default).
 */
class Email implements HttpPostActionInterface
{
    /**
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * @var JsonFactory
     */
    private JsonFactory $jsonFactory;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var CheckoutSession
     */
    private CheckoutSession $checkoutSession;

    /**
     * @var CustomerSession
     */
    private CustomerSession $customerSession;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @param RequestInterface $request
     * @param JsonFactory $jsonFactory
     * @param Config $config
     * @param CheckoutSession $checkoutSession
     * @param CustomerSession $customerSession
     * @param CartRepositoryInterface $cartRepository
     */
    public function __construct(
        RequestInterface $request,
        JsonFactory $jsonFactory,
        Config $config,
        CheckoutSession $checkoutSession,
        CustomerSession $customerSession,
        CartRepositoryInterface $cartRepository
    ) {
        $this->request = $request;
        $this->jsonFactory = $jsonFactory;
        $this->config = $config;
        $this->checkoutSession = $checkoutSession;
        $this->customerSession = $customerSession;
        $this->cartRepository = $cartRepository;
    }

    /**
     * @inheritdoc
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $email = trim((string) $this->request->getParam('email'));
        if (!$this->config->isGuestCaptureEnabled()
            || $this->customerSession->isLoggedIn()
            || strlen($email) > 254
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            return $result->setData(['saved' => false]);
        }
        $quote = $this->checkoutSession->getQuote();
        if (!$quote->getId() || !$quote->getItemsCount() || $quote->getCustomerId()) {
            return $result->setData(['saved' => false]);
        }
        if ($quote->getCustomerEmail() !== $email) {
            $quote->setCustomerEmail($email);
            $this->cartRepository->save($quote);
        }
        return $result->setData(['saved' => true]);
    }
}
