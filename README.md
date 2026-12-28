# Zigbee2MqttNG – LoxBerry-Plugin

Zigbee2MqttNG bringt [Zigbee2MQTT](https://www.zigbee2mqtt.io/) als Plugin auf den LoxBerry und ist auf das
Zusammenspiel mit anderen Plugins ausgelegt – insbesondere mit
[Matter2Lox (Matter to Loxone)](https://github.com/timanders22/LoxBerry-Plugin-Matter2Lox).

Zigbee2MqttNG ist ein Fork des Plugins [Zigbee2Mqtt](https://github.com/romanlum/LoxBerry-Plugin-Zigbee2Mqtt) (Apache-2.0, siehe `LICENSE`).
Es ist ein **eigenständiges Plugin** (Name/Ordner `zigbee2mqttng`, Dienst `zigbee2mqttng`, Installation in `/opt/zigbee2mqttng`)
und kollidiert deshalb nicht mit dem Original. Bis Version 4.0.0 hieß das Plugin **Zigbee2Lox**.

## Neu in 4.2.25

- **Meldung „Nicht mehr erreichbar“ berichtigt:** Beim Start hält zigbee2mqtt alle Geräte kurz für nicht erreichbar, bis sie geantwortet haben. Das Plugin meldete sie eine Minute später trotzdem als ausgefallen, auch nach jeder Aktualisierung. Jetzt wird nur gemeldet, was beim Versand noch fehlt; nach dem Start von zigbee2mqtt wartet das Plugin dafür fünf Minuten. Kommt nach einem Stromausfall ein Teil der Geräte zurück, nennt die Meldung nur die übrigen.
- **Stromausfall, bevor eine Meldung hinausging:** Ein nicht erreichbares Gerät, eine schwache Batterie oder ein Firmware-Update galt schon als gemeldet, während die Meldung noch gesammelt wurde. Fiel in dieser Zeit der Strom aus, kam sie nie. Jetzt holt das Plugin sie nach dem nächsten Start nach.
- **Alarme (Rauch, Wasser, Gas, CO):** Jeder neue Alarm kommt über SignalBot und die Ansage durch, sobald der letzte gleiche Alarm fünf Minuten zurückliegt. Bisher blieb ein zweiter Rauchalarm desselben Melders bis zu 60 Minuten bei SignalBot und 30 Minuten in der Ansage aus.
- **Ansagen je Gerät:** Fällt kurz nach einem Gerät ein anderes aus oder meldet ein anderes Gerät Alarm, wird auch das angesagt. Bisher schwieg die Ansage nach dem ersten Gerät 30 Minuten lang für alle. Zwei Geräte ohne Namen gelten nicht mehr als dasselbe Gerät.
- **Gerät fällt kurz nach seiner Rückkehr wieder aus:** Bleibt es weg, kommt die zweite Meldung über SignalBot 60 Minuten und die Ansage 30 Minuten nach der ersten; bisher blieb sie aus, nur die LoxBerry-Benachrichtigung kam. Ein Alarm, der innerhalb der fünf Minuten erneut beginnt und anhält, wird ebenso nachgemeldet.
- **Meldungen aus- und wieder eingeschaltet:** Was vor dem Ausschalten gemeldet war, gilt danach nicht mehr als gemeldet. Bisher blieb nach dem Wiedereinschalten auch ein neuer Wasseralarm still, wenn der vorige noch als gemeldet galt. Dasselbe gilt, wenn zigbee2mqtt im Reiter *Einstellungen* angehalten und später wieder gestartet wird.
- **Meldung während einer Störung eingeschaltet:** Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus. Betroffen war, wer nur die Ansage eingeschaltet, aber noch kein Sprechziel eingerichtet hatte, ab Werk also jeder Alarm.
- **SignalBot ohne Broker:** Ist der MQTT-Broker gerade nicht erreichbar, holt das Plugin die Meldung nach, sobald er wieder da ist und die Störung noch besteht. Bisher ging sie verloren.
- **Neustart bei voller oder gesperrter Speicherkarte:** Startet zigbee2mqtt dann neu, meldet das Plugin eine schon gemeldete Störung nicht noch einmal.
- **LoxBerry gerade überlastet:** Nimmt der LoxBerry eine Ansage, eine Nachricht an SignalBot oder eine Benachrichtigung nicht an, etwa kurz nach einem Stromausfall, versucht es das Plugin in wachsendem Abstand erneut, auch nach einem Neustart. Bisher ging die Meldung dann verloren.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.

## Neu in 4.2.24

- **zigbee2mqtt 2.14.4 statt 2.12.0:** Zigbee-Sticks der Bauart Ember (EZSP) mit neuerer Firmware sprechen das EZSP-Protokoll 19. Die bisherige Fassung kannte es nicht und startete mit einem solchen Stick nicht. Die Aktualisierung baut zigbee2mqtt deshalb neu und dauert einige Minuten. Angelernte Geräte, Netzwerkschlüssel und Einstellungen bleiben; misslingt der Bau, läuft die bisherige Fassung weiter.
- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: ob die Einstellungen und die Netzdaten lesbar sind, ob zigbee2mqtt läuft und in den letzten Minuten ein Lebenszeichen gegeben hat (startet es nicht, steht der Grund dabei, wenn die Firmware des Sticks nicht passt oder der Stick sich nicht öffnen lässt), welche Zigbee-Geräte nicht erreichbar sind, welche Batterie fast leer ist, ob die Werte unter `haus/` hinausgehen und welche Datenpunkte im MQTT-Gateway V2 noch keinen Haken haben. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Fehlen Einstellungen, Meldungen oder Netzdaten oder sind sie leer oder beschädigt, etwa nach einem Stromausfall, holt sie das Öffnen der Plugin-Seite aus der Zweitschrift zurück und sagt es, ebenso der nächste Start von zigbee2mqtt. Bisher ersetzte der Start fehlende Dateien durch Werkseinstellungen, bei `configuration.yaml` ohne den Netzwerkschlüssel. Dasselbe geschah bei einer Aktualisierung, wenn `mqtt.json` oder `service.json` fehlte.
- **Dienst nach der Aktualisierung:** Startet zigbee2mqtt nicht und versucht es immer wieder, etwa weil die Firmware des Sticks nicht passt, startet es nach der Aktualisierung von selbst. Bisher galt es als angehalten und blieb aus. Dasselbe geschah, wenn die Uhr während der Aktualisierung zurücksprang. Ein bewusst angehaltener Dienst bleibt aus.
- Bricht die Aktualisierung vor dem Bau ab, etwa ohne Internetverbindung, läuft zigbee2mqtt danach mit seinen Daten weiter. Bisher blieb es aus oder startete ohne den Verweis auf seinen Datenordner.
- Bricht eine Aktualisierung ab, liegen danach die mitgelieferten Werkseinstellungen im Konfigurationsordner. Das Plugin erkennt das jetzt und holt die eigenen Einstellungen aus der Zweitschrift zurück. Bisher galten dann die Werkseinstellungen.
- Startet der LoxBerry mitten in einer Aktualisierung neu, etwa nach einem Stromausfall, holt der Start von zigbee2mqtt die Einstellungen und die Netzdaten zuerst aus der Sicherung zurück. Die angelernten Geräte bleiben, und die Aktualisierung lässt sich danach wiederholen.
- Scheitert die erste Installation, etwa beim Laden von zigbee2mqtt, lässt sie sich wiederholen. Die Wiederholung übernimmt das Netz eines Vorgänger-Plugins, legt sonst einen eigenen Netzwerkschlüssel an und startet zigbee2mqtt. Bisher blieb beides aus, oder die Installation brach mit „disk full?“ ab.
- **Hinweis zum Vorgänger-Plugin berichtigt:** Solange Zigbee2MqttNG dessen Netz noch nicht übernommen hat, etwa nach einer gescheiterten ersten Installation, sagt die Seite jetzt, dass es nicht deinstalliert werden darf. Bisher forderte sie auch dann dazu auf, und damit gingen Schlüssel und angelernte Geräte verloren.
- Fehlt beim Vorgänger die `configuration.yaml` mit dem Netzwerkschlüssel, bricht die erste Installation ab und sagt es. Bisher legte sie still ein neues Netz an. Sind beide Vorgänger installiert, wird das Netz des laufenden übernommen und der andere mit abgeschaltet, sofern er denselben Stick nutzt.
- Liegt bei einer Neuinstallation noch ein Netz von Zigbee2MqttNG im Datenordner, bleibt es erhalten. Bisher bekam es einen neuen Schlüssel.
- Wer zu einem Vorgänger-Plugin zurückgekehrt ist und den Dienst von Zigbee2MqttNG abgeschaltet hat, behält das auch nach einer Aktualisierung. Der Hinweis der Deinstallation nennt jetzt den Befehl, der den Vorgänger wirklich wieder einschaltet.
- Das Netz eines Vorgänger-Plugins (Zigbee2Mqtt, Zigbee2Lox) wird bei der ersten Installation zuerst vollständig kopiert und verglichen und dann in einem Schritt übernommen. Fällt mittendrin der Strom aus oder reicht der Platz nicht, bleibt der Vorgänger in Betrieb oder die Wiederholung holt die Übernahme nach.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.

## Neu in 4.2.23

- **Neuer Reiter *Schaubild*:** Karten der Geräte, die Aufmerksamkeit brauchen (nicht erreichbar, schwacher Funk, Batterie fast leer), dazu Funkgüte und Batterie je Gerät als Balken, die schwächsten zuerst. Der Reiter zeigt nur gespeicherte Werte und schaltet nichts.
- Antwortet die Liste der Logdateien nicht, erscheint nach fünf Sekunden ein Hinweis. Bisher blieb der Reiter so lange stehen.
- Der Zustand des Dienstes wird nur noch abgefragt, solange die Seite sichtbar ist.
- Das Entfernungsskript erkennt das LoxBerry-Verzeichnis nur noch an, wenn darin `config/system/general.json` liegt.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 4.2.22

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.
- Der aus dem Original übernommene GitHub-Workflow `upgrade_version` ist entfernt. Er sollte die Zigbee2MQTT-Fassung in `version.sh` jede Nacht selbst anheben und scheiterte seit Lauf 46 täglich (`git` mit Rückgabewert 128). Diese Linie hebt die Fassung von Hand nach Prüfung an; am Plugin ändert sich nichts.

## Neu in 4.2.21

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` (hier gilt das für das Basisthema von zigbee2mqtt).
- **Meldungen an SignalBot über das gemeinsame Modul (Entscheidung des Hausherrn 24.11.2026):** Die Spalte *Signal* der Melde-Tabelle bleibt mit ihren Haken, wie sie gespeichert ist. Die Nachricht geht jetzt aber unter `haus/meldung/zigbee2mqttng` an SignalBot und nicht mehr über `<präfix>/befehl/plugin/zigbee2mqttng`. Nötig ist SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“; nach einem Update schaltet SignalBot das selbst ein, wenn dort schon ein Plugin freigegeben ist. Das Feld *Präfix des SignalBot* entfällt. Dieselbe Meldung (gleicher Anlass, gleiche Geräte) kommt frühestens nach 60 Minuten wieder, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile. Testknopf und Prüfzeile im Reiter *Test* laufen über das Modul `meldung.php`.
- Gemeinsames Sicherungsmodul auf 1.3.0 nachgezogen (Einheitlichkeit, wie in der Welle Lade-Beanstandungen); am Verhalten von „Einstellungen sichern“ und „Einstellungen zurückspielen“ ändert sich nichts.

## Neu in 4.2.20

- Berichtigt (Entscheidung des Hausherrn 23.11.2026, Regeln/07): Ein Gerät, dessen Name unter `haus/` auf einen reservierten Namen fällt, wird abgewiesen und gemeldet, nicht mehr umbenannt. Reserviert sind in jeder Familie `zaehler` und `anbieter`, unter `haus/wetter` außerdem `jetzt`, `heute`, `morgen`, `warnung`, `pollen`, `ok`, `datum`, `datum_text`, `zeit` und `sprache` – der feste Satz, den das Plugin Weatherdata dort sendet. Bis 4.2.19 wurde aus `zaehler` und `anbieter` still `zaehler_2` bzw. `anbieter_2`, und unter `haus/wetter` waren die übrigen Namen nicht gesperrt.
- Ein abgewiesenes Gerät sendet keine Haus-Themen. Das Speichern im Reiter MQTT wird mit Gerät und Thema beanstandet, der Reiter Test meldet die Familie rot, und die Erweiterung schreibt eine Warnung ins Protokoll von zigbee2mqtt. Abhilfe: das Gerät in zigbee2mqtt umbenennen.
- Aktualisierung: Ein bis 4.2.19 vergebener Name wie `zaehler_2` bleibt, wie jeder feste Name, und das Gerät sendet weiter unter ihm. Ein Fühler, der als „Wetter (außen)“ meldet und schon einen der jetzt gesperrten Namen trägt, verliert ihn; seine zurückbehaltenen Themen räumt das nächste Speichern im Reiter MQTT mit Rücklesen ab, bis dahin nennt sie der Reiter Test.
- Reiter Test: Die neue Zeile „Reservierte Namen Erweiterung = PHP“ vergleicht die beiden Listen wortgleich.

## Neu in 4.2.19

- Gemeinsames Sprachmodul auf 1.5.0 nachgezogen (Einheitlichkeit aller Linien, Entscheidung des Hausherrn 22.11.2026: Nachtruhe an Nicht-Schultagen). Die Linie spricht ohne die Nachtruhe des Moduls (nur die Tafel gilt). An ihrem Verhalten ändert sich deshalb nichts.

## Neu in 4.2.18

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 4.2.17

- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 4.2.16

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (0 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 4.2.15

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.8:** Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 0 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 4.2.14

- **„Einstellungen sichern“ und „Einstellungen zurückspielen“ laufen über das gemeinsame Sicherungsmodul** (Modul 1.2.8), wie in den übrigen Plugins dieser Reihe. Die Sicherungsdatei behält ihre Form (Teile `mqtt`, `service`, `meldungen`, Kennzeichen `zigbee2mqttng`); die Sicherungen aller früheren Fassungen ab 4.1.1 lassen sich weiter zurückspielen. Was sich beim Zurückspielen ändert:
  - Der Knopf wirkt nur mit dem gesetzten Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“; ohne ihn wird nichts geändert.
  - Beide Knöpfe sind jetzt Formulare der Seite. Die Meldung steht danach oben im Reiter *Einstellungen*. Ein alter Verweis `ajax.php?action=backupSettings` führt auf diesen Reiter.
  - Eine unbekannte Einstellung in der Datei wird verworfen und mit Namen genannt; bisher wurde die ganze Datei abgewiesen. Die Sicherung eines anderen Plugins wird weiter als Ganzes abgewiesen.
  - Ein leerer Text in der Datei überschreibt keinen gesetzten Wert (etwa ein leeres Kennwort des MQTT-Brokers); der Wert bleibt, und die Meldung nennt ihn.
  - Eine Einstellung, die eine ältere Sicherung noch nicht kannte, behält ihren Wert, und die Meldung nennt sie mit Namen (bisher nur ihre Anzahl).
  - „Auch auf offenen Dashboard-Tafeln ansagen“ und „Nur diese Tafeln“ werden aus der Sicherung übernommen und geprüft; bis 4.2.13 blieb dabei der geltende Wert stehen.
  - Eine Einstellung in `mqtt.json`, `service.json` oder `meldungen.json`, die dieses Plugin nicht kennt, fällt beim Zurückspielen weg, und die Meldung nennt sie.
  - Die Datei darf bis 256 kB groß sein (bisher 64 kB).
  - Danach wird geprüft, ob alle drei Zweitschriften ihrer Datei gleichen; sonst sagt es die Meldung.
  - Fehlt in der Datei eine Einstellung, die jede Fassung ab 4.1.1 in ihre Sicherung geschrieben hat (etwa die Adresse des MQTT-Brokers oder die Ruhezeit der Ansagen), wird die Datei abgewiesen, und die Meldung nennt die fehlende Einstellung. Nichts wird geändert.
  - Unverändert: Jeder Wert wird mit denselben Regeln wie beim Speichern geprüft; eine Datei mit einem ungültigen Wert ändert nichts; eine Datei mit Sprechtoken wird abgewiesen; die geltenden Sprechtoken und ihre Herkunft bleiben; eine unlesbare Konfigurationsdatei wird vorher als `.kaputt` beiseitegelegt; danach wird zigbee2mqtt neu gestartet, und die Meldung sagt, ob es läuft.
- **Update:** Ein Update sichert den Datenordner jetzt zusätzlich über den gemeinsamen Baustein `upgrade_daten.sh` und spielt ihn gleich zu Beginn von `postinstall.sh` zurück, wie in den übrigen Plugins dieser Reihe. Die bisherige Sicherung des Plugins (Konfigurations- und Datenordner, Prüfung der Netzwerkdateien, Zweitschriften) bleibt unverändert daneben. Scheitert das Sichern, bricht das Update ab, die bisherige Fassung bleibt installiert, und zigbee2mqtt wird wieder gestartet, wenn es vorher lief.
- **Dokumentation:** `plugin.cfg` nennt die Adresse dieses Repositorys. LoxBerry zeigt dafür in der Plugin-Verwaltung den Knopf „Dokumentation“.

## Neu in 4.2.13

- **Berichtigt: ohne php-yaml ändert `bin/update-config.php` nichts – auch bei einer ersten Installation.** Das Skript soll ohne die PHP-Erweiterung yaml mit Rückgabewert 4 enden, ohne etwas zu schreiben. Das galt bisher nur, wenn `configuration.yaml` schon da war. Fehlte sie (erste Installation), schrieb das Skript `mqtt.json` neu und brach danach beim Schreiben der `configuration.yaml` mit einem PHP-Fehler ab (Rückgabewert 255). Jetzt prüft es die Erweiterung vorher und endet mit der Protokollzeile „php-yaml is not loaded …“. Auf einem LoxBerry mit php-yaml (die Erweiterung steht in `dpkg/apt`) ändert sich nichts; gemessen am Arbeitsrechner, dessen PHP kein yaml hat.
- Geprüft und in Ordnung (Nachtprüfung 12.11.2026): „Geräte für die Haus-Themen“ (`hausBereiche`) bleibt in `mqtt.json` ein JSON-Objekt `{}`, auch leer – beim Speichern der Einstellungen, beim Sichern und Zurückspielen und wenn das Plugin seine Konfiguration selbst neu schreibt. Gemessen im Prüfstand unter PHP 7.4, 8.4 und 8.5 und am Gerät gelesen (`mqtt.json`, Zweitschrift und Brückendatei tragen `{}`).

## Neu in 4.2.12

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 4.2.11

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 4.2.10

- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Formular:** Ein beanstandeter Tafelname bleibt zur Korrektur im Feld stehen.

## Neu in 4.2.9

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 4.2.8

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. **Eigener Haken im Abschnitt Meldungen:** „Auch auf offenen Dashboard-Tafeln ansagen“, dazu „Nur diese Tafeln“ (leer: alle offenen). Nie gesetzt heißt an, ein bewusstes Aus bleibt auch nach jedem Update. Es gelten dieselben Regeln wie für die Lautsprecher; die Testansage nimmt eine bereite Tafel mit.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 4.2.7

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt Sprache, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** Gerät offline, Batterie schwach und Alarm (dringend, also auch nachts), je Weg eigene Haken. Ihre Ruhezeit bleibt, wie sie ist. Ein gespeicherter Stand bleibt; ab Werk (nie gespeichert) sind die Ansagen an.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Reiter *Test* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar; ein Alarm höchstens alle fünf Minuten) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage im Reiter *Test* spricht immer.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.


## Neu in 4.2.6

Pflegefassung der Welle Mehrfach-Ziele (30.10.2026), ohne Änderung an Werten, Themen oder Meldungen:

* **Gemeinsame Sprachausgabe 1.2.1** (bisher 1.2.0). Die Tabelle *Weitere Ausgabeziele (gleichzeitig)* bei den Meldungen
  und die Knöpfe *Testansage an Ziel n* im Reiter Test gibt es seit 4.2.5; neu prüft die Oberfläche vorher, ob die
  geladene Sprachausgabe sie kann. Lädt ein anderes Plugin im selben Aufruf eine ältere Fassung zuerst, fehlen Tabelle
  und Knöpfe, statt dass die Seite mit einem Fehler abbricht.

## Neu in 4.2.5

Netzschutz, sichereres Update und neue Auskünfte für andere Plugins (Gruppe 38).

* **Neuer Bezugsweg:** Das Update kommt jetzt als Tag-Archiv der Release-Seite – es gibt kein `plugin.zip` mehr.
  Wer von Hand installiert, nimmt auf der Release-Seite „Source code (zip)“ oder das Tag-Archiv. Bestehende
  Installationen finden das Update wie bisher von selbst.
* **Netzschutz:** Die Zweitschrift der `configuration.yaml` nimmt nie mehr `GENERATE` auf, und solange
  `coordinator_backup.json` da ist, schreibt das Plugin eine Zweitschrift mit `GENERATE` nie zurück – es sperrt den
  Start mit klarer Meldung, statt ein neues Zigbee-Netz anzulegen. Ein Wechsel von `pan_id` von einer Zahl auf Text
  gilt als Verlust.
* **Update:** Einstellungen und Netzdaten werden mit Punktdateien und Zeitstempeln zurückkopiert und geprüft; die
  Sicherung unter `/tmp` bleibt bei einem Fehler liegen, und zigbee2mqtt startet dann nicht. Ein vor dem Update
  angehaltener Dienst bleibt angehalten. Apache wird nur neu geladen, wenn `php-yaml` frisch kam – kein
  Neustart-Hinweis mehr.
* **Haus-Themen:** neben `haus/tuer` jetzt `haus/klima`, `haus/wetter` und `haus/alarm` (je eigener Haken, ab Werk
  aus), mit Lebenszeichen `haus/<familie>/zaehler/zigbee2mqttng` und Abräumen mit Rücklesen.
* **Meldungen** per Signal (SignalBot) und Sprache (gemeinsame Sprachausgabe), je Anlass wählbar, mit Ruhezeit.
* **Firmware-Anzeige:** Spalte „Firmware“ im Reiter Geräte, `…/update_verfuegbar` je Gerät mit OTA und
  `…/zigbee2mqttng/updates` für Loxone (Gateway V2: anhaken). Eingespielt wird in der Zigbee2MQTT-Oberfläche.
* **Kanalwahl:** ein Hinweissatz, welcher der Kanäle 15, 20 und 25 zu WLAN und Thread passt – kein Knopf.
* Kleinere Dinge: `devices.yaml` wird unteilbar geschrieben, die Abfrage an zigbee2mqtt bricht ab, wenn der Broker
  verschwindet, Sicherungen lassen sich nicht von fremden Seiten abrufen, die Formulare zeigen nach dem
  Zurückspielen die neuen Werte, die Fassung des Plugins steht im Reiter Test.

## Neu in 4.2.4

Umstellung auf MQTT nach der Hausform (Gruppe 5): Werte in einfache Virtuelle Eingänge, Hakenliste für
Gateway V2, Befehle weiter direkt an zigbee2mqtt.

* **Hakenliste für Gateway V2** im Reiter „Einbindung in Loxone“, Schritt 2: je Gerät das Abo mit den
  JSON-Feldern, erreichbar und je Tasterwert `…/aktion/<wert>` mit **Reset** – ohne Reset wirkt ein Taster
  unter V2 nur beim ersten Druck. Für die zwei Musterseiten 11 Datenpunkte auf 7 Abos. Kein Datenpunkt
  braucht „No Cache“.
* **Namenstabelle** mit Kopierknopf (Schritt 3): je Wert ein einfacher Virtueller Eingang mit dem Namen, den
  das Gateway vergibt. Die Vorlagen (virtueller HTTP- bzw. UDP-Eingang) stehen zugeklappt unter „Bestehende
  Anlagen“.
* **Gateway-Name mit Leerzeichen:** Plugin und Erweiterung ersetzen jetzt wie das Gateway auch Leerzeichen
  durch `_` (bisher nur `/` und `%`). Für Geräte mit Leerzeichen im Namen stimmen Tabelle, Vorlage und
  `mqtt_resetaftersend.cfg` damit erst jetzt; für Namen ohne Leerzeichen ändert sich nichts.
* **Befehle in der publish-Form:** die Ausgangsvorlage schreibt `publish zigbee2mqtt/<Gerät>/set/<Eigenschaft>
  <Wert>` wie die anderen Plugins; nur bei einem Leerzeichen in Thema oder Wert bleibt die JSON-Form. Wirkt
  nur bei einem neuen Import. Befehle gehen weiter direkt an zigbee2mqtt (keine Befehlsbrücke): zigbee2mqtt
  nimmt sie von jedem an, der am Broker schreiben darf – das Plugin kann das nicht abschalten.
* **Nach dem Deinstallieren des Original-Plugins Zigbee2Mqtt** Zigbee2MqttNG einmal neu darüber installieren
  (Upgrade-Weg, Daten bleiben): LoxBerry löscht beim Deinstallieren des Originals auch das
  Deinstallationsskript dieses Plugins. Der Reiter Test prüft es („Ist das Deinstallationsskript da?“).
* Musterseiten wortgleich zur Liste: Virtuelle Eingänge statt des HTTP-Behälters, die drei Befehle am
  gemeinsamen Ausgang „LoxBerry MQTT-Gateway“ in der publish-Form. Die Gerätewerte kommen unverändert von
  zigbee2mqtt (kein −1). Gerendert unter PHP 7.4, 8.4 und 8.5; nicht am Gerät gemessen.

## Neu in 4.2.3

Einbindung in Loxone in Vollausstattung: zwei Seiten aus dem LoxBerry-Plugins Musterprojekt mit Bauanleitung
und zwei Bildern; die Ausgangsvorlage kann jetzt umschalten.

* Schritt 6 des Reiters „Einbindung in Loxone“ zeigt statt einer Tabelle mit 12 Zeilen zwei Seiten, wortgleich
  mit der Liste des [LoxBerry-Plugins Musterprojekts](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt):
  **„Zigbee2MqttNG“** (15 Zeilen: Lebenszeichen und zwei überwachte Geräte, Status „Zigbee-Zustand“ in
  Klartext mit Temperatur, Feuchte und Batterie) und **„Zigbee2MqttNG Geräte“** (18 Zeilen: Taster schaltet
  eine Zigbee-Steckdose um, die Steckdose folgt der Anwesenheit, Fensterkontakt meldet bei Abwesenheit,
  Helligkeit einer Zigbee-Lampe aus der App). Je Seite ein Kasten „So übernehmen Sie diese Seite“, Hinweise
  und ein Bild. Die bisherigen Beispielzeilen Lichtsteuerung und Alarmanlage entfallen.
* **Umschaltbefehl:** die Vorlage „Alle Ausgänge (virtueller Ausgang)“ enthält je Schalter, den zigbee2mqtt
  mit `value_toggle` beschreibt, zusätzlich den Befehl `ZIGBEE_<GERÄT>_<WERT>_TOGGLE` (Befehl bei EIN
  `TOGGLE`, bei AUS leer). zigbee2mqtt schaltet damit am echten Zustand des Geräts um. Die übrigen Befehle
  bleiben gleich. Wer die Vorlage schon importiert hat, legt den einen Befehl von Hand an (Kasten der Seite
  „Zigbee2MqttNG Geräte“).
* **Zahlenbefehle** schicken den Wert mit `<v.0>` statt `<v>` (ganzzahlig, z. B. die Helligkeit 0–254).
  Schon importiert: beim Befehl `<v>` durch `<v.0>` ersetzen.
* **Taster-Eingänge** (`…_aktion_<aktion>`) in den Eingangsvorlagen mit MaxVal 2147483647 statt 1: der
  Zähler je Taste wächst bis zum nächsten Neustart von zigbee2mqtt, und ein Wert über MaxVal wird in Loxone
  zu 0. Ob der Miniserver das auch bei Werten aus dem Gateway tut, ist nicht gemessen. Schon importiert:
  MaxVal am Eingang von Hand setzen.
* Textberichtigungen der Tabelle: Parameter von #2 ohne die Namen aus der Projektdatei, #2 En = #8 (die
  Konstante 1 ist jetzt eine eigene Zeile); #1/#3 als Virtueller HTTP-Eingang, #7 mit Meldetext; Gegenprobe Schritt 7 eine Zeile
  mehr (Taster).
* Gerendert unter PHP 7.4, 8.4 und 8.5 (deutsch und englisch), Vorlagen an einer Attrappe erzeugt; nicht am
  Gerät angesehen.

## Neu in 4.2.2

Einbindung in Loxone: Eingang En der Analogwertvalidierung nicht negieren (Hinweis und Bild); ohne diese
Korrektur löste die Ausfallmeldung nie aus. Wer die Seite schon gebaut hat: Haken bei ‚En‘ entfernen.

* Config legt den Eingang En der Analogwertvalidierung negiert an (Haken bei ‚En‘ im Eigenschaftsfenster
  unter Parameter). Die Konstante 1 kam dadurch als 0 an, die Validierung prüfte die Zeit Tmc nicht.
  Der Reiter „Einbindung in Loxone“ sagt das jetzt unter der Baustein-Liste bei Zeile 2; der Hinweis
  zu #2 ist berichtigt (unbeschaltet steht En auf EIN).
* Das Bild der Seite „Zigbee2MqttNG“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt)
  ist neu: En ohne Negation.
* Baustein-Liste unverändert.
* Gerendert unter PHP 7.4, 8.4 und 8.5 (deutsch und englisch), nicht am Gerät angesehen.

## Neu in 4.2.1

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei.

* Unter der Baustein-Liste (Schritt 6) steht das Bild der Seite „Zigbee2MqttNG“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* Baustein-Liste unverändert.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 4.2.0

* **Eine Seite mit grünen Reitern** wie in den übrigen Plugins des Hauses, statt der LoxBerry-Navigationsleiste
  mit sechs Einzelseiten. Über den Reitern steht eine **Statusübersicht** (Dienst zigbee2mqttng, Koordinator,
  erreichbare Geräte, MQTT-Weg), oben im Reiter Einstellungen ein Kasten mit der Kurzbeschreibung des Plugins.
* Alte Adressen und Lesezeichen (`devices.php`, `mqtt.php`, `ui.php`, `loxone.php`, `test.php`, `log.php`,
  `backup.php`) leiten auf den passenden Reiter um.
* Knopffarben, Legende und Tabellen nach dem Hausstandard; die Auswahlfelder zeigen einen Pfeil. Die Formulare
  (Einstellungen, MQTT) stehen in der Hausform: Beschriftung über dem Feld, Hilfe darunter, kleine
  Kontrollkästchen. Das Token der Zigbee2mqtt UI erscheint maskiert, ein Knopf deckt es zum Kopieren auf.
* Der Reiter Test prüft zusätzlich, ob Reiterleiste, Bereiche und Liste der Reiter zusammenpassen.
* **`erreichbar` kommt nach dem Anlernen in Loxone an.** Ändert sich die Geräteliste, schreibt das Plugin die
  Abo-Liste des MQTT-Gateways neu; das Gateway meldet dabei alle Abos ab und einige Sekunden später wieder an.
  Die Meldung `erreichbar` = 1 beim Anlernen fiel in diese Lücke, und in Loxone blieb 0 stehen. Jetzt wird der
  Stand aller Geräte 30 s nach der letzten Änderung und zusätzlich alle 15 Minuten erneut gesendet (nicht
  retained).
* Die Funktionen sind unverändert: Speichern, Anlernen, Geräteliste, Netzwerkkarte, `devices.yaml`, Sicherung,
  Einbindung in Loxone, Test und Logdateien arbeiten wie in 4.1.1; die Zigbee2mqtt UI ist eine Ansicht im Reiter
  Geräte. Jeder Reiterwechsel lädt die Seite neu – aufgebaut wird nur der offene Reiter.

## Neu in 4.1.1

* **Konfiguration geht nicht mehr verloren.** Ist `mqtt.json`, `service.json` oder `configuration.yaml` vorhanden, aber
  nicht lesbar (etwa nach einem Stromausfall beim Schreiben), schreibt das Plugin sie nicht mehr mit Werkseinstellungen
  neu. Bis 4.1.0 geschah das vor jedem Start – bei `configuration.yaml` samt Verlust des Netzwerkschlüssels. Jetzt
  bleibt die beschädigte Datei als `….kaputt` liegen, wird aus ihrer Zweitschrift wiederhergestellt, und gibt es
  keine lesbare Zweitschrift, startet zigbee2mqtt nicht, bis die Datei lesbar ist. Einstellungsseite, Reiter Test
  und eine LoxBerry-Benachrichtigung sagen es.
* **Zweitschriften** von `mqtt.json`, `service.json`, `configuration.yaml` und `coordinator_backup.json` liegen neben
  dem Konfigurationsordner (`config/plugins/zigbee2mqttng.backup.*`) und überstehen jedes Update.
* **Update bricht ab, statt das Netz zu verlieren:** `preupgrade.sh` prüft die Kopie der Daten Byte für Byte und
  bricht das Update ab, wenn sie unvollständig ist (vorher lief es weiter).
* **Dateien mit Zugangsdaten nur für loxberry (0600)** – Broker-Kennwort, Token der Oberfläche, Netzwerkschlüssel; alle
  Schreibwege schreiben unteilbar.
* **Einstellungen sichern / zurückspielen** im Reiter Einstellungen: eine JSON-Datei mit allen Einstellungen samt
  Zugangsdaten; beim Zurückspielen wird jeder Wert geprüft, eine halb gültige oder fremde Datei ändert nichts.
  Dazu die Anleitung, wie die ZIP-Sicherung von zigbee2mqtt zurückgespielt wird.
* **Dienst starten, neu starten, anhalten** im Reiter Einstellungen; „Speichern und aktualisieren“ meldet, ob
  zigbee2mqtt danach wirklich läuft (bis 4.1.0 stand dort immer „Erfolgreich gespeichert“).
* **Lebenszeichen für Loxone:** `<topic>/zigbee2mqttng/ts` (Unix-Sekunden) und `<topic>/zigbee2mqttng/zaehler`
  (0…999), jede Minute, nie retained. Stirbt zigbee2mqtt, bleiben Gerätewerte und `erreichbar` in Loxone stehen –
  nur das Lebenszeichen nicht.
* **Reiter „Einbindung in Loxone“ in sieben Schritten** mit Baustein-Liste und Ausfallerkennung; neue Vorlage
  **virtueller HTTP-Eingang** für das MQTT-Gateway im HTTP-Betrieb; in allen Vorlagen kurze Kachelnamen
  (`Gerät: Wert`, höchstens 40 Zeichen) und Grenzen je Einheit. Titel und Befehle der bisherigen Vorlagen bleiben
  gleich.
* **Deinstallation:** hält zigbee2mqtt mit Zeitgrenze an, räumt die zurückbehaltenen Themen von zigbee2mqtt nur, wenn
  kein Vorgänger dasselbe Topic nutzt, warnt vor einem bei der Übernahme abgeschalteten Vorgänger und entfernt die
  Zweitschriften.
* Kleinere Berichtigungen: Installer-Ausgabe (leere Zeilen „Installation folder“/„Plugin version“), Hinweis auf die
  RAM-Disk im Reiter Logdateien, Knopffarben mit Legende, Wertprüfung ohne stilles Umdeuten (Kanal „15.7“ wurde
  15), Archiv ohne `Dockerfile-php-build`.

* **Deinstallieren des Original-Plugins entfernt Zigbee2MqttNG nicht mehr.** LoxBerry ruft beim Deinstallieren
  jedes Skript auf, dessen Name mit dem Plugin-Namen beginnt – `zigbee2mqtt` trifft also auch `zigbee2mqttng`.
  Bis 4.1.0 entfernte die Deinstallation des Originals deshalb Dienst und Programmordner von Zigbee2MqttNG
  (am LoxBerry gemessen; die Daten blieben, eine erneute Installation von 4.1.0 stellte alles wieder her).
  Jetzt prüft das Skript Namen und Ordner und tut für ein anderes Plugin nichts. **Wer noch 4.1.0 hat:** erst auf
  4.1.1 aktualisieren, dann das Original deinstallieren.

## Umstieg vom Original-Plugin oder von Zigbee2Lox

Bei der Erstinstallation übernimmt Zigbee2MqttNG automatisch das Zigbee-Netz des Vorgängers – zuerst von
Zigbee2Lox, sonst vom Original-Plugin Zigbee2Mqtt (`configuration.yaml`, Datenbank, Netzwerkschlüssel,
`devices.yaml`, `groups.yaml` sowie die MQTT- und Dienst-Einstellungen). Kein Gerät muss neu angelernt werden,
das MQTT-Topic bleibt gleich. Der Dienst des Vorgängers (`zigbee2lox` bzw. `zigbee2mqtt`) wird dabei gestoppt
und deaktiviert, seine automatischen Updates werden abgeschaltet und seine Abos beim MQTT Gateway geleert – sonst
bliebe z. B. `zigbee2mqtt/#` des Originals registriert, bis es deinstalliert ist.

Zigbee2Lox 4.0.0 holt seine Updates aus diesem Repository. Sein automatisches Update installiert deshalb
Zigbee2MqttNG als **neues** Plugin daneben, das dann wie oben das Netz übernimmt. Die Haus-Themen gehen dabei auf
Zigbee2MqttNG über, und die automatischen Updates von Zigbee2Lox werden abgeschaltet, damit es Zigbee2MqttNG
nicht jede Nacht erneut installiert.

**Danach bitte den Vorgänger deinstallieren.** Ein Update des Vorgängers würde seinen Dienst sonst wieder
starten, und zwei Dienste können nicht denselben Zigbee-Adapter benutzen. Die Einstellungsseite warnt, solange
ein Vorgänger noch installiert ist.

## Reiter

Die Oberfläche ist eine Seite mit grünen Reitern nach dem Hausstandard: **Einstellungen**, **Geräte** (wie
„Geräte anlernen“ bei Matter2Lox), **MQTT**, **Einbindung in Loxone**, **Test**, **Logdateien**. Darüber steht
eine Statusübersicht: Dienst, Koordinator, erreichbare Geräte, MQTT.

| Reiter | Inhalt |
|---|---|
| Einstellungen | Koordinator-Vorlage, Adapter-Pfad mit Verbindungstest, Adapter-Typ, Funkkanal (mit Thread- und WLAN-Kanal), Erreichbarkeit, Zigbee2mqtt UI mit Token, Benachrichtigungen, Dienst starten/neu starten/anhalten, Einstellungen sichern/zurückspielen, Sicherung des Netzes als ZIP |
| Geräte | Anlernen für 254 s, Liste aller Geräte mit letzten Werten und Erreichbarkeit, Netzwerkkarte, Zigbee2mqtt UI, `devices.yaml` |
| MQTT | Broker, Topic, Weiterleitung an den Miniserver, Haus-Themen |
| Einbindung in Loxone | sieben Schritte: Weg, Abo, Eingänge (Vorlagen HTTP und UDP), Befehle, Ausfallerkennung, Baustein-Listen zweier Seiten aus dem Musterprojekt (Ausfall; Geräte) mit Bauanleitung und Bild, Gegenprobe |
| Test | prüft die ganze Kette ohne Loxone (Dienst, Broker, Erweiterung, Lebenszeichen, Adapter, Funk, Gateway, Haus-Themen, Konfiguration, Zweitschriften, Rechte, Vorlagen) |
| Logdateien | Plugin-Protokolle und `zigbee2mqtt.log` |

## Was Zigbee2MqttNG zusätzlich kann

### USB-Adapter mit festem Pfad
Die Einstellungsseite listet alle Adapter unter `/dev/serial/by-id/` und warnt bei Namen wie `/dev/ttyACM0`.
Diese können sich bei jedem Neustart vertauschen, sobald ein zweiter Stick steckt – etwa ein Thread-Stick für den
Border-Router von Matter2Lox. Ein Klick übernimmt den festen Pfad. Der Reiter Test zeigt, welcher Prozess den
Adapter offen hat.

### Funkkanäle: Zigbee, Thread und WLAN
Zigbee und Thread funken im selben 2,4-GHz-Band mit denselben Kanalnummern (11–26), WLAN liegt im selben Band.
Der Zigbee-Kanal lässt sich einstellen; daneben zeigt das Plugin den Thread-Kanal aus dem Dataset von Matter2Lox
(oder eines OpenThread-Border-Routers auf Port 8081) und den WLAN-Kanal des LoxBerry und warnt bei Überschneidung.
Achtung: Nach einem Kanalwechsel müssen alle Zigbee-Geräte neu angelernt werden.

### Weniger Last am MQTT Gateway
Standardmäßig registriert Zigbee2MqttNG beim MQTT Gateway nur die Zustands-Themen der Geräte und Gruppen
(plus `bridge/state`, `erreichbar`, Taster) statt `<topic>/#`. Die großen `bridge/*`-Nachrichten (Geräteliste,
Logging) erreichen den Miniserver nicht mehr. Die Liste wird automatisch nachgeführt, wenn Geräte dazukommen,
gehen oder umbenannt werden. Wer das alte Verhalten braucht, stellt „An den Miniserver weiterleiten“ auf „alles“.

### Erreichbarkeit: `<topic>/<gerät>/erreichbar`
1 erreichbar, 0 nicht – derselbe Name wie bei Matter2Lox. Bis 4.0.0 wandelte das Plugin `online`/`offline` über
`mqtt_conversions.cfg` um; das Gateway wendet solche Umwandlungen aber auf die Werte **aller** Plugins an. Deshalb
sendet die Erweiterung jetzt einen eigenen Wert. Wer in Loxone `…_availability_state` nutzt, stellt auf
`…_erreichbar` um.

### Taster: `<topic>/<gerät>/aktion/<aktion>`
Jeder Tastendruck (`single`, `double`, `hold`, …) zählt einen Zähler hoch, das Gateway setzt ihn nach dem Senden
auf 0 zurück (`mqtt_resetaftersend.cfg`). In Loxone kommt so je Druck ein Impuls an – auch beim zweiten gleichen
Druck hintereinander.

### Haus-Themen für andere Plugins (optional)
Andere Plugins lesen Werte des Hauses, ohne Zigbee zu kennen. Jede Familie hat im Reiter MQTT ihren eigenen Haken,
ab Werk aus:

| Thema | Wert | |
|---|---|---|
| `haus/tuer/<name>/offen` | 1 offen, 0 zu, `-` ohne Aussage | retained |
| `haus/tuer/<name>/verriegelt` | 1 verriegelt, 0 nicht, `-` ohne Aussage | retained |
| `haus/klima/<name>/temperatur` | °C, eine Nachkommastelle, −999 ohne Aussage | retained (4.2.5) |
| `haus/klima/<name>/feuchte`, `…/druck`, `…/helligkeit`, `…/co2`, `…/pm25` | %, hPa, lx, ppm, µg/m³; −1 ohne Aussage | retained (4.2.5) |
| `haus/klima/<name>/voc_ugm3` | VOC in µg/m³ (Standard von zigbee2mqtt), unverändert wie das Gerät es meldet; −1 ohne Aussage | retained (4.2.5) |
| `haus/klima/<name>/voc_ppb` | VOC in ppb (Geräte, die VOC in ppb melden), unverändert; −1 ohne Aussage. Keine Umrechnung zwischen ppb und µg/m³ (sie hängt vom Gasgemisch ab); VOC ohne oder mit anderer Einheit liefert kein Feld | retained (4.2.5) |
| `haus/klima/<name>/zeit` | Unix-Zeit der letzten Meldung des Geräts, −1 ohne Aussage | retained (4.2.5) |
| `haus/wetter/<name>/…` | wie `haus/klima`, nur Temperatur, Feuchte, Druck, Helligkeit – nur Fühler, die als „außen“ markiert sind | retained (4.2.5) |
| `haus/alarm/<name>/rauch`, `…/wasser`, `…/gas`, `…/co` | 1 Alarm, 0 ruhig, −1 ohne Aussage | retained (4.2.5) |
| `haus/<familie>/<name>/anbieter` | `zigbee2mqttng` | retained (4.2.5) |
| `haus/<familie>/zaehler/zigbee2mqttng` | Lebenszeichen 0…999 je Minute | **nie** retained (4.2.5) |

Dieselbe Hausvereinbarung wie in Matter2Lox (Regeln/07 Nr. 15), mit denselben Regeln:

* `<name>`: klein, Umlaute ausgeschrieben, alles außer `a-z 0-9 _ -` wird `_`. Einmal vergeben, **bleibt der Name
  fest**, auch wenn das Gerät umbenannt wird (`data/zigbee2mqttng_haus_namen.json`); ein Gerät hat in allen
  Familien denselben Namen. Reserviert und nie ein Name sind `zaehler` und `anbieter`, unter `haus/wetter` außerdem
  `jetzt`, `heute`, `morgen`, `warnung`, `pollen`, `ok`, `datum`, `datum_text`, `zeit` und `sprache` (der feste Satz von
  Weatherdata). Fällt ein Gerätename darauf, wird er abgewiesen, nicht umbenannt (seit 4.2.20; bis 4.2.19 wurde aus
  `zaehler` `zaehler_2`, ein so vergebener Name bleibt).
* Steht unter einem Thema schon ein zurückbehaltener Wert eines **anderen Anbieters**, wird er nicht
  überschrieben; der Reiter Test nennt den Konflikt und Namen, die auch Matter2Lox vergibt.
* Nur die Felder, die das Gerät liefert; Ausreißer (Batterietod: 0 %, −40 °C …) außerhalb plausibler Grenzen
  werden „ohne Aussage“. Ein Abnehmer verwendet `klima`/`wetter` nur, solange `zeit` jünger als eine Stunde ist
  und sich der Zähler binnen 120 s ändert.
* **Stumme Geräte:** Liegt die letzte Meldung eines Geräts (`zeit`) über eine Stunde zurück oder ist sie unbekannt,
  sendet das Plugin selbst „ohne Aussage“: `temperatur` −999, alle übrigen Felder in `klima`/`wetter` −1, `alarm`
  −1, `tuer` `-`. `zeit` bleibt der echte Zeitpunkt. Geprüft wird jede Minute; mit der nächsten Meldung kommen die
  echten Werte zurück.
* Welches Gerät wohin meldet (Raumklima, Wetter außen, nicht melden; Alarm melden ja/nein), steht in der Tabelle
  „Geräte und Bereiche“ im Reiter MQTT.
* Verschwindet ein Gerät, geht einmal „ohne Aussage“ hinaus.
* Ausschalten einer Familie, Abwählen eines Geräts und die Deinstallation räumen die eigenen Themen am Broker ab
  und **lesen zurück**, ob sie wirklich weg sind (`bin/haus-leeren.php`); fremde Themen bleiben unberührt.
* Gesendet wird über die Verbindung von zigbee2mqtt direkt an den Broker; die Haus-Themen gehen nicht an das
  MQTT-Gateway V2 und nicht nach Loxone (die Linien-Themen `zigbee2mqtt/<gerät>` tragen dieselben Werte).

### Meldungen: LoxBerry, Signal, Sprache
Reiter Einstellungen, Abschnitt „Meldungen“: je Anlass (Gerät nicht mehr erreichbar, Batterie schwach, Alarm,
Firmware-Update verfügbar) LoxBerry-Benachrichtigung, Signal über das Plugin SignalBot und Sprache über die
gemeinsame Sprachausgabe (bis zu sechs Ziele). Signal ist ab Werk aus, Sprache ab Werk an. Für Signal muss im SignalBot
„Befehle über MQTT annehmen“ an und zigbee2mqttng unter „Meldungen anderer Plugins annehmen von“ angehakt sein. In
der Ruhezeit (ab Werk 22:00–07:00) wird nicht gesprochen – außer bei Alarm. Höchstens 10 Signal-Meldungen und 10
Ansagen je Stunde.

### Loxone-Vorlagen
Der Reiter „Einbindung in Loxone“ erzeugt aus der Geräteliste Vorlagen für Loxone Config:

* **Virtueller UDP-Eingang** – Befehlserkennung `<topic>/<gerät>/<wert>=\v` für das UDP-Format des Gateways
* **Virtueller Ausgang** – JSON-Befehle `{"topic":"<topic>/<gerät>/set/<wert>","value":…}` an den UDP-Eingang des
  Gateways. Anders als `publish <topic> <wert>` funktionieren damit auch Gerätenamen mit Leerzeichen. Je Schalter
  mit `value_toggle` zusätzlich ein Umschaltbefehl `…_TOGGLE`; Zahlen gehen mit `<v.0>` (ab 4.2.3).
* Tabelle mit den Namen der virtuellen HTTP-Eingänge, falls das Gateway per HTTP sendet (das Gateway ersetzt nur
  `/` und `%` durch `_`)

Namensschema `ZIGBEE_<GERÄT>_<WERT>` – passend zu `MATTER_<N>_<E>_<THEMA>` aus Matter2Lox. Werte, die das Gateway
nicht in 1/0 umwandelt (Text, Aufzählungen, `LOCK`/`UNLOCK`), sind als „kommt als Text an“ markiert.

Die Bausteine der Baustein-Listen stehen fertig verbunden auf den Seiten „Zigbee2MqttNG“ und „Zigbee2MqttNG Geräte“ im
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt), einer gemeinsamen
Projektdatei mit allen Plugin-Seiten und Vorlagen.

### Zigbee2mqtt UI
Port einstellbar (Standard 8881), standardmäßig mit Token (`frontend.auth_token`) geschützt.

### Sicherung, Netzwerkkarte, Koordinator-Vorlagen
* Sicherung der zigbee2mqtt-Daten als ZIP (von zigbee2mqtt selbst erstellt)
* Netzwerkkarte mit Verbindungsqualität (LQI) auf Knopfdruck
* Vorlagen für SONOFF Dongle Max/Dongle-M, Dongle-E, Dongle-P und ConBee

## Technik

* Die Verbindung zwischen zigbee2mqtt und dem Plugin übernimmt eine externe Erweiterung
  (`bin/zigbee2mqttng_extension.mjs`, wird nach `data/external_extensions/zigbee2mqttng.mjs` kopiert).
  Sie schreibt die Geräteliste, pflegt die Dateien des MQTT Gateways, sendet `erreichbar`, Taster-Impulse und
  Haus-Themen und löst Benachrichtigungen aus. Gesteuert wird sie über `data/zigbee2mqttng.json`, das
  `bin/update-config.php` schreibt.
* `bin/update-config.php` läuft beim Speichern, bei der Installation und vor jedem Start des Dienstes
  (`ExecStartPre`) – geänderte Zugangsdaten des MQTT Gateways kommen so automatisch an. Ist eine
  Konfigurationsdatei unlesbar und ohne lesbare Zweitschrift, legt es die Datei `startsperre` an; die zweite
  `ExecStartPre`-Zeile startet zigbee2mqtt dann nicht (Rückgabe 3).
* Die Installation baut zigbee2mqtt in `/opt/zigbee2mqttng.new` und tauscht erst nach Erfolg. Scheitert der Bau
  (z. B. ohne Internet), läuft die bisherige Fassung weiter.
* Eine neue Installation erzeugt eigenen Netzwerkschlüssel, PAN-ID und erweiterte PAN-ID.
