<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use MeetMage\AbandonedCart\Model\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    public function testIsEnabledReadsStoreScopedFlag(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with(Config::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, 3)
            ->willReturn(true);

        $this->assertTrue((new Config($scopeConfig))->isEnabled(3));
    }

    public function testStepsKeepOrderAndSkipDisabledOnes(): void
    {
        $config = $this->config([
            'email_1' => ['enabled' => true, 'delay_hours' => '1', 'subject' => 'One', 'coupon' => false],
            'email_2' => ['enabled' => false, 'delay_hours' => '24', 'subject' => 'Two', 'coupon' => false],
            'email_3' => ['enabled' => true, 'delay_hours' => '72', 'subject' => 'Three', 'coupon' => true],
        ]);
        $steps = $config->getSteps();

        $this->assertSame([1, 3], array_map(fn ($s) => $s->getNumber(), $steps));
        $this->assertSame('Three', $steps[1]->getSubject());
        $this->assertTrue($steps[1]->withCoupon());
        $this->assertSame('meetmage_abandonedcart_email_3_template', $steps[1]->getTemplateId());
    }

    public function testStepWithDelayNotAfterThePreviousIsSkipped(): void
    {
        $config = $this->config([
            'email_1' => ['enabled' => true, 'delay_hours' => '24', 'subject' => 'One', 'coupon' => false],
            'email_2' => ['enabled' => true, 'delay_hours' => '12', 'subject' => 'Two', 'coupon' => false],
            'email_3' => ['enabled' => true, 'delay_hours' => '48', 'subject' => 'Three', 'coupon' => false],
        ]);

        $this->assertSame([1, 3], array_map(fn ($s) => $s->getNumber(), $config->getSteps()));
    }

    public function testCouponPrefixIsCleanedAndUpperCased(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            [Config::XML_PATH_COUPON_PREFIX, ScopeInterface::SCOPE_STORE, null, 'back <b>-'],
        ]);

        $this->assertSame('BACKB-', (new Config($scopeConfig))->getCouponPrefix());
    }

    public function testMaxAgeFallsBackToSevenDays(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('0');

        $this->assertSame(7, (new Config($scopeConfig))->getMaxAgeDays());
    }

    /**
     * @param array<string,array<string,mixed>> $groups
     */
    private function config(array $groups): Config
    {
        $values = [];
        $flags = [];
        foreach ($groups as $group => $fields) {
            foreach ($fields as $field => $value) {
                $path = 'meetmage_abandonedcart/' . $group . '/' . $field;
                if (is_bool($value)) {
                    $flags[] = [$path, ScopeInterface::SCOPE_STORE, null, $value];
                } else {
                    $values[] = [$path, ScopeInterface::SCOPE_STORE, null, $value];
                }
            }
        }
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnMap($flags);
        $scopeConfig->method('getValue')->willReturnMap($values);
        return new Config($scopeConfig);
    }
}
