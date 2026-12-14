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
use Throwable;

/**
 * T033 — `occ pettycash:reset-seed`, combined reset-and-seed command.
 *
 * Performs a full reset followed by a standardized seed under a single shared
 * exclusive lock. A failed or incomplete reset never proceeds to seeding.
 *
 * Requires Nextcloud debug mode and PETTYCASH_DEV_RESET_ALLOWED=1.
 * Requires explicit --confirm for destructive execution.
 */
#[AsCommand(
    name: 'pettycash:reset-seed',
    description: 'Reset all PettyCash operational data and seed a standardized development dataset (dev/test only)'
)]
final class ResetSeedCommand extends Command
{
    public function __construct(
        private readonly ResetSeedServiceInterface $resetSeedService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print deletion and creation inventory without modifying data')
            ->addOption('confirm', 'y', InputOption::VALUE_NONE, 'Explicit confirmation for destructive execution');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = $input->getOption('dry-run');
        $confirm = $input->getOption('confirm');

        $output->writeln('<fg=white;bg=blue> PettyCash Reset-and-Seed </>');

        try {
            $result = $this->resetSeedService->executeResetSeed($dryRun, $confirm);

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
        } catch (Throwable $e) {
            $output->writeln('<fg=red>Unexpected error: ' . $e->getMessage() . '</>');

            return self::FAILURE;
        }
    }

    private function renderDryRun(OutputInterface $output, ResetSeedResult $result): void
    {
        $output->writeln('<fg=white;bg=blue> Reset-and-Seed plan (dry run — no changes) </>');

        foreach ($result->deletedRows as $table => $count) {
            $output->writeln(sprintf('  %-40s %d rows to delete', $table, $count));
        }

        foreach ($result->createdRows as $table => $count) {
            $output->writeln(sprintf('  %-40s %d rows to create', $table, $count));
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
        $output->writeln('<fg=white;bg=blue> Reset-and-Seed summary </>');

        foreach ($result->deletedRows as $table => $count) {
            $output->writeln(sprintf('  %-40s %d rows deleted', $table, $count));
        }

        foreach ($result->createdRows as $table => $count) {
            $output->writeln(sprintf('  %-40s %d rows created', $table, $count));
        }

        if ($result->warnings !== []) {
            $output->writeln('<fg=white;bg=blue> Warnings </>');
            foreach ($result->warnings as $warning) {
                $output->writeln('<fg=yellow>' . $warning . '</>');
            }
        }

        $output->writeln('<fg=green>Reset-and-seed completed. All operational data removed, 20 OPEN draft IRR sheets with 100 DRAFT expense transactions created, zero financial movements.</>');
    }
}
