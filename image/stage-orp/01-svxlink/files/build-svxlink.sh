#!/bin/bash -e
# Build and install SVXLink from source (runs inside the image chroot).
# Build-only packages are removed again afterwards; the runtime libraries
# SVXLink links against are kept (marked as manually installed).

SVXLINK_VERSION="$(cat /tmp/svxlink-version)"
BUILD_DEPS="cmake g++ make pkg-config groff libasound2-dev libcurl4-openssl-dev libgcrypt20-dev \
	libgsm1-dev libgpiod-dev libjsoncpp-dev libpopt-dev libogg-dev libopus-dev librtlsdr-dev \
	libsigc++-2.0-dev libspeex-dev tcl-dev"

export DEBIAN_FRONTEND=noninteractive
apt-get install -y --no-install-recommends ${BUILD_DEPS}

# System user for SVXLink. audio: sound cards, plugdev: CM108 hidraw PTT, gpio: GPIO lines
id svxlink >/dev/null 2>&1 || useradd -r -M -d /var/lib/svxlink -s /usr/sbin/nologin svxlink
for g in audio plugdev gpio daemon dialout; do
	getent group "$g" >/dev/null && usermod -a -G "$g" svxlink
done

SRC=/usr/src/svxlink
rm -rf "$SRC"
git clone --depth 1 --branch "$SVXLINK_VERSION" https://github.com/sm0svx/svxlink.git "$SRC"
mkdir -p "$SRC/src/build"
cd "$SRC/src/build"
cmake -DCMAKE_INSTALL_PREFIX=/usr -DSYSCONF_INSTALL_DIR=/etc -DLOCAL_STATE_DIR=/var \
	-DWITH_SYSTEMD=ON -DUSE_QT=OFF -DCMAKE_BUILD_TYPE=Release ..
make -j"$(nproc)"
make install
ldconfig

# Keep every package that provides a library SVXLink needs at runtime
LIBS="$( (ldd /usr/bin/svxlink /usr/bin/remotetrx /usr/bin/svxreflector /usr/lib/*/svxlink/*.so /usr/lib/svxlink/*.so 2>/dev/null || true) \
	| awk '/=> \//{print $3}' | sort -u)"
PKGS="$(for l in $LIBS; do dpkg -S "$(readlink -f "$l")" 2>/dev/null || dpkg -S "$l" 2>/dev/null; done \
	| cut -d: -f1 | sort -u)"
[ -n "$PKGS" ] && apt-mark manual $PKGS
# Tcl runtime for the event scripts
apt-mark manual tcl tcl8.6 2>/dev/null || true

cd /
echo "$SVXLINK_VERSION" > /etc/svxlink-release
rm -rf "$SRC" /tmp/svxlink-version
apt-get purge -y ${BUILD_DEPS}
apt-get autoremove -y --purge

# SVXLink services: svxlink runs the repeater, the others are not used by OpenRepeater
systemctl enable svxlink.service svxlink_gpio_setup.service
systemctl disable remotetrx.service svxreflector.service 2>/dev/null || true

# Defaults used by the systemd unit
sed -i 's/^#\?\s*ASYNC_AUDIO_ALSA_ZEROFILL=.*/ASYNC_AUDIO_ALSA_ZEROFILL=1/' /etc/default/svxlink
grep -q '^ASYNC_AUDIO_ALSA_ZEROFILL=' /etc/default/svxlink || echo 'ASYNC_AUDIO_ALSA_ZEROFILL=1' >> /etc/default/svxlink

svxlink --version || true
