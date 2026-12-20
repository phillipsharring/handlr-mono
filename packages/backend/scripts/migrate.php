<?php

/**
 * Database Migration CLI Script
 *
 * Runs database migrations using MigrationRunner. Migrations live in
 * `{app_root}/migrations/` (plus any provider migration paths) and are tracked
 * in a `migrations` table. They only go forward: there's no rollback.
 *
 * ## Usage
 *
 * ```bash
 * # Run all pending migrations
 * php scripts/migrate.php up
 *
 * # Drop every table and run every migration (development only)
 * php scripts/migrate.php fresh
 * ```
 *
 * ## Creating Migrations
 *
 * Use the make script to generate migration files:
 * ```bash
 * php scripts/make.php migration create_users_table
 * ```
 *
 * @see \Handlr\Database\Migrations\MigrationRunner
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Handlr\Database\DatabaseException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Handlr\Config\ConfigLoader;
use Handlr\Core\Container\Container;
use Handlr\Core\ServiceProviderRegistry;
use Handlr\Database\Db;
use Handlr\Database\DbInterface;
use Handlr\Database\Migrations\MigrationRunner;

/**
 * Symfony Console command for running database migrations.
 */
class MigrateCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('migrate')
            ->setDescription('Run database migrations.')
            ->addArgument('action', InputArgument::REQUIRED, 'Action to perform: up, fresh, help');
    }

    /**
     * @throws DatabaseException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $action = $input->getArgument('action');

        if (!in_array($action, ['up', 'fresh', 'help'], true)) {
            return $this->displayHelp($output, true);
        }

        if ($action === 'help') {
            return $this->displayHelp($output, false);
        }

        // Prefer the app's bootstrap (loads .env + config consistently for web + CLI):
        // handlrApp() returns an Application (0.24+); the older handlr_app()
        // returns an array and is still read until 0.25.
        if (function_exists('handlrApp')) {
            $container = handlrApp()->container;
        } elseif (function_exists('handlr_app')) {
            /** @var Container $container */
            $container = handlr_app()['container'];
        } else {
            $container = new Container();

            $appPath = defined('HANDLR_APP_APP_PATH')
                ? (string)constant('HANDLR_APP_APP_PATH')
                : null;
            $appRoot = defined('HANDLR_APP_ROOT')
                ? (string)constant('HANDLR_APP_ROOT')
                : (string)getcwd();
            $configPath = $appPath
                ? ($appPath . '/config.php')
                : ($appRoot . '/app/config.php');

            (new ConfigLoader())->load($configPath, $container);
        }

        $db = $container->get(DbInterface::class);

        $appRoot = defined('HANDLR_APP_ROOT')
            ? (string)constant('HANDLR_APP_ROOT')
            : (string)getcwd();

        // Always include the app's own migrations directory, then layer in any
        // migration paths declared by registered service providers. The runner
        // sorts merged filenames so timestamp-prefixed migrations interleave
        // correctly across providers.
        $migrationPaths = [$appRoot . '/migrations'];
        if ($container->has(ServiceProviderRegistry::class)) {
            /** @var ServiceProviderRegistry $registry */
            $registry = $container->get(ServiceProviderRegistry::class);
            foreach ($registry->migrationPaths() as $path) {
                $migrationPaths[] = $path;
            }
        }

        $runner = new MigrationRunner($db, $migrationPaths);

        match ($action) {
            'up'    => $runner->migrate(),
            'fresh' => $runner->fresh(),
        };

        return Command::SUCCESS;
    }

    private function displayHelp(OutputInterface $output, bool $invalid): int
    {
        if ($invalid) {
            $output->writeln("<error>Invalid options provided.</error>");
        }

        $output->writeln(<<<HELP

Migration script
----------------

Usage:
php scripts/migrate.php [action]

Arguments:
  action   up (run pending migrations), fresh (drop every table, run them all), help

Migrations only go forward; there's no rollback. To change a shipped schema,
write a new migration.

Examples:
  php scripts/migrate.php up
  php scripts/migrate.php fresh

HELP);
        return Command::INVALID;
    }
}

$app = new Application();
$app->addCommand(new MigrateCommand());
$app->setDefaultCommand('migrate', true);

try {
    $app->run();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(Command::FAILURE);
}
