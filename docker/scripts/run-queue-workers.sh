#!/usr/bin/env bash

set -euo pipefail

queue_name="${1:?A queue name is required.}"
shift

worker_count="$(php -d display_errors=0 artisan queue:worker-count "$queue_name" --no-ansi)"

if ! [[ "$worker_count" =~ ^[1-9][0-9]*$ ]]; then
    echo "Invalid worker count: $worker_count" >&2
    exit 1
fi

echo "Starting $worker_count worker(s) for the $queue_name queue." >&2

worker_pids=()

stop_workers() {
    trap - TERM INT

    if ((${#worker_pids[@]} > 0)); then
        kill "${worker_pids[@]}" 2>/dev/null || true
    fi

    for worker_pid in "${worker_pids[@]}"; do
        wait "$worker_pid" 2>/dev/null || true
    done
}

trap stop_workers TERM INT

for ((worker = 1; worker <= worker_count; worker++)); do
    php artisan queue:work \
        --queue="$queue_name" \
        --no-interaction \
        -vvv \
        "$@" &
    worker_pids+=("$!")
done

worker_status=0
if wait -n "${worker_pids[@]}"; then
    worker_status=0
else
    worker_status=$?
fi

stop_workers
exit "$worker_status"
