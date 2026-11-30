#!/usr/bin/env bash
# Installs the image worker on Ubuntu 22.04 or 24.04. Run from a copy of tools/image-worker:  sudo ./install-ubuntu.sh
# Safe to run again: it never overwrites your config.json, allowed-hosts.txt or the data folders.
set -euo pipefail

APP=/opt/image-worker
DATA=/var/lib/image-worker
USER_NAME=imageworker
HERE="$(cd "$(dirname "$0")" && pwd)"

[ "$(id -u)" -eq 0 ] || { echo "Run with sudo."; exit 1; }
. /etc/os-release
case "${ID}:${VERSION_ID}" in
  ubuntu:22.04 | ubuntu:24.04) ;;
  *) echo "Warning: tested for Ubuntu 22.04 and 24.04, this is ${PRETTY_NAME}." ;;
esac

# Node 22.13 or newer is needed (node:sqlite). Ubuntu's own packages are too old: install Node 22 LTS from nodejs.org or the NodeSource
# repository (follow their signed-repository instructions), then run this script again. This script never pipes a download into a shell.
NODE_BIN="$(command -v node || true)"
if [ -z "$NODE_BIN" ] || ! "$NODE_BIN" -e 'const [a,b]=process.versions.node.split(".").map(Number); process.exit(a>22||(a===22&&b>=13)?0:1)'; then
  echo "Node.js 22.13 or newer is required (found: $("$NODE_BIN" --version 2>/dev/null || echo none))."
  echo "Install Node 22 LTS (https://nodejs.org/en/download), then run this script again."
  exit 1
fi
command -v npm >/dev/null || { echo "npm is required."; exit 1; }

id -u "$USER_NAME" >/dev/null 2>&1 || useradd --system --home-dir "$DATA" --shell /usr/sbin/nologin "$USER_NAME"

install -d -m 0755 "$APP"
cp -r "$HERE"/bin "$HERE"/lib "$HERE"/scripts "$HERE"/package.json "$HERE"/package-lock.json "$HERE"/image-sheet-template.xlsx "$HERE"/README.md "$APP"/
(cd "$APP" && npm ci --omit=dev --no-fund --no-audit)
chown -R root:root "$APP"

# Data: the service user owns it; people in the group "imageworker" can drop sheets into inbox/ and take results from outbox/.
install -d -o "$USER_NAME" -g "$USER_NAME" -m 2750 "$DATA"
install -d -o "$USER_NAME" -g "$USER_NAME" -m 2770 "$DATA/inbox" "$DATA/inbox/done"
install -d -o "$USER_NAME" -g "$USER_NAME" -m 2750 "$DATA/outbox" "$DATA/originals" "$DATA/state" "$DATA/logs"
[ -f "$DATA/config.json" ] || install -o "$USER_NAME" -g "$USER_NAME" -m 0640 "$HERE/config.example.json" "$DATA/config.json"
[ -f "$DATA/allowed-hosts.txt" ] || install -o "$USER_NAME" -g "$USER_NAME" -m 0660 "$HERE/allowed-hosts.txt" "$DATA/allowed-hosts.txt"

for unit in image-worker.service image-worker.path image-worker.timer image-worker-web.service; do
  sed "s#@NODE@#${NODE_BIN}#g" "$HERE/systemd/$unit" > "/etc/systemd/system/$unit"
done
install -m 0644 "$HERE/systemd/logrotate.conf" /etc/logrotate.d/image-worker

cat > /usr/local/bin/image-worker <<EOF
#!/bin/sh
exec "$NODE_BIN" --disable-warning=ExperimentalWarning $APP/bin/image-worker.mjs "\$@" --home $DATA
EOF
chmod 0755 /usr/local/bin/image-worker

systemctl daemon-reload
systemctl enable --now image-worker.path image-worker.timer

echo
echo "Installed. Now:"
echo "  1. sudo nano $DATA/config.json          (set \"contact\")"
echo "  2. sudo nano $DATA/allowed-hosts.txt    (the hosts you have permission to download from)"
echo "  3. sudo adduser <your-login> $USER_NAME (to copy sheets in and results out; log in again afterwards)"
echo "  4. copy a sheet into $DATA/inbox/ , or test first: sudo -u $USER_NAME image-worker run <sheet> --dry-run"
echo "The optional upload page is off. See docs/image-worker.md."
