<?php
/**
 * Helpers shared by update-config.php and the web frontend.
 *
 * Expects defines.php to be loaded.
 */
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 4.2.21, Regeln/07)
require_once __DIR__ . '/schaubild.php';

/**
 * 4.1.1 (B7): heartbeat of the extension below <topic>/ - must match
 * HEARTBEAT_TOPIC in zigbee2mqttng_extension.mjs
 */
const ZNG_LEBENSZEICHEN = "zigbee2mqttng";

/** File a LoxBerry notification; what the web server does not take waits. Without text: only the next try for what waits. */
function zng_benachrichtigen($text = null, $fehler = false)
{
    require_once LBPHTMLAUTHDIR . "/meldung.php";
    return meld_glocke($text === null ? null : array("PACKAGE" => LBPPLUGINDIR, "NAME" => "zigbee", "MESSAGE" => $text, "SEVERITY" => $fehler ? 3 : 6),
        is_dir(LBPDATADIR) ? LBPDATADIR : "");
}

/**
 * Reads a json file, returns $default when it is missing or broken
 */
function zng_read_json($file, $default = null)
{
    if (!is_file($file)) {
        return $default;
    }
    $data = json_decode(file_get_contents($file), true);
    return $data === null ? $default : $data;
}

/**
 * Writes a file only when its content changed. The MQTT gateway watches the
 * subscription file and reloads on every write, so unchanged content is kept.
 * 4.2.5 (Gruppe 38, V9): in one piece - first <file>.tmp.<pid>, then
 * rename(); on failure the .tmp is removed and false is returned (the old
 * file stays). Same as writeIfChanged() in zigbee2mqttng_extension.mjs.
 * Returns true only when the file was written.
 */
function zng_write_if_changed($file, $content)
{
    $content = (string) $content;
    if (is_file($file) && @file_get_contents($file) === $content) {
        return false;
    }
    $tmp = $file . ".tmp." . getmypid();
    if (@file_put_contents($tmp, $content) !== strlen($content) || !@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * True if a topic part can be used in a subscription (no wildcards)
 */
function zng_topic_ok($name)
{
    return is_string($name) && $name !== "" && strpbrk($name, "+#") === false;
}

/**
 * Name of a value as the MQTT gateway forwards it (virtual HTTP input,
 * mqtt_resetaftersend.cfg): "/", " " and "%" become "_", nothing else changes.
 * 4.2.4 (Gruppe 5, Entwurf zb E8): spaces too, as the gateway does (V2 build_vi_name; V1 the same) - until
 * 4.2.3 a device "Flur Taster" got a wrong name in table, template and mqtt_resetaftersend.cfg.
 * Must give the same result as gatewayName() in zigbee2mqttng_extension.mjs.
 */
function zng_gateway_name($topic)
{
    return str_replace(array("/", " ", "%"), "_", (string) $topic);
}

/**
 * True if an action value can be used as topic level
 */
function zng_action_ok($value)
{
    return is_string($value) && preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $value);
}

/**
 * Action values a device can send (expose "action" of type enum)
 * Must give the same result as actionValues() in zigbee2mqttng_extension.mjs.
 */
function zng_action_values($device)
{
    $values = array();
    $walk = function ($exposes) use (&$walk, &$values) {
        foreach ((array) $exposes as $e) {
            if (isset($e["features"]) && is_array($e["features"])) {
                $walk($e["features"]);
            } elseif (isset($e["property"]) && $e["property"] === "action" && isset($e["type"]) && $e["type"] === "enum" && isset($e["values"]) && is_array($e["values"])) {
                foreach ($e["values"] as $v) {
                    if (zng_action_ok($v) && !in_array((string) $v, $values, true)) {
                        $values[] = (string) $v;
                    }
                }
            }
        }
    };
    $walk(isset($device["definition"]["exposes"]) ? $device["definition"]["exposes"] : array());
    return $values;
}

/**
 * 4.2.5 (Gruppe 38, E4): does the device support OTA (bridge/devices,
 * definition.supports_ota - checked in zigbee2mqtt 2.14.4,
 * lib/extension/bridge.ts)? Same as supportsOta() in the extension.
 */
function zng_supports_ota($device)
{
    return isset($device["definition"]["supports_ota"]) && $device["definition"]["supports_ota"] === true;
}

/**
 * 4.2.5 (Gruppe 38, E1): fields of the house topics klima, wetter and alarm.
 * One row: families ("kw" = klima and wetter, "k" = klima only, "a" =
 * alarm), field, property in the exposes, unit required ("" = any), kind
 * (z1 number with one decimal, z0 whole number, b yes/no), no statement,
 * lowest and highest plausible value. Zigbee sensors like to report 0 % or
 * -40 °C when the battery dies - values outside the limits are "no statement".
 * VOC: passed on unchanged in the unit the device reports, the unit is in
 * the name: µg/m³ (default of herdsman-converters e.voc()) -> voc_ugm3, ppb
 * (e.voc().withUnit("ppb")) -> voc_ppb. Never converted - ppb <-> µg/m³
 * depends on the gas mixture. VOC without a unit or with another unit gets
 * no field.
 * MUST BE WORD FOR WORD THE SAME AS HAUS_FELDER IN zigbee2mqttng_extension.mjs
 * (the Test tab compares both, zng_haus_felder_gleich()).
 */
function zng_haus_felder()
{
    // HAUS_FELDER BEGIN
    $zeilen = array(
        array("kw", "temperatur", "temperature", "", "z1", -999, -60, 100),
        array("kw", "feuchte", "humidity", "", "z0", -1, 0, 100),
        array("kw", "druck", "pressure", "hPa", "z1", -1, 300, 1200),
        array("kw", "helligkeit", "illuminance", "lx", "z0", -1, 0, 200000),
        array("k", "co2", "co2", "", "z0", -1, 0, 10000),
        array("k", "voc_ugm3", "voc", "µg/m³", "z0", -1, 0, 60000),
        array("k", "voc_ppb", "voc", "ppb", "z0", -1, 0, 60000),
        array("k", "pm25", "pm25", "", "z0", -1, 0, 1000),
        array("a", "rauch", "smoke", "", "b", -1, 0, 1),
        array("a", "wasser", "water_leak", "", "b", -1, 0, 1),
        array("a", "gas", "gas", "", "b", -1, 0, 1),
        array("a", "co", "carbon_monoxide", "", "b", -1, 0, 1),
    );
    // HAUS_FELDER END
    return $zeilen;
}

/**
 * 4.2.5 (E1): the two tables (PHP and the extension) as text, normalised
 * (array( ) -> [ ], spaces), between the markers HAUS_FELDER BEGIN/END.
 * Two independent texts - the PHP table is NOT read from the extension.
 * Returns array(bool same, rows PHP, rows extension).
 */
function zng_haus_felder_gleich($phpDatei, $mjsDatei)
{
    $ziehen = function ($datei) {
        $s = (string) @file_get_contents($datei);
        if (!preg_match('#HAUS_FELDER BEGIN(.*?)//\s*HAUS_FELDER END#s', $s, $m)) {
            return array();
        }
        $zeilen = array();
        foreach (preg_split('/\r?\n/', $m[1]) as $z) {
            $z = trim($z);
            if (strpos($z, '"') === false) {
                continue;
            }
            $z = str_replace(array("array(", ")"), array("[", "]"), $z);
            $zeilen[] = preg_replace('/\s+/', '', rtrim($z, ","));
        }
        return $zeilen;
    };
    $a = $ziehen($phpDatei);
    $b = $ziehen($mjsDatei);
    return array($a !== array() && $a === $b, count($a), count($b));
}

/**
 * 4.2.5 (E1): the rows of zng_haus_felder() a device has in its exposes
 * (also nested in features), in the order of the table. Same as
 * hausFelderGeraet() in the extension.
 */
function zng_haus_geraet_felder($device)
{
    $gefunden = array();
    $walk = function ($exposes) use (&$walk, &$gefunden) {
        foreach ((array) $exposes as $e) {
            if (isset($e["features"]) && is_array($e["features"])) {
                $walk($e["features"]);
                continue;
            }
            foreach (zng_haus_felder() as $i => $r) {
                if (!isset($e["property"]) || $e["property"] !== $r[2] || isset($gefunden[$i])) {
                    continue;
                }
                $typ = isset($e["type"]) ? $e["type"] : "";
                if ($r[4] === "b" ? $typ !== "binary" : $typ !== "numeric") {
                    continue;
                }
                if ($r[3] !== "" && (!isset($e["unit"]) || $e["unit"] !== $r[3])) {
                    continue;
                }
                $gefunden[$i] = true;
            }
        }
    };
    $walk(isset($device["definition"]["exposes"]) ? $device["definition"]["exposes"] : array());
    $liste = array();
    foreach (zng_haus_felder() as $i => $r) {
        if (isset($gefunden[$i])) {
            $liste[] = $r;
        }
    }
    return $liste;
}

/** 4.2.5 (E1): a raw state value as the house value (rounded, plausible, else no statement). Same as hausWert(). */
function zng_haus_wert($r, $roh)
{
    if ($r[4] === "b") {
        if ($roh === true) {
            return 1;
        }
        return $roh === false ? 0 : $r[5];
    }
    if (!(is_int($roh) || is_float($roh)) || is_nan((float) $roh) || $roh < $r[6] || $roh > $r[7]) {
        return $r[5];
    }
    return $r[4] === "z1" ? round($roh, 1) : (int) round($roh);
}

/** 4.2.5 (E1): klima, wetter or aus for a device - the choice in hausBereiche, else klima with a klima field. */
function zng_haus_bereich($ieee, $felder, $bereiche)
{
    $b = is_array($bereiche) && isset($bereiche[$ieee]) ? $bereiche[$ieee] : null;
    if (in_array($b, array("klima", "wetter", "aus"), true)) {
        return $b;
    }
    foreach ($felder as $r) {
        if ($r[0] === "kw" || $r[0] === "k") {
            return "klima";
        }
    }
    return "aus";
}

/** 4.2.5 (E1): a device address as bridge/devices names it: 0x and 16 hex digits */
function zng_ieee_ok($ieee)
{
    return is_string($ieee) && preg_match('/^0x[0-9a-f]{16}\z/', $ieee) === 1;
}

/**
 * 4.2.5 (E1): the table "Devices for the house topics" from the form. Rows
 * with a hidden index: hausGeraet[i] (IEEE), hausBereich[i] (klima, wetter,
 * aus) and hausAlarm[i] (on/true when ticked). Every IEEE must be a device
 * of the list; a device twice (e.g. once klima, once wetter) is refused - a
 * device is in klima OR wetter, never in both.
 * Returns array(errors (language keys), hausBereiche, hausAlarmAus).
 */
function zng_haus_bereiche_lesen($post, $devices)
{
    $fehler = array();
    $bereiche = array();
    $alarmAus = array();
    $bekannt = array();
    foreach (zng_state_devices($devices) as $d) {
        if (isset($d["ieee_address"])) {
            $bekannt[$d["ieee_address"]] = $d;
        }
    }
    $ieees = isset($post["hausGeraet"]) && is_array($post["hausGeraet"]) ? $post["hausGeraet"] : array();
    $gesehen = array();
    foreach ($ieees as $i => $ieee) {
        if (!zng_ieee_ok($ieee) || !isset($bekannt[$ieee])) {
            $fehler[] = "Mqtt.ValHausGeraet";
            continue;
        }
        if (isset($gesehen[$ieee])) {
            $fehler[] = "Mqtt.ValHausDoppelt";
            continue;
        }
        $gesehen[$ieee] = true;
        $b = isset($post["hausBereich"][$i]) ? $post["hausBereich"][$i] : null;
        if ($b !== null) {
            if (!in_array($b, array("klima", "wetter", "aus"), true)) {
                $fehler[] = "Mqtt.ValHausBereich";
                continue;
            }
            $bereiche[$ieee] = $b;
        }
        $felder = zng_haus_geraet_felder($bekannt[$ieee]);
        $istAlarm = false;
        foreach ($felder as $r) {
            $istAlarm = $istAlarm || $r[0] === "a";
        }
        if ($istAlarm) {
            $a = isset($post["hausAlarm"][$i]) ? zng_haken($post["hausAlarm"][$i] === "on" ? "true" : $post["hausAlarm"][$i]) : false;
            if ($a === null) {
                $fehler[] = "Mqtt.ValSwitch";
                continue;
            }
            if (!$a) {
                $alarmAus[] = $ieee;
            }
        }
    }
    return array(array_values(array_unique($fehler)), $bereiche, $alarmAus);
}

/**
 * 4.2.5 (E1): per family the devices that report and their fields:
 * array(familie => array(ieee => array(rows))). The same choice as
 * hausZuordnung() in the extension.
 */
function zng_haus_zuordnung($devices, $bereiche, $alarmAus)
{
    $z = array("klima" => array(), "wetter" => array(), "alarm" => array());
    foreach (zng_state_devices($devices) as $d) {
        if (!isset($d["ieee_address"])) {
            continue;
        }
        $ieee = $d["ieee_address"];
        $felder = zng_haus_geraet_felder($d);
        $a = array_values(array_filter($felder, function ($r) {
            return $r[0] === "a";
        }));
        if ($a && !in_array($ieee, (array) $alarmAus, true)) {
            $z["alarm"][$ieee] = $a;
        }
        $bereich = zng_haus_bereich($ieee, $felder, $bereiche);
        if ($bereich === "klima" || $bereich === "wetter") {
            $kf = array_values(array_filter($felder, function ($r) use ($bereich) {
                return $r[0] === "kw" || ($r[0] === "k" && $bereich === "klima");
            }));
            if ($kf) {
                $z[$bereich][$ieee] = $kf;
            }
        }
    }
    return $z;
}

/**
 * 4.2.20 (Regeln/07 Nr. 15): names that are never a <name>, per family;
 * haus/wetter also holds the fixed set of Weatherdata. A device whose name
 * falls on one is refused and reported (Test tab red, the MQTT tab is not
 * saved, the extension writes a warning into the zigbee2mqtt log) - never
 * renamed. Until 4.2.19 the extension renamed zaehler and anbieter to
 * zaehler_2 ...; such a name, once given, stays.
 * MUST BE WORD FOR WORD THE SAME AS RESERVIERT IN zigbee2mqttng_extension.mjs
 * (the Test tab compares both, zng_haus_reserviert_gleich()).
 */
function zng_haus_reserviert()
{
    // HAUS_RESERVIERT BEGIN
    $liste = array(
        "tuer" => array("zaehler", "anbieter"),
        "klima" => array("zaehler", "anbieter"),
        "wetter" => array("zaehler", "anbieter", "jetzt", "heute", "morgen", "warnung", "pollen", "ok", "datum", "datum_text", "zeit", "sprache"),
        "alarm" => array("zaehler", "anbieter"),
    );
    // HAUS_RESERVIERT END
    return $liste;
}

/**
 * 4.2.20: the two lists (PHP and the extension) between their two marker
 * comments, one entry per family "familie=name,name,...". Two independent
 * texts - the PHP list is NOT read from the extension.
 * Returns array(bool same, families PHP, families extension).
 */
function zng_haus_reserviert_gleich($phpDatei, $mjsDatei)
{
    $ziehen = function ($datei) {
        $s = (string) @file_get_contents($datei);
        if (!preg_match('#HAUS_RESERVIERT BEGIN(.*?)//\s*HAUS_RESERVIERT END#s', $s, $m)) {
            return array();
        }
        $liste = array();
        foreach (preg_split('/\r?\n/', $m[1]) as $z) {
            if (!preg_match('/^\s*"?([a-z]+)"?\s*(?::|=>)\s*(?:\[|array\()(.*)\z/', $z, $t)) {
                continue;
            }
            preg_match_all('/"([^"]*)"/', $t[2], $n);
            $liste[] = $t[1] . "=" . implode(",", $n[1]);
        }
        return $liste;
    };
    $a = $ziehen($phpDatei);
    $b = $ziehen($mjsDatei);
    return array($a !== array() && $a === $b, count($a), count($b));
}

/**
 * 4.2.20: <name> of a text, the same rule as hausName() in the extension
 * (Regeln/07, Namensregel): umlauts spelled out before lower case, lower case
 * only for A-Z (strtolower() of PHP 7.4 depends on the locale), every run of
 * other characters than a-z 0-9 _ - becomes one "_", no "_" at the start and
 * the end, at most 40 characters, no "_" at the end after cutting.
 */
function zng_haus_name($text)
{
    $t = str_replace(array("ä", "ö", "ü", "ß", "Ä", "Ö", "Ü"), array("ae", "oe", "ue", "ss", "ae", "oe", "ue"), (string) $text);
    $t = strtr($t, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz");
    $t = trim((string) preg_replace('/[^a-z0-9_-]+/', "_", $t), "_");
    return rtrim(substr($t, 0, 40), "_");
}

/**
 * 4.2.20: does a device report under haus/tuer - a contact or a lock in its
 * exposes (also nested in features)? The extension decides by the state
 * (hausValues(): contact, lock_state); that both say the same is a
 * conclusion, not measured at a device.
 */
function zng_haus_tuer_geraet($device)
{
    $gefunden = false;
    $walk = function ($exposes) use (&$walk, &$gefunden) {
        foreach ((array) $exposes as $e) {
            if (!is_array($e)) {
                continue;
            }
            if (isset($e["features"]) && is_array($e["features"])) {
                $walk($e["features"]);
                continue;
            }
            if (isset($e["property"]) && in_array($e["property"], array("contact", "lock_state"), true)) {
                $gefunden = true;
            }
        }
    };
    $walk(isset($device["definition"]["exposes"]) ? $device["definition"]["exposes"] : array());
    return $gefunden;
}

/**
 * 4.2.20: the devices whose <name> is reserved in a family that is switched
 * on and in which the device reports: array(array("familie", "name",
 * "geraet")). The name is the fixed one (data/zigbee2mqttng_haus_namen.json),
 * else the one the extension would give (zng_haus_name() of the device name,
 * as assignHausNames()). tuer: zng_haus_tuer_geraet(); klima, wetter, alarm:
 * zng_haus_zuordnung().
 */
function zng_haus_abgewiesen($mqttcfg, $devices, $namen)
{
    $an = array("tuer" => is_enabled($mqttcfg->hausTopics), "klima" => is_enabled($mqttcfg->hausKlima),
        "wetter" => is_enabled($mqttcfg->hausWetter), "alarm" => is_enabled($mqttcfg->hausAlarm));
    $namen = is_array($namen) ? $namen : array();
    $reserviert = zng_haus_reserviert();
    $zuordnung = zng_haus_zuordnung($devices, (array) $mqttcfg->hausBereiche, (array) $mqttcfg->hausAlarmAus);
    $liste = array();
    foreach (zng_state_devices($devices) as $d) {
        if (!isset($d["ieee_address"])) {
            continue;
        }
        $ieee = (string) $d["ieee_address"];
        $geraet = (string) $d["friendly_name"];
        $name = isset($namen[$ieee]) && is_string($namen[$ieee]) && $namen[$ieee] !== "" ? $namen[$ieee] : zng_haus_name($geraet);
        if ($name === "") {
            $name = zng_haus_name($ieee);
        }
        foreach ($an as $familie => $ein) {
            if (!$ein || !in_array($name, $reserviert[$familie], true)) {
                continue;
            }
            if ($familie === "tuer" ? zng_haus_tuer_geraet($d) : isset($zuordnung[$familie][$ieee])) {
                $liste[] = array("familie" => $familie, "name" => $name, "geraet" => $geraet);
            }
        }
    }
    return $liste;
}

/**
 * 4.2.5 (Gruppe 38, E5): Zigbee channels from {15, 20, 25} that neither
 * overlap the WLAN channel (zng_wifi_overlap() "conflict") nor are equal or
 * next (+-1) to the Thread channel. Only a hint - changing the channel means
 * pairing every device again.
 */
function zng_kanal_vorschlag($zigbee, $thread, $wifi)
{
    $liste = array();
    foreach (array(15, 20, 25) as $k) {
        if ($wifi && zng_wifi_overlap($k, $wifi) === "conflict") {
            continue;
        }
        if ($thread && abs($k - (int) $thread) <= 1) {
            continue;
        }
        $liste[] = $k;
    }
    return $liste;
}

/**
 * 4.2.5 (E5): the sentence for the channel. Returns array(passt (bool),
 * text). $t = function (key) -> text.
 */
function zng_kanal_satz($zigbee, $thread, $wifi, $t)
{
    $passt = (int) $zigbee > 0 && !($wifi && zng_wifi_overlap($zigbee, $wifi) === "conflict")
        && !($thread && abs((int) $zigbee - (int) $thread) <= 1);
    if ($passt) {
        $satz = sprintf($t("ServiceConfig.KanalPasst"), (int) $zigbee);
    } else {
        $liste = zng_kanal_vorschlag($zigbee, $thread, $wifi);
        $satz = $liste ? sprintf($t("ServiceConfig.KanalBesser"), implode(", ", $liste)) : $t("ServiceConfig.KanalKeiner");
    }
    return array($passt, $satz . " " . $t("ServiceConfig.KanalKeinKnopf"));
}

/**
 * Devices that have state topics (no coordinator, usable name)
 */
function zng_state_devices($devices)
{
    $list = array();
    foreach ((array) $devices as $device) {
        if (!isset($device["friendly_name"]) || (isset($device["type"]) && $device["type"] == "Coordinator")) {
            continue;
        }
        if (zng_topic_ok($device["friendly_name"])) {
            $list[] = $device;
        }
    }
    return $list;
}

/**
 * Subscription lines for the MQTT gateway: only the state topics of devices
 * and groups - the large bridge/* messages (device list, logging, ...) stay
 * away from the Miniserver.
 * Must give the same result as subscriptionLines() in zigbee2mqttng_extension.mjs.
 */
function zng_subscription_lines($base, $devices, $groups, $availability, $haus)
{
    // 4.1.1 (B7): the heartbeat of the extension (<topic>/zigbee2mqttng/ts
    // and /zaehler) - the one value that tells Loxone zigbee2mqtt is alive
    $lines = array($base . "/bridge/state", $base . "/" . ZNG_LEBENSZEICHEN . "/#");
    foreach (zng_state_devices($devices) as $device) {
        $lines[] = $base . "/" . $device["friendly_name"];
        if ($availability) {
            $lines[] = $base . "/" . $device["friendly_name"] . "/erreichbar";
        }
        if (count(zng_action_values($device)) > 0) {
            $lines[] = $base . "/" . $device["friendly_name"] . "/aktion/+";
        }
        // 4.2.5 (E4): firmware update of devices that support OTA
        if (zng_supports_ota($device)) {
            $lines[] = $base . "/" . $device["friendly_name"] . "/update_verfuegbar";
        }
    }
    foreach ((array) $groups as $group) {
        if (isset($group["friendly_name"]) && zng_topic_ok($group["friendly_name"])) {
            $lines[] = $base . "/" . $group["friendly_name"];
        }
    }
    if ($haus) {
        $lines[] = "haus/tuer/#";
    }
    return implode("\n", $lines) . "\n";
}

/**
 * mqtt_resetaftersend.cfg: the gateway sends 0 after every button counter,
 * so Loxone sees one pulse per press.
 * Must give the same result as resetLines() in zigbee2mqttng_extension.mjs.
 */
function zng_reset_lines($base, $devices)
{
    $lines = array();
    foreach (zng_state_devices($devices) as $device) {
        foreach (zng_action_values($device) as $value) {
            $lines[] = zng_gateway_name($base . "/" . $device["friendly_name"] . "/aktion/" . $value);
        }
    }
    return count($lines) > 0 ? implode("\n", $lines) . "\n" : "";
}

/**
 * Lists serial devices. Paths below /dev/serial/by-id never change, whereas
 * /dev/ttyACM0 and /dev/ttyACM1 may swap on every boot as soon as a second
 * stick (e.g. a Thread radio for Matter) is plugged in.
 */
function zng_serial_ports()
{
    $ports = array();
    foreach (glob("/dev/serial/by-id/*") ?: array() as $link) {
        $target = realpath($link);
        $ports[] = array("path" => $link, "target" => $target ? $target : "", "stable" => true);
    }
    foreach (array("/dev/ttyACM*", "/dev/ttyUSB*", "/dev/ttyAMA*") as $pattern) {
        foreach (glob($pattern) ?: array() as $dev) {
            $ports[] = array("path" => $dev, "target" => $dev, "stable" => false);
        }
    }
    return $ports;
}

/**
 * True if the given port is a kernel name that may change between boots
 */
function zng_port_unstable($port)
{
    return (bool) preg_match('#^/dev/tty(ACM|USB)[0-9]+$#', (string) $port);
}

/**
 * Checks a coordinator port without touching the service:
 *   tcp://host:port  - resolves the name and opens a TCP connection
 *   /dev/...         - checks that the device exists and is readable
 * Only these two forms are accepted; nothing is passed to a shell.
 * Returns array("result" => bool, "message" => key[, "ip" => ...]).
 */
function zng_test_port($port, $timeout = 3)
{
    $port = trim((string) $port);
    if ($port === "") {
        return array("result" => false, "message" => "empty");
    }
    if (preg_match('#^tcp://([A-Za-z0-9.\-]+):([0-9]{1,5})$#', $port, $m)) {
        $tcpPort = (int) $m[2];
        if ($tcpPort < 1 || $tcpPort > 65535) {
            return array("result" => false, "message" => "invalid");
        }
        $ip = gethostbyname($m[1]);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return array("result" => false, "message" => "unresolved");
        }
        $fp = @fsockopen($ip, $tcpPort, $errno, $errstr, $timeout);
        if ($fp === false) {
            return array("result" => false, "message" => "unreachable", "ip" => $ip);
        }
        fclose($fp);
        return array("result" => true, "message" => "reachable", "ip" => $ip);
    }
    if (preg_match('#^/dev/[A-Za-z0-9/_.:\-]+$#', $port)) {
        if (!file_exists($port)) {
            return array("result" => false, "message" => "missing");
        }
        return is_readable($port)
            ? array("result" => true, "message" => "present")
            : array("result" => false, "message" => "noaccess");
    }
    return array("result" => false, "message" => "invalid");
}

/**
 * Processes that have the serial device open, found through /proc/<pid>/fd.
 * Only processes of the same user (loxberry) are visible - zigbee2mqtt of
 * this plugin and of its predecessors run as loxberry.
 * Returns array of array(pid, command).
 */
function zng_port_users($port)
{
    $target = realpath((string) $port);
    if ($target === false || strpos($target, "/dev/") !== 0) {
        return array();
    }
    $users = array();
    foreach (glob("/proc/[0-9]*/fd/*") ?: array() as $fd) {
        if (@readlink($fd) === $target) {
            $pid = (int) explode("/", $fd)[2];
            if (!isset($users[$pid])) {
                $cmd = trim(str_replace("\0", " ", (string) @file_get_contents("/proc/$pid/cmdline")));
                $unit = "";
                if (preg_match('#/system\.slice/([^/\s]+)\.service#', (string) @file_get_contents("/proc/$pid/cgroup"), $m)) {
                    $unit = $m[1];
                }
                $users[$pid] = array("pid" => $pid, "command" => $cmd, "unit" => $unit);
            }
        }
    }
    return array_values($users);
}

/**
 * True if something listens on the TCP port of this machine
 */
function zng_port_listening($port)
{
    $fp = @fsockopen("127.0.0.1", (int) $port, $errno, $errstr, 1);
    if ($fp === false) {
        return false;
    }
    fclose($fp);
    return true;
}

/**
 * Channel of a Thread operational dataset (hex TLVs). TLV type 0 is the
 * channel: one byte channel page, two bytes channel. Returns 0 if not found.
 */
function zng_dataset_channel($hex)
{
    $hex = trim((string) $hex);
    if (!preg_match('/^([0-9A-Fa-f]{2})+$/', $hex)) {
        return 0;
    }
    $bin = hex2bin($hex);
    $i = 0;
    $len = strlen($bin);
    while ($i + 2 <= $len) {
        $type = ord($bin[$i]);
        $l = ord($bin[$i + 1]);
        if ($i + 2 + $l > $len) {
            break;
        }
        if ($type == 0 && $l == 3) {
            return (ord($bin[$i + 3]) << 8) | ord($bin[$i + 4]);
        }
        $i += 2 + $l;
    }
    return 0;
}

/**
 * Thread channel: from the dataset stored by Matter2Lox, otherwise from an
 * OpenThread border router on this LoxBerry (REST port 8081).
 * Returns array(channel, source) or array(0, "").
 */
function zng_thread_channel()
{
    global $matter2loxConfigFile;
    $files = array_unique(array_merge(array($matter2loxConfigFile), glob(LBHOMEDIR . "/config/plugins/matter2lox*/matter2lox.json") ?: array()));
    foreach ($files as $file) {
        $cfg = zng_read_json($file, array());
        if (!empty($cfg["thread_dataset"])) {
            $channel = zng_dataset_channel($cfg["thread_dataset"]);
            if ($channel) {
                return array($channel, "Matter2Lox");
            }
        }
    }
    $ctx = stream_context_create(array("http" => array(
        "method" => "GET", "timeout" => 1, "ignore_errors" => true,
        "header" => "Accept: text/plain")));
    $body = @file_get_contents("http://127.0.0.1:8081/node/dataset/active", false, $ctx);
    if ($body !== false) {
        $channel = zng_dataset_channel(trim($body, " \t\r\n\"'"));
        if ($channel) {
            return array($channel, "OpenThread Border Router");
        }
    }
    return array(0, "");
}

/**
 * Zigbee channel actually used by the coordinator (bridge/info), otherwise
 * the configured one, otherwise the zigbee2mqtt default 11.
 * Returns array(channel, source).
 */
function zng_zigbee_channel()
{
    global $bridgeInfoFile, $serviceConfigFile;
    $info = zng_read_json($bridgeInfoFile, array());
    if (!empty($info["network"]["channel"])) {
        return array((int) $info["network"]["channel"], "coordinator");
    }
    $cfg = is_file($serviceConfigFile) && function_exists("yaml_parse_file") ? @yaml_parse_file($serviceConfigFile) : false;
    if (is_array($cfg) && !empty($cfg["advanced"]["channel"])) {
        return array((int) $cfg["advanced"]["channel"], "configuration");
    }
    return array(11, "default");
}

/**
 * 2.4 GHz WLAN channel of this LoxBerry (only if it is connected by WLAN),
 * from "iw dev". Returns array(channel, interface) or array(0, "").
 */
function zng_wifi_channel()
{
    $out = (string) @shell_exec("iw dev 2>/dev/null");
    $iface = "";
    foreach (preg_split('/\r?\n/', $out) as $line) {
        if (preg_match('/^\s*Interface\s+(\S+)/', $line, $m)) {
            $iface = $m[1];
        } elseif (preg_match('/^\s*channel\s+([0-9]+)\s+\(([0-9]+) MHz/', $line, $m) && (int) $m[2] < 2500) {
            return array((int) $m[1], $iface);
        }
    }
    return array(0, "");
}

/**
 * Do a Zigbee channel (2 MHz wide, 2405 + 5 * (ch - 11) MHz) and a 2.4 GHz
 * WLAN channel (about 20 MHz wide, 2412 + 5 * (ch - 1) MHz, channel 14 at
 * 2484 MHz) overlap? Returns "conflict", "near" or "ok".
 */
function zng_wifi_overlap($zigbee, $wifi)
{
    if (!$zigbee || !$wifi) {
        return "ok";
    }
    $fz = 2405 + 5 * ($zigbee - 11);
    $fw = $wifi == 14 ? 2484 : 2412 + 5 * ($wifi - 1);
    $distance = abs($fz - $fw);
    if ($distance <= 11) {
        return "conflict";
    }
    if ($distance <= 16) {
        return "near";
    }
    return "ok";
}

/** Does this plugin have a Zigbee network of its own (same question as netz_da in postroot.sh)? */
function zng_netz_da()
{
    $zweit = zng_zweitschrift_pfad(zng_konfig_ordner(), "");
    foreach (array(LBPDATADIR . "/database.db", LBPDATADIR . "/coordinator_backup.json",
        LBPDATADIR . ".upgrade_daten/daten/database.db", $zweit . "coordinator_backup.json") as $f) {
        if (@filesize($f)) {
            return true;
        }
    }
    foreach (array(LBPDATADIR . "/configuration.yaml", $zweit . "configuration.yaml") as $f) {
        if (strpos((string) @file_get_contents($f), "network_key") !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Predecessor plugins (the original Zigbee2Mqtt and Zigbee2Lox, the former
 * name of this plugin) that are still installed. All use the same adapter, so
 * only one of them may run. "offen": its network exists only there.
 */
function zng_predecessor_plugins()
{
    global $predecessorPlugins;
    $list = array();
    foreach ($predecessorPlugins as $folder => $plugin) {
        if (!is_dir(LBHOMEDIR . "/config/plugins/" . $folder)) {
            continue;
        }
        $active = trim((string) shell_exec("systemctl is-active " . escapeshellarg($plugin["service"]) . " 2>/dev/null")) === "active";
        $daten = LBHOMEDIR . "/data/plugins/" . $folder;
        $offen = !zng_netz_da() && (@filesize($daten . "/database.db") || @filesize($daten . "/coordinator_backup.json")
            || is_file($daten . "/configuration.yaml") || (is_link($daten) && !file_exists($daten)));
        $list[] = array("title" => $plugin["title"], "installed" => true, "active" => $active, "offen" => $offen);
    }
    return $list;
}

/**
 * Settings of the LoxBerry MQTT gateway that matter for the Loxone templates
 */
function zng_gateway_info()
{
    $general = zng_read_json(LBSCONFIGDIR . "/general.json", array());
    $mqtt = isset($general["Mqtt"]) ? $general["Mqtt"] : array();
    $gateway = zng_read_json(LBSCONFIGDIR . "/mqttgateway.json", array());
    return array(
        "udpinport" => isset($mqtt["Udpinport"]) ? (int) $mqtt["Udpinport"] : 11884,
        "version" => isset($mqtt["Gatewayversion"]) ? (int) $mqtt["Gatewayversion"] : 0,
        "autostart" => !isset($mqtt["Gatewayautostart"]) || is_enabled($mqtt["Gatewayautostart"]),
        "udpport" => isset($gateway["Main"]["udpport"]) ? (int) $gateway["Main"]["udpport"] : 0,
        "use_udp" => isset($gateway["Main"]["use_udp"]) && is_enabled($gateway["Main"]["use_udp"]),
        "use_http" => !isset($gateway["Main"]["use_http"]) || is_enabled($gateway["Main"]["use_http"]),
        "convert_booleans" => !isset($gateway["Main"]["convert_booleans"]) || is_enabled($gateway["Main"]["convert_booleans"]),
    );
}

/**
 * State of the systemd service: pid (0 if stopped) and start time
 */
function zng_service_state($service)
{
    $pid = (int) trim((string) shell_exec("systemctl show --property MainPID --value " . escapeshellarg($service) . " 2>/dev/null"));
    $since = "";
    $sinceTs = 0;
    if ($pid > 0) {
        $since = trim((string) shell_exec("systemctl show --property ActiveEnterTimestamp --value " . escapeshellarg($service) . " 2>/dev/null"));
        $sinceTs = $since !== "" ? (int) strtotime($since) : 0;
    }
    return array("pid" => $pid, "since" => $since, "sinceTs" => $sinceTs);
}

/**
 * Broker credentials: those of the MQTT gateway or of the own broker
 */
function zng_broker_credentials($mqttcfg)
{
    if (is_enabled($mqttcfg->usemqttgateway)) {
        return mqtt_connectiondetails();
    }
    return array(
        "brokerhost" => $mqttcfg->server,
        "brokerport" => $mqttcfg->port,
        "brokeruser" => $mqttcfg->username,
        "brokerpass" => $mqttcfg->password,
    );
}

/* ==================================================================
 * 4.1.1: reading and writing the configuration safely
 * (house rules Regeln/05; findings B1, B2, B3, B4, B11 of the check of
 * 08.10.2026)
 * ================================================================== */

/**
 * Mode of every file that carries credentials or the network key:
 * mqtt.json (broker password), service.json (token of the zigbee2mqtt UI),
 * configuration.yaml (network key, broker password), their second copies
 * and the .kaputt copies.
 */
const ZNG_MODUS_GEHEIM = 0600;

/**
 * Writes a file in one piece: a temporary file in the same folder gets the
 * mode BEFORE the content, the written length is checked, then rename().
 * A full disk or a power cut leaves the old or the new file, never half of
 * it. Returns true on success; on failure the old file is untouched.
 */
function zng_schreiben_atomar($file, $content, $mode = ZNG_MODUS_GEHEIM)
{
    $content = (string) $content;
    $dir = dirname($file);
    $tmp = @tempnam($dir, "." . basename($file) . ".");
    if ($tmp === false) {
        return false;
    }
    // tempnam() falls back to the system temp folder when $dir is not
    // writable - a rename() from there is no longer atomic
    if (realpath(dirname($tmp)) !== realpath($dir)) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, $mode);
    $written = @file_put_contents($tmp, $content);
    clearstatcache(true, $tmp);
    if ($written !== strlen($content) || @filesize($tmp) !== strlen($content) || !@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * Writes only when the content differs. Returns true when the file holds
 * $content afterwards.
 */
function zng_schreiben_wenn_anders($file, $content, $mode = ZNG_MODUS_GEHEIM)
{
    clearstatcache(true, $file);
    if (is_file($file) && @file_get_contents($file) === (string) $content) {
        @chmod($file, $mode);
        return true;
    }
    return zng_schreiben_atomar($file, $content, $mode);
}

/**
 * State of a JSON configuration (Regeln/05):
 *   "fehlt"  - no file: fresh install, the defaults may be written
 *   "ok"     - a JSON object
 *   "kaputt" - the file exists but is empty, cut off or no object. That is
 *              an error, never an empty configuration.
 */
function zng_json_lage($file)
{
    clearstatcache(true, $file);
    if (!file_exists($file)) {
        return "fehlt";
    }
    $raw = @file_get_contents($file);
    if (!is_string($raw) || trim($raw) === "") {
        return "kaputt";
    }
    $data = json_decode($raw, true);
    return is_array($data) && substr(ltrim($raw), 0, 1) === "{" ? "ok" : "kaputt";
}

/**
 * Keys below "advanced" in configuration.yaml whose loss costs the Zigbee
 * network: without them zigbee2mqtt would form a new network (B2).
 */
function zng_yaml_merkworte()
{
    return array("network_key", "pan_id", "ext_pan_id", "channel");
}

/**
 * 4.2.5 (Gruppe 38, V1): the keys below "advanced" whose value is still the
 * text GENERATE - zigbee2mqtt replaces it by the real value on its first
 * start (network_key, pan_id, ext_pan_id). Returns the list of those keys,
 * empty if none. A configuration with GENERATE is never a second copy:
 * written back after the network exists, it would form a NEW network.
 */
function zng_yaml_generate($data)
{
    $liste = array();
    $a = is_array($data) && isset($data["advanced"]) && is_array($data["advanced"]) ? $data["advanced"] : array();
    foreach (array("network_key", "pan_id", "ext_pan_id") as $key) {
        if (array_key_exists($key, $a) && $a[$key] === "GENERATE") {
            $liste[] = $key;
        }
    }
    return $liste;
}

/**
 * What $neu lost compared with $alt (both parsed configuration.yaml):
 * a top level section, or one of the keys of zng_yaml_merkworte() (a list
 * such as the network key also when its length differs). Returns the list
 * of names, empty if nothing is missing.
 * 4.2.5 (V1): also a change of type - a number or a list in $alt that is a
 * text in $neu (pan_id 6754 -> GENERATE) is a loss. A number that changes
 * into another number is NOT (channel 11 -> 15: the channel is changed on
 * purpose through the form, update-config.php).
 */
function zng_yaml_verlust($alt, $neu)
{
    $fehlt = array();
    foreach (array_keys($alt) as $key) {
        if ($key !== "permit_join" && !array_key_exists($key, $neu)) {
            $fehlt[] = (string) $key;
        }
    }
    $a = isset($alt["advanced"]) && is_array($alt["advanced"]) ? $alt["advanced"] : array();
    $n = isset($neu["advanced"]) && is_array($neu["advanced"]) ? $neu["advanced"] : array();
    foreach (zng_yaml_merkworte() as $key) {
        if (!array_key_exists($key, $a)) {
            continue;
        }
        if (!array_key_exists($key, $n)) {
            $fehlt[] = "advanced." . $key;
        } elseif (is_array($a[$key]) && (!is_array($n[$key]) || count($n[$key]) !== count($a[$key]))) {
            $fehlt[] = "advanced." . $key;
        } elseif ((is_int($a[$key]) || is_array($a[$key])) && is_string($n[$key])) {
            $fehlt[] = "advanced." . $key;
        }
    }
    return $fehlt;
}

/**
 * Reads configuration.yaml. Returns array(state, data):
 *   "fehlt"     - no file (fresh install)
 *   "ok"        - a YAML mapping
 *   "kaputt"    - empty, unreadable, no mapping, or it lost something its
 *                 second copy $zweitschrift has (zng_yaml_verlust): a file
 *                 cut off by a power cut is still valid YAML up to the cut,
 *                 only the comparison notices what is missing
 *   "ohne_yaml" - php-yaml is not loaded, nothing can be checked
 */
function zng_yaml_lesen($file, $zweitschrift = null)
{
    clearstatcache(true, $file);
    if (!file_exists($file)) {
        return array("fehlt", array());
    }
    if (!function_exists("yaml_parse")) {
        return array("ohne_yaml", null);
    }
    $raw = @file_get_contents($file);
    if (!is_string($raw) || trim($raw) === "") {
        return array("kaputt", null);
    }
    $data = @yaml_parse($raw);
    if (!is_array($data) || ($data && array_keys($data) === range(0, count($data) - 1))) {
        return array("kaputt", null);
    }
    if ($zweitschrift !== null && is_file($zweitschrift)) {
        $alt = @yaml_parse((string) @file_get_contents($zweitschrift));
        if (is_array($alt) && zng_yaml_verlust($alt, $data)) {
            return array("kaputt", $data);
        }
    }
    return array("ok", $data);
}

/**
 * Second copy next to the config folder (Regeln/05, Regeln/06): the
 * installer removes config/plugins/<folder>/ on every upgrade, a file next
 * to it survives. $configDir = config/plugins/<folder>.
 */
function zng_zweitschrift_pfad($configDir, $name)
{
    return rtrim($configDir, "/\\") . ".backup." . $name;
}

/**
 * Copies a file to its second copy - only when it is readable and carries
 * content: JSON an object with at least one key, YAML a non-empty mapping
 * that lost nothing the second copy has. An unreadable state never
 * overwrites a good second copy.
 * Returns "gezogen", "gleich", "ohne_inhalt", "ohne_yaml", "generate" or
 * "fehler".
 * 4.2.5 (V1): a configuration.yaml that still carries GENERATE (zigbee2mqtt
 * has not formed the network yet) is never copied: "generate", an existing
 * second copy stays unchanged. "ohne_yaml": php-yaml is not loaded, nothing
 * could be checked (until 4.2.4 both were reported as "ohne_inhalt").
 */
function zng_zweitschrift_ziehen($file, $art, $configDir, $name)
{
    $ziel = zng_zweitschrift_pfad($configDir, $name);
    if ($art === "yaml") {
        list($lage, $data) = zng_yaml_lesen($file, $ziel);
        if ($lage === "ohne_yaml") {
            return "ohne_yaml";
        }
        if ($lage === "ok" && zng_yaml_generate($data)) {
            return "generate";
        }
        $inhalt = $lage === "ok" && is_array($data) && count($data) > 0;
    } else {
        $inhalt = zng_json_lage($file) === "ok" && count((array) json_decode((string) @file_get_contents($file), true)) > 0;
    }
    if (!$inhalt) {
        return "ohne_inhalt";
    }
    $raw = (string) @file_get_contents($file);
    if (is_file($ziel) && @file_get_contents($ziel) === $raw) {
        @chmod($ziel, ZNG_MODUS_GEHEIM);
        return "gleich";
    }
    return zng_schreiben_atomar($ziel, $raw, ZNG_MODUS_GEHEIM) ? "gezogen" : "fehler";
}

/**
 * 4.2.5 (Gruppe 38, V1, measured in P-V1): a fresh installation writes the
 * second copy of configuration.yaml once BEFORE setup-encryption.php - still
 * without network key. setup-encryption.php then sets GENERATE, and until
 * the next start of zigbee2mqtt that keyless copy would be the one that
 * heals a damaged file - without the network. So setup-encryption.php sets
 * it aside (<config dir>.alt.configuration.yaml, like "beiseite" in
 * zweitschrift.php); the next start writes the second copy with the real
 * values. Returns true when a copy was set aside.
 */
function zng_zweitschrift_yaml_beiseite($configDir)
{
    $zweit = zng_zweitschrift_pfad($configDir, "configuration.yaml");
    if (!is_file($zweit)) {
        return false;
    }
    $ziel = rtrim($configDir, "/\\") . ".alt.configuration.yaml";
    if (!@rename($zweit, $ziel)) {
        return false;
    }
    @chmod($ziel, ZNG_MODUS_GEHEIM);
    return true;
}

/** Traegt die Zweitschrift Inhalt, der zurueckgeschrieben werden darf? */
function zng_zweitschrift_gut($art, $configDir, $name)
{
    $zweit = zng_zweitschrift_pfad($configDir, $name);
    if ($art === "yaml") {
        list($lage, $data) = zng_yaml_lesen($zweit);
        return $lage === "ok" && is_array($data) && count($data) > 0;
    }
    return zng_json_lage($zweit) === "ok" && count((array) json_decode((string) @file_get_contents($zweit), true)) > 0;
}

/** Stehen in dieser Datei nur die Werte, mit denen das Plugin sie ausliefert? */
function zng_ist_werk($file, $name)
{
    $werk = array(
        "mqtt.json" => array("usemqttgateway" => "true", "topic" => "zigbee2mqtt", "username" => "", "password" => "",
            "server" => "", "port" => "", "registerMqttTopic" => true, "forwardMode" => "devices", "hausTopics" => false),
        "service.json" => array("port" => "", "adapter" => "", "baudrate" => "", "rtscts" => "", "enableUI" => false,
            "frontendPort" => "8881", "frontendAuth" => true, "frontendToken" => "", "channel" => "", "availability" => true,
            "notifyOffline" => true, "notifyBattery" => true, "batteryThreshold" => "15"),
    );
    $d = isset($werk[$name]) ? json_decode((string) @file_get_contents($file), true) : null;
    if (!is_array($d)) {
        return false;
    }
    foreach ($d as $k => $v) {
        if (!array_key_exists($k, $werk[$name]) || $werk[$name][$k] !== $v) {
            return false;
        }
    }
    return true;
}

/** Wie zng_json_lage() und zng_yaml_lesen(); fehlend, ohne Inhalt oder im Auslieferungszustand neben einer guten Zweitschrift ist "kaputt". */
function zng_datei_lage($file, $art, $configDir, $name)
{
    if ($art === "yaml") {
        list($lage) = zng_yaml_lesen($file, zng_zweitschrift_pfad($configDir, $name));
        $leer = $lage === "fehlt";
    } else {
        $lage = zng_json_lage($file);
        $leer = $lage === "fehlt" || ($lage === "ok" && (!json_decode((string) @file_get_contents($file), true)
            || (zng_ist_werk($file, $name) && !zng_ist_werk(zng_zweitschrift_pfad($configDir, $name), $name))));
    }
    return $leer && zng_zweitschrift_gut($art, $configDir, $name) ? "kaputt" : $lage;
}

/** Fehlt die Datei, ist sie leer oder beschaedigt, waehrend ihre Zweitschrift Inhalt traegt? */
function zng_konfig_verloren($file, $art, $configDir, $name)
{
    return zng_datei_lage($file, $art, $configDir, $name) === "kaputt" && zng_zweitschrift_gut($art, $configDir, $name);
}

/** Zieht die Zweitschrift einer JSON-Datei nach; misslingt das, faellt die alte weg: Geloeschtes darf nicht wiederkommen. */
function zng_zweitschrift_nachziehen($file, $configDir, $name)
{
    if (zng_zweitschrift_ziehen($file, "json", $configDir, $name) === "fehler") {
        @unlink(zng_zweitschrift_pfad($configDir, $name));
    }
}

/**
 * Beim Oeffnen der Seite: verlorene Dateien einmal aus ihrer Zweitschrift zurueckschreiben.
 * Rueckgabe array('geheilt' => Namen, 'fehler' => Namen); weitere Aufrufe liefern dasselbe Ergebnis.
 */
function zng_zweitschriften_heilen()
{
    global $meldungenFile;
    static $erg = null;
    if ($erg !== null) {
        return $erg;
    }
    $erg = array("geheilt" => array(), "fehler" => array());
    $ordner = zng_konfig_ordner();
    foreach (zng_konfig_dateien() + array("meldungen.json" => array($meldungenFile, "json")) as $name => $d) {
        list($datei, $art) = $d;
        if (!zng_konfig_verloren($datei, $art, $ordner, $name)) {
            continue;
        }
        if ($art === "yaml") {
            if (in_array("rueckkopie", zng_sperre_gruende(), true)) {
                continue;
            }
            // zigbee2mqtt schreibt die Datei selbst, der erste Blick kann mitten hinein fallen
            usleep(300000);
            if (!zng_konfig_verloren($datei, $art, $ordner, $name)) {
                continue;
            }
        }
        $h = zng_konfig_heilen($datei, $art, $ordner, $name);
        if ($h[0] === "geheilt") {
            $erg["geheilt"][] = $name;
        } elseif (!isset($h[2])) {
            $erg["fehler"][] = $name;
        }
    }
    return $erg;
}

/**
 * B1/B2: a file that is missing, empty or cannot be read. A damaged state
 * is copied to <file>.kaputt (0600) for the record. If its second copy
 * carries content, that is written back once ("geheilt"); otherwise nothing
 * is written ("gesperrt"). Returns array(action, path of the .kaputt copy or "")
 * and, for configuration.yaml, a third element "generate" (see below).
 * 4.2.5 (V1): a second copy that still carries GENERATE is never written
 * back once coordinator_backup.json lies next to the file - the network
 * exists, and GENERATE would form a new one (every device cut off). Then
 * nothing is written: array("gesperrt", $kaputt, "generate"). Without
 * coordinator_backup.json (fresh, never started) healing stays as before.
 */
function zng_konfig_heilen($file, $art, $configDir, $name)
{
    $kaputt = "";
    $raw = is_file($file) ? @file_get_contents($file) : false;
    if (is_string($raw) && !in_array(trim($raw, " \t\r\n"), array("", "{}", "[]"), true) && !zng_ist_werk($file, $name)) {
        $kaputt = $file . ".kaputt";
        if (!(is_file($kaputt) && @file_get_contents($kaputt) === $raw)) {
            zng_schreiben_atomar($kaputt, $raw, ZNG_MODUS_GEHEIM);
        }
    }
    $zweitschrift = zng_zweitschrift_pfad($configDir, $name);
    $gut = zng_zweitschrift_gut($art, $configDir, $name);
    if ($gut && $art === "yaml") {
        list(, $data) = zng_yaml_lesen($zweitschrift);
        if (zng_yaml_generate($data) && is_file(dirname($file) . "/coordinator_backup.json")) {
            return array("gesperrt", $kaputt, "generate");
        }
    }
    if ($gut && zng_schreiben_atomar($file, (string) file_get_contents($zweitschrift), ZNG_MODUS_GEHEIM)) {
        return array("geheilt", $kaputt);
    }
    return array("gesperrt", $kaputt);
}

/** Config folder of this plugin (config/plugins/<folder>) */
function zng_konfig_ordner()
{
    global $mqttconfigfile;
    return dirname($mqttconfigfile);
}

/**
 * The files whose loss hurts: name => array(path, kind). The name is also
 * the suffix of the second copy.
 */
function zng_konfig_dateien()
{
    global $mqttconfigfile, $configfile, $serviceConfigFile;
    return array(
        "mqtt.json" => array($mqttconfigfile, "json"),
        "service.json" => array($configfile, "json"),
        "configuration.yaml" => array($serviceConfigFile, "yaml"),
    );
}

/** name => state of the three files, reading only (nothing is healed) */
function zng_konfig_lage()
{
    $lage = array();
    foreach (zng_konfig_dateien() as $name => $d) {
        $lage[$name] = zng_datei_lage($d[0], $d[1], zng_konfig_ordner(), $name);
    }
    return $lage;
}

/**
 * File that blocks the start of zigbee2mqtt (checked by ExecStartPre of the
 * service). It holds the names of the unreadable files.
 */
function zng_startsperre_datei()
{
    return zng_konfig_ordner() . "/startsperre";
}

/**
 * 4.2.5 (Gruppe 38): the reasons in the start block, one list. A reason is a
 * file name ("configuration.yaml"), a file name with a cause
 * ("configuration.yaml(generate)", V1) or "rueckkopie" (postroot.sh, V3: the
 * copy back of an update failed). Empty if there is no block.
 */
function zng_sperre_gruende()
{
    $datei = zng_startsperre_datei();
    clearstatcache(true, $datei);
    if (!is_file($datei)) {
        return array();
    }
    $liste = array();
    foreach (explode(",", trim((string) @file_get_contents($datei))) as $g) {
        $g = trim($g);
        if ($g !== "" && !in_array($g, $liste, true)) {
            $liste[] = $g;
        }
    }
    return $liste;
}

/** The file names among the reasons, without the cause in brackets and without "rueckkopie". */
function zng_sperre_dateien($gruende)
{
    $namen = array();
    foreach ((array) $gruende as $g) {
        $n = preg_replace('/\(.*\)\z/', '', (string) $g);
        if ($n !== "rueckkopie" && $n !== "" && !in_array($n, $namen, true)) {
            $namen[] = $n;
        }
    }
    return $namen;
}

/**
 * Writes the start block with the given reasons (0600, in one piece), or
 * removes it when the list is empty. Returns true when the file says what
 * was asked afterwards.
 */
function zng_sperre_schreiben($gruende)
{
    $datei = zng_startsperre_datei();
    $gruende = array_values(array_unique(array_filter(array_map("strval", (array) $gruende), "strlen")));
    if (!$gruende) {
        if (is_file($datei)) {
            @unlink($datei);
        }
        clearstatcache(true, $datei);
        return !file_exists($datei);
    }
    return zng_schreiben_atomar($datei, implode(",", $gruende) . "\n", ZNG_MODUS_GEHEIM);
}

/**
 * For the settings pages and the Test tab: every file that is broken or
 * kept as .kaputt, the start block and the second copies.
 */
function zng_konfig_anzeige()
{
    $zeilen = array();
    foreach (zng_konfig_lage() as $name => $lage) {
        $datei = zng_konfig_dateien()[$name][0];
        $zeilen[] = array(
            "name" => $name,
            "lage" => $lage,
            "datei" => $datei,
            "kaputt" => is_file($datei . ".kaputt") ? $datei . ".kaputt" : "",
            "zweitschrift" => is_file(zng_zweitschrift_pfad(zng_konfig_ordner(), $name)),
        );
    }
    $sperre = zng_startsperre_datei();
    $gruende = zng_sperre_gruende();
    $yamlDatei = zng_konfig_dateien()["configuration.yaml"][0];
    return array(
        "dateien" => $zeilen,
        "sperre" => is_file($sperre) ? trim((string) @file_get_contents($sperre)) : "",
        // 4.2.5 (V1, V3): the reasons separately, for their own paragraph
        "gruende" => $gruende,
        "generate" => in_array("configuration.yaml(generate)", $gruende, true),
        "rueckkopie" => in_array("rueckkopie", $gruende, true),
        "backupDa" => is_file(dirname($yamlDatei) . "/coordinator_backup.json"),
        "zweitschriftOrdner" => dirname(zng_konfig_ordner()),
    );
}

/**
 * 4.2.5 (V1): network protection for the Test tab - only yes/no, never a
 * value: does the second copy of configuration.yaml carry GENERATE, does
 * coordinator_backup.json exist. Returns array(zweitschrift: bool|null
 * (null = no second copy or php-yaml missing), backup: bool).
 */
function zng_netzschutz_lage()
{
    $datei = zng_konfig_dateien()["configuration.yaml"][0];
    $zweit = zng_zweitschrift_pfad(zng_konfig_ordner(), "configuration.yaml");
    $generate = null;
    if (is_file($zweit) && function_exists("yaml_parse")) {
        $d = @yaml_parse((string) @file_get_contents($zweit));
        $generate = is_array($d) ? (bool) zng_yaml_generate($d) : null;
    }
    return array("zweitschrift" => $generate, "backup" => is_file(dirname($datei) . "/coordinator_backup.json"));
}

/* ==================================================================
 * 4.2.5 (Gruppe 38, E2): notifications - occasions x ways
 * ================================================================== */

/** The occasions and the ways of the table on the Settings tab */
const ZNG_ANLAESSE = array("offline", "batterie", "alarm", "update");
const ZNG_WEGE = array("lb", "signal", "sprache");

/** Defaults of meldungen.json: LoxBerry notification for offline and battery as before, everything else off */
function zng_meldungen_vorgaben()
{
    return array(
        "lb" => array("offline" => true, "batterie" => true, "alarm" => false, "update" => false),
        "signal" => array("offline" => false, "batterie" => false, "alarm" => false, "update" => false),
        "sprache" => array("offline" => true, "batterie" => true, "alarm" => true, "update" => false),
        "batterieSchwelle" => 15,
        "signalEin" => false,
        "signalPraefix" => "signalbot",
        "spracheEin" => true,     // 4.2.7: ab Werk EIN, nur fuer eine nie gespeicherte Datei
        "ruheVon" => "22:00",
        "ruheBis" => "07:00",
        "tafelEin" => true,     // the Dashboard displays: never set = on, a deliberate off stays
        "tafelNamen" => "",     // empty = all open displays
        "tts" => array(),
        "ansage_token_herkunft" => array(),
        "schaubild" => schaubild_vorgaben(),
    );
}

/** State of meldungen.json: fehlt, ok, kaputt (Regeln/05) */
function zng_meldungen_lage()
{
    global $meldungenFile;
    return zng_datei_lage($meldungenFile, "json", dirname($meldungenFile), "meldungen.json");
}

/**
 * meldungen.json with all keys. Without the file (update from 4.2.4) the
 * LoxBerry column and the threshold come from service.json (notifyOffline,
 * notifyBattery, batteryThreshold) - the transition loses nothing. A broken
 * file gives the defaults and "kaputt" (the page shows it, nothing is sent
 * through Signal or speech).
 * Returns array(meldungen, lage).
 */
/** Der Block tts: nie gesetzt (leer) = ab Werk EIN (4.2.7, Stamm 1.3.2); ein gespeicherter bleibt, auch "aus". */
function zng_tts(array $m)
{
    return (isset($m["tts"]) && is_array($m["tts"]) && $m["tts"]) ? $m["tts"] : ansage_werk_block();
}

/** The rules for the module: the own quiet time stays in zng_meldungen_versenden(), the display tick and names come from meldungen.json. */
function zng_ansage_regeln(array $m)
{
    $r = array("nachtruhe" => 0, "von" => "22:00", "bis" => "07:00", "sperre_min" => 30);
    if (isset($m["tafelEin"]) && empty($m["tafelEin"])) {
        $r["tafel"] = 0;
    }
    if (isset($m["tafelNamen"]) && function_exists("ansage_tafel_namen_ok") && ansage_tafel_namen_ok($m["tafelNamen"])) {
        $r["tafel_namen"] = $m["tafelNamen"];
    }
    return $r;
}

/** Das Sprechtoken aus Alexa-NG und Chromecast4lox uebernehmen (Stamm 1.3.1). Schreibt nur bei einer Aenderung, nennt nie das Token. */
function zng_ansage_token_pflegen(array $m, $k)
{
    list($neu, $her, $g) = ansage_token_abgleich(zng_tts($m), isset($m["ansage_token_herkunft"]) ? $m["ansage_token_herkunft"] : array(), $k);
    if ($g) {
        $m["tts"] = $neu;
        $m["ansage_token_herkunft"] = $her;
        zng_meldungen_speichern($m);
    }
    return $m;
}

function zng_meldungen_laden()
{
    global $meldungenFile, $configfile;
    $m = zng_meldungen_vorgaben();
    $lage = zng_meldungen_lage();
    if ($lage === "ok") {
        $d = json_decode((string) @file_get_contents($meldungenFile), true);
        foreach ($m as $k => $v) {
            if (!array_key_exists($k, $d)) {
                continue;
            }
            if (is_array($v) && !in_array($k, array("tts", "ansage_token_herkunft", "schaubild"), true)) {
                foreach ($v as $a => $w) {
                    if (isset($d[$k][$a]) && is_bool($d[$k][$a])) {
                        $m[$k][$a] = $d[$k][$a];
                    }
                }
            } else {
                $m[$k] = $d[$k];
            }
        }
    } elseif ($lage === "fehlt") {
        $s = zng_read_json($configfile, array());
        $s = is_array($s) ? $s : array();
        if (array_key_exists("notifyOffline", $s) && zng_haken($s["notifyOffline"]) !== null) {
            $m["lb"]["offline"] = zng_haken($s["notifyOffline"]);
        }
        if (array_key_exists("notifyBattery", $s) && zng_haken($s["notifyBattery"]) !== null) {
            $m["lb"]["batterie"] = zng_haken($s["notifyBattery"]);
        }
        if (isset($s["batteryThreshold"]) && zng_zahl_text($s["batteryThreshold"], 1, 99, '/^[0-9]{1,2}\z/') !== null) {
            $m["batterieSchwelle"] = (int) $s["batteryThreshold"];
        }
    }
    if (!is_array($m["tts"])) {
        $m["tts"] = array();
    }
    return array($m, $lage);
}

/**
 * Checks the values of meldungen.json except the speech block (that is the
 * module's, ansage_formular_lesen()/ansage_wert_pruefen()). Returns
 * array(list of array(language key, field), normalised values).
 */
function zng_meldungen_pruefen($werte, $alt)
{
    $fehler = array();
    $neu = $alt;
    foreach (ZNG_WEGE as $weg) {
        if (!array_key_exists($weg, $werte)) {
            continue;
        }
        if (!is_array($werte[$weg])) {
            $fehler[] = array("Meldungen.ValHaken", $weg);
            continue;
        }
        foreach ($werte[$weg] as $anlass => $w) {
            $b = zng_haken($w);
            if (!in_array($anlass, ZNG_ANLAESSE, true) || $b === null) {
                $fehler[] = array("Meldungen.ValHaken", $weg . "[" . $anlass . "]");
                continue;
            }
            $neu[$weg][$anlass] = $b;
        }
    }
    foreach (array("signalEin", "spracheEin") as $k) {
        if (array_key_exists($k, $werte)) {
            $b = zng_haken($werte[$k]);
            if ($b === null) {
                $fehler[] = array("Meldungen.ValHaken", $k);
            } else {
                $neu[$k] = $b;
            }
        }
    }
    if (array_key_exists("batterieSchwelle", $werte)) {
        $z = zng_zahl_text($werte["batterieSchwelle"], 1, 99, '/^[0-9]{1,2}\z/');
        if ($z === null) {
            $fehler[] = array("Meldungen.ValSchwelle", "batterieSchwelle");
        } else {
            $neu["batterieSchwelle"] = (int) $z;
        }
    }
    if (array_key_exists("signalPraefix", $werte)) {
        $p = $werte["signalPraefix"];
        if (!is_string($p) || !preg_match('#^[a-z0-9_]{1,40}(/[a-z0-9_]{1,40}){0,3}\z#', $p)) {
            $fehler[] = array("Meldungen.ValPraefix", "signalPraefix");
        } else {
            $neu["signalPraefix"] = $p;
        }
    }
    foreach (array("ruheVon", "ruheBis") as $k) {
        if (array_key_exists($k, $werte)) {
            $z = $werte[$k];
            if (!is_string($z) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]\z/', $z)) {
                $fehler[] = array("Meldungen.ValZeit", $k);
            } else {
                $neu[$k] = $z;
            }
        }
    }
    return array($fehler, $neu);
}

/** Writes meldungen.json (0600, in one piece) and its second copy. Returns true on success. */
function zng_meldungen_speichern($m)
{
    global $meldungenFile;
    $roh = json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($roh) || zng_konfig_verloren($meldungenFile, "json", dirname($meldungenFile), "meldungen.json")
        || !zng_schreiben_wenn_anders($meldungenFile, $roh . "\n", ZNG_MODUS_GEHEIM)) {
        return false;
    }
    zng_zweitschrift_nachziehen($meldungenFile, dirname($meldungenFile), "meldungen.json");
    return true;
}

/**
 * 4.2.5 (E2): the context $k of the speech module (sprachausgabe.php 1.2.1 since 4.2.6):
 * web port, https port, own data folder for <art>_letzte.json, sender
 * zigbee2mqttng (Alexa NG), translator of the line. Expects the module to
 * be loaded when 'port' is to be read.
 */
function zng_ansage_k()
{
    global $L;
    $general = LBHOMEDIR . "/config/system/general.json";
    return array(
        "port" => function_exists("ansage_webport") ? ansage_webport($general) : 80,
        "sslport" => function_exists("ansage_sslport") ? ansage_sslport($general) : 0,
        "kopf" => array("User-Agent: LoxBerry Zigbee2MqttNG"),
        "ordner" => LBPDATADIR,
        "absender" => "zigbee2mqttng",
        "t" => function ($s) use ($L) {
            return isset($L[$s]) ? $L[$s] : $s;
        },
    );
}

/** Is at least one way on for an occasion? (for the bridge configuration of the extension) */
function zng_meldungen_anlass_an($m, $anlass)
{
    return !empty($m["lb"][$anlass]) || (!empty($m["signalEin"]) && !empty($m["signal"][$anlass]))
        || (!empty($m["spracheEin"]) && !empty($m["sprache"][$anlass]));
}

/** Occasions (event names of the extension) that are watched but not heard: only speech is on, and it has no target yet. */
function zng_meldungen_stumm(array $m)
{
    $an = $m;
    $modul = LBPHTMLAUTHDIR . "/sprachausgabe.php";
    if (!empty($m["spracheEin"]) && is_file($modul)) {
        require_once $modul;
        $k = zng_ansage_k();
        $tts = zng_tts($m);
        list($ziel) = ansage_ziele_bereit(ansage_tafel_einreihen(ansage_token_fuer_lauf($tts, $m["ansage_token_herkunft"], $k), zng_ansage_regeln($m), $k, true), $k);
        $m["spracheEin"] = $tts["mode"] !== "aus" && $ziel !== null;
    }
    $stumm = array();
    foreach (array("offline" => "offline", "battery" => "batterie", "alarm" => "alarm", "update" => "update") as $name => $anlass) {
        if (zng_meldungen_anlass_an($an, $anlass) && !zng_meldungen_anlass_an($m, $anlass)) {
            $stumm[] = $name;
        }
    }
    return $stumm;
}

/** Is the time "H:i" within the quiet time von-bis (over midnight when von > bis)? */
function zng_ruhezeit($jetzt, $von, $bis)
{
    $z = function ($s) {
        return preg_match('/^(\d{2}):(\d{2})\z/', (string) $s, $m) ? (int) $m[1] * 60 + (int) $m[2] : -1;
    };
    $j = $z($jetzt);
    $a = $z($von);
    $b = $z($bis);
    if ($j < 0 || $a < 0 || $b < 0 || $a === $b) {
        return false;
    }
    return $a < $b ? ($j >= $a && $j < $b) : ($j >= $a || $j < $b);
}

/**
 * 4.2.5 (E2): the brake - at most $grenze per hour and kind ("signal",
 * "sprache"), counted in a file under a lock. Returns true when this one
 * may go out (and counts it).
 */
function zng_bremse_frei($datei, $art, $grenze = 10, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $fh = @fopen($datei, "c+");
    if ($fh === false) {
        return false;
    }
    @chmod($datei, 0600);
    flock($fh, LOCK_EX);
    $d = json_decode((string) stream_get_contents($fh), true);
    $d = is_array($d) ? $d : array();
    $liste = array();
    foreach (isset($d[$art]) && is_array($d[$art]) ? $d[$art] : array() as $t) {
        if (is_int($t) && $t > $jetzt - 3600 && $t <= $jetzt) {
            $liste[] = $t;
        }
    }
    $frei = count($liste) < $grenze;
    if ($frei) {
        $liste[] = $jetzt;
    }
    $d[$art] = $liste;
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($d));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $frei;
}

/* ---------------- value checks (B11) ----------------
 * One place for the form, the restore of a backup and update-config.php.
 * Patterns end with \z (a "$" lets a final line break through), the type
 * is checked before the pattern, nothing is silently reinterpreted. */

/** A switch: true/false or exactly "true"/"false". Returns bool or null. */
function zng_haken($value)
{
    if (is_bool($value)) {
        return $value;
    }
    if ($value === "true") {
        return true;
    }
    if ($value === "false") {
        return false;
    }
    return null;
}

/** Text without control characters, at most $max bytes */
function zng_text_ok($value, $max = 255)
{
    return is_string($value) && strlen($value) <= $max && !preg_match('/[\x00-\x1F\x7F]/', $value);
}

/**
 * A whole number written as text (an int is taken as its text) that
 * matches $muster and lies within $min..$max. Returns the text or null.
 */
function zng_zahl_text($value, $min, $max, $muster)
{
    if (is_int($value)) {
        $value = (string) $value;
    }
    if (!is_string($value) || !preg_match($muster, $value)) {
        return null;
    }
    $n = (int) $value;
    return $n >= $min && $n <= $max ? $value : null;
}

/* ---------------- the service (B10, B14) ---------------- */

/** Marker of the button "Stop", next to the config folder so it survives an update. */
function zng_angehalten_datei()
{
    return zng_konfig_ordner() . ".angehalten";
}

/** Stopped with the button? A reboot starts the service again, and so does every sign of life after the button. */
function zng_angehalten($ts)
{
    clearstatcache();
    $zeit = (int) @filemtime(zng_angehalten_datei());
    $lauf = (float) @file_get_contents("/proc/uptime");
    return $zeit > 0 && $ts <= $zeit + 5 && ($lauf <= 0 || $zeit >= time() - $lauf);
}

/**
 * Starts, restarts or stops the service and reports what it did - measured
 * afterwards (systemctl is-active, MainPID), not taken from the return
 * value: a start counts as running only when the same PID is still active
 * three seconds later (zigbee2mqtt without its adapter crashes right after
 * the start, and Restart=always tries again every 30 s).
 * Returns array(tat, rc, ausgabe, zustand, pid, laeuft, ok, sperre).
 */
function zng_dienst_schalten($service, $tat)
{
    global $notifyStateFile;
    if (!in_array($tat, array("start", "restart", "stop"), true)) {
        return array("tat" => (string) $tat, "ok" => false, "laeuft" => false, "rc" => -1, "ausgabe" => "invalid", "zustand" => "", "pid" => 0, "sperre" => "");
    }
    if ($tat !== "stop") { @unlink(zng_angehalten_datei()); }
    $ausgabe = array();
    $rc = 0;
    exec("sudo -n systemctl " . $tat . " " . escapeshellarg($service) . " 2>&1", $ausgabe, $rc);
    $ende = microtime(true) + 10;
    $zustand = "";
    $pid = 0;
    $ok = false;
    while (true) {
        $zustand = trim((string) shell_exec("systemctl is-active " . escapeshellarg($service) . " 2>/dev/null"));
        $state = zng_service_state($service);
        $pid = $state["pid"];
        if ($tat === "stop") {
            $ok = $zustand !== "active" && $zustand !== "deactivating" && $pid === 0;
        } elseif ($zustand === "active" && $pid > 0) {
            sleep(3);
            $nochmal = zng_service_state($service);
            $zustand = trim((string) shell_exec("systemctl is-active " . escapeshellarg($service) . " 2>/dev/null"));
            $ok = $zustand === "active" && $nochmal["pid"] === $pid;
            $pid = $nochmal["pid"];
        }
        if ($ok || microtime(true) >= $ende) {
            break;
        }
        usleep(500000);
    }
    if ($tat === "stop" && $ok) {
        @touch(zng_angehalten_datei());
        // stopped on purpose: only the version of an update stays reported
        if (function_exists("meld_merker_lesen")) {
            $offen = array_filter((array) json_decode(meld_merker_lesen($notifyStateFile), true), function ($k) { return strpos((string) $k, "update:") === 0; }, ARRAY_FILTER_USE_KEY);
            meld_merker_schreiben($notifyStateFile, json_encode((object) $offen));
        }
    }
    $sperre = zng_startsperre_datei();
    return array(
        "tat" => $tat,
        "rc" => $rc,
        "ausgabe" => trim(implode(" ", array_slice($ausgabe, 0, 3))),
        "zustand" => $zustand,
        "pid" => $pid,
        "laeuft" => $zustand === "active" && $pid > 0,
        "ok" => $ok,
        "sperre" => is_file($sperre) ? trim((string) @file_get_contents($sperre)) : "",
    );
}

/* ==================================================================
 * Loxone templates
 * ================================================================== */

/**
 * Name used in templates: ZIGBEE_<NAME>_<PROPERTY>, the counterpart of
 * MATTER_<N>_<E>_<TOPIC> in Matter2Lox
 */
function zng_title($device, $property)
{
    $text = strtr($device . "_" . $property, array("ä" => "ae", "ö" => "oe", "ü" => "ue", "ß" => "ss", "Ä" => "Ae", "Ö" => "Oe", "Ü" => "Ue"));
    $name = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $text));
    return "ZIGBEE_" . trim($name, "_");
}

/**
 * Flattens the exposes of a device into a list of single values
 */
function zng_flatten_exposes($exposes)
{
    $result = array();
    foreach ((array) $exposes as $expose) {
        if (isset($expose["features"]) && is_array($expose["features"]) && (!isset($expose["type"]) || $expose["type"] != "composite")) {
            $result = array_merge($result, zng_flatten_exposes($expose["features"]));
        } elseif (isset($expose["property"]) && isset($expose["type"]) && in_array($expose["type"], array("binary", "numeric", "enum", "text"))) {
            $result[] = $expose;
        }
    }
    return $result;
}

/**
 * True if the MQTT gateway turns the value into 1/0 when "convert booleans"
 * is on (LoxBerry is_enabled() / is_disabled()). Other binary values like
 * LOCK/UNLOCK or OPEN/CLOSE arrive as text.
 */
function zng_gateway_boolean($value)
{
    if (is_bool($value)) {
        return true;
    }
    return in_array(strtolower((string) $value), array("true", "false", "on", "off", "yes", "no", "1", "0", "enabled", "disabled", "enable", "disable"), true);
}

/**
 * Inputs and outputs of all devices, ready for the frontend and the templates
 */
function zng_device_ios($base, $devices, $availability)
{
    $list = array();
    foreach (zng_state_devices($devices) as $device) {
        $name = $device["friendly_name"];
        $topic = $base . "/" . $name;
        $entry = array(
            "name" => $name,
            "model" => isset($device["definition"]["model"]) ? $device["definition"]["model"] : "",
            "vendor" => isset($device["definition"]["vendor"]) ? $device["definition"]["vendor"] : "",
            "inputs" => array(),
            "outputs" => array(),
        );
        $seen = array();
        foreach (zng_flatten_exposes(isset($device["definition"]["exposes"]) ? $device["definition"]["exposes"] : array()) as $e) {
            $property = $e["property"];
            if (isset($seen[$property]) || $property === "action") {
                continue;
            }
            $seen[$property] = true;
            $access = isset($e["access"]) ? (int) $e["access"] : 1;
            $unit = isset($e["unit"]) ? $e["unit"] : "";
            if ($access & 1) {
                $input = array(
                    "title" => zng_title($name, $property),
                    "property" => $property,
                    "type" => $e["type"],
                    "vi" => zng_gateway_name($topic . "/" . $property),
                    "udp" => $topic . "/" . $property,
                    "unit" => $unit,
                    "kachel" => zng_kachel($name, $property),
                );
                $on = isset($e["value_on"]) ? $e["value_on"] : true;
                $off = isset($e["value_off"]) ? $e["value_off"] : false;
                if ($e["type"] == "binary" && zng_gateway_boolean($on) && zng_gateway_boolean($off)) {
                    $input["analog"] = false;
                    $input["min"] = 0;
                    $input["max"] = 1;
                } elseif ($e["type"] == "numeric") {
                    $input["analog"] = true;
                    // 4.1.1 (B9): limits by unit instead of +-2147483647
                    list($input["min"], $input["max"]) = zng_grenzen($e);
                } else {
                    // enum, text and binary values like LOCK/UNLOCK arrive as
                    // text - Loxone cannot read them from a UDP input
                    $input["text"] = true;
                }
                $entry["inputs"][] = $input;
            }
            if ($access & 2) {
                $set = $topic . "/set/" . $property;
                $title = zng_title($name, $property);
                if ($e["type"] == "binary") {
                    $entry["outputs"][] = array("title" => $title, "property" => $property, "analog" => false,
                        "kachel" => zng_kachel($name, $property),
                        "on" => zng_udp_command($set, zng_payload(isset($e["value_on"]) ? $e["value_on"] : "ON")),
                        "off" => zng_udp_command($set, zng_payload(isset($e["value_off"]) ? $e["value_off"] : "OFF")));
                    // 4.2.3 (E5): a switch that knows value_toggle also gets a toggle command - zigbee2mqtt
                    // toggles at the real state of the device, a button pulse in Loxone needs nothing more
                    if (isset($e["value_toggle"]) && zng_payload($e["value_toggle"]) !== "") {
                        $entry["outputs"][] = array("title" => zng_title($name, $property . "_toggle"), "property" => $property, "analog" => false,
                            "kachel" => zng_kachel($name, $property . " " . zng_payload($e["value_toggle"])),
                            "on" => zng_udp_command($set, zng_payload($e["value_toggle"])), "off" => "");
                    }
                } elseif ($e["type"] == "numeric") {
                    $entry["outputs"][] = array("title" => $title, "property" => $property, "analog" => true,
                        "kachel" => zng_kachel($name, $property),
                        // 4.2.3 (E9): <v.0> sends the bare number without decimals (Regeln/07)
                        "on" => zng_udp_command($set, "<v.0>"), "off" => "");
                } elseif ($e["type"] == "enum" && isset($e["values"]) && count($e["values"]) <= 12) {
                    foreach ($e["values"] as $value) {
                        $entry["outputs"][] = array("title" => zng_title($name, $property . "_" . $value), "property" => $property,
                            "kachel" => zng_kachel($name, $property . " " . zng_payload($value)),
                            "analog" => false, "on" => zng_udp_command($set, zng_payload($value)), "off" => "");
                    }
                }
            }
        }
        // button presses: one pulse per press (counter, reset by the gateway). 4.2.3 (E6): the counter
        // grows with every press until zigbee2mqtt restarts, and MaxVal is a validation in Loxone (a value
        // above it becomes 0) - so the limit is the full range, not 1
        foreach (zng_action_values($device) as $value) {
            $entry["inputs"][] = array("title" => zng_title($name, "aktion_" . $value), "property" => "aktion/" . $value,
                "type" => "action", "vi" => zng_gateway_name($topic . "/aktion/" . $value),
                "udp" => $topic . "/aktion/" . $value, "unit" => "", "analog" => false, "min" => 0, "max" => 2147483647,
                "kachel" => zng_kachel($name, $value));
        }
        if ($availability) {
            $entry["inputs"][] = array("title" => zng_title($name, "erreichbar"), "property" => "erreichbar",
                "type" => "binary", "vi" => zng_gateway_name($topic . "/erreichbar"),
                "udp" => $topic . "/erreichbar", "unit" => "", "analog" => false, "min" => 0, "max" => 1,
                "kachel" => zng_kachel($name, "erreichbar"));
        }
        // 4.2.5 (E4): 1 update available, 0 none, -1 no statement - only for devices with OTA
        if (zng_supports_ota($device)) {
            $entry["inputs"][] = array("title" => zng_title($name, "update_verfuegbar"), "property" => "update_verfuegbar",
                "type" => "ota", "vi" => zng_gateway_name($topic . "/update_verfuegbar"),
                "udp" => $topic . "/update_verfuegbar", "unit" => "", "analog" => true, "min" => -1, "max" => 1,
                "kachel" => zng_kachel($name, "Update"));
        }
        $list[] = $entry;
    }
    return $list;
}

/**
 * Payload as zigbee2mqtt expects it on .../set/<property>
 */
function zng_payload($value)
{
    if (is_bool($value)) {
        return $value ? "true" : "false";
    }
    return (string) $value;
}

/**
 * Command for the UDP input of the MQTT gateway. 4.2.4 (Gruppe 5, Entwurf zb E2): the plain form
 * "publish <topic> <value>" like all other plugins (measured under gateway V2 in groups 1-4) - unless the topic
 * or the value contains a space: the gateway splits the plain form at every space, so then the JSON form, which
 * keeps them intact. Never retained: a retained /set would switch again at every restart of zigbee2mqtt.
 */
function zng_udp_command($topic, $value)
{
    if (preg_match('/\s/', (string) $topic . (string) $value) !== 1) {
        return "publish " . $topic . " " . $value;
    }
    return json_encode(array("topic" => $topic, "value" => $value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function zng_x($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * Virtual UDP input for the values the MQTT gateway sends via UDP.
 * The gateway bundles "MQTT: topic/property=value " pairs into one packet,
 * so every command looks for "<topic>/<property>=".
 */
function zng_xml_virtual_in_udp($title, $port, $inputs, $comment = "")
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualInUdp HintText="" Title="' . zng_x($title) . '" Comment="' . zng_x($comment) . '" Address="" Port="' . (int) $port . '">' . $crlf;
    $o .= "\t" . '<Info templateType="1" minVersion="17010727"/>' . $crlf;
    foreach ($inputs as $in) {
        if (!empty($in["text"])) {
            continue;
        }
        $min = $in["min"];
        $o .= "\t" . '<VirtualInUdpCmd ';
        $o .= 'Title="' . zng_x($in["title"]) . '" ';
        // 4.1.1 (B9): the Comment becomes the tile name in Loxone Config -
        // a short "<device>: <value>" instead of the whole topic
        $o .= 'Comment="' . zng_x($in["kachel"]) . '" ';
        $o .= 'Address="" ';
        $o .= 'Check="' . zng_x($in["udp"] . '=\v') . '" ';
        $o .= 'Signed="' . ($min < 0 ? 'true' : 'false') . '" ';
        $o .= 'Analog="' . ($in["analog"] ? 'true' : 'false') . '" ';
        $o .= 'SourceValLow="0" DestValLow="0" SourceValHigh="100" DestValHigh="100" DefVal="0" ';
        $o .= 'MinVal="' . zng_x($min) . '" ';
        $o .= 'MaxVal="' . zng_x($in["max"]) . '" ';
        $o .= 'Unit="' . zng_x('<v.1>' . ($in["unit"] !== "" ? ' ' . $in["unit"] : '')) . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInUdp>' . $crlf;
    return $o;
}

/**
 * 4.1.1 (B8, Q3): virtual HTTP input for the MQTT gateway in HTTP mode (the
 * way this house runs it). The gateway sets the inputs of the Miniserver by
 * name, so this is the trick of Regeln/07 4: VirtualInHttp with the dummy
 * address http://localhost polled once a week, Title = the name the gateway
 * sends (topic with "_" for "/" and "%"), Check=" " (an empty field after
 * the import). Values that arrive as text are left out - the template is
 * only proven for numbers. To be checked once in Loxone Config against a
 * live value (X-9).
 */
function zng_xml_virtual_in_http($title, $inputs, $comment)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualInHttp HintText="" Title="' . zng_x($title) . '" Comment="' . zng_x($comment) . '" Address="http://localhost" PollingTime="604800">' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($inputs as $in) {
        if (!empty($in["text"])) {
            continue;
        }
        $min = $in["min"];
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . zng_x($in["vi"]) . '" ';
        $o .= 'Comment="' . zng_x($in["kachel"]) . '" ';
        $o .= 'Check=" " ';
        $o .= 'Signed="' . ($min < 0 ? 'true' : 'false') . '" ';
        $o .= 'Analog="true" ';
        $o .= 'SourceValLow="0" DestValLow="0" SourceValHigh="100" DestValHigh="100" DefVal="0" ';
        $o .= 'MinVal="' . zng_x($min) . '" ';
        $o .= 'MaxVal="' . zng_x($in["max"]) . '" ';
        $o .= 'Unit="' . zng_x(($in["analog"] ? '<v.1>' : '<v>') . ($in["unit"] !== "" ? ' ' . $in["unit"] : '')) . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

/**
 * Virtual output: commands go as "publish <topic> <value>" to the UDP input
 * of the MQTT gateway on the LoxBerry (4.2.4; the JSON form {"topic":...,"value":...}
 * only for a space in topic or value, see zng_udp_command()).
 */
function zng_xml_virtual_out($title, $address, $outputs, $comment = "")
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualOut HintText="" Title="' . zng_x($title) . '" Comment="' . zng_x($comment) . '" Address="' . zng_x($address) . '" CmdInit="" CloseAfterSend="true" CmdSep="">' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;
    foreach ($outputs as $out) {
        $o .= "\t" . '<VirtualOutCmd ';
        $o .= 'Title="' . zng_x($out["title"]) . '" ';
        // 4.1.1 (B9): a readable name instead of the identifier in Title
        $o .= 'Comment="' . zng_x($out["kachel"]) . '" ';
        $o .= 'CmdOnMethod="GET" CmdOffMethod="GET" ';
        $o .= 'CmdOn="' . zng_x($out["on"]) . '" CmdOnHTTP="" CmdOnPost="" ';
        $o .= 'CmdOff="' . zng_x($out["off"]) . '" CmdOffHTTP="" CmdOffPost="" ';
        $o .= 'CmdAnswer="" ';
        $o .= 'Analog="' . ($out["analog"] ? 'true' : 'false') . '" ';
        $o .= 'Repeat="0" RepeatRate="0" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return $o;
}

/* ---------------- 4.1.1: names, limits, heartbeat, templates ---------------- */

/** Number of characters (UTF-8) */
function zng_laenge($text)
{
    $n = preg_match_all('/./us', (string) $text);
    return $n === false ? strlen((string) $text) : $n;
}

/** The first $n characters (UTF-8) */
function zng_kuerzen($text, $n)
{
    if (!preg_match_all('/./us', (string) $text, $m)) {
        return substr((string) $text, 0, $n);
    }
    return implode("", array_slice($m[0], 0, $n));
}

/**
 * 4.1.1 (B9): tile name "<device>: <value>" for the Comment of a template
 * command. Loxone Config turns that Comment into the name shown in the app
 * (Regeln/07), so it stays at 40 characters or less: a long device name is
 * shortened with "…", the value stays whole.
 */
function zng_kachel($geraet, $wert)
{
    $geraet = (string) $geraet;
    $wert = (string) $wert;
    $platz = 40 - zng_laenge($wert) - 2;
    if ($platz < 4) {
        return zng_kuerzen($wert, 40);
    }
    if (zng_laenge($geraet) > $platz) {
        $geraet = rtrim(zng_kuerzen($geraet, $platz - 1)) . "…";
    }
    return $geraet . ": " . $wert;
}

/**
 * 4.1.1 (B9): MinVal/MaxVal of a numeric value. In Loxone they are a
 * validation: a value beyond them becomes 0 (Regeln/07) - so the limits are
 * generous. The ones zigbee2mqtt names (value_min/value_max) win, otherwise
 * by unit, otherwise the full range.
 */
function zng_grenzen($e)
{
    $min = isset($e["value_min"]) && is_numeric($e["value_min"]) ? $e["value_min"] + 0 : null;
    $max = isset($e["value_max"]) && is_numeric($e["value_max"]) ? $e["value_max"] + 0 : null;
    if ($min !== null && $max !== null && $min < $max) {
        return array($min, $max);
    }
    $einheiten = array(
        "%" => array(0, 100),
        "°C" => array(-60, 150),
        "°F" => array(-80, 300),
        "W" => array(-100000, 100000),
        "kW" => array(-1000, 1000),
        "V" => array(0, 1000),
        "mV" => array(0, 100000),
        "A" => array(-1000, 1000),
        "mA" => array(-100000, 100000),
        "kWh" => array(0, 100000000),
        "Wh" => array(0, 2000000000),
        "lx" => array(0, 200000),
        "hPa" => array(0, 2000),
        "ppm" => array(0, 100000),
        "ppb" => array(0, 1000000),
        "µg/m³" => array(0, 100000),
        "Hz" => array(0, 1000),
        "lqi" => array(0, 255),
    );
    $unit = isset($e["unit"]) ? (string) $e["unit"] : "";
    if (isset($einheiten[$unit])) {
        $g = $einheiten[$unit];
        return array($min !== null ? min($min, $g[0]) : $g[0], $max !== null ? max($max, $g[1]) : $g[1]);
    }
    return array($min !== null ? $min : -2147483647, $max !== null ? $max : 2147483647);
}

/**
 * 4.1.1 (B7): the two heartbeat values as template inputs
 */
function zng_lebenszeichen_ios($base)
{
    global $L;
    $liste = array();
    // 4.2.5 (E4): updates = devices with a firmware update, -1 = no statement yet
    foreach (array("ts" => array("Loxone.KachelTs", "Lebenszeichen Zeit", "", 2147483647, 0),
                   "zaehler" => array("Loxone.KachelZaehler", "Lebenszeichen Zähler", "", 999, 0),
                   "updates" => array("Loxone.KachelUpdates", "Firmware-Updates", "", 500, -1)) as $wert => $t) {
        $topic = $base . "/" . ZNG_LEBENSZEICHEN . "/" . $wert;
        $liste[] = array(
            "title" => zng_title(ZNG_LEBENSZEICHEN, $wert),
            "property" => ZNG_LEBENSZEICHEN . "/" . $wert,
            "type" => "lebenszeichen",
            "vi" => zng_gateway_name($topic),
            "udp" => $topic,
            "unit" => $t[2],
            "kachel" => "Zigbee2MqttNG: " . (isset($L[$t[0]]) ? $L[$t[0]] : $t[1]),
            "analog" => true,
            "min" => $t[4],
            "max" => $t[3],
        );
    }
    return $liste;
}

/**
 * 4.1.1 (B8): builds a Loxone template.
 *   $kind "inhttp" virtual HTTP input (gateway in HTTP mode)
 *         "in"     virtual UDP input (gateway in UDP mode)
 *         "out"    virtual output (commands to the UDP input of the gateway)
 *   $device "" = all devices, with the heartbeat
 * Returns array(file name, xml, number of commands) or array(null, error,
 * 0) with error "device", "noudpport" or "kind".
 * Expects the config classes to be loaded.
 */
function zng_vorlage($kind, $device)
{
    global $bridgeDevicesFile, $L;
    $mqttcfg = MqttConfig::load();
    $serviceCfg = ServiceConfig::load();
    $ios = zng_device_ios($mqttcfg->topic, zng_read_json($bridgeDevicesFile, array()), is_enabled($serviceCfg->availability));
    if ($device !== "") {
        $ios = array_values(array_filter($ios, function ($d) use ($device) {
            return $d["name"] === $device;
        }));
        if (count($ios) == 0) {
            return array(null, "device", 0);
        }
    }
    $gateway = zng_gateway_info();
    $title = $device !== "" ? "Zigbee " . $device : "Zigbee2MqttNG";
    $inputs = $device === "" ? zng_lebenszeichen_ios($mqttcfg->topic) : array();
    $outputs = array();
    foreach ($ios as $d) {
        $inputs = array_merge($inputs, $d["inputs"]);
        $outputs = array_merge($outputs, $d["outputs"]);
    }
    $text = count(array_filter($inputs, function ($in) {
        return !empty($in["text"]);
    }));
    $file = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $title);
    $t = function ($key, $vorgabe) use ($L) {
        return isset($L[$key]) ? $L[$key] : $vorgabe;
    };
    if ($kind == "inhttp") {
        $comment = sprintf($t("Loxone.VorlageHttp", "Zigbee2MqttNG via MQTT gateway (HTTP). %d text value(s) left out."), $text);
        $xml = zng_xml_virtual_in_http($title, $inputs, $comment);
        return array("VI_" . $file . ".xml", $xml, count($inputs) - $text);
    }
    if ($kind == "in") {
        if ($gateway["udpport"] <= 0) {
            return array(null, "noudpport", 0);
        }
        $comment = sprintf($t("Loxone.VorlageUdp", "Zigbee2MqttNG via MQTT gateway (UDP). %d text value(s) left out."), $text);
        $xml = zng_xml_virtual_in_udp($title, $gateway["udpport"], $inputs, $comment);
        return array("VIU_" . $file . ".xml", $xml, count($inputs) - $text);
    }
    if ($kind == "out") {
        $address = "/dev/udp/" . LBSystem::get_localip() . "/" . $gateway["udpinport"];
        $xml = zng_xml_virtual_out($title, $address, $outputs, $t("Loxone.VorlageOut", "Zigbee2MqttNG commands to the UDP input of the MQTT gateway."));
        return array("VQ_" . $file . ".xml", $xml, count($outputs));
    }
    return array(null, "kind", 0);
}

/**
 * 4.2.4 (Gruppe 5 / MQTT, Entwurf zb E5): the tick list for MQTT gateway version 2. Version 2 does not read the
 * .cfg files of the plugin (mqtt_subscriptions.cfg, mqtt_resetaftersend.cfg); the user ticks each data point on
 * the subscription page of the gateway. Same device selection as zng_subscription_lines():
 *   - the heartbeat counter <base>/zigbee2mqttng/zaehler (ts is not needed by the sample pages);
 *   - per device <base>/<device> with "JSON" on and the readable number and yes/no fields (access & 1, no action,
 *     no text values), one gateway name per field;
 *   - <base>/<device>/erreichbar with availability;
 *   - per button value <base>/<device>/aktion/<value> with "Reset" on (otherwise a button works only once);
 *   - groups <base>/<group> with the JSON field state (marked "gruppe", shown collapsed).
 * Each row: thema, json (bool), felder (list), reset (bool), namen (gateway names), gruppe (bool).
 */
function zng_v2_liste($base, $devices, $availability, $groups = array())
{
    $rows = array();
    $t = $base . "/" . ZNG_LEBENSZEICHEN . "/zaehler";
    $rows[] = array("thema" => $t, "json" => false, "felder" => array(), "reset" => false,
        "namen" => array(zng_gateway_name($t)), "gruppe" => false);
    // 4.2.5 (E4): number of devices with a firmware update (no JSON, no reset)
    $t = $base . "/" . ZNG_LEBENSZEICHEN . "/updates";
    $rows[] = array("thema" => $t, "json" => false, "felder" => array(), "reset" => false,
        "namen" => array(zng_gateway_name($t)), "gruppe" => false);
    foreach (zng_device_ios($base, $devices, $availability) as $d) {
        $topic = $base . "/" . $d["name"];
        $felder = array();
        $namen = array();
        $aktionen = array();
        $erreichbar = null;
        $ota = null;
        foreach ($d["inputs"] as $in) {
            if ($in["type"] === "action") {
                $aktionen[] = $in;
            } elseif ($in["property"] === "erreichbar") {
                $erreichbar = $in;
            } elseif ($in["type"] === "ota") {
                $ota = $in;
            } elseif (empty($in["text"])) {
                $felder[] = $in["property"];
                $namen[] = $in["vi"];
            }
        }
        if ($felder) {
            $rows[] = array("thema" => $topic, "json" => true, "felder" => $felder, "reset" => false,
                "namen" => $namen, "gruppe" => false);
        }
        if ($erreichbar !== null) {
            $rows[] = array("thema" => $erreichbar["udp"], "json" => false, "felder" => array(), "reset" => false,
                "namen" => array($erreichbar["vi"]), "gruppe" => false);
        }
        if ($ota !== null) {
            $rows[] = array("thema" => $ota["udp"], "json" => false, "felder" => array(), "reset" => false,
                "namen" => array($ota["vi"]), "gruppe" => false);
        }
        foreach ($aktionen as $in) {
            $rows[] = array("thema" => $in["udp"], "json" => false, "felder" => array(), "reset" => true,
                "namen" => array($in["vi"]), "gruppe" => false);
        }
    }
    foreach ((array) $groups as $group) {
        if (isset($group["friendly_name"]) && zng_topic_ok($group["friendly_name"])) {
            $g = $base . "/" . $group["friendly_name"];
            $rows[] = array("thema" => $g, "json" => true, "felder" => array("state"), "reset" => false,
                "namen" => array(zng_gateway_name($g . "/state")), "gruppe" => true);
        }
    }
    return $rows;
}

/**
 * Das Soll fuer den Healthcheck (Form wie in gesund.php): die Datenpunkte der Musterseiten (zng_v2_muster()), auf die
 * eigenen Geraete uebertragen. Gruppen, Firmwarestand je Geraet und weitere Tasterwerte braucht nur, wer sie verwendet.
 */
function zng_v2_haken_soll($base, $devices, $availability)
{
    $aus = array();
    foreach (zng_v2_liste($base, $devices, $availability) as $z) {
        if (preg_match('#/update_verfuegbar\z#', $z["thema"]) || ($z["reset"] && !preg_match('#/aktion/single\z#', $z["thema"]))) {
            continue;
        }
        $aus[] = array("thema" => $z["thema"], "name" => zng_gateway_name($z["thema"]), "noncached" => false);
    }
    return $aus;
}

/**
 * 4.2.4 (Entwurf zb 2.4): the 11 data points on 7 subscriptions the two sample pages "Zigbee2MqttNG" and
 * "Zigbee2MqttNG Geraete" need (Musterprojekt/baustein_listen.txt). Fixed device names of the sample project.
 * 4.2.5 (Gruppe 38, E4): plus zigbee2mqttng/updates (#16 of the sample page) - 12 data points on 8 subscriptions.
 */
function zng_v2_muster($base)
{
    $muster = array(
        array(ZNG_LEBENSZEICHEN . "/zaehler", array(), false),
        array(ZNG_LEBENSZEICHEN . "/updates", array(), false),
        array("Wohnzimmer_Sensor", array("temperature", "humidity", "battery"), false),
        array("Wohnzimmer_Sensor/erreichbar", array(), false),
        array("Wohnzimmer_Steckdose", array("state", "power", "energy"), false),
        array("Wohnzimmer_Steckdose/erreichbar", array(), false),
        array("Wohnzimmer_Fenster", array("contact"), false),
        array("Flur_Taster/aktion/single", array(), true),
    );
    $rows = array();
    foreach ($muster as $m) {
        $t = $base . "/" . $m[0];
        $namen = array();
        foreach ($m[1] ?: array(null) as $f) {
            $namen[] = zng_gateway_name($f === null ? $t : $t . "/" . $f);
        }
        $rows[] = array("thema" => $t, "json" => (bool) $m[1], "felder" => $m[1], "reset" => $m[2], "namen" => $namen,
            "gruppe" => false);
    }
    return $rows;
}

/**
 * 4.2.4 (Entwurf zb E5): check of the tick list - every name equals the topic (plus "/" field) with "/", " " and
 * "%" replaced by "_", computed here WITHOUT zng_gateway_name(). Returns the list of names that differ.
 */
function zng_v2_namen_abweichend($rows)
{
    $falsch = array();
    foreach ($rows as $r) {
        $soll = array();
        foreach ($r["json"] ? $r["felder"] : array(null) as $f) {
            $soll[] = preg_replace('#[/ %]#', "_", $f === null ? $r["thema"] : $r["thema"] . "/" . $f);
        }
        foreach ($r["namen"] as $i => $n) {
            if (!isset($soll[$i]) || $soll[$i] !== $n) {
                $falsch[] = $n;
            }
        }
    }
    return $falsch;
}

/* ==================================================================
 * Applying the settings (ajax.php applyChanges and, since 4.2.14, the
 * restore of a backup in zng_formulare.php - until 4.2.13 both in
 * ajax.php). Expect the LoxBerry log (LOGSTART) and, for the house
 * topics, include/Z2mBridge.php to be loaded.
 * ================================================================== */

/**
 * 4.2.5 (V10/E1): zng_haus_aufraeumen() with one log line per family and a
 * short form for the page: array(array(familie, lage, themen, offen, nur)).
 */
function zng_haus_aufraeumen_melden()
{
    $liste = array();
    foreach (zng_haus_aufraeumen() as $a) {
        $e = $a["ergebnis"];
        $wer = "haus/" . $a["familie"] . ($a["nur"] ? " (" . implode(", ", $a["nur"]) . ")" : "");
        if ($e["lage"] === "geleert") {
            LOGOK("$wer: cleared (confirmed by the broker, " . $e["themen"] . " topics)");
        } elseif ($e["lage"] === "nichts") {
            LOGINF("$wer: nothing to clear");
        } elseif ($e["lage"] === "rest") {
            LOGWARN("$wer: still retained - please clear by hand: " . implode(", ", $e["offen"]));
        } else {
            LOGWARN("$wer: broker not reachable (" . $e["grund"] . ") - cleared again on the next save and on uninstall");
        }
        $liste[] = array("familie" => $a["familie"], "lage" => $e["lage"], "themen" => $e["themen"], "offen" => $e["offen"],
            "nur" => $a["nur"]);
    }
    return $liste;
}

/**
 * Runs update-config.php and restarts the service. Returns the result of
 * zng_dienst_schalten() plus "update" (exit code of update-config.php:
 * 0 done, 3 start blocked, 4 php-yaml missing, 5 a file not written).
 * Expects LOGSTART to be called.
 */
function zng_aenderungen_anwenden()
{
    global $serviceName;
    $ausgabe = array();
    $update = 0;
    exec("php " . escapeshellarg(LBPBINDIR . "/update-config.php") . " 2>&1", $ausgabe, $update);
    if ($update === 3) {
        LOGERR("update-config.php blocked the start: a configuration file cannot be read (see the Service log)");
    } elseif ($update !== 0) {
        LOGERR("update-config.php ended with code $update (see the Service log)");
    }
    $dienst = zng_dienst_schalten($serviceName, "restart");
    if ($dienst["ok"]) {
        LOGOK("zigbee2mqtt restarted, PID " . $dienst["pid"]);
    } else {
        LOGERR("zigbee2mqtt does not run after the restart: systemctl " . $dienst["rc"] . " " . $dienst["ausgabe"] . ", state " . $dienst["zustand"]);
    }
    return array_merge($dienst, array("update" => $update, "ok" => $dienst["ok"] && $update === 0));
}

/**
 * 4.2.21 (Regeln/07): das Basisthema aus der MQTT-Konfiguration - als Objekt (MqttConfig::load()) oder als
 * Feld (Sicherung, Eichung). Leer, wenn keines eingetragen ist.
 */
function zng_hb_praefix($cfg)
{
    if (is_object($cfg)) {
        return isset($cfg->topic) ? trim((string) $cfg->topic) : '';
    }
    return (is_array($cfg) && isset($cfg['topic'])) ? trim((string) $cfg['topic']) : '';
}

/**
 * 4.2.21: einmal je Aenderung eine Protokollzeile, solange das Praefix auf einen gemeinsamen Bereich faellt; der
 * Versand bleibt, wie er ist. Gemerkt in praefix_haus_gemeldet.txt im Datenordner. Rueckgabe der Bereich oder ''.
 */
function zng_praefix_haus_melden($cfg, $merk = null)
{
    $p = zng_hb_praefix($cfg);
    if ($merk === null) {
        $merk = (defined('LBPDATADIR') ? LBPDATADIR : sys_get_temp_dir()) . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        if (function_exists('LOGWARN')) { LOGWARN(hb_logtext($p, $b)); }
    }
    return $b;
}
