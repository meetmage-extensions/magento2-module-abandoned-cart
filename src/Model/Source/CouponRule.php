<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\SalesRule\Model\ResourceModel\Rule\CollectionFactory;
use Magento\SalesRule\Model\Rule;

/**
 * Cart price rules that can generate one-time codes ("Specific Coupon" + "Use Auto Generation").
 */
class CouponRule implements OptionSourceInterface
{
    /**
     * @var CollectionFactory
     */
    private CollectionFactory $collectionFactory;

    /**
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(CollectionFactory $collectionFactory)
    {
        $this->collectionFactory = $collectionFactory;
    }

    /**
     * Rules for the settings dropdown.
     *
     * @return array<int,array<string,mixed>>
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('-- No discount codes --')]];
        $collection = $this->collectionFactory->create()
            ->addFieldToFilter('coupon_type', (string) Rule::COUPON_TYPE_SPECIFIC)
            ->addFieldToFilter('use_auto_generation', '1')
            ->setOrder('name', 'ASC');
        foreach ($collection as $rule) {
            $label = (string) $rule->getName();
            if (!$rule->getIsActive()) {
                $label .= ' ' . __('(inactive)');
            }
            $options[] = ['value' => (string) $rule->getId(), 'label' => $label];
        }
        return $options;
    }
}
