OpenRepeater NG **@VERSION@** for the Raspberry Pi 4 (Raspberry Pi OS Trixie, 64-bit) with SVXLink @SVXLINK@.

@PRERELEASE_NOTE@

## Installation

1. Download `@IMAGE@` below.
2. Flash it with Raspberry Pi Imager ("Use custom") or balenaEtcher.
3. Connect the sound card (USB or µSvxCard), boot, open `https://openrepeater.local/` (or the IP address) and accept the self-signed certificate.
4. Log in with **admin / openrepeater**. The first setup asks for the callsign, a new password and the audio board.

SSH: user `orp`, password `openrepeater` (if not set in Imager). Change it with `passwd`.

Check the download: `sha256sum -c SHA256SUMS`
