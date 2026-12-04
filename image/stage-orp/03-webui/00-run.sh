#!/bin/bash -e
# Copy web UI and config files into the image (runs on the build host)

WWW="${ROOTFS_DIR}/var/www/openrepeater"
rm -rf "$WWW"
mkdir -p "$WWW"
cp -a files/webui/. "$WWW/"

install -m 644 files/nginx-openrepeater.conf "${ROOTFS_DIR}/etc/nginx/sites-available/openrepeater"
install -m 440 files/sudoers-openrepeater "${ROOTFS_DIR}/etc/sudoers.d/openrepeater"
install -m 644 files/udev-cm108.rules "${ROOTFS_DIR}/etc/udev/rules.d/90-orp-cm108.rules"
install -m 644 files/version "${ROOTFS_DIR}/etc/openrepeater-version"
install -D -m 664 files/useroptions.conf "${ROOTFS_DIR}/etc/openrepeater/useroptions.conf"
for d in "${ROOTFS_DIR}"/etc/php/*/fpm/conf.d "${ROOTFS_DIR}"/etc/php/*/cli/conf.d; do
	install -m 644 files/php-openrepeater.ini "$d/90-openrepeater.ini"
done
