#!/usr/bin/env bash
set -uo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." || exit 1
compose=(docker compose -f compose.dev.yml)
status=0

unknown() {
    printf '%s=unknown\n' "$1"
    status=1
}

compare() {
    local label=$1 actual=$2 expected=$3
    if [[ "$actual" == "$expected" ]]; then
        printf '%s=true\n' "$label"
    else
        printf '%s=false\n' "$label"
        status=1
    fi
}

probe() {
    local label=$1 expected=$2 actual
    shift 2
    if actual=$("$@" 2>/dev/null); then
        compare "$label" "$actual" "$expected"
    else
        unknown "$label"
    fi
}

network_name() {
    local names
    names=$(docker network ls --filter "label=com.docker.compose.project=$project" \
        --filter "label=com.docker.compose.network=$1" --format '{{.Name}}') || return 1
    [[ -n "$names" && "$names" != *$'\n'* ]] || return 1
    printf '%s\n' "$names"
}

runtime=
frontend=
if project=$("${compose[@]}" config --format json 2>/dev/null | python3 -c 'import json, sys; print(json.load(sys.stdin)["name"])' 2>/dev/null); then
    runtime=$(network_name runtime 2>/dev/null) || runtime=
    frontend=$(network_name frontend 2>/dev/null) || frontend=
fi
if [[ -n "$runtime" ]]; then
    probe runtime_network_is_internal true docker network inspect --format '{{.Internal}}' "$runtime"
else
    unknown runtime_network_is_internal
fi

container_networks() {
    docker inspect --format '{{json .NetworkSettings.Networks}}' "$1" | python3 -c '
import json, sys
networks = json.load(sys.stdin) or {}
print("\n".join(sorted(networks)))
'
}

for service in app database redis nginx mailpit; do
    if ! id=$("${compose[@]}" ps -q "$service" 2>/dev/null); then
        unknown "${service}_running"
        continue
    fi
    if [[ -z "$id" ]]; then
        compare "${service}_running" false true
        continue
    fi

    probe "${service}_running" true docker inspect --format '{{.State.Running}}' "$id"
    case "$service" in
        nginx|mailpit) expected_networks=$(printf '%s\n' "$runtime" "$frontend" | LC_ALL=C sort) ;;
        *) expected_networks=$runtime ;;
    esac
    if [[ -n "$runtime" && ( "$service" != nginx && "$service" != mailpit || -n "$frontend" ) ]]; then
        probe "${service}_networks_match" "$expected_networks" container_networks "$id"
    else
        unknown "${service}_networks_match"
    fi
    case "$service" in
        nginx) expected_ports='127.0.0.1 8080 80/tcp' ;;
        mailpit) expected_ports='127.0.0.1 8025 8025/tcp' ;;
        *) expected_ports='' ;;
    esac
    probe "${service}_published_ports_match" "$expected_ports" docker inspect --format \
        '{{range $port, $bindings := .NetworkSettings.Ports}}{{range $bindings}}{{println .HostIp .HostPort $port}}{{end}}{{end}}' "$id"
done

processes_match=false
process_check_failed=false
if ids=$("${compose[@]}" ps -q 2>/dev/null) && [[ -n "$ids" ]]; then
    while IFS= read -r id; do
        # Docker's default process table includes the PID field required by the daemon.
        if processes=$(docker top "$id" 2>/dev/null); then
            if awk 'NR > 1 && /queue:(work|listen)|schedule:(work|run)|(^|[[:space:]\/])(cron|crond)([[:space:]]|$)/ { found=1 } END { exit !found }' <<< "$processes"; then
                processes_match=true
            fi
        else
            process_check_failed=true
        fi
    done <<< "$ids"
else
    process_check_failed=true
fi
if [[ "$processes_match" == true || "$process_check_failed" == false ]]; then
    printf 'project_worker_or_scheduler_present=%s\n' "$processes_match"
    [[ "$processes_match" == false ]] || status=1
else
    unknown project_worker_or_scheduler_present
fi

if fpm_config=$("${compose[@]}" exec -T app php-fpm -tt 2>&1); then
    fpm_user_matches=$(awk '
        /NOTICE:.*[[:space:]]user = / { found = 1; if ($NF != "www-data") other = 1 }
        END { print (found && !other) ? "true" : "false" }
    ' <<< "$fpm_config")
    compare fpm_pool_user_matches_www_data "$fpm_user_matches" true
else
    unknown fpm_pool_user_matches_www_data
fi

if database_hostname=$("${compose[@]}" exec -T database hostname 2>/dev/null) && [[ -n "$database_hostname" ]]; then
    if "${compose[@]}" exec -T --user www-data \
        -e "PAYMENTER_VERIFY_DB_HOSTNAME=$database_hostname" app \
        php -d display_errors=0 -d log_errors=0 docker/dev/verify-runtime.php 2>/dev/null; then
        compare runtime_php_check true true
    elif [[ "$?" == 2 ]]; then
        compare runtime_php_check false true
    else
        unknown runtime_php_check
    fi
else
    unknown runtime_php_check
fi

exit "$status"
