#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.."
[[ ${1:-} == create || ${1:-} == cleanup ]] || { echo 'Usage: bash docker/dev/reseller-demo.sh create|cleanup' >&2; exit 1; }
bash docker/dev/verify-runtime.sh
compose=(docker compose -f compose.dev.yml)
database_hostname=$("${compose[@]}" exec -T database hostname)
"${compose[@]}" exec -T --user www-data -e "PAYMENTER_VERIFY_DB_HOSTNAME=$database_hostname" app php docker/dev/reseller-demo.php "$1"
