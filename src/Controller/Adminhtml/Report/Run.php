<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use MeetMage\AbandonedCart\Model\Processor;

/**
 * "Send due reminders now" button: runs the same queue as cron.
 */
class Run extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_AbandonedCart::report';

    /**
     * @var Processor
     */
    private Processor $processor;

    /**
     * @param Context $context
     * @param Processor $processor
     */
    public function __construct(Context $context, Processor $processor)
    {
        parent::__construct($context);
        $this->processor = $processor;
    }

    /**
     * @inheritdoc
     */
    public function execute(): Redirect
    {
        $result = $this->processor->run();
        $message = (string) __(
            '%1 carts checked: %2 reminders sent, %3 failed.',
            $result['checked'],
            $result['sent'],
            $result['failed']
        );
        if ($result['failed'] > 0) {
            $this->messageManager->addErrorMessage($message . ' ' . __('See var/log/system.log for details.'));
        } else {
            $this->messageManager->addSuccessMessage($message);
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
