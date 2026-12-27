<?php

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('MqttConfig' => 1, 'ServiceConfig' => 1, 'm_lb' => 1, 'm_signal' => 1, 'm_sprache' => 1,
    'tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1, 'tts_ziel_loeschen' => 1, 'tts_ziel_sprache' => 1,
    'tts_ziel_wo' => 1));
require_once "loxberry_system.php";
require_once "loxberry_log.php";
require_once "model/ServiceConfig.php";
require_once "model/MqttConfig.php";
require_once LBPBINDIR . "/defines.php";
require_once LBPBINDIR . "/formHelper.php";
require_once LBPBINDIR . "/zigbee2mqttng.php";
require_once "include/Z2mBridge.php";

$log = LBLog::newLog(["name" => "Service"]);

if (isset($_GET["action"])) {
    $action = $_GET["action"];
    $herkunft = requestFromPluginPage($action);
    if ($herkunft === "fremd") {
        // 4.2.5 (V8): a download of secrets requested from another site
        LOGWARN("$action refused: requested from another site (Sec-Fetch-Site " . substr(preg_replace('/[^a-z\-]/', '', (string) $_SERVER["HTTP_SEC_FETCH_SITE"]), 0, 20) . ")");
        header("Content-Type: text/plain; charset=utf-8", true, 403);
        echo (isset($L["Common.FremdeSeite"]) ? $L["Common.FremdeSeite"] : "Request from another site refused") . "\n";
        exit(0);
    }
    if (!$herkunft) {
        sendresponse(403, "application/json", '{"result":false,"error":"request not accepted"}');
    }
    if ($action == "getFormData") {
        if (isset($_GET["form"])) {
            sendresponse(200, "application/json", getFormData($_GET["form"]));
        }
    } else if ($action == "setFormData") {
        if (isset($_GET["form"])) {
            setFormData($_GET["form"], $_POST);
        }
    } else if ($action == "setDevices") {
        setDevices();
    } else if ($action == "applyChanges") {
        sendresponse(200, "application/json", applyChanges());
    } else if ($action == "getPid") {
        sendresponse(200, "application/json", getPid());
    } else if ($action == "serviceAction") {
        sendresponse(200, "application/json", serviceAction(isset($_POST["tat"]) ? $_POST["tat"] : ""));
    } else if ($action == "getSerialPorts") {
        sendresponse(200, "application/json", json_encode(zng_serial_ports()));
    } else if ($action == "getRadioInfo") {
        sendresponse(200, "application/json", json_encode(zng_radio_info()));
    } else if ($action == "testPort") {
        sendresponse(200, "application/json", json_encode(zng_test_port(isset($_POST["port"]) ? $_POST["port"] : "")));
    } else if ($action == "permitJoin") {
        sendresponse(200, "application/json", permitJoin(isset($_POST["time"]) ? $_POST["time"] : ""));
    } else if ($action == "networkMap") {
        sendresponse(200, "application/json", networkMap());
    } else if ($action == "backupSettings") {
        // 4.2.14: "Einstellungen sichern" is a server form of index.php (form token, shared backup module);
        // an old link or bookmark lands on the Settings tab, where the button is
        header("Location: index.php?form=settings", true, 302);
        exit(0);
    } else if ($action == "backupNetwork") {
        backupNetwork();
    } else if ($action == "getTemplate") {
        getTemplate(isset($_GET["kind"]) ? $_GET["kind"] : "", isset($_GET["device"]) ? $_GET["device"] : "");
    }
    sendresponse(400, "application/json", '{"result":false,"error":"unknown action"}');
}

/**
 * The plugin pages call this endpoint with jQuery, which marks its
 * same-origin requests with "X-Requested-With: XMLHttpRequest". A link, a
 * form or an image on another web site cannot set this header, and a script
 * on another site would need a CORS preflight that this endpoint does not
 * answer. Because the browser sends the LoxBerry login along with such
 * requests, actions that change something or return settings are only
 * accepted with the header, and changing actions only as POST.
 * getTemplate is a plain download link and changes nothing. So is the
 * zigbee2mqtt backup (backupNetwork, up to 4.1.1 the page backup.php):
 * the browser saves the file, another site cannot read it. Up to 4.2.13
 * "Einstellungen sichern" and "zurückspielen" were backupSettings and
 * restoreSettings here; since 4.2.14 they are server forms of index.php
 * through the shared backup module (zng_formulare.php).
 * 4.2.5 (Gruppe 38, V8, T2-3): the two downloads carry secrets (broker
 * password, network key). A browser names the origin of a request in
 * Sec-Fetch-Site; a link on another site ("cross-site", "same-site") is
 * refused with 403. "same-origin" (the plugin page) and "none" (typed into
 * the address bar, a bookmark) pass. Without the header (old browsers) it
 * stays as before.
 */
function requestFromPluginPage($action)
{
    if (in_array($action, array("backupNetwork"), true) && isset($_SERVER["HTTP_SEC_FETCH_SITE"])
        && !in_array($_SERVER["HTTP_SEC_FETCH_SITE"], array("same-origin", "none"), true)) {
        return "fremd";
    }
    $changing = array("setFormData", "setDevices", "applyChanges", "permitJoin", "testPort", "networkMap", "serviceAction");
    $protected = array_merge($changing, array("getFormData"));
    if (!in_array($action, $protected, true)) {
        return true;
    }
    $xhr = isset($_SERVER["HTTP_X_REQUESTED_WITH"]) && $_SERVER["HTTP_X_REQUESTED_WITH"] === "XMLHttpRequest";
    $post = isset($_SERVER["REQUEST_METHOD"]) && $_SERVER["REQUEST_METHOD"] === "POST";
    return $xhr && ($post || !in_array($action, $changing, true));
}

/**
 * apply the changes - 4.1.1 (B10): the answer says what happened, measured
 * afterwards, not what was asked for
 */
function applyChanges()
{
    LOGSTART("Restart zigbee2mqtt service");
    $ergebnis = zng_aenderungen_anwenden();
    // 4.2.5 (Gruppe 38, V10/E1): a family switched off or a device deselected -
    // its retained topics are removed with read back, the result goes to the form
    $ergebnis["haus"] = zng_haus_aufraeumen_melden();
    LOGEND("Restart zigbee2mqtt service finished");
    return json_encode(array_merge(array("result" => $ergebnis["ok"]), $ergebnis));
}

/**
 * 4.1.1 (B14): start (green), restart and stop (orange) on the settings tab
 */
function serviceAction($tat)
{
    global $serviceName;
    if (!in_array($tat, array("start", "restart", "stop"), true)) {
        return json_encode(array("ok" => false, "tat" => "", "ausgabe" => "invalid"));
    }
    LOGSTART("Service: " . $tat);
    $ergebnis = zng_dienst_schalten($serviceName, $tat);
    if ($ergebnis["ok"]) {
        LOGOK("Service $tat: done, state " . $ergebnis["zustand"] . ($ergebnis["pid"] ? ", PID " . $ergebnis["pid"] : ""));
    } else {
        LOGERR("Service $tat: not done - systemctl " . $ergebnis["rc"] . " " . $ergebnis["ausgabe"] . ", state " . $ergebnis["zustand"]);
    }
    LOGEND("Service: " . $tat);
    return json_encode($ergebnis);
}

/**
 * Retrievs the form data for the given form
 */
function getFormData($form)
{
    switch ($form) {
        case "ServiceConfig":
            return ServiceConfig::load()->toJson();
        case "MqttConfig":
            // without the password - it never goes to the browser
            return MqttConfig::load()->toFormJson();
    }
    return "{}";
}

/**
 * Checks and saves the form data. Answers {"result":true} or
 * {"result":false,"errors":[{"form","message"}]}.
 */
function setFormData($form, $formData)
{
    global $L;
    switch ($form) {
        case "ServiceConfig":
            $class = new ReflectionClass(ServiceConfig::class);
            $saved = ServiceConfig::load();
            break;
        case "MqttConfig":
            $class = new ReflectionClass(MqttConfig::class);
            $saved = MqttConfig::load();
            break;
        default:
            sendresponse(400, "application/json", '{"result":false}');
    }

    $values = isset($formData[$class->getName()]) && is_array($formData[$class->getName()]) ? $formData[$class->getName()] : array();
    foreach ($values as $name => $value) {
        if ($value === "on" || $value === "true") {
            $values[$name] = true;
        }
        if ($value === "off" || $value === "false") {
            $values[$name] = false;
        }
    }
    // rtscts is a three-way select: "", "true", "false" - kept as text
    if ($form == "ServiceConfig" && isset($formData["ServiceConfig"]["rtscts"])) {
        $values["rtscts"] = (string) $formData["ServiceConfig"]["rtscts"];
    }

    // 4.1.1 (B1): a missing or unreadable file is never silently replaced. If
    // its second copy is readable, it is restored and this save is refused (the
    // form showed defaults); without a second copy the form replaces it,
    // and the unreadable file stays as .kaputt.
    $datei = $form == "ServiceConfig" ? LBPCONFIGDIR . "/service.json" : LBPCONFIGDIR . "/mqtt.json";
    if (zng_datei_lage($datei, "json", LBPCONFIGDIR, basename($datei)) === "kaputt") {
        LOGSTART("Save " . basename($datei));
        list($aktion, $kaputt) = zng_konfig_heilen($datei, "json", LBPCONFIGDIR, basename($datei));
        if ($aktion === "geheilt") {
            LOGWARN(basename($datei) . " was missing, empty or damaged" . ($kaputt !== "" ? " (kept as $kaputt)" : "") . " and was restored from its second copy - the save was refused");
            LOGEND("Save refused");
            sendresponse(200, "application/json", json_encode(array("result" => false, "errors" => array(
                array("form" => $form, "message" => sprintf($L["Konfig.GeheiltNeuLaden"], basename($datei)))))));
        }
        LOGWARN(basename($datei) . " was unreadable" . ($kaputt !== "" ? " (kept as $kaputt)" : "") . "; it is replaced by the values of the form");
        LOGEND("Save");
    }

    $errors = array();
    // 4.2.5 (Gruppe 38, E1): the table "Devices for the house topics" (hidden
    // index with IEEE, checked against the device list). Without the table the
    // saved areas stay. A device twice (klima AND wetter) is refused.
    if ($form == "MqttConfig") {
        global $bridgeDevicesFile;
        $values["hausBereiche"] = is_array($saved->hausBereiche) ? $saved->hausBereiche : array();
        $values["hausAlarmAus"] = is_array($saved->hausAlarmAus) ? $saved->hausAlarmAus : array();
        if (isset($formData["hausGeraet"])) {
            list($hf, $hb, $ha) = zng_haus_bereiche_lesen($formData, zng_read_json($bridgeDevicesFile, array()));
            foreach ($hf as $key) {
                $errors[] = array("form" => $form, "message" => isset($L[$key]) ? $L[$key] : $key, "field" => "hausBereiche");
            }
            $gezeigt = array_values(array_filter((array) $formData["hausGeraet"], "zng_ieee_ok"));
            $values["hausBereiche"] = array_merge($values["hausBereiche"], $hb);
            $values["hausAlarmAus"] = array_values(array_unique(array_merge(array_diff($values["hausAlarmAus"], $gezeigt), $ha)));
        }
    }
    $data = MakeObjectFromArray($class, $values);
    $data->keepFrom($saved);
    foreach ($data->validate() as $key) {
        $errors[] = array("form" => $form, "message" => isset($L[$key]) ? $L[$key] : $key);
    }
    /* 4.2.21 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix auf einem
     * gemeinsamen Bereich unter haus/ - nur hier und beim Zurueckspielen, nicht in der Pruefung beim Lesen der
     * Konfiguration: ein schon gespeichertes bleibt in Betrieb, der Reiter Test meldet es. */
    if ($form == "MqttConfig" && hb_bereich((string) $data->topic) !== ''
        && (string) $data->topic !== (string) $saved->topic) {   // nur NEUE Eingaben: ein schon gespeichertes Praefix sperrt das Speichern
        // des Reiters nicht (Regeln/07; Bauart Einspeisebremse 0.9.25)
        $errors[] = array("form" => $form, "message" => sprintf(isset($L["HAUSBEREICH.FEHLER"])
            ? $L["HAUSBEREICH.FEHLER"] : "HAUSBEREICH.FEHLER %s %s", (string) $data->topic,
            hb_bereich((string) $data->topic)), "field" => "topic");
    }
    // 4.2.20 (Regeln/07 Nr. 15): a device whose name falls on a reserved name in
    // a family that would be on is refused with device and topic - nothing saved
    if ($form == "MqttConfig") {
        global $bridgeDevicesFile, $hausNamesFile;
        foreach (zng_haus_abgewiesen($data, zng_read_json($bridgeDevicesFile, array()), zng_read_json($hausNamesFile, array())) as $a) {
            $errors[] = array("form" => $form, "message" => sprintf($L["Mqtt.ValHausReserviert"], $a["geraet"],
                "haus/" . $a["familie"] . "/" . $a["name"]), "field" => "hausBereiche");
        }
    }
    if ($errors) {
        sendresponse(200, "application/json", json_encode(array("result" => false, "errors" => $errors)));
    }
    if (!$data->save()) {
        sendresponse(200, "application/json", json_encode(array("result" => false, "errors" => array(
            array("form" => $form, "message" => sprintf($L["Konfig.Schreibfehler"], basename($datei)))))));
    }
    sendresponse(200, "application/json", '{"result":true}');
}

/**
 * Saves devices.yaml (sent as text/plain)
 */
function setDevices()
{
    global $deviceDataFile, $L;

    LOGSTART("Update device configuration");

    $data = file_get_contents('php://input');
    $parsed = trim($data) === "" ? array() : @yaml_parse($data);
    // an empty file or "{}" is fine, a list or a single value is not
    if ($parsed === false || !(is_array($parsed) || $parsed === null) || (is_array($parsed) && $parsed && array_keys($parsed) === range(0, count($parsed) - 1))) {
        LOGERR("Sent device configuration is invalid");
        LOGEND("Update failed");
        sendresponse(400, "application/json", json_encode(array("result" => false, "error" => $L["Devices.YamlInvalid"])));
    }

    // 4.2.5 (Gruppe 38, V2, T2-1): in one piece (temporary file + rename) and
    // checked - until 4.2.4 a full disk left a cut-off devices.yaml and the
    // answer still said "Update OK". The file holds nothing secret: 0644.
    if (!zng_schreiben_atomar($deviceDataFile, $data, 0644)) {
        LOGERR("devices.yaml could not be written (disk full or no permission) - the previous file is unchanged");
        LOGEND("Update failed");
        sendresponse(500, "application/json", json_encode(array("result" => false, "error" => isset($L["Devices.NichtGespeichert"]) ? $L["Devices.NichtGespeichert"] : "devices.yaml not written")));
    }
    LOGOK("Update OK");
    LOGEND("Update finished");
    sendresponse(200, "application/json", '{"result":true}');
}

/**
 * Gets the pid of the zigbee2mqtt service
 */
function getPid()
{
    global $serviceName;
    $state = zng_service_state($serviceName);
    return json_encode(array("pid" => $state["pid"]));
}

/**
 * Zigbee, Thread and WLAN channel. All use the 2.4 GHz band, Zigbee and Thread
 * even the same channels (IEEE 802.15.4, 11-26).
 */
function zng_radio_info()
{
    list($zigbee, $zigbeeSource) = zng_zigbee_channel();
    list($thread, $threadSource) = zng_thread_channel();
    list($wifi, $wifiInterface) = zng_wifi_channel();
    $level = "ok";
    if ($thread && $thread == $zigbee) {
        $level = "conflict";
    } elseif ($thread && abs($thread - $zigbee) == 1) {
        $level = "adjacent";
    }
    return array(
        "zigbee" => $zigbee,
        "zigbeeSource" => $zigbeeSource,
        "thread" => $thread,
        "threadSource" => $threadSource,
        "level" => $level,
        "wifi" => $wifi,
        "wifiInterface" => $wifiInterface,
        "wifiLevel" => zng_wifi_overlap($zigbee, $wifi),
        "predecessors" => zng_predecessor_plugins(),
        // 4.2.5 (Gruppe 38, E5): which of 15, 20, 25 fits - only a sentence, no button
        "vorschlag" => zng_kanal_vorschlag($zigbee, $thread, $wifi),
        "kanalSatz" => zng_kanal_satz($zigbee, $thread, $wifi, function ($k) {
            global $L;
            return isset($L[$k]) ? $L[$k] : $k;
        })[1],
    );
}

/**
 * Opens or closes pairing at runtime.
 * zigbee2mqtt 2.x ignores permit_join in configuration.yaml, pairing is only
 * possible through the MQTT request <topic>/bridge/request/permit_join with
 * {"time": 1..254} (seconds) or {"time": 0} to close it again.
 */
function permitJoin($time)
{
    $time = trim((string) $time);
    if (!preg_match('/^[0-9]{1,3}$/', $time) || (int) $time > 254) {
        return json_encode(["result" => false, "message" => "invalid"]);
    }
    $time = (int) $time;
    $bridge = new Z2mBridge();
    if (!$bridge->connect()) {
        return json_encode(["result" => false, "message" => "nobroker"]);
    }
    $answer = $bridge->request("permit_join", array("time" => $time), 5.0);
    $bridge->close();
    if ($answer === null) {
        LOGWARN("permit_join: no answer from zigbee2mqtt within 5 s");
        return json_encode(["result" => false, "message" => "noanswer"]);
    }
    if (!isset($answer["status"]) || $answer["status"] !== "ok") {
        $error = isset($answer["error"]) ? (string) $answer["error"] : "";
        LOGWARN("permit_join refused by zigbee2mqtt: " . $error);
        return json_encode(["result" => false, "message" => "refused", "error" => $error]);
    }
    LOGINF("permit_join set to $time s");
    return json_encode(["result" => true, "message" => $time > 0 ? "open" : "closed", "time" => $time]);
}

/**
 * Sends bridge/request/networkmap (type raw, without routes) and returns
 * {"result": true, "nodes": [...], "links": [...]} or {"result": false,
 * "message": "nobroker" | "noanswer" | "refused", "error": "..."}.
 * zigbee2mqtt asks every router for its neighbour table, which takes a few
 * seconds in a small network and can take a minute or more in a large one.
 */
function networkMap()
{
    @set_time_limit(150);
    $bridge = new Z2mBridge();
    if (!$bridge->connect()) {
        return json_encode(array("result" => false, "message" => "nobroker"));
    }
    $answer = $bridge->request("networkmap", array("type" => "raw", "routes" => false), 120.0);
    $bridge->close();
    if ($answer === null) {
        return json_encode(array("result" => false, "message" => "noanswer"));
    }
    if (!isset($answer["status"]) || $answer["status"] !== "ok" || !isset($answer["data"]["value"]["nodes"])) {
        return json_encode(array("result" => false, "message" => "refused", "error" => isset($answer["error"]) ? (string) $answer["error"] : ""));
    }
    $nodes = array();
    foreach ((array) $answer["data"]["value"]["nodes"] as $node) {
        // 4.2.5 (V8, T2-4): a node without IEEE address is skipped, an answer
        // without links gives an empty list - no warning in the answer
        if (!is_array($node) || !isset($node["ieeeAddr"])) {
            continue;
        }
        $nodes[] = array(
            "id" => $node["ieeeAddr"],
            "name" => isset($node["friendlyName"]) ? $node["friendlyName"] : $node["ieeeAddr"],
            "type" => isset($node["type"]) ? $node["type"] : "",
            "failed" => isset($node["failed"]) && is_array($node["failed"]) ? $node["failed"] : array()
        );
    }
    $links = array();
    $roh = isset($answer["data"]["value"]["links"]) && is_array($answer["data"]["value"]["links"]) ? $answer["data"]["value"]["links"] : array();
    foreach ($roh as $link) {
        $quelle = isset($link["source"]["ieeeAddr"]) ? $link["source"]["ieeeAddr"] : (isset($link["sourceIeeeAddr"]) ? $link["sourceIeeeAddr"] : null);
        $ziel = isset($link["target"]["ieeeAddr"]) ? $link["target"]["ieeeAddr"] : (isset($link["targetIeeeAddr"]) ? $link["targetIeeeAddr"] : null);
        if ($quelle === null || $ziel === null) {
            continue;
        }
        $links[] = array(
            "source" => $quelle,
            "target" => $ziel,
            "lqi" => isset($link["lqi"]) ? (int) $link["lqi"] : (isset($link["linkquality"]) ? (int) $link["linkquality"] : 0),
            "relationship" => isset($link["relationship"]) ? (int) $link["relationship"] : -1
        );
    }
    return json_encode(array("result" => true, "nodes" => $nodes, "links" => $links, "time" => date("H:i:s")));
}

/**
 * 4.2.0: downloads a backup of the zigbee2mqtt data folder as zip - up to
 * 4.1.1 the page backup.php, the code is the same. zigbee2mqtt builds it
 * itself on bridge/request/backup: configuration.yaml, devices,
 * database.db, coordinator_backup.json, state.json. It contains the
 * network key and the MQTT credentials.
 * Nothing is changed. On failure a short plain text says why.
 * Ends the request itself (exit), like backupSettings().
 */
function backupNetwork()
{
    global $L;
    $bridge = new Z2mBridge();
    $message = "";
    if (!$bridge->connect()) {
        $message = $L["Common.NoBroker"];
    } else {
        $answer = $bridge->request("backup", array(), 30.0);
        $bridge->close();
        if ($answer === null) {
            $message = $L["Common.NoAnswer"];
        } elseif (!isset($answer["status"]) || $answer["status"] !== "ok" || !isset($answer["data"]["zip"])) {
            $message = $L["Backup.Refused"] . " " . (isset($answer["error"]) ? $answer["error"] : "");
        } else {
            $zip = base64_decode($answer["data"]["zip"], true);
            if ($zip === false || substr($zip, 0, 2) !== "PK") {
                $message = $L["Backup.Refused"];
            } else {
                while (ob_get_level() > 0) { @ob_end_clean(); }
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="zigbee2mqttng_backup_' . date('Ymd_His') . '.zip"');
                header('Content-Length: ' . strlen($zip));
                echo $zip;
                exit(0);
            }
        }
    }
    header('Content-Type: text/plain; charset=utf-8', true, 503);
    echo $message . "\n";
    exit(0);
}

/**
 * Loxone template as download: kind "inhttp" (virtual HTTP input, 4.1.1),
 * "in" (virtual UDP input) or "out" (virtual output), for one device or all
 * devices
 */
function getTemplate($kind, $device)
{
    // 4.1.1 (B8): built in zng_vorlage(); "inhttp" is new (gateway in HTTP
    // mode), "in" stays the UDP input, "out" the virtual output
    list($file, $xml) = zng_vorlage((string) $kind, (string) $device);
    if ($file === null) {
        $codes = array("device" => 404, "noudpport" => 409, "kind" => 400);
        sendresponse($codes[$xml], "application/json", json_encode(array("error" => $xml)));
    }
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header("Content-Type: application/xml; charset=utf-8");
    header('Content-Disposition: attachment; filename="' . $file . '"');
    echo $xml;
    exit(0);
}

function sendresponse($httpstatus, $contenttype, $response = null)
{

    $codes = array(
        200 => "OK",
        409 => "CONFLICT",
        204 => "NO CONTENT",
        304 => "NOT MODIFIED",
        400 => "BAD REQUEST",
        403 => "FORBIDDEN",
        404 => "NOT FOUND",
        405 => "METHOD NOT ALLOWED",
        500 => "INTERNAL SERVER ERROR",
        501 => "NOT IMPLEMENTED"
    );
    if (isset($_SERVER["SERVER_PROTOCOL"])) {
        header($_SERVER["SERVER_PROTOCOL"] . " $httpstatus " . $codes[$httpstatus]);
        header("Content-Type: $contenttype");
    }

    if ($response) {
        echo $response . "\n";
    }
    exit(0);
}
