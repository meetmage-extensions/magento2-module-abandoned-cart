<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\SalesRule\Api\RuleRepositoryInterface;
use Magento\SalesRule\Model\CouponGenerator;

/**
 * Creates one-time discount codes from the cart price rule chosen in the settings.
 */
class CouponIssuer
{
    /**
     * @var RuleRepositoryInterface
     */
    private RuleRepositoryInterface $ruleRepository;

    /**
     * @var CouponGenerator
     */
    private CouponGenerator $couponGenerator;

    /**
     * @param RuleRepositoryInterface $ruleRepository
     * @param CouponGenerator $couponGenerator
     */
    public function __construct(RuleRepositoryInterface $ruleRepository, CouponGenerator $couponGenerator)
    {
        $this->ruleRepository = $ruleRepository;
        $this->couponGenerator = $couponGenerator;
    }

    /**
     * Generate a code from the rule.
     *
     * @param int $ruleId
     * @param string $prefix
     * @param int $length
     * @return string
     * @throws LocalizedException When the rule is missing, inactive or not set up for generated codes
     */
    public function issue(int $ruleId, string $prefix, int $length): string
    {
        try {
            $rule = $this->ruleRepository->getById($ruleId);
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(__('Cart price rule %1 does not exist.', $ruleId));
        }
        if (!$rule->getIsActive()) {
            throw new LocalizedException(__('Cart price rule "%1" is not active.', $rule->getName()));
        }
        if (!$rule->getUseAutoGeneration()) {
            throw new LocalizedException(
                __('Cart price rule "%1" needs "Use Auto Generation" ticked.', $rule->getName())
            );
        }
        $codes = $this->couponGenerator->generateCodes([
            'rule_id' => $ruleId,
            'qty' => 1,
            'length' => $length,
            'format' => 'alphanum',
            'prefix' => $prefix,
        ]);
        $code = (string) reset($codes);
        if ($code === '') {
            throw new LocalizedException(__('No discount code was generated for rule %1.', $ruleId));
        }
        return $code;
    }
}
