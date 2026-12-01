<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

/**
 * One reminder email in the sequence, as configured for a store.
 */
class Step
{
    /**
     * @var int
     */
    private int $number;

    /**
     * @var int
     */
    private int $delayHours;

    /**
     * @var string
     */
    private string $templateId;

    /**
     * @var string
     */
    private string $subject;

    /**
     * @var string
     */
    private string $message;

    /**
     * @var bool
     */
    private bool $withCoupon;

    /**
     * @param int $number 1, 2 or 3: the settings group it comes from
     * @param int $delayHours Hours after the last change to the cart
     * @param string $templateId
     * @param string $subject
     * @param string $message
     * @param bool $withCoupon
     */
    public function __construct(
        int $number,
        int $delayHours,
        string $templateId,
        string $subject,
        string $message,
        bool $withCoupon
    ) {
        $this->number = $number;
        $this->delayHours = $delayHours;
        $this->templateId = $templateId;
        $this->subject = $subject;
        $this->message = $message;
        $this->withCoupon = $withCoupon;
    }

    /**
     * Settings group number (1-3).
     *
     * @return int
     */
    public function getNumber(): int
    {
        return $this->number;
    }

    /**
     * Hours after the last change to the cart.
     *
     * @return int
     */
    public function getDelayHours(): int
    {
        return $this->delayHours;
    }

    /**
     * Email template id or numeric id of a custom template.
     *
     * @return string
     */
    public function getTemplateId(): string
    {
        return $this->templateId;
    }

    /**
     * Email subject.
     *
     * @return string
     */
    public function getSubject(): string
    {
        return $this->subject;
    }

    /**
     * Intro message shown above the cart items.
     *
     * @return string
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * Whether the email includes a discount code.
     *
     * @return bool
     */
    public function withCoupon(): bool
    {
        return $this->withCoupon;
    }
}
