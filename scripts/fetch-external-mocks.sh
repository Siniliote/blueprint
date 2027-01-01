#!/usr/bin/env bash
set -euo pipefail

# Fetch WireMock provider mappings from a remote Bounded Context into mocks/consumers/<bc-name>/.
#
# Supported sources:
#   --image <registry/repo:tag>   Extract /home/wiremock/{mappings,__files} from a built mocks/Dockerfile image.
#   --git <repo-url> [--ref <ref>] Shallow-clone a remote BC repository and copy mocks/provider/.
#
# Examples:
#   ./scripts/fetch-external-mocks.sh billing --image ghcr.io/acme/billing-bc-mock:latest
#   ./scripts/fetch-external-mocks.sh billing --git git@github.com:acme/billing-bc.git --ref main

usage() {
    cat <<'EOF'
Usage:
  fetch-external-mocks.sh <bc-name> --image <docker-image>
  fetch-external-mocks.sh <bc-name> --git <git-url> [--ref <branch-or-tag>]

Options:
  --image <image>   Docker image built from the remote BC's mocks/Dockerfile
  --git <url>       Git repository URL containing mocks/provider/
  --ref <ref>       Git branch, tag, or commit (default: main)
  -h, --help        Show this help message
EOF
}

if [[ $# -lt 1 ]] || [[ "$1" == "-h" ]] || [[ "$1" == "--help" ]]; then
    usage
    exit 0
fi

bc_name="$1"
shift

source_type=""
source_value=""
git_ref="main"

while [[ $# -gt 0 ]]; do
    case "$1" in
        --image)
            source_type="image"
            source_value="${2:-}"
            shift 2
            ;;
        --git)
            source_type="git"
            source_value="${2:-}"
            shift 2
            ;;
        --ref)
            git_ref="${2:-}"
            shift 2
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            echo "Error: unknown argument '$1'" >&2
            usage >&2
            exit 1
            ;;
    esac
done

if [[ -z "$source_type" ]] || [[ -z "$source_value" ]]; then
    echo "Error: you must provide either --image <image> or --git <url>." >&2
    usage >&2
    exit 1
fi

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
project_root="$(cd "${script_dir}/.." && pwd)"
target_dir="${project_root}/mocks/consumers/${bc_name}"

mkdir -p "${target_dir}/mappings" "${target_dir}/__files"

if [[ "$source_type" == "image" ]]; then
    echo "Pulling mock image '${source_value}'..."
    docker pull "${source_value}"

    container_id="$(docker create "${source_value}")"
    trap 'docker rm -f "${container_id}" >/dev/null 2>&1 || true' EXIT

    rm -rf "${target_dir}/mappings" "${target_dir}/__files"
    mkdir -p "${target_dir}/mappings" "${target_dir}/__files"

    docker cp "${container_id}:/home/wiremock/mappings/." "${target_dir}/mappings/" 2>/dev/null || true
    docker cp "${container_id}:/home/wiremock/__files/." "${target_dir}/__files/" 2>/dev/null || true

    echo "Extracted WireMock mappings from '${source_value}' into '${target_dir}'."
elif [[ "$source_type" == "git" ]]; then
    tmp_dir="$(mktemp -d)"
    trap 'rm -rf "${tmp_dir}"' EXIT

    echo "Cloning '${source_value}' (ref: ${git_ref})..."
    git clone --depth 1 --branch "${git_ref}" --filter=blob:none --sparse "${source_value}" "${tmp_dir}"
    git -C "${tmp_dir}" sparse-checkout set mocks/provider

    if [[ ! -d "${tmp_dir}/mocks/provider" ]]; then
        echo "Error: 'mocks/provider' not found in '${source_value}' (ref: ${git_ref})." >&2
        exit 1
    fi

    rm -rf "${target_dir}/mappings" "${target_dir}/__files"
    mkdir -p "${target_dir}/mappings" "${target_dir}/__files"

    if [[ -d "${tmp_dir}/mocks/provider/mappings" ]]; then
        cp -R "${tmp_dir}/mocks/provider/mappings/." "${target_dir}/mappings/"
    fi
    if [[ -d "${tmp_dir}/mocks/provider/__files" ]]; then
        cp -R "${tmp_dir}/mocks/provider/__files/." "${target_dir}/__files/"
    fi

    echo "Copied WireMock mappings from '${source_value}' into '${target_dir}'."
fi
