<?php
/** Schaubild der Linie: was gezeigt wird. Zeichnen und Rechnen macht schaubild.php. */
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('zng_schaubild')) {

function zng_schaubild_laden()
{
    if (function_exists('zng_t') && function_exists('zng_meldungen_laden')) { return; }
    global $L, $configfile, $meldungenFile, $serviceConfigFile, $bridgeDevicesFile, $availabilityFile;
    require_once 'loxberry_system.php';
    require_once LBPBINDIR . '/defines.php';
    require_once LBPBINDIR . '/zigbee2mqttng.php';
    require_once __DIR__ . '/zng_bereiche.php';
}

/** Die gekoppelten Geraete mit den zuletzt gemerkten Werten; das schwaechste zuerst, Geraete ohne Wert am Ende. */
function zng_schaubild_geraete()
{
    global $serviceConfigFile, $bridgeDevicesFile, $availabilityFile;
    $werte = zng_read_json(dirname($serviceConfigFile) . '/state.json', array());
    $da = zng_read_json($availabilityFile, array());
    $aus = array();
    foreach ((array) zng_read_json($bridgeDevicesFile, array()) as $g) {
        if (!is_array($g) || !isset($g['type'], $g['ieee_address']) || $g['type'] === 'Coordinator' || !empty($g['disabled'])) { continue; }
        $w = isset($werte[$g['ieee_address']]) && is_array($werte[$g['ieee_address']]) ? $werte[$g['ieee_address']] : array();
        $name = isset($g['friendly_name']) ? (string) $g['friendly_name'] : (string) $g['ieee_address'];
        $zahl = function ($k, $max) use ($w) { return isset($w[$k]) && is_numeric($w[$k]) && $w[$k] >= 0 && $w[$k] <= $max ? (int) round($w[$k]) : null; };
        $gesehen = isset($w['last_seen']) ? (is_numeric($w['last_seen']) ? (int) ($w['last_seen'] / 1000) : (int) strtotime((string) $w['last_seen'])) : 0;
        $aus[] = array('name' => $name, 'funk' => $zahl('linkquality', 255), 'batterie' => $zahl('battery', 100), 'da' => is_array($da) && isset($da[$name]) ? (bool) $da[$name] : null, 'gesehen' => $gesehen > 0 ? $gesehen : null);
    }
    return $aus;
}

function zng_schaubild_ordnen(array $g, $feld)
{
    $g = array_values(array_filter($g, function ($x) use ($feld) { return $x[$feld] !== null; }));
    usort($g, function ($a, $b) use ($feld) { return $a[$feld] === $b[$feld] ? strcasecmp($a['name'], $b['name']) : $a[$feld] - $b[$feld]; });
    return $g;
}

function zng_schaubild_balken(array $g, $feld, $art)
{
    $aus = array();
    foreach ($g as $i => $x) { $aus[] = array('name' => (string) ($i + 1), 'text' => $x['name'], 'wert' => $x[$feld], 'art' => $art($x)); }
    return $aus;
}

function zng_schaubild()
{
    global $serviceConfigFile, $bridgeDevicesFile, $availabilityFile;
    $hoechstens = 40;
    list($m) = zng_meldungen_laden();
    $schwelle = max(1, min(99, (int) $m['batterieSchwelle']));
    $g = zng_schaubild_geraete();
    $datei = dirname($serviceConfigFile) . '/state.json';
    $mehr = function ($zeigt, $n) { return $n > $zeigt ? ' ' . sprintf(zng_t('BILD.MEHR'), $zeigt, $n) : ''; };
    $funk = zng_schaubild_ordnen($g, 'funk');
    $batterie = zng_schaubild_ordnen($g, 'batterie');
    $karten = array();
    foreach ($g as $x) {
        $grund = array();
        if ($x['da'] === false) { $grund[] = zng_t('BILD.WEG'); }
        if ($x['funk'] !== null && $x['funk'] < 50) { $grund[] = zng_t('BILD.G_FUNK'); }
        if ($x['batterie'] !== null && $x['batterie'] <= $schwelle) { $grund[] = zng_t('BILD.G_BATTERIE'); }
        if (!$grund) { continue; }
        $karten[] = array('name' => $x['name'], 'lage' => $x['da'] === false ? 'fehler' : 'warn', 'text' => implode(', ', $grund), 'werte' => array(
            array(zng_t('BILD.FUNK'), $x['funk'] === null ? '–' : $x['funk'] . ' LQI'), array(zng_t('BILD.BATTERIE'), $x['batterie'] === null ? '–' : $x['batterie'] . ' %'),
            array(zng_t('BILD.GESEHEN'), $x['gesehen'] === null ? '–' : date('d.m.Y H:i', $x['gesehen']))));
    }
    usort($karten, function ($a, $b) { return strcmp($a['lage'], $b['lage']) ?: strcasecmp($a['name'], $b['name']); });
    $leer = !is_file($bridgeDevicesFile) ? zng_t('BILD.LEER') : '';
    return array('stand' => is_file($datei) ? (int) filemtime($datei) : null, 'alt_ab' => 900, 'teile' => array(
        array('art' => 'karten', 'id' => 'achtung', 'titel' => zng_t('BILD.T_ACHTUNG'), 'text' => sprintf(zng_t('BILD.X_ACHTUNG'), $schwelle) . $mehr(24, count($karten)) . (is_file($availabilityFile) ? '' : ' ' . zng_t('BILD.UNBEKANNT')),
            'karten' => array_slice($karten, 0, 24), 'leer' => $leer !== '' ? $leer : zng_t('BILD.LEER_ACHTUNG')),
        array('art' => 'balken', 'id' => 'funk', 'titel' => zng_t('BILD.T_FUNK'), 'text' => zng_t('BILD.X_FUNK') . $mehr($hoechstens, count($funk)), 'einheit' => 'LQI', 'min' => 0,
            'balken' => zng_schaubild_balken(array_slice($funk, 0, $hoechstens), 'funk', function ($x) { return $x['da'] === false ? 'grau' : ($x['funk'] >= 100 ? 'gut' : ($x['funk'] >= 50 ? 'warn' : 'schlecht')); }),
            'legende' => array('schlecht' => zng_t('BILD.L_SCHWACH'), 'warn' => zng_t('BILD.L_MITTEL'), 'gut' => zng_t('BILD.L_GUT'), 'grau' => zng_t('BILD.WEG')), 'leer' => $leer !== '' ? $leer : zng_t('BILD.LEER_FUNK')),
        array('art' => 'balken', 'id' => 'batterie', 'titel' => zng_t('BILD.T_BATTERIE'), 'text' => zng_t('BILD.X_BATTERIE') . $mehr($hoechstens, count($batterie)), 'einheit' => '%', 'min' => 0, 'max' => 100,
            'balken' => zng_schaubild_balken(array_slice($batterie, 0, $hoechstens), 'batterie', function ($x) use ($schwelle) { return $x['batterie'] <= $schwelle ? 'schlecht' : 'gut'; }),
            'linien' => array(array('name' => zng_t('BILD.SCHWELLE'), 'wert' => $schwelle, 'art' => 'warn')), 'leer' => $leer !== '' ? $leer : zng_t('BILD.LEER_BATTERIE'))));
}

function zng_schaubild_speichern($block)
{
    list($m, $lage) = zng_meldungen_laden();
    if ($lage === 'kaputt') { return zng_t('BILD.F_KAPUTT'); }
    $m['schaubild'] = $block;
    return zng_meldungen_speichern($m) ? true : sprintf(zng_t('Konfig.Schreibfehler'), 'meldungen.json');
}

}
zng_schaubild_laden();
return array(
    't' => 'zng_t',
    'titel' => 'Zigbee2MqttNG',
    'bild' => 'zng_schaubild',
    'cfg' => function () { list($m) = zng_meldungen_laden(); return array('schaubild' => $m['schaubild']); },
    'speichern' => 'zng_schaubild_speichern',
);
