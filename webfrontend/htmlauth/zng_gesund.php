<?php
/* Die Fakten fuer den Healthcheck des LoxBerry (bin/gesund_linie.php, gesund.php). */
require_once 'loxberry_system.php';
require_once __DIR__ . '/gesund.php';
require_once LBPBINDIR . '/defines.php';
require_once LBPBINDIR . '/zigbee2mqttng.php';
require_once __DIR__ . '/model/MqttConfig.php';
require_once __DIR__ . '/model/ServiceConfig.php';

/** Satz aus der Sprachdatei, in derselben Sprache wie die Saetze von gesund.php. */
function zng_gesund_t($abschnitt, $schluessel)
{
    static $t = null;
    if ($t === null) {
        $t = parse_ini_file(LBHOMEDIR . '/templates/plugins/' . LBPPLUGINDIR . '/lang/language_' . gesund_sprache() . '.ini',
            true, INI_SCANNER_RAW);
    }
    return isset($t[$abschnitt][$schluessel]) ? (string) $t[$abschnitt][$schluessel] : $schluessel;
}

/** Laeuft zigbee2mqtt? Aus /proc, ohne systemctl. */
function zng_gesund_dienst()
{
    global $installDir;
    foreach (glob('/proc/[0-9]*/cmdline') ?: array() as $f) {
        if (strpos((string) @file_get_contents($f), $installDir . '/node/bin/node' . "\0") === 0) { return true; }
    }
    return false;
}

/**
 * Schluessel des Satzes, warum der letzte beendete Startversuch scheiterte, oder ''. Aeltere Fehler als das
 * Lebenszeichen $ts zaehlen nicht. Zeilen zu MQTT bleiben aussen vor: Auch der Broker meldet ECONNREFUSED.
 */
function zng_gesund_grund($ts)
{
    $datei = LBPLOGDIR . '/zigbee2mqtt.log';
    $n = is_file($datei) ? (int) @filesize($datei) : 0;
    $t = $n > 0 ? (string) @file_get_contents($datei, false, null, max(0, $n - 65536), 65536) : '';
    foreach (array_reverse(explode('Starting zigbee-herdsman (', $t)) as $versuch) {
        if (strpos($versuch, 'zigbee-herdsman started (') !== false) { return ''; }
        if (!preg_match_all('/^\[([\d :-]{19})\].*Failed to start zigbee-herdsman/m', $versuch, $m)) { continue; }
        if ((int) strtotime(end($m[1])) <= $ts) { return ''; }
        $versuch = preg_replace('/^.*\bMQTT\b.*$/m', '', $versuch);
        if (preg_match('/EZSP protocol version .*not supported/', $versuch)) { return 'FIRMWARE'; }
        $zu = '/\bE(HOSTUNREACH|NETUNREACH|CONNREFUSED|TIMEDOUT|NOENT|NOTFOUND|AI_AGAIN)\b|Failed to init port|Error while opening serialport'
            . '|cannot open |failed to start adapter connection/';
        return preg_match($zu, $versuch) ? 'STICK' : '';
    }
    return '';
}

/** array(unerreichbare, schwache Batterie, Anzahl der angelernten Geraete) */
function zng_gesund_geraete($liste, $mit_erreichbar)
{
    global $serviceConfigFile, $availabilityFile;
    list($m) = zng_meldungen_laden();
    $da = $mit_erreichbar ? (array) zng_read_json($availabilityFile, array()) : array();
    $werte = (array) zng_read_json(dirname($serviceConfigFile) . '/state.json', array());
    $still = array();
    $leer = array();
    $n = 0;
    foreach ((array) $liste as $d) {
        if (!isset($d['type'], $d['ieee_address']) || $d['type'] === 'Coordinator' || !empty($d['disabled'])) { continue; }
        $n++;
        $name = isset($d['friendly_name']) ? (string) $d['friendly_name'] : (string) $d['ieee_address'];
        if (isset($da[$name]) && !$da[$name]) { $still[] = $name; }
        $w = isset($werte[$d['ieee_address']]['battery']) ? $werte[$d['ieee_address']]['battery'] : null;
        if (is_numeric($w) && $w <= (int) $m['batterieSchwelle']) { $leer[] = $name; }
    }
    return array($still, $leer, $n);
}

/** Schreibt nichts, kein Netz. Das Lebenszeichen kommt jede Minute (HEARTBEAT_MS der Erweiterung). */
function zng_gesund_lage()
{
    global $bridgeDevicesFile, $bridgeStatusFile, $hausNamesFile, $meldungenFile;
    $lage = zng_konfig_lage();
    foreach ($lage as $name => $l) {
        if ($l === 'fehlt' && is_file(zng_zweitschrift_pfad(zng_konfig_ordner(), $name))) { $lage[$name] = 'kaputt'; }
    }
    $gesperrt = is_file(zng_startsperre_datei());
    $mqtt = MqttConfig::load();
    $dienst = ServiceConfig::load();
    $liste = zng_read_json($bridgeDevicesFile, null);
    $status = (array) zng_read_json($bridgeStatusFile, array());
    $kaputt = in_array('kaputt', $lage, true);
    $bereit = $gesperrt || $kaputt || is_array($liste) || trim((string) $dienst->port) !== '';

    $ts = isset($status['heartbeat']['ts']) ? (int) $status['heartbeat']['ts'] : 0;
    $alter = $ts > 0 ? max(0, time() - $ts) : -1;
    $b = array(gesund_b_konfig($lage['mqtt.json'] === 'kaputt' || $lage['service.json'] === 'kaputt'),
        zng_konfig_verloren($meldungenFile, 'json', zng_konfig_ordner(), 'meldungen.json') ? array(3, gesund_t('KONFIG_FEHLT')) : null);
    if ($gesperrt) { $b[] = array(3, zng_gesund_t('GESUND', 'SPERRE')); }
    elseif ($lage['configuration.yaml'] === 'kaputt') { $b[] = array(3, zng_gesund_t('GESUND', 'NETZDATEN')); }

    if (!$bereit) {
        $b[] = gesund_b_einrichten(zng_gesund_t('ServiceConfig', 'LabelPort'));
    } elseif (!$gesperrt && zng_angehalten($ts) && !zng_gesund_dienst()) {
        $b[] = gesund_b_dienst(false, false);
    } elseif (!$gesperrt && ($alter < 0 || $alter > 300)) {
        $grund = zng_gesund_grund($ts);
        $f = $grund === '' && zng_gesund_dienst() ? gesund_b_alter('LEBEN', $alter, 600, 300) : gesund_b_dienst(true, false);
        if ($grund !== '') { $f[1] .= ' ' . zng_gesund_t('GESUND', $grund); }
        $b[] = $f;
    } elseif (!$gesperrt) {
        list($still, $leer, $n) = zng_gesund_geraete($liste, is_enabled($dienst->availability));
        if ($n === 0) { $b[] = array(6, zng_gesund_t('GESUND', 'KEINS')); }
        $b[] = $n > 1 && count($still) === $n ? array(gesund_hochfahren('DIENST_FOLGT') !== null ? 6 : 3, zng_gesund_t('GESUND', 'ALLE_STUMM'))
            : gesund_b_stumm($still);
        if ($leer) { $b[] = array(6, sprintf(zng_gesund_t('GESUND', 'BATTERIE'), gesund_aufzaehlung($leer))); }
        if (!empty($status['conflicts'])) { $b[] = array(4, zng_gesund_t('GESUND', 'HAUS_FREMD')); }
        $falsch = zng_haus_abgewiesen($mqtt, (array) $liste, zng_read_json($hausNamesFile, array()));
        if ($falsch) { $b[] = array(4, sprintf(zng_gesund_t('GESUND', 'HAUS_NAME'), gesund_aufzaehlung(array_column($falsch, 'geraet')))); }
    }
    $gateway = is_enabled($mqtt->usemqttgateway);
    $anmelden = $gateway && is_enabled($mqtt->registerMqttTopic) && (string) $mqtt->topic !== '';
    return array('bereit' => $bereit, 'befunde' => $b, 'gut' => gesund_gut('LEBEN', $alter), 'mqtt' => $gateway ? 'broker' : '',
        'haken' => $anmelden ? zng_v2_haken_soll($mqtt->topic, (array) $liste, is_enabled($dienst->availability)) : null);
}
