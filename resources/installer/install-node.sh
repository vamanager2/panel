#!/bin/sh
# VAManager 2.0 Node installer for Linux.
#
#   curl -sSL __PANEL_URL_HINT__/install-node.sh | sudo bash
#
# Installs Docker Engine (if missing), the vamanager2-node service and its relay agents,
# then prints the pairing code to enter in the Panel under Nodes > Add node.
# Running it again upgrades the node and keeps its pairing, configuration and servers.
#
# Options:
#   --panel URL     Panel to pair with (self-hosted edition)
#   --uninstall     remove the node (keeps game server data)
#   --purge         with --uninstall: also delete configuration and all game server data
#   --yes           do not ask for confirmation
set -eu

# Filled in by the Panel that serves this script.
PANEL_URL='__PANEL_URL__'
EDITION='__EDITION__'
DOWNLOAD_BASE='__DOWNLOAD_BASE__'

# Overridable for tests.
ROOT="${VAM2_ROOT:-}"
SKIP_DOCKER="${VAM2_SKIP_DOCKER:-}"
WAIT_SECONDS="${VAM2_WAIT_SECONDS:-90}"

BIN="$ROOT/usr/local/bin"
LIB="$ROOT/usr/local/lib/vamanager2"
ETC="$ROOT/etc/vamanager2"
UNIT="$ROOT/etc/systemd/system/vamanager2-node.service"

UNINSTALL="" PURGE="" YES=""
while [ $# -gt 0 ]; do
  case "$1" in
    --panel) PANEL_URL="${2:-}"; shift ;;
    --uninstall) UNINSTALL=1 ;;
    --purge) PURGE=1 ;;
    --yes | -y) YES=1 ;;
    *) echo "Unknown option: $1" >&2; exit 2 ;;
  esac
  shift
done

say() { printf '\033[1;32m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33mwarning:\033[0m %s\n' "$*" >&2; }
die() { printf '\033[1;31merror:\033[0m %s\n' "$*" >&2; exit 1; }

confirm() {
  [ -n "$YES" ] && return 0
  [ -r /dev/tty ] || die "$1 Run again with --yes to confirm."
  printf '%s [y/N] ' "$1" > /dev/tty
  read -r answer < /dev/tty
  case "$answer" in y | Y | yes | YES) return 0 ;; *) return 1 ;; esac
}

[ "$(id -u)" -eq 0 ] || die "Run this as root, e.g.: curl -sSL <panel>/install-node.sh | sudo bash"
[ "$(uname -s)" = "Linux" ] || die "This installer is for Linux. On Windows, use the Windows installer."
[ -n "$ROOT" ] || [ -d /run/systemd/system ] || die "systemd is required (not found on this system)."
command -v curl > /dev/null 2>&1 || die "curl is required."

# --- uninstall ---------------------------------------------------------------------------
if [ -n "$UNINSTALL" ]; then
  if [ -n "$PURGE" ]; then
    confirm "Remove the node AND delete all game server data in /var/lib/vamanager2?" || exit 1
  else
    confirm "Remove the VAManager 2.0 node? Game server data is kept." || exit 1
  fi
  if [ -x "$BIN/vamanager2-node" ] && [ -f "$ETC/config.yml" ]; then
    say "Removing the node from the Panel"
    "$BIN/vamanager2-node" --config "$ETC/config.yml" reset --yes > /dev/null 2>&1 || warn "could not reach the Panel; remove the node there by hand"
  fi
  systemctl disable --now vamanager2-node > /dev/null 2>&1 || true
  rm -f "$UNIT" "$BIN/vamanager2-node" "$BIN/vamanager2-fetch-agents"
  rm -rf "$LIB"
  systemctl daemon-reload > /dev/null 2>&1 || true
  if [ -n "$PURGE" ]; then
    rm -rf "$ETC" "$ROOT/var/lib/vamanager2" "$ROOT/var/log/vamanager2" "$ROOT/tmp/vamanager2"
    say "Removed the node, its configuration and game server data. Docker was left installed."
  else
    say "Removed the node. Game server data is in /var/lib/vamanager2; configuration in /etc/vamanager2."
  fi
  exit 0
fi

# --- install / upgrade -------------------------------------------------------------------
case "$(uname -m)" in
  x86_64 | amd64) ARCH=amd64 ;;
  aarch64 | arm64) ARCH=arm64 ;;
  *) die "Unsupported CPU architecture: $(uname -m). Supported: x86_64, aarch64." ;;
esac

if [ "$EDITION" = "selfhosted" ] && [ -n "$PANEL_URL" ]; then
  case "$PANEL_URL" in
    http://* | https://*) PANEL_URL="${PANEL_URL%/}" ;;
    *) die "--panel must be an http(s) URL" ;;
  esac
fi

if [ -z "$SKIP_DOCKER" ] && ! command -v docker > /dev/null 2>&1; then
  say "Installing Docker Engine"
  curl -fsSL https://get.docker.com | sh
fi
if [ -z "$SKIP_DOCKER" ]; then
  systemctl enable --now docker > /dev/null
fi

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

say "Downloading VAManager 2.0 Node ($EDITION, $ARCH)"
NODE_ASSET="vamanager2-node-$EDITION-linux-$ARCH"
curl -fsSL --retry 3 -o "$TMP/SHA256SUMS" "$DOWNLOAD_BASE/SHA256SUMS"
for asset in "$NODE_ASSET" vamanager2-fetch-agents.sh vamanager2-node.service; do
  curl -fsSL --retry 3 -o "$TMP/$asset" "$DOWNLOAD_BASE/$asset"
  want="$(awk -v f="$asset" '$2 == f || $2 == "*" f { print $1 }' "$TMP/SHA256SUMS")"
  got="$(sha256sum "$TMP/$asset" | cut -d' ' -f1)"
  [ -n "$want" ] || die "$asset is not listed in SHA256SUMS"
  [ "$want" = "$got" ] || die "checksum mismatch for $asset"
done

UPGRADE=""
if [ -x "$BIN/vamanager2-node" ]; then
  UPGRADE=1
  say "Upgrading: stopping the node (servers keep running)"
  systemctl stop vamanager2-node > /dev/null 2>&1 || true
fi

mkdir -p "$BIN" "$LIB/bin" "$(dirname "$UNIT")"
install -d -m 0700 "$ETC"
install -m 0755 "$TMP/$NODE_ASSET" "$BIN/vamanager2-node"
install -m 0755 "$TMP/vamanager2-fetch-agents.sh" "$BIN/vamanager2-fetch-agents"
install -m 0644 "$TMP/vamanager2-node.service" "$UNIT"

say "Installing relay agents (playit, Pangolin)"
"$BIN/vamanager2-fetch-agents" --dir "$LIB/bin" ||
  warn "the relay agents could not be installed; run vamanager2-fetch-agents later. Direct mode still works."

if [ "$EDITION" = "selfhosted" ] && [ -n "$PANEL_URL" ] && [ ! -f "$ETC/config.yml" ]; then
  printf '%s\n' "$PANEL_URL" > "$ETC/panel-url"
fi

systemctl daemon-reload
systemctl enable --now vamanager2-node > /dev/null
[ -n "$UPGRADE" ] && systemctl restart vamanager2-node

# --- show the pairing code ---------------------------------------------------------------
json_field() { sed -n "s/.*\"$1\": *\"\\([^\"]*\\)\".*/\\1/p"; }

say "Waiting for the node to start"
i=0
while [ "$i" -lt "$WAIT_SECONDS" ]; do
  status="$("$BIN/vamanager2-node" --config "$ETC/config.yml" status --json 2> /dev/null || true)"
  phase="$(printf '%s' "$status" | json_field phase)"
  code="$(printf '%s' "$status" | json_field pairing_code)"
  if [ -n "$code" ]; then
    panel="$(printf '%s' "$status" | json_field panel_url)"
    echo
    echo "  ┌──────────────────────────────────────────┐"
    printf '  │   Pairing code:   \033[1;32m%-22s\033[0m │\n' "$code"
    echo "  └──────────────────────────────────────────┘"
    echo
    echo "  Enter it in your Panel under Nodes > Add node:"
    echo "  ${panel:-$PANEL_URL}/nodes"
    echo
    echo "  Show it again with: vamanager2-node status"
    exit 0
  fi
  case "$phase" in
    connected | connecting)
      say "The node is paired and running. Status: vamanager2-node status"
      exit 0
      ;;
    setup)
      url="$(printf '%s' "$status" | json_field setup_url)"
      setup="$(printf '%s' "$status" | json_field setup_code)"
      if [ -n "$url" ]; then
        echo
        echo "  The node needs a Panel address. Open $url"
        echo "  and enter the setup code $setup, or run:"
        echo "    vamanager2-node setup --panel https://your-panel.example.com"
        exit 0
      fi
      ;;
  esac
  i=$((i + 1))
  sleep 1
done

warn "The node did not report a pairing code yet. Check: vamanager2-node status, journalctl -u vamanager2-node"
