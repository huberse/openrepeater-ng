#!/bin/bash -e
# Pass the SVXLink version (written by image/build.sh) and the build script into the chroot
install -m 644 svxlink-version "${ROOTFS_DIR}/tmp/svxlink-version"
install -m 755 files/build-svxlink.sh "${ROOTFS_DIR}/tmp/build-svxlink.sh"
