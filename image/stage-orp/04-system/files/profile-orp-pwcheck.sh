# OpenRepeater: remind to change the default password of the image
# (flag from orp-pwcheck at boot; hidden as soon as /etc/shadow changed after that)
if [ -f /run/orp-default-password ] && [ ! /etc/shadow -nt /run/orp-default-password ] \
	&& [ "$(id -un)" = "$(cat /run/orp-default-password)" ]; then
	printf '\n\033[1;31m*** The default password "openrepeater" is still set. Change it now with: passwd ***\033[0m\n\n'
fi
