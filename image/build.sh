#!/bin/bash
# Build the OpenRepeater NG SD card image (Raspberry Pi 4, 64-bit) with pi-gen.
#
# Usage:  sudo ./image/build.sh                 (pi-gen inside Docker, recommended)
#         sudo ORP_NATIVE=1 ./image/build.sh    (pi-gen directly on a Debian/Ubuntu host)
#
# Settings from image/config can be overridden with environment variables,
# e.g.  sudo WPA_COUNTRY=CH TIMEZONE_DEFAULT=Europe/Zurich ./image/build.sh
# The finished image is copied to image/deploy/.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
REPO_DIR="$(dirname "$SCRIPT_DIR")"
PIGEN_DIR="${PIGEN_DIR:-$SCRIPT_DIR/pi-gen}"
PIGEN_REPO="${PIGEN_REPO:-https://github.com/RPi-Distro/pi-gen.git}"
# The pi-gen "arm64" branch builds Raspberry Pi OS Trixie (64-bit).
# Set PIGEN_REF to a commit for reproducible builds.
PIGEN_REF="${PIGEN_REF:-arm64}"

if [ ! -d "$PIGEN_DIR/.git" ]; then
	git clone --depth 50 --branch arm64 "$PIGEN_REPO" "$PIGEN_DIR"
fi
if [ "$PIGEN_REF" != "arm64" ]; then
	git -C "$PIGEN_DIR" fetch --depth 50 origin "$PIGEN_REF"
	git -C "$PIGEN_DIR" checkout -q FETCH_HEAD
fi

# --- OpenRepeater stage (the Docker build only sees the pi-gen tree) ---
rm -rf "$PIGEN_DIR/stage-orp"
cp -a "$SCRIPT_DIR/stage-orp" "$PIGEN_DIR/stage-orp"
# only export the final OpenRepeater image, not the plain Lite image of stage2
rm -f "$PIGEN_DIR/stage2/EXPORT_IMAGE" "$PIGEN_DIR/stage2/EXPORT_NOOBS"

# Web UI payload: repository content without build/dev files
WEBUI_DIR="$PIGEN_DIR/stage-orp/03-webui/files/webui"
mkdir -p "$WEBUI_DIR"
tar -C "$REPO_DIR" \
	--exclude=./.git --exclude=./.github --exclude=./image \
	--exclude=./_TRASH_OLD_UI --exclude=./dev_ui --exclude=./temporary --exclude=./dev \
	--exclude=./install/dev --exclude=./debian --exclude=./modulesTEMP.php --exclude=./dtmf_stash.php \
	-cf - . | tar -C "$WEBUI_DIR" -xf -

ORP_BUILD_VERSION="${ORP_BUILD_VERSION:-$(git -C "$REPO_DIR" describe --tags --always --dirty 2>/dev/null || echo dev)}"
echo "$ORP_BUILD_VERSION" > "$PIGEN_DIR/stage-orp/03-webui/files/version"

# --- pi-gen config: defaults from image/config, overridable from the environment ---
CONFIG="$PIGEN_DIR/config.orp"
(
	set -a
	# shellcheck source=/dev/null
	. "$SCRIPT_DIR/config"
	set +a
	for v in IMG_NAME PI_GEN_RELEASE RELEASE ARCH DEPLOY_COMPRESSION COMPRESSION_LEVEL TARGET_HOSTNAME \
		LOCALE_DEFAULT KEYBOARD_KEYMAP KEYBOARD_LAYOUT TIMEZONE_DEFAULT WPA_COUNTRY FIRST_USER_NAME \
		FIRST_USER_PASS DISABLE_FIRST_BOOT_USER_RENAME ENABLE_SSH ENABLE_CLOUD_INIT STAGE_LIST; do
		printf '%s=%q\n' "$v" "${!v}"
	done
	printf 'IMG_FILENAME=%q\n' "openrepeater-ng-${ORP_BUILD_VERSION}-rpi4-arm64"
	printf 'ARCHIVE_FILENAME=%q\n' "openrepeater-ng-${ORP_BUILD_VERSION}-rpi4-arm64"
	[ -n "${APT_PROXY:-}" ] && printf 'APT_PROXY=%q\n' "$APT_PROXY"
	echo "$SVXLINK_VERSION" > "$PIGEN_DIR/stage-orp/01-svxlink/svxlink-version"
) > "$CONFIG"
echo "--- pi-gen config ---"; grep -v PASS "$CONFIG"

cd "$PIGEN_DIR"
if [ "${ORP_NATIVE:-0}" = "1" ]; then
	./build.sh -c "$CONFIG"
else
	PRESERVE_CONTAINER="${PRESERVE_CONTAINER:-0}" ./build-docker.sh -c "$CONFIG"
fi

mkdir -p "$SCRIPT_DIR/deploy"
cp -v "$PIGEN_DIR"/deploy/* "$SCRIPT_DIR/deploy/"
