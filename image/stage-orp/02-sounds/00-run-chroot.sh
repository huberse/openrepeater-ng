#!/bin/bash -e
# OpenRepeater voice prompts (en_US) for SVXLink, same set as the original installer
SOUNDS_DIR=/usr/share/svxlink/sounds
TMP="$(mktemp -d)"
git clone -q --depth 1 --branch 2019 https://github.com/OpenRepeater/orp-sounds.git "$TMP/orp-sounds-2019"
mkdir -p "$SOUNDS_DIR"
rm -rf "$SOUNDS_DIR/en_US"
mv "$TMP"/orp-sounds-2019/en_US "$SOUNDS_DIR/"
rm -rf "$TMP"

D="$SOUNDS_DIR/en_US"
for n in 0 1 2 3 4 5 6 7 8 9; do ln -sf "$D/Default/$n.wav" "$D/Default/phonetic_$n.wav"; done
ln -sf "$D/Default/O.wav" "$D/Default/oX.wav"
ln -sf "$D/Default/O.wav" "$D/Default/o.wav"
ln -sf "$D/MetarInfo/hours.wav" "$D/Default/hours.wav"
ln -sf "$D/MetarInfo/hour.wav" "$D/Default/hour.wav"
ln -sf "$D/Default/Hz.wav" "$D/Core/hz.wav"
ln -sf "$D/Core/repeater.wav" "$D/Default/repeater.wav"
# "minus" for negative numbers (playNumber), used by the RSSI signal report
ln -sf "$D/MetarInfo/minus.wav" "$D/Default/minus.wav"
