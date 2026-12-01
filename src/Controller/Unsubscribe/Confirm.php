<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Controller\Unsubscribe;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use MeetMage\AbandonedCart\Model\CartStore;

/**
 * Unsubscribe button (POST, form key checked by Magento): stops all cart reminders to the address.
 */
class Confirm implements HttpPostActionInterface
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
     * @param RequestInterface $request
     * @param RedirectFactory $redirectFactory
     * @param CartStore $store
     */
    public function __construct(RequestInterface $request, RedirectFactory $redirectFactory, CartStore $store)
    {
        $this->request = $request;
        $this->redirectFactory = $redirectFactory;
        $this->store = $store;
    }

    /**
     * @inheritdoc
     */
    public function execute(): Redirect
    {
        $token = (string) $this->request->getParam('token');
        $row = $this->store->getByToken($token);
        if ($row !== null) {
            $this->store->unsubscribe((string) $row['customer_email']);
        }
        return $this->redirectFactory->create()->setPath(
            'meetmage_abandonedcart/unsubscribe/index',
            ['token' => $token, 'done' => 1]
        );
    }
}
