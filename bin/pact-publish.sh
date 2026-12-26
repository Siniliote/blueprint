#!/usr/bin/env bash
set -euo pipefail

# Publish generated Pact contract files from build/pacts/ to a Pact Broker using pactfoundation/pact-cli.
#
# Required environment variables:
#   PACT_BROKER_BASE_URL   Base URL of the Pact Broker (e.g. https://pact-broker.example.com)
#   PACT_BROKER_TOKEN      Bearer token for Pact Broker authentication
#
# Optional environment variables:
#   PACT_CONSUMER_VERSION  Version tag for the consumer (default: current git short SHA)
#   PACT_CONSUMER_BRANCH   Branch name for the consumer (default: current git branch)
#   PACTS_DIR              Directory containing *.json pact files (default: <repo>/build/pacts)

if [[ -z "${PACT_BROKER_BASE_URL:-}" ]]; then
    echo "Error: PACT_BROKER_BASE_URL is required." >&2
    exit 1
fi

if [[ -z "${PACT_BROKER_TOKEN:-}" ]]; then
    echo "Error: PACT_BROKER_TOKEN is required." >&2
    exit 1
fi

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
project_root="$(cd "${script_dir}/.." && pwd)"
pacts_dir="${PACTS_DIR:-${project_root}/build/pacts}"

if [[ ! -d "${pacts_dir}" ]] || ! compgen -G "${pacts_dir}/*.json" >/dev/null; then
    echo "Error: no pact JSON files found in '${pacts_dir}'. Run consumer contract tests first." >&2
    exit 1
fi

consumer_version="${PACT_CONSUMER_VERSION:-$(git -C "${project_root}" rev-parse --short HEAD 2>/dev/null || echo "local-dev")}"
consumer_branch="${PACT_CONSUMER_BRANCH:-$(git -C "${project_root}" rev-parse --abbrev-ref HEAD 2>/dev/null || echo "main")}"

echo "Publishing pacts from '${pacts_dir}' to '${PACT_BROKER_BASE_URL}' (version=${consumer_version}, branch=${consumer_branch})..."

docker run --rm \
    -v "${pacts_dir}:/pacts:ro" \
    -e PACT_BROKER_BASE_URL="${PACT_BROKER_BASE_URL}" \
    -e PACT_BROKER_TOKEN="${PACT_BROKER_TOKEN}" \
    pactfoundation/pact-cli:latest \
    pact-broker publish /pacts \
    --consumer-app-version "${consumer_version}" \
    --branch "${consumer_branch}"
