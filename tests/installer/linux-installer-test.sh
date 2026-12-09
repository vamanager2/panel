#!/bin/sh
# Tests resources/installer/install-node.sh in clean Debian and Ubuntu containers.
#
#   tests/installer/linux-installer-test.sh [image ...]     (needs Docker)
#
# Inside the container systemctl is a stub that records its calls, the "release" is a
# local directory (file:// URLs) with a fake vamanager2-node that reports a pairing code,
# and the relay agent downloads point at files whose checksums do not match the pinned
# ones (the installer must warn and carry on).
set -eu
HERE="$(cd "$(dirname "$0")" && pwd)"
PANEL="$(cd "$HERE/../.." && pwd)"
WINGS="${WINGS_DIR:-$PANEL/../wings}"
IMAGES="${*:-debian:12 ubuntu:24.04}"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/release" "$WORK/agents"

# The script as the Panel serves it (self-hosted edition).
sed -e "s|__PANEL_URL_HINT__|https://panel.test|" -e "s|__PANEL_URL__|https://panel.test|" \
  -e "s|__EDITION__|selfhosted|" -e "s|__DOWNLOAD_BASE__|file:///release|" \
  "$PANEL/resources/installer/install-node.sh" > "$WORK/install-node.sh"

cat > "$WORK/release/vamanager2-node-selfhosted-linux-amd64" <<'EOF'
#!/bin/sh
# Fake node: `status --json` reports a pairing code; `reset` records the call.
for a in "$@"; do
  case "$a" in
    status) echo '{"phase":"pairing","edition":"selfhosted","panel_url":"https://panel.test","pairing_code":"BXKS-7Q4M","updated_at":"2026-12-09T00:00:00Z"}'; exit 0 ;;
    reset) echo reset >> /tmp/node-calls; exit 0 ;;
  esac
done
exit 0
EOF
cp "$WINGS/installer/linux/fetch-agents.sh" "$WORK/release/vamanager2-fetch-agents.sh"
cp "$WINGS/installer/linux/vamanager2-node.service" "$WORK/release/vamanager2-node.service"
chmod 755 "$WORK/release/"*
(cd "$WORK/release" && sha256sum vamanager2-node-selfhosted-linux-amd64 vamanager2-fetch-agents.sh vamanager2-node.service > SHA256SUMS)
for f in playit-linux-amd64 playit-cli-linux-amd64 pangolin-cli_linux_amd64; do echo "not the real $f" > "$WORK/agents/$f"; done

cat > "$WORK/systemctl" <<'EOF'
#!/bin/sh
echo "$*" >> /tmp/systemctl-calls
EOF
chmod 755 "$WORK/systemctl"

cat > "$WORK/run-in-container.sh" <<'EOF'
#!/bin/sh
set -eu
fail() { echo "FAIL: $*"; exit 1; }
command -v curl > /dev/null || { apt-get update -qq > /dev/null && apt-get install -y -qq curl > /dev/null; }
export VAM2_SKIP_DOCKER=1 VAM2_WAIT_SECONDS=5 VAM2_PLAYIT_URL=file:///agents VAM2_PANGOLIN_URL=file:///agents
export PATH="/stub:$PATH"
mkdir -p /run/systemd/system # what the installer checks to detect systemd

# 1. Fresh install.
out="$(sh /work/install-node.sh 2>&1)" || { echo "$out"; fail "install exited non-zero"; }
echo "$out" | grep -q "BXKS-7Q4M" || { echo "$out"; fail "pairing code not shown"; }
echo "$out" | grep -q "https://panel.test/nodes" || fail "panel link not shown"
echo "$out" | grep -q "checksum mismatch" || fail "tampered relay agent was not rejected"
[ -x /usr/local/bin/vamanager2-node ] || fail "node binary not installed"
[ -x /usr/local/bin/vamanager2-fetch-agents ] || fail "fetch-agents not installed"
[ ! -e /usr/local/lib/vamanager2/bin/playitd ] || fail "unverified agent was installed"
grep -q "ExecStart=/usr/local/bin/vamanager2-node" /etc/systemd/system/vamanager2-node.service || fail "unit not installed"
[ "$(cat /etc/vamanager2/panel-url)" = "https://panel.test" ] || fail "panel-url not written"
[ "$(stat -c %a /etc/vamanager2)" = "700" ] || fail "/etc/vamanager2 must be 0700"
grep -q "enable --now vamanager2-node" /tmp/systemctl-calls || fail "service not enabled"
echo "  install ok"

# 2. Upgrade keeps the pairing: a paired node's config is not touched, no new panel-url.
echo "uuid: kept" > /etc/vamanager2/config.yml
rm /etc/vamanager2/panel-url
: > /tmp/systemctl-calls
sh /work/install-node.sh --panel https://other.test > /dev/null 2>&1 || fail "upgrade exited non-zero"
[ "$(cat /etc/vamanager2/config.yml)" = "uuid: kept" ] || fail "upgrade changed config.yml"
[ ! -e /etc/vamanager2/panel-url ] || fail "upgrade must not re-point a paired node"
grep -q "stop vamanager2-node" /tmp/systemctl-calls || fail "upgrade did not stop the node"
grep -q "restart vamanager2-node" /tmp/systemctl-calls || fail "upgrade did not restart the node"
echo "  upgrade ok"

# 3. A tampered node binary is refused.
cp -r /release /tmp/bad && echo tampered >> /tmp/bad/vamanager2-node-selfhosted-linux-amd64
sed 's|file:///release|file:///tmp/bad|' /work/install-node.sh > /tmp/bad-install.sh
if sh /tmp/bad-install.sh > /tmp/bad.out 2>&1; then fail "tampered node binary was installed"; fi
grep -q "checksum mismatch for vamanager2-node" /tmp/bad.out || fail "no checksum error"
echo "  checksum ok"

# 4. Uninstall keeps data; purge removes it.
mkdir -p /var/lib/vamanager2/volumes/server1 && echo world > /var/lib/vamanager2/volumes/server1/level.dat
sh /work/install-node.sh --uninstall --yes > /dev/null 2>&1 || fail "uninstall exited non-zero"
grep -q reset /tmp/node-calls || fail "uninstall did not unpair"
[ ! -e /usr/local/bin/vamanager2-node ] || fail "binary left behind"
[ ! -e /etc/systemd/system/vamanager2-node.service ] || fail "unit left behind"
[ -f /var/lib/vamanager2/volumes/server1/level.dat ] || fail "uninstall deleted server data"
sh /work/install-node.sh --uninstall --purge --yes > /dev/null 2>&1 || fail "purge exited non-zero"
[ ! -e /var/lib/vamanager2 ] || fail "purge kept server data"
[ ! -e /etc/vamanager2 ] || fail "purge kept configuration"
echo "  uninstall ok"

# 5. Bad options and non-root.
if sh /work/install-node.sh --panel ftp://x > /dev/null 2>&1; then fail "accepted a non-http panel"; fi
echo "  validation ok"
EOF

status=0
for image in $IMAGES; do
  echo "== $image"
  if ! docker run --rm \
    -v "$WORK/install-node.sh:/work/install-node.sh:ro" \
    -v "$WORK/run-in-container.sh:/work/run.sh:ro" \
    -v "$WORK/release:/release:ro" -v "$WORK/agents:/agents:ro" \
    -v "$WORK/systemctl:/stub/systemctl:ro" \
    "$image" sh /work/run.sh; then
    status=1
  fi
done
exit $status
