#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

tmp_env="$(mktemp)"
cp .env.example "$tmp_env"
cleanup() { rm -f "$tmp_env"; }
trap cleanup EXIT
sed -i 's/REPLACE_WITH_A_LONG_RANDOM_SECRET/ci-only-placeholder-secret/g' "$tmp_env"

config="$(docker compose --project-name anerp-ci --project-directory "$ROOT" --env-file "$tmp_env" -f docker-compose.yml -f docker-compose.oracle.yml config --format json)"
python3 -c '
import json, sys
cfg=json.loads(sys.stdin.read())
services=cfg["services"]
for name in ("db", "redis"):
    assert not services[name].get("ports"), f"{name} must not publish host ports"
assert services["db"].get("healthcheck"), "PostgreSQL must have a healthcheck"
assert services["redis"].get("healthcheck"), "Redis must have a healthcheck"
volumes=cfg["volumes"]
for name, envkey in (("postgres_data","ANERP_POSTGRES_DATA_PATH"),("redis_data","ANERP_REDIS_DATA_PATH"),("storage_data","ANERP_STORAGE_DATA_PATH")):
    v=volumes[name]
    opts=v.get("driver_opts",{})
    assert v.get("driver") == "local", f"{name} must use local bind-backed storage"
    assert opts.get("type") == "none" and opts.get("o") == "bind", f"{name} must be a bind-backed named volume"
    assert opts.get("device"), f"{name} must have a host path"
print("Oracle Compose persistence and private database/cache networking checks passed.")
' <<< "$config"

bash -n deploy/oracle-prepare-runtime.sh
bash -n deploy/oracle-postgres-backup.sh
bash -n deploy/tests/oracle-runtime-config-smoke.sh
