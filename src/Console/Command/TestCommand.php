<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use MeetMage\AbandonedCart\Model\CartStore;
use MeetMage\AbandonedCart\Model\Config;
use MeetMage\AbandonedCart\Model\Sender;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento meetmage:abandoned-cart:test --quote=ID --email=you@example.com [--step=1]
 *
 * Sends one reminder for any cart to any address, without changing the cart's sequence.
 */
class TestCommand extends Command
{
    /**
     * @var Sender
     */
    private Sender $sender;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var CartStore
     */
    private CartStore $store;

    /**
     * @var CartRepositoryInterface
     */
    private CartRepositoryInterface $cartRepository;

    /**
     * @var State
     */
    private State $state;

    /**
     * @param Sender $sender
     * @param Config $config
     * @param CartStore $store
     * @param CartRepositoryInterface $cartRepository
     * @param State $state
     * @param string|null $name
     */
    public function __construct(
        Sender $sender,
        Config $config,
        CartStore $store,
        CartRepositoryInterface $cartRepository,
        State $state,
        ?string $name = null
    ) {
        $this->sender = $sender;
        $this->config = $config;
        $this->store = $store;
        $this->cartRepository = $cartRepository;
        $this->state = $state;
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('meetmage:abandoned-cart:test')
            ->setDescription('Send a test reminder for a cart to any address (the cart\'s own sequence is not changed)')
            ->addOption('quote', null, InputOption::VALUE_REQUIRED, 'Cart (quote) ID')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Send to this address')
            ->addOption('step', null, InputOption::VALUE_REQUIRED, 'Which email to send: 1, 2 or 3', '1');
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->state->setAreaCode(Area::AREA_CRONTAB);
        } catch (LocalizedException $e) {
            unset($e);
        }
        $quoteId = (int) $input->getOption('quote');
        $email = trim((string) $input->getOption('email'));
        $number = (int) $input->getOption('step');
        if ($quoteId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $output->writeln('<error>Give --quote=<cart id> and a valid --email.</error>');
            return Command::INVALID;
        }
        try {
            /** @var Quote $quote */
            $quote = $this->cartRepository->get($quoteId);
        } catch (\Exception $e) {
            $output->writeln('<error>Cart ' . $quoteId . ' not found.</error>');
            return Command::FAILURE;
        }
        $step = null;
        foreach ($this->config->getSteps((int) $quote->getStoreId()) as $candidate) {
            if ($candidate->getNumber() === $number) {
                $step = $candidate;
            }
        }
        if ($step === null) {
            $output->writeln(sprintf('<error>Email %d is not enabled for this cart\'s store view.</error>', $number));
            return Command::FAILURE;
        }
        $tracking = $this->store->getByQuoteId($quoteId);
        // A cart without reminders yet gets a link that leads nowhere, so the test can't alter it
        $token = $tracking ? (string) $tracking['token'] : str_repeat('0', 40);
        $coupon = $tracking && $tracking['coupon_code'] ? (string) $tracking['coupon_code'] : null;
        if ($step->withCoupon() && $coupon === null) {
            $coupon = 'TEST-CODE';
        }
        try {
            $name = trim($quote->getCustomerFirstname() . ' ' . $quote->getCustomerLastname());
            $this->sender->send($quote, $step, $email, $name, $token, $coupon);
        } catch (\Throwable $e) {
            $output->writeln('<error>Not sent: ' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $output->writeln(sprintf('<info>Sent email %d for cart %d to %s.</info>', $number, $quoteId, $email));
        return Command::SUCCESS;
    }
}
