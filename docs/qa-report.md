# QA Report Tool

The QA report viewer is a development tool that aggregates the results of the project quality suite and exposes them over HTTP, next to the OpenAPI schema (`/api/doc.json`) and the problem types catalog (`/problems`).

This tool is only registered in the `dev` and `test` environments via `#[When(env: 'dev')]` and `#[When(env: 'test')]` on `QaReportController`. It is not loaded and not exposed in production. All generated artifacts live under `build/qa/`, which is ignored by Git and excluded from the production image.

## Generating the Report

Run the full QA suite with Castor:

```console
castor qa
```

By default, `castor qa` executes all checks even if an earlier tool fails, then exits with a non-zero status code when at least one tool fails:

1. PHP-CS-Fixer (`check --diff`)
2. PHPStan (`analyse`)
3. PHPArkitect (`check`)
4. Symfony linters (`lint:container`, `lint:yaml`, `lint:twig`) and Doctrine schema validation
5. PHPUnit with JUnit XML, Clover XML, and HTML coverage (`XDEBUG_MODE=coverage`)
6. Pact contract tests (`contract-consumer` and `contract-provider`) with JUnit XML outputs
7. Infection mutation testing with HTML and JSON summary outputs

You can skip coverage, Pact, or Infection when you need a faster feedback loop. Skipped tools are recorded in the report with a `skipped` status so they remain visible in the dashboard without failing the suite:

```console
castor qa --no-infection
castor qa --no-coverage --no-infection --no-pact
```

## Available URLs

Once the development stack is running (`castor start` or `docker compose up --wait`), open:

- `/qa`: HTML dashboard showing the latest run, KPIs (checks passed, duration, line coverage, Infection MSI), expandable command output, and a selector for the last 5 runs.
- `/qa.json`: JSON representation of the latest run and the 5-run history (`?run=<id>` returns a single run).
- `/qa/coverage/`: PHPUnit HTML code coverage report.
- `/qa/infection`: Infection HTML mutation testing report.

## Stored Artifacts and History

Each run writes the following files under `build/qa/`:

- `build/qa/report.json`: latest run summary and tool outputs.
- `build/qa/history.json`: rolling history of the 5 most recent runs.
- `build/qa/junit.xml`, `build/qa/pact-consumer-junit.xml`, `build/qa/pact-provider-junit.xml`, and `build/qa/clover.xml`: machine-readable PHPUnit, Pact, and coverage metrics.
- `build/qa/coverage/`: PHPUnit HTML coverage site.
- `build/qa/infection.html` and `build/qa/infection-summary.json`: Infection reports configured in `infection.json5`.
