#!/bin/bash
# Warn at login while the first user still has the default password of the image.
# Runs as root at boot; writes a flag that /etc/profile.d/orp-pwcheck.sh reads.
FLAG=/run/orp-default-password
USER_NAME="$(getent passwd 1000 | cut -d: -f1)"
DEFAULT_PW="openrepeater"
rm -f "$FLAG"
[ -n "$USER_NAME" ] || exit 0
HASH="$(getent shadow "$USER_NAME" | cut -d: -f2)"
case "$HASH" in ''|'!'*|'*'*) exit 0;; esac
# perl crypt() uses the system libcrypt (yescrypt, sha512 ...): same hash = same password
if [ "$(perl -e 'print crypt($ARGV[0], $ARGV[1])' "$DEFAULT_PW" "$HASH")" = "$HASH" ]; then
	echo "$USER_NAME" > "$FLAG"
	chmod 644 "$FLAG"
fi
exit 0
