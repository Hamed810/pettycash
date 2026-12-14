<?php

declare(strict_types=1);

namespace OCA\PettyCash\Command;

use OCA\PettyCash\Application\ResetSeed\ResetSeedResult;
use OCA\PettyCash\Application\ResetSeed\ResetSeedServiceInterface;
use OCA\PettyCash\Application\ResetSeed\Exception\ConcurrencyException;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;
use OCA\PettyCash\Application\ResetSeed\Exception\PreflightException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * T030 — `occ pettycash:seed`, create standardized development dataset.
 *
 * Creates exactly 20 unsubmitted draft IRR cost sheets with 5 expense
 * transactions each (100 total), all using IRR currency, all with zero
 * financial movements. Refuses to run if operational data already exists.
 *
 * Requires Nextcloud `debug` mode and `PETTYCASH_DEV_RESET_ALLOWED=1`.
 * No `--confirm` needed (non-destructive).
 */
#[AsCommand(
    name: 'pettycash:seed',
    description: 'Create standardized development seed dataset (dev/test only)'
)]
final class SeedCommand extends Command
{
    public function __construct(
        private readonly ResetSeedServiceInterface $resetSeedService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print creation plan without modifying data');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = $input->getOption('dry-run');

        $output->writeln('<fg=white;bg=blue> PettyCash Seed </>');

        try {
            $result = $this->resetSeedService->executeSeed($dryRun);

            if ($result->success) {
                $output->writeln('<fg=green>' . $result->message . '</>');

                if ($dryRun) {
                    $this->renderDryRun($output, $result);
                } else {
                    $this->renderExecutionSummary($output, $result);
                }

                return self::SUCCESS;
            }

            $output->writeln('<fg=red>' . $result->message . '</>');

            if ($result->errors !== []) {
                foreach ($result->errors as $error) {
                    $output->writeln('<fg=red>  ' . $error . '</>');
                }
            }

            return self::FAILURE;
        } catch (EnvironmentGateException $e) {
            $output->writeln('<fg=red>' . $e->getMessage() . '</>');
            $output->writeln('<fg=yellow>Enable \'debug\' in config.php and set PETTYCASH_DEV_RESET_ALLOWED=1.</fg=yellow>');

            return self::FAILURE;
        } catch (ConcurrencyException $e) {
            $output->writeln('<fg=red>' . $e->getMessage() . '</>');

            return self::FAILURE;
        } catch (PreflightException $e) {
            $output->writeln('<fg=red>' . $e->getMessage() . '</>');

            return self::FAILURE;
        } catch (\Throwable $e) {
            $output->writeln('<fg=red>Unexpected error: ' . $e->getMessage() . '</>');

            return self::FAILURE;
        }
    }

    private function renderDryRun(OutputInterface $output, ResetSeedResult $result): void
    {
        $output->writeln('<fg=white;bg=blue> Creation plan (dry run — no changes) </>');

        $output->writeln(sprintf('  %-40s %d', 'Cost sheets planned', $result->createdRows['pettycash_sheets'] ?? 0));
        $output->writeln(sprintf('  %-40s %d', 'Expense transactions planned', $result->createdRows['pettycash_transactions'] ?? 0));
        $output->writeln(sprintf('  %-40s %s', 'Currency', 'IRR'));
        $output->writeln(sprintf('  %-40s %s', 'Sheet status', 'OPEN'));
        $output->writeln(sprintf('  %-40s %s', 'Transaction status', 'DRAFT'));

        if ($result->warnings !== []) {
            $output->writeln('<fg=white;bg=blue> Warnings </>');
            foreach ($result->warnings as $warning) {
                $output->writeln('<fg=yellow>' . $warning . '</>');
            }
        }
    }

    private function renderExecutionSummary(OutputInterface $output, ResetSeedResult $result): void
    {
        $output->writeln('<fg=white;bg=blue> Creation summary </>');

        $output->writeln(sprintf('  %-40s %d', 'Cost sheets created', $result->createdRows['pettycash_sheets'] ?? 0));
        $output->writeln(sprintf('  %-40s %d', 'Expense transactions created', $result->createdRows['pettycash_transactions'] ?? 0));
        $output->writeln(sprintf('  %-40s %s', 'Currency', 'IRR'));
        $output->writeln(sprintf('  %-40s %s', 'Financial movements', '0'));
        $output->writeln(sprintf('  %-40s %s', 'Account balances', 'all zero'));

        if ($result->warnings !== []) {
            $output->writeln('<fg=white;bg=blue> Warnings </>');
            foreach ($result->warnings as $warning) {
                $output->writeln('<fg=yellow>' . $warning . '</>');
            }
        }

        $output->writeln('<fg=green>Seed completed. 20 OPEN draft IRR sheets with 100 DRAFT transactions, zero financial effects.</>');
    }
}
