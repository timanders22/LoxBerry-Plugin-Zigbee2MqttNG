#!/bin/sh
# Before every start of zigbee2mqtt: links the data folder ($1), and brings back once what an update cut
# short took from it - missing, empty and half-written files. database.db comes last.
D="$1"
S="$1.upgrade_daten"
L=/opt/zigbee2mqttng/data
if [ -d "${L%/*}" ] && [ ! -L "$L" ]; then
    if [ -e "$L" ]; then
        B="$D.beiseite.$(date +%s)"
        mv "$L" "$B" || exit 1
        echo "<WARNING> $L was a folder of its own - it lies in $B now"
    fi
    ln -s "$D" "$L" || exit 1
fi
[ -f "$S/offen" ] && [ -s "$S/daten/database.db" ] || exit 0
mkdir -p "$D" || exit 1
fehlt() {
    [ -f "$D/$1" ] || return 0
    ! cmp -s "$S/daten/$1" "$D/$1" || return 1
    [ "$(tr -d '\000' < "$D/$1" | head -c 1 | wc -c)" != 0 ] || return 0
    cmp -s -n "$(stat -c %s "$D/$1")" "$S/daten/$1" "$D/$1"
}
( cd "$S/daten" && find . -type f ) | while IFS= read -r f; do ! fehlt "$f" || printf '%s\n' "$f"; done > "$S/fehlt" || exit 1
[ -s "$S/fehlt" ] || exit 0
while IFS= read -r f; do
    mkdir -p "$(dirname "$D/$f")" && cp -a "$S/daten/$f" "$D/$f.teil" || exit 1
done < "$S/fehlt"
sync -f "$D"
while IFS= read -r f; do
    [ "$f" = ./database.db ] || mv -f "$D/$f.teil" "$D/$f" || exit 1
done < "$S/fehlt"
sync -f "$D"
[ ! -f "$D/database.db.teil" ] || mv -f "$D/database.db.teil" "$D/database.db" || exit 1
sync -f "$D"
true > "$S/beiseite" && rm -f "$S/offen"
echo "<INFO> Data folder restored from $S"
