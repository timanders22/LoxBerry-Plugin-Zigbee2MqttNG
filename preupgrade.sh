#!/bin/sh

# Bash script which is executed in case of an update (if this plugin is already
# installed on the system). This script is executed as very first step (*BEFORE*
# preinstall.sh) and can be used e.g. to save existing configfiles to /tmp
# during installation. Use with caution and remember, that all systems may be
# different!
#
# Exit code must be 0 if executed successfull.
# Exit code 1 gives a warning but continues installation.
# Exit code 2 cancels installation.
#
# Will be executed as user "loxberry".
#
# You can use all vars from /etc/environment in this script.
#
# We add 5 additional arguments when executing this script:
# command <TEMPFOLDER> <NAME> <FOLDER> <VERSION> <BASEFOLDER>
#
# For logging, print to STDOUT. You can use the following tags for showing
# different colorized information during plugin installation:
#
# <OK> This was ok!"
# <INFO> This is just for your information."
# <WARNING> This is a warning!"
# <ERROR> This is an error!"
# <FAIL> This is a fail!"

# To use important variables from command line use the following code:
# [upgrade_daten] Argumente des Installers festhalten - unten sichert der gemeinsame Baustein
# [upgrade_daten] upgrade_daten.sh (neben diesem Skript) den ganzen Datenordner.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] || { echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - das Paket ist unvollstaendig, nichts angefasst."; exit 2; }
# [upgrade_daten] Einstellungen und Dienstmerker festhalten; nach einem abgebrochenen Update zuerst dessen Stand herstellen.
. "$(dirname "$0")/upgrade_daten.sh" && upgrade_daten_anfang "$UPGD_ORDNER" "$UPGD_WURZEL" "$(dirname "$0")"

COMMAND=$0  # Zero argument is shell command
PTEMPDIR=$1 # First argument is temp folder during install
PSHNAME=$2  # Second argument is Plugin-Name for scipts etc.
PDIR=$3     # Third argument is Plugin installation folder
PVERSION=$4 # Forth argument is Plugin version
#LBHOMEDIR=$5 # Comes from /etc/environment now. Fifth argument is
PTEMPPATH=$6  # Sixth argument is full temp path during install (see also $1)

# Base folder of LoxBerry

# 4.2.5 (Gruppe 38, V6): the LoxBerry home comes from /etc/environment; the
# installer passes it as fifth argument too (plugininstall.pl). Without both,
# and with a folder that is not the own one, nothing is done - a path built
# from an empty variable would be "/zigbee2mqttng" (chown -R as root).
LBHOMEDIR="${LBHOMEDIR:-$5}"
case "$PDIR" in zigbee2mqttng) ;; *) echo "<FAIL> unexpected plugin folder '$PDIR'"; exit 2;; esac
case "$LBHOMEDIR" in /?*) ;; *) echo "<FAIL> LoxBerry home folder unknown"; exit 2;; esac
LBPCGI="${LBPCGI:-$LBHOMEDIR/webfrontend/htmlauth/plugins}"
LBPHTML="${LBPHTML:-$LBHOMEDIR/webfrontend/html/plugins}"
LBPTEMPL="${LBPTEMPL:-$LBHOMEDIR/templates/plugins}"
LBPDATA="${LBPDATA:-$LBHOMEDIR/data/plugins}"
LBPLOG="${LBPLOG:-$LBHOMEDIR/log/plugins}"
LBPCONFIG="${LBPCONFIG:-$LBHOMEDIR/config/plugins}"
LBPSBIN="${LBPSBIN:-$LBHOMEDIR/sbin/plugins}"
LBPBIN="${LBPBIN:-$LBHOMEDIR/bin/plugins}"

# Combine them with /etc/environment
PCGI=$LBPCGI/$PDIR
PHTML=$LBPHTML/$PDIR
PTEMPL=$LBPTEMPL/$PDIR
PDATA=$LBPDATA/$PDIR
PLOG=$LBPLOG/$PDIR # Note! This is stored on a Ramdisk now!
PCONFIG=$LBPCONFIG/$PDIR
PSBIN=$LBPSBIN/$PDIR
PBIN=$LBPBIN/$PDIR

# 4.2.5 (Gruppe 38, V5, Regeln/06): marker "was running before". It lies NEXT
# TO the config folder, so it survives purge_installation; postroot.sh starts
# zigbee2mqtt after the update only with it (or on a fresh installation) and
# removes it. A service stopped on purpose stays stopped. preroot.sh runs
# BEFORE this script and stops the service - it writes the marker; here it is
# only written if the service still runs (preroot could not stop it).
LIEF_VORHER="$LBPCONFIG/$PDIR.lief_vorher"
MARKE="$LBPDATA/$PDIR.upgrade_laeuft"
wieder_starten() {
    # without the link to the data folder zigbee2mqtt would start with an empty network
    WS_RC=0
    # zigbee2mqttng.service needs it, also when an earlier update removed the bin folder
    [ -f "$PBIN/daten_zurueck.sh" ] || { mkdir -p "$PBIN" && cp "${PTEMPPATH}/bin/daten_zurueck.sh" "$PBIN/"; }
    sh "${PTEMPPATH}/bin/daten_zurueck.sh" "$PDATA" || WS_RC=1
    if [ "$GESTOPPT" = "1" ] || [ -f "$LIEF_VORHER" ]; then
        if [ "$WS_RC" = 0 ] && sudo -n systemctl start zigbee2mqttng >/dev/null 2>&1; then
            echo "<INFO> zigbee2mqtt started again"
        else
            echo "<WARNING> zigbee2mqtt could not be started again - start it on the Settings tab"
            WS_RC=1
        fi
    fi
    rm -f "$LIEF_VORHER"
    return $WS_RC
}
abbrechen() {
    echo "<FAIL> $1"
    echo "<FAIL> The update is cancelled, nothing was changed. The Zigbee network stays as it is."
    rm -f "$MARKE"
    rm -rf "$LBPDATA/$PDIR.upgrade_anfang"
    wieder_starten
    exit 2
}
GESTOPPT=0
date +%s > "$MARKE" || echo "<WARNING> The marker $MARKE could not be written"

#source version file
. ${PTEMPPATH}/version.sh

echo "<INFO> Checking if zigbee2mqtt repository is reachable before upgrade"
git ls-remote --exit-code https://github.com/Koenkk/zigbee2mqtt.git refs/tags/$ZIGBEE2MQTT_VERSION
retVal=$?
if [ $retVal -ne 0 ]; then
    abbrechen "Could not reach zigbee2mqtt repository. Please check if your loxberry has an internet connection."
fi

# 4.1.1 (B5): the installer removes config/ and data/ of the plugin right
# after this script. The copy below holds the network key - it is checked,
# and if it is incomplete the update is cancelled (exit 2) instead of
# going on without the Zigbee network. zigbee2mqtt is stopped first, so the
# files do not change while they are copied (preroot.sh would stop it a
# moment later anyway); on a cancelled update it is started again.
SICHERUNG=/tmp/${PTEMPDIR}_upgrade
if systemctl is-active --quiet zigbee2mqttng; then
    if (umask 077; date +%s > "$LIEF_VORHER"); then
        echo "<INFO> zigbee2mqtt runs - it is started again after the update"
    else
        echo "<WARNING> The marker $LIEF_VORHER could not be written - zigbee2mqtt stays stopped after the update, start it on the Settings tab"
    fi
    echo "<INFO> Stopping zigbee2mqtt for the backup"
    if timeout 60 sudo -n systemctl stop zigbee2mqttng >/dev/null 2>&1; then
        GESTOPPT=1
    else
        echo "<WARNING> zigbee2mqtt could not be stopped - its files are copied while it runs"
    fi
fi

echo "<INFO> Creating temporary folders for upgrading"
# The copy holds the network key and the broker password: only for loxberry
umask 077
mkdir "$SICHERUNG" "$SICHERUNG/config" "$SICHERUNG/data" || abbrechen "Could not create $SICHERUNG"

echo "<INFO> Backing up existing files"
# after a first installation or an update cut short the two folders may be missing
mkdir -p "$PCONFIG" "$PDATA"
cp -p -r "$PCONFIG/" "$SICHERUNG/config" || abbrechen "Copying $PCONFIG failed (disk full?)"
cp -p -r "$PDATA/" "$SICHERUNG/data" || abbrechen "Copying $PDATA failed (disk full?)"

# Check: every file of config/ and the files that hold the network must be
# in the copy, byte for byte
for f in "$PCONFIG"/*; do
    [ -f "$f" ] || continue
    cmp -s "$f" "$SICHERUNG/config/$PDIR/$(basename "$f")" || abbrechen "Backup of $(basename "$f") is incomplete"
done
for f in configuration.yaml coordinator_backup.json database.db devices.yaml groups.yaml; do
    [ -f "$PDATA/$f" ] || continue
    cmp -s "$PDATA/$f" "$SICHERUNG/data/$PDIR/$f" || abbrechen "Backup of $f is incomplete"
done
echo "<OK> Backup checked: $(find "$SICHERUNG" -type f | wc -l) files in $SICHERUNG"

# Second copies next to the config folder - the second line of defence if
# the copy above is lost (B3)
php "$PTEMPPATH/bin/zweitschrift.php" ziehen "$PCONFIG" "$PDATA"

# 4.2.14: error path for the shared module upgrade_daten.sh 1.1.0 (Regeln/06). If saving the data
# folder fails below, the module cancels the update with exit 2 and the installed version stays.
# zigbee2mqtt was stopped above (or by preroot.sh) - without this path it would stay stopped, because
# abbrechen() is never reached behind "|| exit 2". It does what abbrechen() does, without the exit.
upgd_bei_fehler() {
    echo "<FAIL> The update is cancelled, nothing was changed. The Zigbee network stays as it is."
    wieder_starten
}

# Exit with Status 0
# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): den ganzen Datenordner
# [upgrade_daten] neben den Ordner sichern; misslingt das, bricht die Aktualisierung mit Rueckgabe 2 ab.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
else
    echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt installiert."
    exit 2
fi
exit 0
