<?php
/**
 * Sends the notifications for the events the bridge extension collected
 * within a minute (see bin/zigbee2mqttng_extension.mjs); an alarm comes at
 * once, alone.
 *
 * Usage: php notify.php offline:<device> battery:<device>:<level>
 *                       alarm:<device>:<art> update:<device>:<version> ...
 *        php notify.php haelt offline:<device> alarm:<device>:<art> ...
 *            everything that lasts, called every minute while a message waits
 *            for the end of the lock or the broker (meld_nachholen() in meldung.php)
 *        php notify.php erneut:<unix time of the first try>[:abgelegt] offline:<device> vorbei:offline:<device> ...
 *            the same events once more, because the answer did not come: only what did not go out since;
 *            abgelegt: the LoxBerry notification did, vorbei: over by now
 *        php notify.php glocke
 *            nothing new, only what the web server did not take
 *
 * Output: ABLEGEN before the LoxBerry notification, MELDUNG;STAND=1 at the end
 *
 * 4.2.5 (Gruppe 38, E2): the ways come from config/meldungen.json (Settings
 * tab, section "Notifications"), occasion x way - see
 * zng_meldungen_versenden() in include/Z2mBridge.php: LoxBerry notification,
 * SignalBot (its way "messages of other plugins", answer read for at most
 * 5 s) and the shared speech module 1.2.1 (not in the quiet time - except an
 * alarm). At most 10 Signal messages and 10 announcements per hour.
 */
require_once "loxberry_system.php";
require_once "loxberry_log.php";
require_once "loxberry_io.php";
require_once LBPBINDIR . "/defines.php";
require_once LBPBINDIR . "/zigbee2mqttng.php";
require_once LBPHTMLAUTHDIR . "/model/MqttConfig.php";
require_once LBPHTMLAUTHDIR . "/include/Z2mBridge.php";

$haelt = isset($argv[1]) && $argv[1] === "haelt";
$erneut = isset($argv[1]) && preg_match('/^erneut:(\d+)(:abgelegt)?\z/', $argv[1], $m) ? $m : array();
$anlaesse = zng_meldung_ereignisse(preg_replace('/^vorbei:/', '', array_slice($argv, $haelt || $erneut ? 2 : 1)));
list($meldungen, $mlage) = zng_meldungen_laden();
$faelle = array();
if (!empty($meldungen["spracheEin"]) && is_file(LBPHTMLAUTHDIR . "/sprachausgabe.php")) {
    require_once LBPHTMLAUTHDIR . "/sprachausgabe.php";
}
if ($haelt) {
    $faelle = zng_meldungen_nachholen($anlaesse, $meldungen);
    $anlaesse = array();
}
if (!$anlaesse && !$faelle) {
    zng_benachrichtigen();     // what the web server did not take
    echo "MELDUNG;STAND=1\n";
    exit(0);
}
$log = LBLog::newLog(["name" => "Service"]);
LOGSTART("Notifications");
$k = !empty($meldungen["spracheEin"]) && function_exists("ansage_hoerbar") ? zng_ansage_k() : null;
zng_meldungen_versenden($anlaesse, $meldungen, $mlage, date("H:i"), $k, zng_broker_credentials(MqttConfig::load()), $faelle,
    $erneut ? array("seit" => (int) $erneut[1], "abgelegt" => isset($erneut[2]), "vorbei" => zng_meldung_ereignisse(preg_replace('/^vorbei:/', '', preg_grep('/^vorbei:/', $argv)))) : array());
zng_benachrichtigen();
LOGEND("Notifications");
echo "MELDUNG;STAND=1\n";
exit(0);
