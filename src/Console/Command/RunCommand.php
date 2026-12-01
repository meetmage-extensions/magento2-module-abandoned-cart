<?php
declare(strict_types=1);

namespace MeetMage\AbandonedCart\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use MeetMage\AbandonedCart\Model\Processor;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento meetmage:abandoned-cart:run [--dry-run]
 */
class RunCommand extends Command
{
    private const OPTION_DRY_RUN = 'dry-run';

    /**
     * @var Processor
     */
    private Processor $processor;

    /**
     * @var State
     */
    private State $state;

    /**
     * @param Processor $processor
     * @param State $state
     * @param string|null $name
     */
    public function __construct(Processor $processor, State $state, ?string $name = null)
    {
        $this->processor = $processor;
        $this->state = $state;
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('meetmage:abandoned-cart:run')
            ->setDescription('Send the abandoned cart reminders that are due now (cron does this every 15 minutes)')
            ->addOption(self::OPTION_DRY_RUN, null, InputOption::VALUE_NONE, 'List what would be sent, send nothing');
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
            // Area already set
            unset($e);
        }
        $dryRun = (bool) $input->getOption(self::OPTION_DRY_RUN);
        $result = $this->processor->run($dryRun, function (string $line) use ($output): void {
            $output->writeln('  ' . $line);
        });
        $output->writeln(sprintf(
            '<info>%s: %d carts checked, %d %s, %d failed, %d skipped.</info>',
            $dryRun ? 'Dry run' : 'Done',
            $result['checked'],
            $result['sent'],
            $dryRun ? 'due' : 'sent',
            $result['failed'],
            $result['skipped']
        ));
        return $result['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
