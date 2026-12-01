<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use MeetMage\AbandonedCart\Model\Config;

/**
 * Who receives reminders.
 */
class Audience implements OptionSourceInterface
{
    /**
     * Options for the settings dropdown.
     *
     * @return array<int,array<string,mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::AUDIENCE_ALL, 'label' => __('Everyone with an email address on the cart')],
            ['value' => Config::AUDIENCE_SUBSCRIBERS, 'label' => __('Newsletter subscribers only')],
        ];
    }
}
