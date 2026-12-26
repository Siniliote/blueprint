# Running Multiple Git Worktrees

You can run several copies of this project in parallel using git worktrees, for example to assign separate AI coding agents to independent tasks.

Each worktree gets its own Docker Compose project name, PostgreSQL database, Caddy volumes, and host ports. All worktrees share the `app-php-dev` Docker image, so starting a new worktree does not require rebuilding the image.

## Quick Start with Castor

Create a worktree for a branch, generate its isolated Docker configuration, start the containers, and prepare the test database:

```console
castor worktree:create feat/user-profile
```

By default, the worktree is created as a sibling directory (`../<repo>-<branch>`). Use `--path` to choose another location, `--base` to branch from a specific ref, or `--no-start` to create the worktree without starting containers.

List all worktrees with their Compose project name, assigned URLs, and container status:

```console
castor worktree:list
```

Stop the containers, delete the Docker volumes, and remove the git worktree when the task is finished:

```console
castor worktree:remove feat/user-profile
```

## Using Worktrees Created Outside Castor

If you create a worktree with `git worktree add` or through an agent tool, Castor detects the worktree automatically on the first `castor` command (`castor up`, `castor test`, `castor qa`, `castor sf`, etc.).

On first run inside a worktree, Castor creates two gitignored files:

- `.env.worktree`: sets a unique `COMPOSE_PROJECT_NAME`, allocates free host ports (`HTTP_PORT`, `HTTPS_PORT`, `HTTP3_PORT`) starting at `8100`/`8543`, and sets `COMPOSE_FILE` to include `compose.worktree.yaml`.
- `compose.worktree.yaml`: mounts the shared `.git` directory at the same absolute path inside the `php` container so `git` commands work inside the container.

If `.env.local` exists in the main working tree and not in the worktree, Castor copies it once during initialization.

To generate or regenerate these files without starting containers:

```console
castor worktree:init
castor worktree:init --force
```

## Running Docker Compose Directly

Castor injects `.env.worktree` automatically. To run `docker compose` directly in a worktree without Castor, pass both env files:

```console
docker compose --env-file .env --env-file .env.worktree up --detach --wait
```

## Cleanup

Always remove a worktree with `castor worktree:remove <branch-or-path>` (or run `castor down --volumes` inside the worktree before `git worktree remove`) so its PostgreSQL and Caddy volumes do not remain on disk.
