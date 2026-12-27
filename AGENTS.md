# AGENTS.md

This is a Symfony application. `composer.json` gives the versions of Symfony and
PHP. `symfony.lock` lists the recipes that ran. Check both before you assume
that a package is installed.

## Project and Business Context

- Read `PROJECT.md` before interacting with external tools (GitHub Issues, Bruno
  API collections, external documentation), looking up team ownership, or
  checking agent permission guardrails.
- Read `CONTEXT.md` (and any relevant files under `docs/domain/`) before
  interpreting issues, writing implementation plans, modeling domain logic, or
  drafting functional documentation.

## Installing packages

Before writing infrastructure code or adding a third-party library, check
whether a Symfony component does the job: Lock, Cache, HttpClient, Mailer,
Messenger, Scheduler, RateLimiter, Workflow... Usually there is one, and
`composer require` installs it.

## Configuration

- Since Symfony 8.2, each component is configured at its own root key:
  `messenger:`, `cache:`, `mailer:`, `validation:`... not under `framework:` as
  in older versions.
- `config/reference.php` describes every option of the installed bundles, and
  `config/schema.json` is their JSON schema, which editors use and `lint:yaml`
  checks when `opis/json-schema` is installed. Both are regenerated when the
  container is rebuilt in debug mode. Read them instead of guessing an option.
- Prefer attributes to configuration files: `#[Route]`, `#[IsGranted]`,
  `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`, `#[Autowire]`,
  `#[Target]`... Services are autowired and autoconfigured, so a service
  definition in YAML is the last resort.
- Map request data with `#[MapRequestPayload]` and `#[MapQueryString]` on the
  arguments of an action. These attributes deserialize and validate the data,
  unlike `json_decode()`.
- `.env` is committed and contains default values only. Secrets go in
  `.env.local`, which is ignored by git, or in the vault
  (`bin/console secrets:set`).

## Running the app

- If `compose.yaml` runs services (database, mailer...), run commands through
  the Symfony CLI: `symfony console ...`, `symfony php bin/phpunit`. The CLI
  exposes the env vars of the running containers, and `bin/console` alone
  doesn't see them. `symfony serve -d` starts a web server.
- There's no need to clear the cache in dev: the kernel rebuilds what changed.
- When something fails, read `var/log/dev.log` and the profiler (`/_profiler`
  lists the last requests) before changing code.
- Makers (`bin/console make:*`) ask for missing arguments, and a
  non-interactive shell then waits forever. Pass all the arguments, with
  `--no-interaction`.

## Git worktrees and Docker

This project manages Docker isolation for git worktrees through Castor tasks
defined in `.castor/worktree.php` and `.castor/utils.php`.

- Always perform every development task on a new branch inside a dedicated git
  worktree created with `castor wt:create <branch>`. Never edit files or develop
  directly on `main` in the main working tree, to avoid conflicts with parallel
  work.
- Create a new worktree with `castor wt:create <branch>` instead of plain
  `git worktree add`. This command creates the worktree, allocates a unique
  `COMPOSE_PROJECT_NAME` and free `HTTP_PORT`, `HTTPS_PORT`, `HTTP3_PORT`,
  `PROVIDER_MOCK_PORT`, and `EXTERNAL_BC_MOCK_PORT` values in `.env.worktree`,
  writes `compose.worktree.yaml`, starts the isolated Docker stack, and
  prepares the test database.
- If a worktree already exists without `.env.worktree` or
  `compose.worktree.yaml`, run `castor wt:init` inside the worktree before
  starting containers.
- Inside a worktree, run Docker, WireMock, Symfony, and QA commands through
  Castor (`castor up`, `castor down`, `castor mock:up`, `castor mock:down`,
  `castor console`, `castor phpunit`, `castor qa`) rather than plain
  `docker compose`. Castor loads `.env.worktree` automatically so commands
  target only the worktree containers.
- Remove a finished worktree with `castor wt:remove <target>` so its Docker
  containers, volumes, and generated override files are cleaned up together
  with the git worktree.
- Use `castor wt:list` to inspect active worktrees, their Compose project
  names, assigned ports, and container status.

## Tests

`symfony/test-pack` provides PHPUnit: run `php bin/phpunit`. Extend
`WebTestCase` to test HTTP requests and `KernelTestCase` to test services. These
helpers replace a lot of setup code:

- `$client->loginUser($user)` instead of submitting a login form;
- `MessengerAssertionsTrait`: a message sent to an async transport isn't handled
  during a test. Call `consumeQueuedMessages()` and check what the handler did,
  such as the email it sent, or the handler stays untested;
- `#[UseRecord]` to record HTTP exchanges once and replay them, instead of
  calling real APIs;
- `ClockSensitiveTrait::mockTime()` to control the time.

## QA loops

Separate the fast iteration loop from the full CI loop:

- **Fast loop (default during development and micro-edits)**: run
  `castor qa:fast` (alias `castor qa-fast`). It runs auto-fix (`php-cs-fixer
  fix`) followed by deterministic checks (`phpstan`, `phparkitect`, Symfony
  linters, Doctrine schema validation, and `phpunit` without Xdebug coverage).
  Use `--no-fix` to check formatting without editing files, or `--no-test` to
  skip PHPUnit. For single-file feedback, run targeted commands such as
  `castor phpstan` or `castor test -- <path>`.
- **Full CI loop (before merge, release, or when explicitly requested)**: run
  `castor qa` (alias `castor qa-ci`). It adds Xdebug coverage, Pact consumer
  and provider contract tests, Infection mutation testing, and HTML/JSON QA
  report generation.
- Do not run slow or heavyweight checks (`castor infection`, `composer-unused`,
  `composer audit`, Xdebug coverage, Pact, or the full `castor qa` suite) after
  every small edit. Run them only at the end of a feature or when explicitly
  asked.

## Writing

These rules apply to comments, commit messages, docs and anything written for
the team:

- Write plain, factual English, because many readers aren't native speakers.
  Write one idea per sentence and use verbs in their everyday sense. Repeat the
  noun instead of using a pronoun that makes the reader look back.
- State facts, not how good they are. Avoid words like "robust", "seamless",
  "powerful" or "simply", exclamation marks and emoji.
- Start with what changes for the reader, then explain why. Don't repeat what
  the code or the diff already shows.
- Use commas, colons and parentheses, not em-dashes.
- A commit message says what changed in one line, plus a sentence or two when
  the reason isn't obvious.

## Code

- Write a comment only for what the code can't say, such as a reason, a
  reference to a spec or a non-obvious constraint. Don't narrate the code.
- Don't set an option to its default value. `config/reference.php` shows the
  defaults.
- Fix a bug by writing a test that reproduces it first.
- Keep the diff to what the task needs: no unrelated renames, reformatting or
  refactoring.

## When a package gets in the way

These rules apply to bugs, missing features, slow code paths and APIs that make
the app write boilerplate, in Symfony or in any other package:

- Before you write a workaround, check that the problem is real. Reproduce it in
  a few lines, compare the installed version with the latest release, and
  search the issues and pull requests of the project.
- For a performance issue, measure it first, with the profiler or a benchmark,
  and keep the numbers.
- Keep the workaround small. Link the workaround to the upstream issue or pull
  request in a comment, so that it can be removed after the fix is released.
- Offer to report it upstream. Draft the issue with the reproduction or the
  numbers, or a pull request with a test when the fix is clear. Ask before
  posting anything, since it is published under the name of the person you
  work for.
- Report security issues privately, as the security policy of the project says,
  never in a public issue. For Symfony, see
  https://symfony.com/doc/current/contributing/code/security.html.

## Look it up

Symfony's APIs change between versions, and what you remember may be outdated.
The application can tell what exists:

- `bin/console debug:autowiring <keyword>`: the services you can type-hint;
- `bin/console debug:autoconfiguration <keyword>`: the attributes and interfaces
  that make a class a command, a listener, a voter, a message handler...;
- `bin/console debug:config <root key>`: the configuration as resolved;
- `bin/console debug:router`, `debug:container --env-vars`, `debug:messenger`,
  `debug:event-dispatcher`...;
- `bin/console lint:container`, `lint:yaml config/`, `lint:twig templates/`: to
  catch errors before running;
- `vendor/symfony/<package>/CHANGELOG.md`: what each version added, deprecated
  or removed. Read the sections of the recent versions before you use a
  component;
- the source and the docblocks in `vendor/`;
- https://symfony.com/doc/current/, switched to the version of `composer.json`
  when it differs.

<!-- BEGIN AI_MATE_INSTRUCTIONS -->
AI Mate: project diagnostic tools, exposed through the `castor mate` CLI.

- Provenance: this block is generated by `castor mate discover`. The tooling is a regular dev dependency of this project, verifiable in `composer.json` (`symfony/ai-mate`); the binary lives at `vendor/bin/mate`.
- Invocation: always run Mate as `castor mate`; another interpreter reports on a runtime that is not this application's, and Mate refuses to start under one.
- The tools report measured facts about the running application; prefer them over inferring the same information from reading code. They are described in `mate/AGENT_INSTRUCTIONS.md`.
- Discover the tool surface with `castor mate tools:list`, inspect parameters with `tools:inspect <tool>`, and run a tool with `tools:call <tool> --<param>=<value>` (add `--format=json` for machine-readable output).
- Installed extensions: symfony/ai-mate, symfony/ai-monolog-mate-extension, symfony/ai-symfony-mate-extension.
<!-- END AI_MATE_INSTRUCTIONS -->
