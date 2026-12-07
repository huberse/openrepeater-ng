#!/bin/bash -e
install -m 755 files/orp-firstboot.sh "${ROOTFS_DIR}/usr/local/sbin/orp-firstboot"
install -m 644 files/orp-firstboot.service "${ROOTFS_DIR}/etc/systemd/system/orp-firstboot.service"
install -m 644 files/orp-hat-init.service "${ROOTFS_DIR}/etc/systemd/system/orp-hat-init.service"
install -m 644 files/orp-powermon.service "${ROOTFS_DIR}/etc/systemd/system/orp-powermon.service"
install -m 644 files/orp-nextion.service "${ROOTFS_DIR}/etc/systemd/system/orp-nextion.service"
install -m 644 files/orp-rssi.service "${ROOTFS_DIR}/etc/systemd/system/orp-rssi.service"
install -m 755 files/orp-pwcheck.sh "${ROOTFS_DIR}/usr/local/sbin/orp-pwcheck"
install -m 644 files/orp-pwcheck.service "${ROOTFS_DIR}/etc/systemd/system/orp-pwcheck.service"
install -m 644 files/profile-orp-pwcheck.sh "${ROOTFS_DIR}/etc/profile.d/orp-pwcheck.sh"
install -m 644 files/modprobe-orp-alsa.conf "${ROOTFS_DIR}/etc/modprobe.d/orp-alsa.conf"
install -m 644 files/logrotate-svxlink "${ROOTFS_DIR}/etc/logrotate.d/svxlink"
install -d "${ROOTFS_DIR}/etc/systemd/journald.conf.d"
install -m 644 files/journald-orp.conf "${ROOTFS_DIR}/etc/systemd/journald.conf.d/orp.conf"
install -m 644 files/motd "${ROOTFS_DIR}/etc/motd"

# Raspberry Pi 4: no HDMI audio devices (keeps sound card numbering stable)
CFG="${ROOTFS_DIR}/boot/firmware/config.txt"
sed -i 's/^dtoverlay=vc4-kms-v3d$/dtoverlay=vc4-kms-v3d,noaudio/' "$CFG"

# I2C on the GPIO header (ADC for the RSSI meter, e.g. ADS1115); /dev/i2c-1 for user space
if grep -q '^#dtparam=i2c_arm=on' "$CFG"; then
	sed -i 's/^#dtparam=i2c_arm=on/dtparam=i2c_arm=on/' "$CFG"
elif ! grep -q '^dtparam=i2c_arm=on' "$CFG"; then
	echo 'dtparam=i2c_arm=on' >> "$CFG"
fi
echo i2c-dev > "${ROOTFS_DIR}/etc/modules-load.d/orp-i2c.conf"
