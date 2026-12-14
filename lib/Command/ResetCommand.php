<?php

declare(strict_types=1);

namespace OCA\PettyCash\Command;

use OCA\PettyCash\Application\ResetSeed\Exception\ConcurrencyException;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;
use OCA\PettyCash\Application\ResetSeed\Exception\PreflightException;
use OCA\PettyCash\Application\ResetSeed\ResetSeedResult;
use OCA\PettyCash\Application\ResetSeed\ResetSeedServiceInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * T022 — `occ pettycash:reset`, destructive operational reset command.
 *
 * Removes all PettyCash operational data across all users and workflow states,
 * zeros financial account balances, and preserves users, roles, reference data
 * and financial account definitions.
 *
 * Requires Nextcloud `debug` mode and `PETTYCASH_DEV_RESET_ALLOWED=1`.
 * Requires explicit `--confirm` for destructive execution.
 */
#[AsCommand(
    name: 'pettycash:reset',
    description: 'Reset all PettyCash operational data and zero financial balances (dev/test only)'
)]
final class ResetCommand extends Command
{
    public function __construct(
        private readonly ResetSeedServiceInterface $resetSeedService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print deletion inventory without modifying data')
            ->addOption('confirm', 'y', InputOption::VALUE_NONE, 'Explicit confirmation for destructive execution');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = $input->getOption('dry-run');
        $confirm = $input->getOption('confirm');

        $output->writeln('<fg=white;bg=blue> PettyCash Reset </>');

        try {
            $result = $this->resetSeedService->executeReset($dryRun, $confirm);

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
        $output->writeln('<fg=white;bg=blue> Deletion inventory (dry run — no changes) </>');

        foreach ($result->deletedRows as $table => $count) {
            $output->writeln(sprintf('  %-40s %d rows', $table, $count));
        }

        if ($result->warnings !== []) {
            $output->writeln('<fg=white;bg=blue> Warnings </>');
            foreach ($result->warnings as $warning) {
                $output->writeln('<fg=yellow>' . $warning . '</>');
            }
        }
    }

    private function renderExecutionSummary(OutputInterface $output, ResetSeedResult $result): void
    {
        $output->writeln('<fg=white;bg=blue> Deletion summary </>');

        foreach ($result->deletedRows as $table => $count) {
            $output->writeln(sprintf('  %-40s %d rows', $table, $count));
        }

        if ($result->warnings !== []) {
            $output->writeln('<fg=white;bg=blue> Warnings </>');
            foreach ($result->warnings as $warning) {
                $output->writeln('<fg=yellow>' . $warning . '</>');
            }
        }

        $output->writeln('<fg=green>Reset completed. All operational tables cleared, all financial balances zeroed.</>');
    }
}
