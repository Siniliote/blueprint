#!/usr/bin/env php
<?php

declare(strict_types=1);

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\SingleCommandApplication;
use Symfony\Component\Dotenv\Dotenv;

require_once dirname(__DIR__).'/vendor/autoload.php';

(new SingleCommandApplication())
    ->setName('clone-test-databases')
    ->setDescription('Clone the PostgreSQL template test database for ParaTest workers.')
    ->addArgument('processes', InputArgument::REQUIRED, 'Number of ParaTest worker databases to clone (1-32).')
    ->setCode(static function (InputInterface $input, OutputInterface $output): int {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        $rawProcesses = $input->getArgument('processes');
        if (!is_string($rawProcesses) || 1 !== preg_match('/^[1-9][0-9]?$/', $rawProcesses)) {
            $errorOutput->writeln('Error: invalid processes argument (expected integer between 1 and 32).');

            return Command::INVALID;
        }

        $processes = (int) $rawProcesses;
        if ($processes < 1 || $processes > 32) {
            $errorOutput->writeln(sprintf('Error: invalid processes value "%d" (expected integer between 1 and 32).', $processes));

            return Command::INVALID;
        }

        $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
        $envPath = dirname(__DIR__).'/.env';
        if (is_file($envPath) || is_file($envPath.'.dist') || is_file($envPath.'.local.php')) {
            (new Dotenv())->bootEnv($envPath, 'test');
        }

        $databaseUrl = $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? null;
        if (!is_string($databaseUrl) || '' === $databaseUrl) {
            $errorOutput->writeln('Error: DATABASE_URL is not configured.');

            return Command::FAILURE;
        }

        $parts = parse_url($databaseUrl);
        if (false === $parts) {
            $errorOutput->writeln('Error: DATABASE_URL is malformed.');

            return Command::FAILURE;
        }

        $scheme = $parts['scheme'] ?? null;
        if (null === $scheme || !in_array(strtolower($scheme), ['postgresql', 'postgres'], true)) {
            $errorOutput->writeln('Error: DATABASE_URL must use the postgresql or postgres scheme.');

            return Command::FAILURE;
        }

        $host = $parts['host'] ?? null;
        if (null === $host || '' === $host || 1 === preg_match('/[\s;]/', $host)) {
            $errorOutput->writeln('Error: DATABASE_URL is missing a valid PostgreSQL host.');

            return Command::FAILURE;
        }

        $port = $parts['port'] ?? 5432;
        if ($port < 1) {
            $errorOutput->writeln('Error: DATABASE_URL contains an invalid PostgreSQL port.');

            return Command::FAILURE;
        }

        $user = isset($parts['user']) ? rawurldecode($parts['user']) : null;
        $pass = isset($parts['pass']) ? rawurldecode($parts['pass']) : null;

        $rawPath = $parts['path'] ?? '';
        $dbname = rawurldecode(ltrim($rawPath, '/'));
        if ('' === $dbname) {
            $errorOutput->writeln('Error: DATABASE_URL is missing the database name.');

            return Command::FAILURE;
        }

        $isValidIdentifier = static fn (string $identifier): bool => 1 === preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $identifier)
            && strlen($identifier) <= 63;

        if (!$isValidIdentifier($dbname)) {
            $errorOutput->writeln('Error: DATABASE_URL contains an invalid PostgreSQL database identifier.');

            return Command::FAILURE;
        }

        $templateDb = $dbname.'_test';
        if (!$isValidIdentifier($templateDb)) {
            $errorOutput->writeln('Error: derived template database identifier is invalid.');

            return Command::FAILURE;
        }

        $targetDatabases = [];
        for ($i = 1; $i <= $processes; ++$i) {
            $targetDb = sprintf('%s_test%d', $dbname, $i);
            if (!$isValidIdentifier($targetDb)) {
                $errorOutput->writeln('Error: derived worker database identifier is invalid.');

                return Command::FAILURE;
            }
            $targetDatabases[] = $targetDb;
        }

        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=postgres', $host, $port);
        $currentAction = sprintf('connecting to PostgreSQL server %s:%d', $host, $port);

        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);

            $terminateStatement = $pdo->prepare(
                'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = :db AND pid <> pg_backend_pid()',
            );

            $databasesToTerminate = [$templateDb, ...$targetDatabases];
            foreach ($databasesToTerminate as $databaseName) {
                $currentAction = sprintf('terminating active connections on database "%s"', $databaseName);
                $terminateStatement->execute(['db' => $databaseName]);
                $terminateStatement->closeCursor();
            }

            foreach ($targetDatabases as $targetDb) {
                $currentAction = sprintf('dropping database "%s"', $targetDb);
                $pdo->exec(sprintf('DROP DATABASE IF EXISTS "%s"', $targetDb));

                $currentAction = sprintf('creating database "%s" from template "%s"', $targetDb, $templateDb);
                $pdo->exec(sprintf('CREATE DATABASE "%s" TEMPLATE "%s"', $targetDb, $templateDb));
            }
        } catch (PDOException $exception) {
            $sqlState = $exception->errorInfo[0] ?? null;
            $code = is_string($sqlState) && '' !== $sqlState ? $sqlState : (string) $exception->getCode();
            $errorOutput->writeln(sprintf('Error: PostgreSQL operation failed while %s (SQLSTATE %s).', $currentAction, $code));

            return Command::FAILURE;
        }

        $firstTarget = sprintf('%s_test1', $dbname);
        $lastTarget = sprintf('%s_test%d', $dbname, $processes);
        $rangeLabel = 1 === $processes
            ? $firstTarget
            : sprintf('%s..%s', $firstTarget, $lastTarget);

        $output->writeln(sprintf(
            'Cloned %d test %s from "%s" (%s).',
            $processes,
            1 === $processes ? 'database' : 'databases',
            $templateDb,
            $rangeLabel,
        ));

        return Command::SUCCESS;
    })
    ->run();
