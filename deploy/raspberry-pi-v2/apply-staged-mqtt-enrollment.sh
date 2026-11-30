#!/usr/bin/env bash
# Run on the Pi with sudo after reviewing the staged release.
set -euo pipefail
umask 077
if [[ "$EUID" -ne 0 ]]; then
    echo 'Run with sudo on the Pi.' >&2
    exit 1
fi
live=/home/qnm/smartpool-v2
stage=/home/qnm/smartpool-v2-mqtt-enrollment-staging
[[ "$(realpath "$live")" == /home/qnm/smartpool-v2 ]]
[[ "$(realpath "$stage")" == /home/qnm/smartpool-v2-mqtt-enrollment-staging ]]
[[ -f "$stage/backend/migrations/010_mqtt_enrollment.sql" ]]
[[ -f "$stage/deploy/raspberry-pi-v2/mqtt-enrollment-agent.py" ]]
[[ ! -e "$stage/deploy/raspberry-pi-v2/.env" ]]
[[ ! -e "$stage/deploy/raspberry-pi-v2/.env.mqtt-policy" ]]
cd "$live/deploy/raspberry-pi-v2"
docker info >/dev/null
docker image inspect eclipse-mosquitto:2 >/dev/null
stamp="$(date +%Y%m%d-%H%M%S)"
backup_dir="/home/qnm/smartpool-v2-rollbacks/mqtt-enrollment-$stamp"
mkdir -m 0700 -p "$backup_dir"
echo "Backup directory: $backup_dir"
bash backup.sh
database_backup="$(ls -t backups/pool_db-*.sql.gz | head -1)"
cp -- "$database_backup" "$backup_dir/pool_db.sql.gz"
gzip -t "$backup_dir/pool_db.sql.gz"
tar -czf "$backup_dir/source.tar.gz" -C "$live" \
    --exclude=deploy/raspberry-pi-v2/backups \
    --exclude=deploy/raspberry-pi-v2/.mqtt-admin.lock \
    backend deploy/raspberry-pi-v2 .dockerignore
tar -tzf "$backup_dir/source.tar.gz" >/dev/null
docker run --rm --entrypoint sh \
    -v smartpool-v2_mqtt-auth:/auth:ro -v "$backup_dir":/backup \
    eclipse-mosquitto:2 -c 'tar -czf /backup/mqtt-auth.tar.gz -C /auth .'
tar -tzf "$backup_dir/mqtt-auth.tar.gz" >/dev/null
echo 'Backups verified; copying staged source.'
cp -a "$stage/backend/." "$live/backend/"
cp -a "$stage/deploy/raspberry-pi-v2/." "$live/deploy/raspberry-pi-v2/"
cd "$live/deploy/raspberry-pi-v2"
bash activate-control-worker.sh
docker compose -f compose.yaml -f compose.cloudflare.yaml exec -T api php -r \
    '$h=json_decode(file_get_contents("http://127.0.0.1/pool_api/pool_api.php?action=health"),true); if(($h["schema_runtime"]??0)!==10)exit(1); echo "Health schema_runtime=10\n";'
systemctl is-active smartpool-mqtt-enrollment.service
systemctl is-active smartpool-device-lifecycle.service
echo "Deployment complete. Backup: $backup_dir"
