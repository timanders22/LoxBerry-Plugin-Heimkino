# LoxBerry-Plugin Heimkino

Schaltet einen **LG-Beamer** (oder Fernseher ab Baujahr 2018) und eine
**Xbox** vom Loxone Miniserver aus und meldet ihren Zustand per MQTT zurück.

Beide Geräte lassen sich mit Loxone allein nicht vollständig bedienen — dieses
Plugin füllt genau die beiden Lücken, nicht mehr:

| Aufgabe | Weg |
|---|---|
| Beamer **einschalten** | **Empfohlen direkt über Loxone:** Loxone kann Wake-on-LAN selbst – virtueller Ausgang mit der Adresse `wol://`, als Befehl die MAC ohne Trennzeichen. Alternativ die Aktion `beamer-wol` dieses Plugins (so legt es die Vorlage an). |
| Beamer **ausschalten** | TCP 9761, verschlüsselt. Ohne Keycode nimmt das Gerät keinen Befehl an, und Loxone kann nicht verschlüsseln. **Dieses Plugin.** |
| Xbox **einschalten** | über den Cloud-Dienst von Microsoft. **Dieses Plugin.** |
| Xbox **ausschalten** | ebenso. |

## Neu in 1.3.52

- **Behoben – Fristmeldung bei abgeschalteter Xbox:** Ist die Xbox in den Einstellungen abgeschaltet, sagt das Plugin den Ablauf ihres Clientgeheimnisses nicht mehr an und schickt auch keine Meldung an SignalBot. Bisher zählte allein das eingetragene Datum.
- **Behoben – einen Tag zu früh „abgelaufen“:** Am letzten gültigen Tag gilt das Clientgeheimnis nicht mehr als abgelaufen, wie im Healthcheck. „Ist abgelaufen“ kommt erst am Tag danach. Wurde bis dahin noch keine Frist angesagt, heißt es am letzten Tag „läuft heute ab“.
- **Ansagen und SignalBot:** Steht dieselbe Meldung mehrfach in der Warteliste, geht sie nur einmal hinaus. Was während einer laufenden Ansage dazukommt, geht gleich danach hinaus und bleibt nicht liegen.
- **Meldeweg nachträglich eingeschaltet:** Wird die Ansage oder SignalBot eingeschaltet, während das Clientgeheimnis schon bald abläuft oder abgelaufen ist, kommt die geltende Frist einmal; bisher erst die nächste.
- **SignalBot ohne Broker:** Ist der MQTT-Broker gerade nicht erreichbar, holt das Plugin die Meldung nach, sobald er wieder da ist. Bisher ging sie verloren.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.

## Neu in 1.3.51

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: ob der Dienst läuft und sich meldet (Fehler nach zehn Minuten Stille), ob für Beamer und Xbox alle nötigen Angaben da sind, ob die Xbox bei Microsoft angemeldet ist, ihre Cloud antwortet und der geheime Clientschlüssel noch gilt, ob die Einstellungen lesbar sind und ob die Haken im MQTT-Gateway V2 gesetzt sind. Ein ausgeschalteter Beamer ist kein Befund. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Lässt sich der Dienst nicht starten, meldet der Healthcheck das als Fehler und nicht als „angehalten“.
- Ein mit „Dienst anhalten“ angehaltener Dienst bleibt auch nach einem Neustart des LoxBerry aus. Bisher startete er dort wieder.
- Geht die Datei mit der Xbox-Anmeldung verloren oder ist sie beschädigt, holt das Öffnen der Oberfläche die Anmeldung aus der Zweitschrift zurück; auch eine abgeschnittene `heimkino.cfg` wird jetzt erkannt. Eine gelöschte Anmeldung und ein gelöschter Keycode bleiben auch nach einer Aktualisierung gelöscht; bisher kamen sie dabei wieder.
- Während einer Aktualisierung fassen „Starten“ und „Neu starten“ den Dienst nicht an und sagen es. Die Installation startet ihn am Ende selbst, wenn er vorher lief; „Anhalten“ wirkt weiterhin und gilt auch danach.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 1.3.50

- **Behoben – falsche Warnung beim Update:** Beim Update auf 1.3.49 stand im Installationsprotokoll, `heimkino.cfg` sei unvollständig gewesen, und daneben entstand eine Datei mit der Endung `.kaputt`. Grund war die Prüfsumme einer älteren Vorgabe. Die Einstellungen wurden trotzdem richtig zurückgespielt; die `.kaputt`-Datei enthält nur die Vorgabe und kann gelöscht werden. Die Prüfsumme kommt jetzt aus dem Paket selbst.

## Neu in 1.3.49

- **Reiter „Schaubild“:** Er zeigt Beamer, Xbox und Kino-Szene als Karten mit Zustand, Quelle und Laufzeit und darunter die Reihenfolge des Einschaltens mit den eingestellten längsten Wartezeiten. Lautstärke, Ton, Bild, Eingang, Bildmodus, Ein und Aus und die Kino-Szene lassen sich dort bedienen; ab Werk ist das aus. Es gelten dieselben Schranken wie über MQTT (Dienst läuft, Gerät eingeschaltet, derselbe Befehl höchstens einmal je Minute). Der Probelauf sagt ohne zu schalten, was gesendet würde, und die letzten 20 Befehle stehen mit Herkunft darunter.
- Befehle aus dem Schaubild stehen in `beamer/letzte_aktion`, `xbox/letzte_aktion` und im Protokoll mit dem Zusatz „Oberflaeche“ statt „MQTT“.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 1.3.48

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.

## Neu in 1.3.46

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` bzw. `haus_bereiche.py` im Dienst.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.
- Gemeinsames Sicherungsmodul auf 1.3.0 nachgezogen (Einheitlichkeit, wie in der Welle Lade-Beanstandungen); am Verhalten von „Einstellungen sichern“ und „Einstellungen zurückspielen“ ändert sich nichts.

## Neu in 1.3.45

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).

## Neu in 1.3.44

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 1.3.43

- **Neu – Prüfzeile „Ist die Systemuhr synchron?“ (gemeinsames Uhrmodul):** Der Reiter „Test“ vergleicht die Systemuhr des LoxBerry mit der Kopfzeile Date der Antworten von Xbox Live und meldet nur: Haken bis 30 s Abweichung, gelber Punkt darüber, ohne Messung „nicht feststellbar“. `timedatectl` steht nur als Hinweis dabei. Die letzte Abweichung liegt in `data/plugins/heimkino/uhr.json`; dafür liest das Plugin bei den Anfragen an Xbox Live die Kopfzeile Date mit, am Abruf selbst ändert sich nichts. Ob eine falsche Uhr die Anmeldung bricht, ist nicht gemessen. Gemessen auf dem Arbeitsrechner: Selbsttest des Moduls unter PHP 7.4, 8.4 und 8.5 und mit Python, Kreuzprobe PHP/Python, Syntax aller geänderten Dateien; die Messung gegen die echte Cloud und am Gerät ist nicht gemessen.

## Neu in 1.3.42

- **Behoben – Takt lief während des Updates:** Während einer Aktualisierung ruht jetzt der Minutentakt, bevor irgendetwas angelegt wird. Bis 1.3.41 lief er in der Lücke zwischen dem Löschen der alten Fassung und `postinstall.sh` und legte im Datenordner `befehle/` neu an. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 1.3.41

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (3 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 1.3.40

- **Verhalten geändert – Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.2:**
  - Eine Sicherungsdatei, die ein Editor mit einer unsichtbaren Markierung am Anfang (UTF-8-BOM) gespeichert hat, wird jetzt gelesen wie ohne sie. Bis 1.3.39 wurde sie als nicht lesbare Sicherung abgewiesen.
  - Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weiter weg, werden jetzt aber mit ihrem Namen genannt, nie mit ihrem Wert. Bis 1.3.39 fielen sie still weg.
  - Jede unbekannte Einstellung wird in der Meldung genau einmal genannt.
  - Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 3 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 1.3.39

- **Verhalten geändert – Einstellungen sichern und zurückspielen nach der gemeinsamen Vorlage:** Die Knöpfe „Einstellungen sichern“ und „Einstellungen zurückspielen“ arbeiten jetzt mit demselben Sicherungsmodul wie die übrigen Plugins dieser Reihe. Für den Anwender ändert sich:
  - Die Sicherungsdatei trägt im Kopf wie bisher das Kennzeichen des Plugins (`_plugin`, `heimkino`) und die Fassung (`_fassung`). Eine Datei eines anderen Plugins und eine Datei ohne Kennzeichen werden als Ganzes abgewiesen; es ändert sich dann nichts. Sicherungen dieses Plugins tragen das Kennzeichen seit 1.3.15 (bis 1.3.14 lieferte der Knopf keine Datei) und werden weiter angenommen.
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei und in den Blöcken (in den Abschnitten heimkino, beamer, xbox, szene, in den Sprachansagen und in der Xbox-Anmeldung). Die übrigen Einstellungen werden zurückgespielt. Bis 1.3.38 wies ein unbekannter Name die ganze Datei ab.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige Wert bleibt, und die Meldung nennt den Namen. Bisher galt das nur für das Aktionstoken.
- Unverändert: Eine Datei mit einem unzulässigen Wert ändert gar nichts, und alle Beanstandungen werden genannt. Aktionstoken, Keycode des Beamers und die Xbox-Anmeldung gehören in die Datei, die Sprechtoken der Ansageziele nicht. Was ältere Fassungen nicht kannten, behält seinen Wert. Nach dem Zurückspielen zieht die Zweitschrift mit, ein laufender Dienst wird neu gestartet, und die Meldung sagt, was mit ihm geschah.
- **Verhalten geändert – Zurückspielen nur mit Haken:** Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es. Haken, Text und die Prüfung der hochgeladenen Datei (über das Formular gekommen, höchstens 256 KB) kommen aus dem gemeinsamen Sicherungsmodul 1.1.0 und sind in allen Plugins dieser Reihe gleich. Die Grenze für die Datei lag bis 1.3.38 bei 64 KB.
- **Gemeinsames Sicherungsmodul 1.2.0:** Das Modul kann jetzt, was einzelne Plugins dieser Reihe bisher selbst darum herum gebaut haben (Entscheidung „Einheitlichkeit“). Fehlt in der Sicherung einer älteren Fassung eine Einstellung, die diese noch nicht kannte (Hausereignis der Szenen, die beiden Haken der Befehlsbrücke), behält sie wie bisher ihren geltenden Wert; neu nennt die Meldung sie.
- **Gemeinsames Sicherungsmodul 1.2.1:** Ein Vermerk, der nie aus einer Sicherungsdatei kommt (etwa, dass ein Sprechtoken aus einem Nachbar-Plugin übernommen wurde), behält beim Zurückspielen seinen geltenden Wert. An diesem Plugin ändert sich dadurch nichts; es setzte den Vermerk schon bisher selbst wieder ein.
- **Gemeinsames Sicherungsmodul 1.2.2:** Fehlt eine Einstellung in der Sicherung und setzt das Plugin ihren Wert nach einer eigenen Übergangsregel (etwa aus einer verwandten Einstellung derselben Sicherung), bleibt dieser Wert beim Zurückspielen, und die Meldung nennt ihn als nach einer Übergangsregel abgeleitet – nicht als Werkseinstellung und nicht als bisherigen Wert. An diesem Plugin ändert sich dadurch nichts.
- Gemessen mit einem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt, mit den Sicherungen der Fassungen 1.3.38, 1.3.27 und 1.3.15; am Gerät nicht gemessen.

## Neu in 1.3.38

- **Reiter Test ohne PHP-Erweiterung ctype:** Die Zeile zum letzten Aufruf des HTTP-Endpunkts prüfte den gemerkten Zeitpunkt mit einer Funktion der Erweiterung ctype. Fehlt sie, brach der Reiter Test unter PHP 8 mit „Call to undefined function“ ab, unter PHP 7.4 hieß es immer „seit dem Update kam kein Aufruf mit Token“. Jetzt prüft ein regulärer Ausdruck die Ziffern. Auf einem LoxBerry mit ctype (Debian liefert sie mit PHP aus) ändert sich nichts.

## Neu in 1.3.37

- **Ansage-Brücke des Dienstes:** `bin/hk_ansage.php` nimmt eine LoxBerry-Wurzel nur noch an, wenn `config/plugins`, `data/plugins` und `config/system/general.json` vorhanden sind; sonst antwortet es mit `KENNUNG=WURZEL` und Rückgabewert 1.
- **Gemeinsames Sprachmodul 1.4.3:** Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 1.3.36

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 1.3.35

- **Schweigender Beamer gilt als aus.** Viele Beamer antworten ausgeschaltet gar nicht, statt die Verbindung abzuweisen. Antwortet er 10 Minuten nicht (Zeitüberschreitung oder kein Weg), meldet das Plugin `beamer/status` = aus und `beamer/an` = 0, das Kinoende greift, und `beamer-aus` meldet „gewirkt“. **Ein Netzausfall sieht genauso aus und meldet nach 10 Minuten ebenfalls aus**; `beamer/erreichbar` bleibt dann 0 und `beamer/grund` nennt den Grund, `last_error` ist leer. Sobald er wieder antwortet, gilt seine Antwort.
- **Kino aus während des Hochfahrens:** Wurde „Kino an“ mit Wake-on-LAN abgebrochen, versucht „Kino aus“ den Beamer bis zur Wartezeit der Szene weiter auszuschalten. Ein neueres „Kino an“ beendet das; nach zwei Aufträgen im selben Augenblick gilt der jüngste.
- **Gescheiterte Szene:** Ein Wiederholen geht sofort hinaus, nicht erst nach 60 s. Eine Ausnahme in der Szene (etwa kein Netz beim Wecken) beendet den Dienst nicht mehr und meldet nicht mehr „vollständig“.
- **`beamer-aus`** wird nur noch 15 s als gleicher Befehl unterdrückt (bisher 60 s), weil der Merker ein Einschalten am Plugin vorbei nicht sieht.
- **Xbox `Unknown`** gilt als „keine Aussage“: `xbox/an` bleibt stehen, `xbox/erreichbar` = 0.
- **Absage auf `CURRENT_APP`** (`FAIL`, `ERROR` …) heißt nicht mehr „an“.
- **Rückmeldung:** Nach einem Befehl kommt die erste Nachfrage nach 5 s, auch bei langem Abfragetakt.
- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Formular:** Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 1.3.34

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 1.3.33

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. Ausschalten: Reiter *Einstellungen*, Haken „Auch auf offenen Dashboard-Tafeln ansagen“; ein gespeichertes Aus bleibt. Es gelten dieselben Regeln wie für die Lautsprecher.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 1.3.32

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt *Sprachansagen*, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** das Azure-Clientgeheimnis der Xbox läuft in 30 und in 7 Tagen ab, und es ist abgelaufen, tagsüber je einmal. „Kino an“ wird nicht angesagt: Wer es drückt, sieht es.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Abschnitt *Sprachansagen* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage spricht immer. Ausgabeart, Ziele und Regeln reisen in der Sicherung mit, das Sprechtoken nie.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.
* **Berichtigt:** Die Zeilen der Befehlsbrücke im Protokoll tragen das Wort „Befehlsbruecke“ nur noch einmal. Der Leser der Haus-Themen hat jetzt auch beim Lesen eines Pakets eine feste Frist.


## Neu in 1.3.31

Pflegefassung der Nachtwelle (29.10.2026), ohne neue Funktion:

* **Befehlsbrücke 1.0.2** (gemeinsame Stammfassung, bisher 1.0.0): `stop` legt als root nichts mehr an, die
  Startausgabe wird gekappt, eine leere oder ungültige Uhr startet die Brücke bei liegender Aktualisierungsmarke
  nicht, der Befehlsordner ist nur für das Plugin lesbar (0700). Themen, Quittungen und Haken bleiben, wie sie
  waren. Die Vorlage der MQTT-Befehle baut dieses Plugin selbst; sie hatte schon Windows-Zeilenenden (CRLF).
* **Reiter Test, neue Zeile „Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?“** Unter MQTT-Gateway V2
  liest das Plugin `config/system/subscriptions.json` und nennt jeden Datenpunkt der Hakenliste (Reiter
  Einbindung in Loxone), der dort nicht angehakt ist, und jeden, bei dem „Noncached“ nicht stimmt (`status/ok`, `beamer/erreichbar`, `xbox/angemeldet` und `xbox/erreichbar` brauchen es, die übrigen nicht).
  Unter Gateway V1 und bei ausgeschalteter MQTT-Veröffentlichung heißt die Zeile „trifft nicht zu“.
* **Knopf „Dienst starten“** ist wieder grün (Hausregel: Starten stört den Betrieb nicht; Neustarten und
  Anhalten bleiben orange). In 1.3.30 war er versehentlich orange.

## Neu in 1.3.30

**Werte und Befehle über MQTT.** Das Musterprojekt holt die Werte jetzt als einfache *Virtuelle Eingänge*
über das MQTT-Gateway (Name wie das Gateway ihn vergibt, z. B. `heimkino_beamer_an`) und schickt Befehle
über den UDP-Eingang des Gateways: `publish heimkino/befehl/kino 1`, `heimkino/befehl/beamer/aus 1`,
`heimkino/befehl/beamer/eingang hdmi2` … – 13 Befehlsnamen für die 16 Aktionen. Die gemeinsame
**Befehlsbrücke** des Plugins nimmt sie an, prüft sie und übergibt sie dem Dienst; die Quittung steht in
`<präfix>/befehl/<name>/quittung`, das Ergebnis in `beamer/letzte_aktion` bzw. `xbox/letzte_aktion`
(„… ausgefuehrt (MQTT)“, „… FEHLGESCHLAGEN: …“, „… VERFALLEN …“). Zwei Haken im Reiter MQTT, beide ab Werk
aus: *Befehle über MQTT annehmen* und *Eingreifende Befehle über MQTT zulassen* (Kino-Szene, Beamer und Xbox
ein/aus, Tasten). Neue Abhängigkeit: `mosquitto-clients`.

**HTTP-Endpunkt hinter einem eigenen Haken.** Der Endpunkt mit Aktionstoken bleibt für bestehende Anlagen und
Fremdsysteme – aber nur mit *HTTP-Endpunkt für Loxone annehmen* (Reiter Einbindung in Loxone). Neu
installiert ist er aus; ein Update mit eingerichtetem Aktionstoken schaltet ihn ein, die Adressen im
Miniserver wirken also weiter. Die Antworten sind unverändert; neu sind nur `403 … ENDPUNKT_AUS` und
`BELEGT`, wenn derselbe Befehl länger als 3 s läuft. Die Eingangsvorlage *Heimkino (LoxBerry-Plugin)*
(VI_Heimkino.xml) entfällt – an ihre Stelle tritt die Namenstabelle; neu ist die Vorlage MQTT-Befehle.

**Herzschlag und Ausfallerkennung.** `status/ok`, `status/ts` und `status/zaehler` (0–999) kommen spätestens
jede Minute, auch während einer Szene, nie retained. Das Musterprojekt erkennt einen Ausfall jetzt am
Lebenszeichen (Validator Max 999) und an `status/ok` statt an `service/online`, das nach einem Neustart des
Miniservers unter Gateway Fassung 2 nicht wiederkam. Die Abo-Datei des Gateways (`<präfix>/#`) pflegt der
Dienst selbst.

**Kinoende.** Mit dem Hausereignis geht `haus/szene/kino` jetzt auch auf 0, wenn der Beamer von „an“ auf
„aus“ wechselt, ohne dass die Szene lief (Fernbedienung, CEC): nach zwei Abfragen in Folge und mindestens
60 s „aus“. Seit 1.3.35 zählt dazu auch ein Beamer, der 10 Minuten nicht antwortet.

**Szene und Aufträge.** Jeder Auftrag an den Dienst ist eine eigene Datei; „Kino an“ und unmittelbar „Xbox
an“ verlieren die Szene nicht mehr, und „Kino aus“ bricht eine laufende „Kino an“ binnen Sekunden ab. Eine
Szene beginnt nach höchstens 1 s.

**Berichtigt:** postupgrade überschreibt eine geheilte Konfiguration nicht mehr mit einer schlechteren Sicherung
(und meldet dann kein „OK“); die Oberfläche heilt eine fehlende Konfiguration aus der Zweitschrift, statt ein
neues Token zu würfeln; eine abbrechende Python-Probe gilt nicht mehr als „heil“; Startsperre neben dem
Datenordner; ein einmaliger Lesefehler der Lautstärke überschreibt den letzten Wert nicht mehr mit -1;
Schwärzung von `code`/`uhs` in zitierten Cloud-Antworten; der Keycode steht nicht mehr im Klartext in der
Seite; der Reiter Test lädt wieder richtig; Hilfelink auf die eigene Wiki-Seite.

## Neu in 1.3.29

Vorlage „Heimkino Bild und Ton“: Der Befehl „Lautstärke setzen“ trägt die Skalierung jetzt
ausdrücklich 1:1 (SourceValLow/DestValLow 0, SourceValHigh/DestValHigh 10), so wie Loxone Config
sie selbst schreibt – wortgleich mit dem Musterprojekt. Am Verhalten ändert sich nichts: Config
setzt beim Einlesen ohne diese Angaben dieselben Werte. Kein Neuimport nötig; Dienst und übrige
Vorlagen sind unverändert.

## Neu in 1.3.28

Einbindung in Loxone, Seite „Heimkino Steuerung“: Text zu Nr. 6 „Türklingel (eigene Quelle)“
berichtigt. Als eigene Quelle für den Platzhalter nennt die Tabelle jetzt den Digitaleingang des
Klingeltasters oder den Klingelausgang der eigenen Türstation (bisher „Intercom-Plugin“ – Loxone ruft
das Intercom-Plugin auf, nicht umgekehrt). Wortgleich mit dem Musterprojekt. Kein Neuimport nötig,
Vorlagen und Dienst sind unverändert.

## Neu in 1.3.27

Einbindung in Loxone: Eingang En der Analogwertvalidierung nicht negieren (Hinweis und Bild);
ohne diese Korrektur löste die Ausfallmeldung nie aus. Wer die Seite schon gebaut hat: Haken bei
‚En‘ entfernen.

## Neu in 1.3.26

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt): Der Reiter „Einbindung in
Loxone“ zeigt in Schritt 7 vier Baustein-Listen – Zustand, Kino-Szene und Meldungen; Steuerung;
Geräte; Bild und Ton –, je mit Bild und Schritt-für-Schritt-Anleitung (31, 24, 26 und 24 Zeilen
statt 13).

* **Neuer Knopf „Vorlage Bild und Ton erzeugen“** (Schritt 3): Vorlage `VQ_Heimkino_Bild_und_Ton.xml`,
  Virtueller Ausgang „Heimkino Bild und Ton (LoxBerry-Plugin)“ mit zwölf Befehlen – Lautstärke setzen
  (Analogwert `<v.0>`), Eingang HDMI 1 bis 4 und sieben Bildmodi. Der Endpunkt nahm diese Aktionen
  schon an; neu ist nur die Vorlage. Eine eigene Datei, damit eine schon eingelesene Vorlage
  „Heimkino steuern“ unverändert bleibt.
* **Befehlstitel der Vorlage „Heimkino steuern“ fest auf Deutsch**, auch bei englischer Oberfläche –
  so heißen die Befehle in Loxone Config wie im Musterprojekt und in der Liste. Bei deutscher
  Oberfläche ändert sich an der Datei nichts.
* Die Themenliste nennt bei `beamer/grund` auch den Wert `fehler`, den der Dienst schon sendet.

## Neu in 1.3.25

Die Aufzählung der Themen ohne Retain (unter „Zustand lesen — MQTT“ und im Reiter *MQTT*) ist
an die Themenliste `bin/hk_themen.json` angeglichen; dazu gehört jetzt auch `xbox/erreichbar`.

## Neu in 1.3.24

Die Texte zum Ausfall sind richtiggestellt (seit 1.3.15 geht im Ausfall nichts hinaus, ein
abgeschaltetes Gerät bekommt einmal die Platzhalter), die Themen-Tabelle unter „Zustand lesen —
MQTT“ ist wieder vollständig, und der Reiter *Test* hat die neue Prüfzeile „Wertebereich der
Vorlage“.

## Neu in 1.3.23

Bei abgeschalteter Xbox geht `xbox/geheimnis_datum_bekannt` als 0 statt -1 hinaus – ein
digitaler Eingang hätte -1 als ‚Datum eingetragen‘ gelesen. Wer die Vorlage schon eingelesen
hat: bei diesem Eingang Min auf 0 stellen oder die Vorlage neu einlesen.

## Neu in 1.3.22

Bei abgeschaltetem Beamer bzw. abgeschalteter Xbox geht `…/an` als 0 statt -1 hinaus, die
Betriebsstunden dürfen -1 sein – Loxone meldete sonst ‚außerhalb des Wertebereichs‘. Wer die
Vorlage schon eingelesen hat: bei den beiden Betriebsstunden Min auf -1 stellen oder die Vorlage
neu einlesen.

## Neu in 1.3.21

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei; die Baustein-Liste ist die dort in Loxone Config gebaute.

* Unter der Baustein-Liste (Schritt 7) steht das Bild der Seite „Heimkino“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* **Baustein-Liste neu (13 statt 15 Zeilen):** eine Zeile = ein Baustein, nur die Hauptvariante,
  so wie im Musterprojekt gebaut und verbunden. Aus der Vorlage „Heimkino (LoxBerry-Plugin)“ stehen
  nur noch die drei Eingänge in der Liste, an denen etwas hängt (`beamer_an`, `xbox_an`,
  `xbox_geheimnis_tage`). Der Kino-Modus ist ein virtueller Eingang (Schalter) statt eines Merkers;
  eine Flankenerkennung (#5) schickt über ihre beiden Ausgänge die Befehle „Kino-Szene: einschalten“
  und „Kino-Szene: ausschalten“ der Vorlage „Heimkino steuern (LoxBerry-Plugin)“ (#6, #7) – bisher
  zwei Flankenbausteine und vier Einzelbefehle. Das UND „Kino an, Beamer aus“ (#8) steht als eigene
  Zeile vor der Einschaltverzögerung, die Benachrichtigung „Beamer startet nicht“ (#10) ist neu.
  Unter der Tabelle zwei neue Hinweise: was der Kino-Modus ist und was die Flankenerkennung schickt,
  und dass die Vorlage „Heimkino steuern“ das Aktionstoken enthält.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.3.20

Baustein-Liste in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Liste (Reiter Einbindung in Loxone, Schritt 7):** Zeile #14 nennt die Quelle wie die
  übrigen Zeilen als `#13` statt „← #13“. Gleiche Bausteine, gleiche Verbindungen.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.3.19

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Die Statusübersicht über den Reitern (Dienst, letzte Abfrage, MQTT-Broker) gab es schon; sie bleibt.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.3.18

Startsperre und keine Altlast bei Neuinstallation (Verbesserungsliste Heimkino-C, Heimkino-F).
Gemessen in WSL mit einer Dienst-Attrappe; nicht am Gerät, nicht am echten Beamer.

* **Startsperre:** Starten, Neustarten, Anhalten und der minütliche Wächter laufen jetzt nacheinander statt gleichzeitig. Dafür sorgt eine Sperre auf `bin/dienst.sh`, die höchstens 15 s wartet. Zwei Starts in derselben Sekunde starten nur noch einen Dienst; das passiert etwa, wenn cron nach einem Uhrsprung beim Booten verpasste Minuten nachholt. Bisher lief ein zweiter an und beendete sich erst über die Sperre des Dienstes selbst wieder.
* **Anhalten während eines Wächter-Starts:** „Anhalten“ hält jetzt auch den eben gestarteten Dienst an. Bisher lief er in 3 von 5 Proben weiter, und „Anhalten“ meldete „läuft nicht“.
* **Sperre wird nicht vererbt:** Der Dienst übernimmt die Sperre nicht. Anhalten und Starten müssen danach nicht warten.
* **Neuinstallation spielt keine alte Zweitschrift mehr ein,** auch wenn sie sich nicht beiseitelegen lässt, etwa weil sie schreibgeschützt ist. Bisher meldete die Installation „werden NICHT eingespielt“ und übernahm Keycode und Beamer-Adresse dann doch. Jetzt bleibt es dabei, und die liegende Datei wird zum Entfernen genannt. Aktualisierungen spielen die Zweitschrift wie bisher zurück.

## Neu in 1.3.17

Verbesserungen aus dem Durchgang (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`, Entscheidungen 16, 19 und 20). Gemessen an
Attrappen für Beamer, Xbox und Broker unter PHP 7.4, 8.3 und 8.5; nicht am Gerät.

* **Derselbe Sollwert geht höchstens einmal je Minute hinaus:** beamer-aus,
  kino-an/-aus, Lautstärke, Eingang, Bildmodus, Energie, Bild an/aus, Ton
  stumm/laut und Xbox an/aus. Die Antwort ist dann `UNVERAENDERT=1`, gesendet wird
  nichts; ein anderer Wert geht sofort hinaus. `beamer-wol` (Einschalten) geht
  immer hinaus – ein verlorenes Wake-on-LAN-Paket lässt sich sofort wiederholen.
  Tasten und Apps gehen immer hinaus, die Xbox weiter höchstens alle 10 s.
* Ohne Datenordner antworten Sollwert-Befehle mit 503 statt ungebremst zu senden.
* Felder, die nicht als Text ankommen, und eine leere Umleitungs-URI der
  Xbox-Anwendung werden beanstandet statt still umgeschrieben; gespeichert wird
  dann nichts. Kennung und URI der Xbox-Anwendung werden geprüft wie beim
  Zurückspielen.

## Neu in 1.3.16

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen an Attrappen
für Beamer, Xbox-Cloud und Broker unter PHP 7.4, 8.3 und 8.5 sowie paho 1.6.1;
nicht am Gerät.

* **Ein falscher Keycode wird nicht mehr zufällig als gelesen gewertet.** Die
  Prüfung einer Beamer-Antwort war zu locker: mit falschem Keycode galt eine
  Zufallsantwort in 5,8 bis 11,6 % der Fälle als lesbar. Jetzt 0 von 20000;
  der richtige Keycode wird weiter immer gelesen. `GET_IPCONTROL_STATE` muss
  ON oder OFF sein, sonst gibt es einen Fehler statt eines stillen „aus“.
  Am echten Beamer (LG HU710PW) am 30.09.2026 gemessen: er füllt seine
  Antwort mit 13 × `0x0d` auf, die Prüfung nimmt `ON` an.
* **Reiter Test: „Beamer-Verbindung prüfen“** ersetzt „Beamer erreichbar?“:
  TCP-Verbindung plus eine verschlüsselte Leseanfrage, kein Schaltbefehl, mit
  Zeit und Grund; belegt auch den Keycode.
* **Neu, ab Werk aus: „Kino-Szene als Hausereignis melden“:** `haus/szene/kino`
  = 1 beim Start der Kino-Szene, 0 beim Ende, zurückbehalten, ohne Präfix – für
  Beschattungswächter und Licht. Abschalten (Einstellung, Szene, MQTT, Plugin)
  und Deinstallation räumen das Thema ab.
* Fehlermeldungen der Xbox-Anmeldung zeigen keine Token mehr (`***`).
* **Bei einer Beanstandung wird nichts mehr gespeichert** – auch die übrigen
  Felder nicht (bis 1.3.15 wurden sie übernommen). Die eingetippten Werte
  stehen wieder im Formular, das beanstandete Feld ist markiert; Keycode,
  Geheimnis und Code kommen nie zurück.
* „Einstellungen sichern“ warnt gelb, wenn ein gespeicherter Wert das
  Zurückspielen nicht bestünde. Sicherungen aus 1.3.15 werden weiter
  angenommen.

## Neu in 1.3.15

Durchgang vom 30.09.2026 mit vier Prüfern (Code, Oberfläche, Installer, MQTT).
Gemessen an Attrappen für Beamer, Xbox-Cloud und Broker unter PHP 7.4, 8.3 und
8.5 sowie paho 1.6.1; nicht am Gerät. Befunde mit Datei:Zeile:
`Pruefung-Durchgang-2026-09-29/Heimkino_BEFUNDE_UND_VERBESSERUNGEN.md`.
Die Abschnitte zu älteren Fassungen darunter beschreiben den damaligen Stand.

**Sichern und Zurückspielen**

* **„Einstellungen sichern“ funktioniert zum ersten Mal.** Der Knopf endete
  bisher immer in einem PHP-Fehler (HTTP 500). Die Sicherung enthält jetzt auch
  die Xbox-Anmeldung und ist als Geheimnis gekennzeichnet.
* Beim Zurückspielen wird jeder Wert geprüft wie beim Speichern. Bisher öffnete
  ein Token als Liste den Endpunkt für `token=Array`, und ein Zeilenumbruch im
  Bildmodus schrieb einen zweiten Abschnitt samt fremdem Token in die
  Konfiguration.
* Die Meldung nach dem Zurückspielen erscheint jetzt; die Seite zeigt die neuen
  Werte, und der Dienst wird neu gestartet.
* Ein Tippfehler in der Konfiguration (etwa `[beamer` ohne `]`) setzt nicht
  mehr alles samt Token auf Werk: die Datei bleibt als `.kaputt`, geheilt wird
  aus der Zweitschrift.

**Endpunkt und Geräte**

* Ein Zeilenumbruch im Befehl wird abgewiesen, statt bis zum Beamer zu
  gelangen. Jeder Aufruf steht gebremst mit Absender im Protokoll.
* Ein langsam antwortender Beamer hält den Aufruf höchstens die eingestellte
  Frist fest (gemessen 2,2 s statt 25,7 s).
* Xbox ein/aus höchstens einmal je 10 Sekunden.
* Eine frisch gespeicherte Xbox-App oder Anmeldung geht nicht mehr verloren,
  wenn der Dienst gerade das Token erneuert.

**MQTT**

* Ein Präfixwechsel über die Oberfläche räumt das alte Präfix ab (bisher
  blieben 14 zurückbehaltene Themen stehen). Vorlagentitel passen auch bei
  einem Präfix mit `/`.
* Fällt ein Gerät aus, bleiben seine Zustände stehen; nur `…/erreichbar` geht
  auf 0 (neu: `xbox/erreichbar`). Ein abgeschaltetes Gerät bekommt einmal `-`
  bzw. `-1`.
* Ohne Ablaufdatum sendet `xbox/geheimnis_tage` den Wert 9999 (bisher `-`, das
  Loxone als 0 = „läuft heute ab“ las); neu ist `xbox/geheimnis_datum_bekannt`.
* Beim Verbinden gehen keine leeren zurückbehaltenen Werte mehr hinaus.
* Während der Kino-Szene läuft das Lebenszeichen weiter.

**Oberfläche und Dienst**

* Nach jedem Absenden leitet die Seite um; F5 wiederholt nichts mehr.
* Eingaben werden abgewiesen statt still umgeschrieben; ein ungültiges Datum
  wird erkannt.
* Der Reiter Test prüft den Cron-Eintrag. Seitenaufrufe sind deutlich
  schneller (0,4 statt 2,8 s am Arbeitsplatz).
* Startet der Dienst nicht, versucht der Wächter es gebremst (1, 5, 15 min)
  statt jede Minute; ein hängender Dienst wird erkannt.
* Die Konfiguration hat die Rechte 0600.

**Installation**

* Eine Neuinstallation spielt Token, Keycode und Xbox-Anmeldung einer früheren
  Installation nicht mehr ein (neu: `preinstall.sh`, Reste nach `.alt`).
* Ein bewusst angehaltener Dienst bleibt nach einem Update aus.
* Die Deinstallation räumt alle Sicherungen mit dem Xbox-Token ab.

## Neu in 1.3.14

Aufräumen beim Broker, ehrlichere Zustände, und kein Griff mehr in die
falsche Anlage. Alles ist in WSL nachgestellt und gemessen, mit echtem
paho-mqtt 1.6.1 gegen einen eigenen Broker, der das Retain-Bit jedes
empfangenen Pakets aufschreibt (`Pruefung-Heimkino-1.3.14`, 65 Fälle, vorher
50 rot, nachher 0; jede Korrektur einzeln zurückgebaut macht ihren Fall wieder
rot). **Am Gerät ist nichts davon nachgemessen**, und paho 2.x (am Gerät
2.1.0) ist nicht gelaufen.

### Die Deinstallation räumt den Broker ab

Bisher blieben nach dem Entfernen des Plugins `service/online` und alle
behaltenen Zustände für immer im Broker stehen. Jetzt ruft `uninstall`
nach dem Anhalten `hk_service.py --mqtt-leeren` auf: es löscht jedes
behaltene Thema dieser Linie unter dem eingestellten Präfix und **liest
nach**. Fremde Themen unter demselben Präfix bleiben stehen. Weist der
Broker die Anmeldung ab (CONNACK ungleich 0) oder verweigert er das Lesen
(SUBACK 0x80), steht das als `<WARNING>` da – nie „nichts behalten". Der
Aufruf läuft unter `timeout -k 5 60`; ein hängender Aufruf hält die
Deinstallation nach 65 s nicht länger auf und wird gemeldet.

Beim **Wechsel des Themenpräfixes** räumt der Dienst das alte Präfix
genauso ab. Bisher blieb dort auch `service/online=1` stehen: ein sauberes
Trennen löst den Letzten Willen nicht aus.

Der Letzte Wille selbst war schon richtig gebaut: `online=1` beim
Verbinden, auch nach einer Neuverbindung, und `online=0` als Letzter Wille
auf demselben Thema, beide retained (gemessen, Fälle R1, R2, W0–W2).

### Was der Dienst über sich selbst sagt, geht nicht mehr retained hinaus

`last_error`, `beamer/erreichbar`, `beamer/grund`, `xbox/angemeldet`,
`beamer/letzte_aktion`, `xbox/letzte_aktion` und `szene/*` sind jetzt
flüchtig. Stirbt der Dienst, blieben sonst ein alter Fehler, ein
„erreichbar" oder `szene/laeuft=1` stehen. Die Altwerte aus früheren
Fassungen räumt der Dienst bei **jeder** Verbindung mit einer leeren
retain-Nutzlast ab, unmittelbar vor dem gültigen Wert.

**Grenze:** dieses Abräumen hat keinen Merker und liest nicht nach. Es
geht über paho direkt an den Broker, nicht über den UDP-Eingang des
Gateways, und wiederholt sich bei jeder Verbindung.

Konnte der Dienst ein Gerät nicht befragen, geht der Ersatzwert
(`beamer/status=unbekannt`, `an=0`, `app=-`, `lautstaerke`/`stumm=-1`,
`xbox/status=unbekannt`, `an=0`, `name=-`) **ohne** Retain hinaus. Loxone
sieht ihn wie bisher, der Broker behält aber den zuletzt gemessenen
Gerätestand. „aus" nach einer abgewiesenen Verbindung bleibt retained, denn
das sagt der Beamer selbst. Die vier Eingänge der Projektdatei
(`beamer/an`, `beamer/erreichbar`, `xbox/an`, `service/online`) bekommen
ihre Werte unverändert in jedem Takt.

### Kein Griff mehr in die falsche Anlage

* Die Wurzel wird überall nur noch an `config/plugins`, `data/plugins`
  **und** `config/system/general.json` erkannt. Der feste Systempfad und
  der Rückfall „drei Ebenen über dem Ablageort" sind weg. Ohne Wurzel wird
  gewarnt statt vollzogen: in `dienst.sh`, `uninstall`, `hk_cmd.py`,
  `hk_service.py` und der Oberfläche. Nichts entsteht mehr im
  Arbeitsverzeichnis oder ab `/`.
* Eine Kopie oder ein ausgepacktes Archiv unter einer echten Wurzel
  arbeitet nicht mehr auf der Anlage. Das gilt für `start`, `stop`,
  `restart`, den Wächter, `hk_cmd.py`, `hk_service.py` und die Pfade der
  Oberfläche. Die Anlage gilt nur, wenn die Datei dort installiert liegt
  oder `LBHOMEDIR` **und** `LBPPLUGINDIR` gesetzt sind.
* Der Dienst wird argumentweise erkannt: genau zwei Argumente, ein
  Python-Interpreter und zeichengenau das eigene `hk_service.py`, derselbe
  Benutzer. Dasselbe gilt in `dienst.sh`, in `hk_common.py` und in der
  Oberfläche. `stop` hält jetzt auch einen Dienst ohne PID-Datei an. Ein
  unbekannter Schalter startet keinen Dienst mehr.

### Aufträge ohne laufenden Dienst

`kino-an`/`kino-aus` werden ohne laufenden Dienst abgewiesen, statt einen
Auftrag abzulegen, der beim nächsten Start – womöglich Stunden später – die
Szene abspielt. Ein Auftrag, der beim Dienststart älter als 60 s ist, wird
verworfen und protokolliert – das gilt auch für den Nachfass-Auftrag eines
Einzelbefehls, der ohne Dienst liegen blieb.

### Aktualisierung

* Die Marke „Aktualisierung läuft" gilt mit 300 s Vorlauf. Ohne lesbare
  Uhr sperrt sie auch, wenn sie unlesbar ist.
* `postupgrade.sh` prüft das Zurückspielen an der Wirkung (byteweise). Die
  Sicherung wird nur gelöscht, wenn es gelang; sonst bleibt sie liegen,
  und das steht als `<WARNING>` da. „Die Einstellungen sind vorhanden"
  entscheidet der Inhalt, nicht die Größe.
* `postinstall.sh` zeigt die Erstanleitung („IP, MAC und Keycode
  eintragen") nur noch, wenn nichts eingerichtet ist.

## Neu in 1.3.13

Fünf Stellen, an denen bei einer Aktualisierung, einer Deinstallation oder
einer Prüfung von Hand Einstellungen verloren gehen oder etwas an der falschen
Stelle angelegt wird. Alle fünf sind in WSL nachgestellt, gemessen und geeicht
(`Pruefung-Heimkino-1.3.13`, 27 Fälle, neun Rückbauten). **Am Gerät ist
nichts davon nachgemessen.**

### Eine abgeschnittene Datei verdrängt die Zweitschrift nicht mehr

`preupgrade.sh` legt neben dem Konfigurationsordner Zweitschriften von
`heimkino.cfg` und `xbox_auth.json` ab; `postinstall.sh` holt sie zurück,
wenn die Datei verloren ist. Beide Richtungen entschieden bisher nur nach der
**Größe** (`[ -s ]`). Eine abgeschnittene Datei — Stromausfall, volle Karte —
ist nicht leer. Gemessen:

* beim **Sichern** ersetzte sie die heile Zweitschrift; danach trug keine der
  beiden mehr Aktionstoken, Keycode oder das Erneuerungstoken der Xbox,
* beim **Zurückspielen** galt sie als „vorhanden“, und die heile Zweitschrift
  wurde nicht geholt,
* `postupgrade.sh` kopierte eine abgeschnittene Sicherung über die
  Konfiguration, die `postinstall.sh` kurz vorher geheilt hatte.

Entschieden wird jetzt nach **Inhalt**: die Datei ist lesbar (die `.cfg`
trägt ihren Abschnittskopf, das JSON lässt sich lesen) **und** sie trägt einen
Wert, den nur der Anwender liefert. Ein Stand ohne Inhalt ersetzt nie eine
Zweitschrift mit Inhalt; eine gültige Konfiguration wird nie überschrieben.
Der verdrängte, beschädigte Stand wird nicht weggeworfen, sondern liegt als
`<datei>.kaputt` (Rechte 0600) daneben.

### Die Sicherung fällt nicht mehr, bevor die neue steht

`preupgrade.sh` löschte die vorhandene Sicherung unter
`data/plugins/heimkino.upgrade_sicherung`, **bevor** es die neue anlegte.
Gemessen: nach einem abgebrochenen und einem zweiten Aktualisierungslauf waren
von vier Dateien mit Einstellungen nur noch zwei übrig. Jetzt entsteht die
neue Sicherung daneben, wird byteweise gegen das Original gehalten und erst
dann an ihren Platz gebracht — nach 0 von 4 Dateien verloren.

### `dienst.sh` liest die Wurzel, statt sie zu raten

`bin/dienst.sh` rechnete die LoxBerry-Wurzel aus dem eigenen Ablageort und
überschrieb dabei ein gesetztes `$LBHOMEDIR`; angelegt wurden die Ordner bei
**jedem** Aufruf, auch bei `status`. Gemessen: ein `status` aus einem
Prüfarchiv unter `~/pruefung/` legte in der laufenden Anlage
`data/plugins/bin` und `log/plugins/bin` an, ein `start` von dort startete
einen zweiten Dienst unter diesem Namen. Jetzt gilt zuerst `$LBHOMEDIR`, dann
die Suche aufwärts, dann der Ablageort; angelegt wird nur beim Start, und
gestartet wird nur aus der Installation selbst.

### Die Deinstallation beendet auch einen Dienst ohne PID-Datei

`uninstall/uninstall` beendete den Dienst nur über die PID-Datei. Die löscht
der Installer bei jeder Aktualisierung mit; ein Dienst aus der Zeit davor
überlebte die Deinstallation (gemessen: 1 Prozess danach). Gesucht wird jetzt
argumentweise wie in `postupgrade.sh` seit 1.3.12. Ein Einmallauf mit
zusätzlichem Argument (`hk_service.py --themen` aus dem Reiter Test) bleibt
unberührt.

### Was ausdrücklich nicht geändert wurde

Der Letzte Wille auf `service/online` geht weiter mit `retain` hinaus
(`bin/hk_common.py`). `service/online` ist in `hk_themen.json` ein
**Zustand**, und eine zurückbehaltene `0` sagt dort das Richtige. Ob das so
bleibt, entscheidet der Hausherr; dieselbe Frage liegt für WOLF-ISM-NG
bereits vor.

## Neu in 1.3.12

### Während einer Aktualisierung startet der Dienst nicht mehr

Zwischen dem Augenblick, in dem der LoxBerry-Installer die neue Cron-Datei
anlegt, und `postinstall.sh` liegt rund eine Minute — am Gerät gemessen
(08.09.2026): Cron-Datei 03:31:32, `postinstall` 03:32:24. In dieser Lücke hat
`purge_installation` `config/plugins/heimkino/` und `data/plugins/heimkino/`
schon gelöscht, und die Konfiguration ist wieder die mitgelieferte Vorgabe.

In WSL nachgestellt (18.09.2026, Prüfstand `Pruefung-Heimkino-1.3.12`, echte
Hakenskripte, Dienst als Attrappe, Prozesse argumentweise über `/proc`
gezählt):

| Startweg in der Lücke | 1.3.11 | 1.3.12 |
|---|---|---|
| minütlicher Wächter (`cron/cron.01min`) | 0 Prozesse | 0 Prozesse |
| Systemstart (`daemon/daemon`) | **1 Prozess** | 0 Prozesse |
| Knopf der Oberfläche (`dienst.sh start`) | **1 Prozess** | 0 Prozesse |

Der Wächter kam schon vorher nicht zum Zuge — sein Merker `soll_laufen` liegt
in dem Ordner, den der Installer gerade gelöscht hat. Die beiden anderen Wege
starteten sehr wohl, und der Dienst lief dann mit dem Vorgabe-Themenpräfix
`heimkino` statt mit dem des Anwenders: das Präfix liest er nur beim Start, und
`postupgrade.sh` legt anschließend zwar die richtige Konfiguration zurück,
nicht aber die schon aufgebaute MQTT-Sitzung.

Deshalb legt `preupgrade.sh` jetzt als **Erstes**
`data/plugins/heimkino.upgrade_laeuft` mit der Unixzeit an — **neben** dem
Datenordner, weil `purge_installation` den Ordner selbst bedingungslos löscht.
`bin/dienst.sh` startet nichts, solange diese Marke jünger als 3600 s ist;
älter, aus der Zukunft oder unlesbar gilt sie nicht, damit eine abgebrochene
Installation den Dienst nicht für immer stilllegt. **Ohne lesbare Uhr fällt die
Prüfung geschlossen aus:** liefert `date` nichts, gilt die Marke (gemessen,
Fall E4: vorher 1 Prozess, jetzt 0). `uninstall` räumt sie weg.

**Die Oberfläche wird bei liegender Marke nicht gesperrt.** Gemessen wurde, was
ein Seitenaufruf in der Lücke anrichtet: er würfelt ein Aktionstoken und
schreibt es in die Vorgabedatei — aber `postupgrade.sh` holt Einstellungen und
Xbox-Anmeldung ohne Inhaltsprüfung aus der Sicherung zurück. Aktionstoken,
Themenpräfix und Azure-Erneuerungstoken standen hinterher unverändert da. Eine
Sperre ohne gemessenen Schaden nähme dem Anwender nur die Seite.

Im Reiter *Test* steht dafür eine neue Zeile: „Läuft gerade eine Aktualisierung
dieses Plugins?" Sie nennt das Alter der Marke und meldet eine
liegengebliebene, nicht mehr gültige Marke als Befund.

### Nach einer Aktualisierung laufen nicht mehr zwei Dienste

`preupgrade.sh` hält den Dienst nicht an, und `purge_installation` löscht
`data/plugins/heimkino/` samt PID-Datei. Ein Dienst, der die Aktualisierung
überlebt hat, war danach **unsichtbar**: `dienst.sh status` meldete „gestoppt",
weil es über die PID-Datei sucht, und der nächste Wächterlauf startete einen
zweiten. Gemessen (Fall D): 2 Prozesse. Der Beamer nimmt nur eine Verbindung
zur Zeit an — zwei Dienste im Wechsel sperren die Fernbedienung der App aus.

`postupgrade.sh` sucht jetzt vor dem Ende **argumentweise über `/proc`** nach
eigenen Diensten: ein Treffer hat genau zwei Argumente — einen
python-Interpreter und zeichengenau den eigenen Dienstpfad — und gehört dem
Dienstbenutzer. Kein `pgrep -f`: das träfe auch einen Editor mit geöffneter
`hk_service.py` oder den Einmallauf `hk_service.py --themen` aus dem Reiter
Test. Die gefundenen Dienste bekommen SIGTERM (damit sie noch
`service/online = 0` melden), erst danach SIGKILL, und die Wirkung wird
nachgesehen. Anschließend startet `postupgrade.sh` den Dienst selbst — **bevor**
es die Marke fallen lässt, damit kein Wächterlauf in die Lücke zwischen „Marke
weg" und „Dienst da" gerät. Die Marke entfernt ein `trap … EXIT`, damit sie
auch nach einem Abbruch nicht liegen bleibt.

Gemessen mit einem Wächter im Dauerlauf (alle 0,02 s, während die
Hakenskripte arbeiten): 1.3.11 endete mit **2** Diensten, 1.3.12 mit **einem**.

### Was dabei ausdrücklich nicht geändert wurde

`daemon/daemon` prüft weder `enabled=0` noch einen laufenden Dienst — es ruft
`bin/dienst.sh start`, und dort stehen beide Prüfungen. Gemessen (Fälle A2 bis
A4): bei laufendem Dienst bleibt es bei 1 Prozess, bei `enabled=0` bei 0. Eine
zweite Prüfung an dieser Stelle wäre eine zweite Wahrheit.

## Neu in 1.3.11

- **Retain je Thema statt pauschal.** Bis 1.3.10 ging jedes Thema retained
  hinaus, auch das Lebenszeichen `service/zeitstempel`. Ein Teilnehmer, der
  sich nach einem Ausfall des Dienstes neu verband, bekam einen alten
  Zeitstempel und sah einen toten Dienst als lebendig. Jetzt gilt der
  Hausstandard: Zustände retained, Werte, die von selbst altern
  (`beamer/laufzeit_heute`, `xbox/laufzeit_heute`, `xbox/geheimnis_tage`),
  und das Lebenszeichen nicht. Die Entscheidung steht als Spalte `retain` in
  `bin/hk_themen.json`, aus der Dienst und Oberfläche lesen; der Reiter MQTT
  zeigt sie. Die bisher zurückbehaltenen Werte dieser vier Themen räumt der
  Dienst bei jeder Verbindung zum Broker ab.
- **Prüfstand-Reste aus dem Archiv entfernt.** 1.3.9 und 1.3.10 lieferten
  `data/plugins/heimkino/hk_service.pid`, `zustand.json` und `betrieb.json`
  vom 06.09.2026 mit aus - Reste eines Prüflaufs. Der Installer legte sie
  unter `data/plugins/heimkino/plugins/heimkino/` ab; gelesen wurden sie dort
  nie.

## Neu in 1.3.10

### Die Prüfzeile „Schreibt der Dienst ins Protokoll?“ schlug falschen Alarm

Seit 1.3.5 steht im Reiter *Test* diese Zeile. Fehlte die Protokolldatei oder
war sie leer, meldete sie einen Befund: „der Dienst läuft, protokolliert aber
nicht … Ein Neustart des Dienstes legt sie wieder an.“

Das war falsch. `log/plugins` liegt auf einer Ramdisk, und LoxBerry leert sie
regelmäßig. Der `WatchedFileHandler`, den der Dienst seit 1.3.5 benutzt, legt
die Datei **bei der nächsten Protokollzeile** von selbst wieder an — nicht
sofort. Heimkino schreibt nur bei Ereignissen (Start, Szene, Schaltbefehl,
Verbindungswechsel), und bis dahin kann viel Zeit vergehen. In dieser Zeit
sieht ein richtig arbeitender Dienst von außen genau so aus wie ein kaputter.

Am Gerät gemessen, in beide Richtungen (17.09.2026): mit dem Code dieser
Linie in einem Sandkasten verschwindet die Datei beim Löschen und kommt mit
der nächsten Zeile zurück; ein blanker `FileHandler` im selben Ablauf bleibt
auf der gelöschten Datei stehen. Und am laufenden Dienst selbst: das
Verzeichnis wurde um 01:13 geleert, um 01:25 meldete der Dienst „MQTT
verbunden“ — die Datei war wieder da, und der Deskriptor des Dienstes zeigte
auf ihren Inode. Kein Neustart.

Die Zeile sagt jetzt in diesem Fall, dass gerade keine Datei da ist und warum,
und dass sie von selbst wiederkommt — als **nicht beurteilbar**, nicht als
Befund. Denn gefragt wird aus einem eigenen Prozess, der nur die Datei sieht;
mehr kann er ehrlich nicht sagen.

### Drei Kommentare, die nicht mehr stimmten

- `bin/hk_common.py`: das Startskript leite die Dienstausgabe „ohnehin in
  dieselbe Datei“ — seit 1.3.7 geht sie nach `heimkino_start.log`.
- `bin/hk_common.py`, `log_lage()`: eine „großzügige Schwelle von einem Tag“
  wurde beschrieben, die es im Code nie gab.
- `webfrontend/htmlauth/hk_lib.php`: „Gefragt wird der Dienst“ — gefragt
  wurde immer ein eigener Prozess.

### Zeilenenden

`README.md` und `webfrontend/html/index.php` führten noch CRLF; wie alle
Textdateien einer Linie führen sie jetzt LF. Am Aktionsendpunkt geprüft: die
Antworten sind unverändert und enthalten kein CR.

## Neu in 1.3.6

**Diese Fassung ändert am Verhalten des Plugins nichts.** Sie berichtigt eine
Auslieferung: Das Archiv von 1.3.5 enthielt eine Datei, die dort nicht
hingehört — `log/plugins/heimkino/heimkino.log`, drei Zeilen, entstanden auf
dem Bau-Rechner, weil dort versehentlich der Dienst statt eines Selbsttests
gestartet wurde. Sie ist wirkungslos (der Installateur legt `log/` ohnehin
selbst an und schreibt beim ersten Lauf hinein), aber im Auslieferungsarchiv
hat sie nichts zu suchen.

Gefunden hat sie **das eigene Packwerkzeug**, nicht ein Blick in den Ordner:
es übergeht `log/` beim Packen und zählt danach Archiv gegen Ordner — die
Datei fehlte im Archiv, und der Lauf brach ab. Genau dafür ist die Zählung da.

Der Tag `v1.3.5` bleibt unangetastet; ein veröffentlichter Tag wird nicht
bewegt, weil andere Anlagen ihn schon geholt haben können. Wer 1.3.5 laufen
hat, verpasst nichts außer dieser einen Datei.

## Neu in 1.3.5

### Der Dienst hat sein Protokoll verloren, und niemand konnte es sehen

**Am Gerät gemessen, 06.09.2026** (LoxBerry 4.0.0.15, Raspberry Pi): der
Dienst lief seit sieben Stunden, schrieb seine Zustandsdatei weiter und
meldete brav an MQTT — und im Protokollverzeichnis lag **keine
`heimkino.log`**. Nur eine leere `cron.err`.

Die Ursache liegt in zwei Bauteilen, die zusammenwirken:

- `log/plugins` liegt auf einer **Ramdisk** (gemessen: `/dev/zram0 on
  <LoxBerry-Wurzel>/log/plugins`). Wird sie geleert — durch ein Aufräumskript,
  eine Rotation oder einen Neustart des Dienstes darunter —, ist die Datei
  fort.
- Der bis 1.3.4 benutzte `logging.FileHandler` öffnet die Datei **einmal beim
  Start** und schreibt danach in denselben Inode weiter. Ist der gelöscht,
  landet jede Zeile im Nichts. Es gibt keine Fehlermeldung; es gibt gar
  nichts.

Denselben Inode tauscht `log_kappen()` **selbst** weg (`os.replace`) — der
Fehler war also auch ohne fremdes Aufräumen eingebaut und schlug spätestens
beim ersten Kappen zu.

Seit 1.3.5 baut das Plugin einen `logging.handlers.WatchedFileHandler`. Der
sieht bei jeder Zeile nach, ob Gerätenummer und Inode noch dieselben sind,
und öffnet sonst neu. Er steht in der Standardbibliothek und ist genau für
diesen Fall gebaut.

**Geeicht auf dem Gerät, in beide Richtungen** — auf dem
Windows-Arbeitsplatz lässt sich das gar nicht messen, dort kann eine offene
Datei nicht gelöscht werden (`WinError 32`), und genau deshalb ist es ein
Linux-Fehler:

```
mit FileHandler         Datei nach dem Loeschen weg, zweite Zeile verloren
                        -> genau der Zustand, der am Geraet vorlag
mit WatchedFileHandler  Datei wieder da, zweite Zeile steht drin,
                        auch nach einem Inodetausch geht es weiter
```

### Eine Zeile, damit es nie wieder unsichtbar bleibt

Der Reiter *Test* fragt jetzt **„Schreibt der Dienst ins Protokoll?"** — über
`hk_service.py --protokoll`, also über dieselbe Bibliothek, die schreibt, und
nicht über eine zweite Meinung. Fehlende oder leere Datei bei laufendem
Dienst ist ein Befund. Läuft der Dienst gar nicht, wird nicht geurteilt; dann
steht der Befund schon eine Zeile höher.

### Die drei Selbsttests sagen jetzt, wie viel sie geprüft haben

`hk_sperre.py`, `lg_beamer.py` und `xbox_cloud.py` liefen schon immer durch und
gaben Rückgabewert 0 — aber keiner schrieb die Hausform
`N Faelle geprueft, M Fehlschlaege`. Das Freigabewerkzeug konnte an ihnen
deshalb **nichts** auswerten und meldete „keine auswertbare Ausgabe": ein
Selbsttest, der schweigt, und ein Selbsttest, der besteht, sahen von außen
gleich aus.

Jetzt schließt jeder mit dieser Zeile ab — **in beiden Ausgängen**, damit eine
Zusammenfassung nicht besser aussieht als ihr schlechtester Punkt. Gezählt wird
zur Laufzeit an der Stelle, an der ein Fall auch ausgegeben wird; im Quelltext
steht keine Zahl. Gemessen: **9**, **33** und **24** Fälle, je 0 Fehlschläge.
Beidseitig geeicht — mit je einem absichtlich verdrehten Fall bleibt die
Fallzahl gleich, die Fehlerzahl geht auf 1 und der Rückgabewert auf 1.

### Dieselbe Bauart in anderen Linien

Über den Bestand gezählt: vor dem 06.09.2026 benutzten **fünf** Linien
`logging.FileHandler` und keine einzige den `WatchedFileHandler`. Vier davon
haben einen **Dauerdienst** — APC-UPS NG, BLE-Scanner NG, Heimkino, Ultraschall
Entfernung —, und alle vier sind am selben Tag nachgezogen worden. Nachgezählt
über alle Plugin-Ordner: genau diese vier benutzen jetzt den
`WatchedFileHandler`.

**Eine fünfte Stelle ist offen und soll hier benannt sein, statt zu fehlen:**
Skoda Connect NG stand hier zunächst als nicht betroffen da, mit der
Begründung, ein Cron starte das Programm bei jedem Lauf neu und öffne die Datei
damit jedes Mal frisch. Nachgemessen trifft das nicht zu: der Cron ruft dort nur
`waechter` und `wachzeichen`; der eigentliche Dienst läuft dauerhaft
(`bin/dienst.sh`, `nohup … &`). In diesem Zweig steht ein `RotatingFileHandler`
— der hält ebenfalls einen offenen Deskriptor und öffnet nur bei seiner
**eigenen** Größenrotation neu, nicht wenn die Datei unter ihm verschwindet.
Die Bauart ist dort also dieselbe, nur in anderem Gewand, und noch nicht
behoben.

### Was am Gerät sonst noch gemessen wurde

Drei Punkte, die in dieser Datei bis 1.3.4 als *nicht gemessen*
gekennzeichnet waren, sind es jetzt:

| Punkt | Ergebnis |
|---|---|
| Gerätesperre mit `fcntl` (bisher nur der Windows-Weg über `msvcrt`) | `Unterbau: fcntl`; gegen einen zweiten Prozess: ohne Warten abgewiesen nach 0,00 s, nach kurzer Frist nach 1,00 s, nach langer genommen nach 2,01 s |
| Rechte `0600` der Tokendatei (unter Windows nicht prüfbar) | in Ordnung, dazu „keine Zwischendatei liegengeblieben" und „die gültige Datei blieb unangetastet" |
| Antwortet der Endpunkt am echten Gerät? — der Anlass der ganzen Reihe | Über Apache, in den getrennten Bäumen: `HTTP 403 SELFTEST;OK=0;ERR=TOKEN`. Wortlaut und Code stimmen |

Dazu: `lg_beamer.py --selbsttest` (19 Werte) und `xbox_cloud.py --selbsttest`
laufen auf dem Gerät (ARM64, Debian 13) durch. Von 27 Themen lagen 23
zurückbehalten am Broker — die vier fehlenden sind genau die
Ereignisthemen, die nur bei einem Ereignis hinausgehen. Kein verwaistes
Thema.

### Ein Befund an der Anlage, nicht am Plugin

Der Beamer meldete `beamer/grund = zeitueberschreitung`. Das ist etwas
anderes als `abgewiesen`: ein ausgeschaltetes Gerät mit *Schnellstart+* weist
die Verbindung ab, eine Zeitüberschreitung heißt, dass dort gar nichts
antwortet. Vom LoxBerry aus nachgemessen: der Beamer antwortet weder auf
Ping noch auf ARP, Port 9761 ist zu. Die eingetragene Adresse stimmt — das
Gerät ist schlicht nicht am Netz. Häufigste Ursache und in dieser Datei
beschrieben: **Schnellstart+ ist aus**, dann trennt das Gerät im Standby die
Netzwerkschnittstelle.

## Neu in 1.3.0

Funktionen. 1.2.12 war eine reine Fehlerbehebung; was dort steht, gilt weiter
und ist hier enthalten.

### Der Beamer kann mehr, als das Plugin bisher gefragt hat

Angebunden waren fünf Befehle. Die Vorlage kennt mehr, und drei davon sind für
einen Beamer der eigentliche Gewinn:

| Neu | Wozu |
|---|---|
| **Bild ausblenden** (`beamer-bild-aus` / `beamer-bild-an`) | Pause, Türklingel, Licht an — das Gerät bleibt an. Bisher blieb nur Ausschalten, und das kostet den Anlauf und Lampenlebensdauer. |
| **Bildmodus** (`beamer-bildmodus`) | „Film" = `cinema`, „Xbox an" = `game`. Genau das, was Loxone allein nicht kann. |
| **MAC am Gerät gegenprüfen** (Reiter *Test*) | Bisher merkte niemand, wenn die eingetragene MAC falsch war: Wake-on-LAN verpufft dann lautlos, und in Loxone sieht es aus, als ginge der Beamer nicht an. |

Dazu Lautstärke setzen und lesen, Stummschaltung, Energiesparstufe und
Anwendung starten. Alle Werte werden gegen die Wortliste der Vorlage gehalten
und **abgewiesen**, wenn sie nicht darin stehen — ein Wert, den das Gerät nicht
kennt, käme sonst als unlesbare Antwort zurück statt als Fehler. Die
Schreibweise zählt dabei: der Bildmodus heißt `filmMaker`, nicht `FILMMAKER`.

**Lautstärke und Stummschaltung sind ab Werk abgeschaltet.** Die beiden Befehle
sind an einem LG-*Fernseher* belegt; ob ein Beamer sie kennt, ist hier nicht
gemessen. Wer sie einschaltet, bekommt sie mitgelesen — und ein Fehlschlag
setzt ausdrücklich **nicht** `last_error`, sonst machte eine Bequemlichkeit die
Störungsmeldung unbrauchbar.

### Der Dienst fasst nach

Bis 1.2.12 galt ein Befehl als gelungen, sobald das Gerät „OK" gesagt hatte —
das ist die Annahme der Wirkung, nicht die Wirkung. Jetzt hinterlegt ein
Schaltbefehl einen Auftrag, und der Dienst prüft, ob der erwartete Zustand
wirklich eintritt:

```
beamer/letzte_aktion   beamer-aus gewirkt nach 14 s
                       beamer-aus OHNE WIRKUNG nach 90 s
                       beamer-aus nicht feststellbar nach 90 s
```

Die dritte Zeile ist kein Wortspiel: „nicht feststellbar" heißt, dass der
Beamer gar nicht antwortet. Das als Fehlschlag auszugeben wäre eine Behauptung.

Solange eine Prüfung läuft, fragt der Dienst alle fünf Sekunden statt im
eingestellten Takt — danach wieder wie zuvor. Abschaltbar im Reiter
*Einstellungen*.

### Eine Kino-Szene, die auf echte Bedingungen wartet

Neue Aktionen `kino-an` und `kino-aus`. Der Ablauf:

```
kino-an   Wake-on-LAN → warten, bis der Steuerport WIRKLICH antwortet
          → Eingang → Bildmodus → Xbox wecken
          → warten, bis die Konsole WIRKLICH On meldet
kino-aus  erst die Konsole, dann der Beamer
```

**Das ist der Unterschied zur Nachbildung in Loxone:** dort ließen sich die
Wartebedingungen nur mit Zeitgliedern *raten*. Leere Felder werden
übersprungen.

Ausgeführt wird die Szene im **Dienst**, nicht im Endpunkt — er ist die einzige
Stelle, die den Beamer befragen darf, weil das Gerät nur eine Verbindung zur
Zeit annimmt. Und ein virtueller Ausgang in Loxone hat ein Zeitlimit, das
kürzer ist als der Ablauf. Der Aufruf kehrt deshalb sofort zurück; wo die Szene
steht, sagt `szene/schritt`, wie sie ausging, `szene/ergebnis`.

### Dienst und Einzelbefehl kommen sich nicht mehr in die Quere

Das Gerät nimmt auf Port 9761 **genau eine Verbindung zur Zeit** an. Am Beamer
arbeiteten aber drei voneinander unabhängige Prozesse, und keiner wusste vom
anderen:

| Wer | Wann |
|---|---|
| `hk_service.py` | alle 60 s von selbst |
| `hk_cmd.py` | frisch gestartet, wenn Loxone den Endpunkt ruft oder man im Reiter *Test* klickt |
| `hk_test.php` | beim Klick auf *Beamer erreichbar?* |

Die vorhandene Sperre beantwortete eine andere Frage — ob schon ein *Dienst*
läuft. Über `hk_cmd` sagte sie nichts. Traf beides zusammen, verlor einer von
beiden:

- **Der Befehl verliert.** Der Endpunkt antwortet HTTP 500 — und ein virtueller
  Ausgang in Loxone wertet die Antwort **nicht** aus. Der Beamer bleibt an, und
  niemand erfährt warum.
- **Die Abfrage verliert.** Der Dienst meldet `unbekannt` und setzt
  `last_error` — eine Störungsmeldung für eine Störung, die es nicht gibt.

Neu ist `bin/hk_sperre.py`: eine Dateisperre, die **alle drei** nehmen. Vier
Festlegungen:

1. Sie sitzt an **einer** Stelle — in `LgBeamer.befehl()` und in
   `erreichbarkeit()`. Wer sie um jeden Aufruf von Hand legen müsste, vergisst
   sie beim nächsten Befehl.
2. Sie umschließt den **ganzen Wortwechsel**, nicht nur das Verbinden: das
   Gerät ist erst wieder frei, wenn die Antwort gelesen ist.
3. Im selben Prozess ist sie **wiedereintrittsfähig**. Der Dienst legt sie um
   einen ganzen Abfragedurchgang und ruft darin mehrere Befehle — ohne das
   spränge er sich selbst in die Falle.
4. **Der Befehl gewinnt, die Abfrage weicht.** `hk_cmd` wartet bis zu zehn
   Sekunden; der Dienst nimmt sie ohne Warten und **überspringt** den
   Durchgang, wenn sie besetzt ist.

Der vierte Punkt hat eine Folge, die wichtiger ist als die Sperre selbst: ein
übersprungener Durchgang ist **kein Ausfall**. Die zuletzt gemeldeten Werte
bleiben unverändert stehen; `status` wird nicht auf `unbekannt` gesetzt und
`last_error` nicht gefüllt. Sonst wäre eine stille Falschaussage nur durch eine
laute ersetzt worden.

`hk_test.php` fragt für *Beamer erreichbar?* jetzt über `hk_cmd` statt selbst
eine Verbindung zu öffnen. Und der Reiter *Test* hat eine Zeile **Wirkt die
Gerätesperre?** — ohne Dateisperre im System wird nicht gesperrt, und dann soll
das dastehen statt angenommen zu werden.

**Gemessen, in beide Richtungen.** Gegen eine Attrappe, die jede Verbindung
eine Sekunde hält und mitschreibt, wann sie offen war:

```
ohne Sperre, 2 Prozesse gleichzeitig   1 Ueberlappung   <- der Aufbau sieht den Fehler
mit  Sperre, 2 Prozesse gleichzeitig   0 Ueberlappungen
mit  Sperre, 4 Prozesse gleichzeitig   0 Ueberlappungen
```

Die erste Zeile ist die wichtige: ohne sie wäre nicht belegt, dass der Aufbau
eine Überlappung überhaupt erkennen kann. Dazu `hk_sperre.py --selbsttest`,
der gegen einen zweiten Prozess misst — abgewiesen ohne Warten, abgewiesen nach
kurzer Frist, genommen nach langer.

**Eine Einschränkung, die dazugehört:** auf diesem Rechner lief die Messung
über `msvcrt`, auf dem LoxBerry läuft sie über `fcntl`. Beide gehen durch
dieselbe Stelle, aber **gemessen ist hier nur der Windows-Weg.** Die Zeile im
Reiter *Test* sagt, welcher Unterbau auf der Anlage wirklich trägt.

### Betriebsstunden

`beamer/betriebsstunden` und `beamer/laufzeit_heute`, dasselbe für die Konsole.
Der Dienst fragt ohnehin jede Minute ab, also kostet das nichts.

**Ausdrücklich eine Schätzung.** Gezählt wird die Zeit zwischen zwei Abfragen,
wenn das Gerät bei der zweiten lief; bei einem Takt von 60 s liegt der Fehler
je Schaltvorgang bei bis zu einer Minute. Das Gerät selbst liefert diese Zahl
nicht und wird auch nicht danach gefragt. Ein Zeitsprung oder eine lange Pause
wird nicht mitgezählt.

### Xbox

`xbox/name` — der Name der Konsole kam schon immer mit und wurde weggeworfen.

Neuer Knopf **Antwort der Cloud im Original**: das Plugin liest von der Antwort
nur `powerState` und `name`. Was sonst darin steht, weiß niemand, der es nicht
angesehen hat — und aus einer Vermutung ein MQTT-Thema zu machen wäre die
falsche Reihenfolge. Der Knopf zeigt beide Wege nebeneinander, den direkten und
die Konsolenliste, damit sichtbar ist, welcher gerade trägt.

Und `xbox_cloud.py --selbsttest`: die Anmeldekette ließ sich bisher ohne echtes
Microsoft-Konto überhaupt nicht prüfen. Geprüft wird jetzt, was ohne Gegenstelle
prüfbar **ist** — Kopfzeilen, die Einordnung fremder Antworten (HTML vom Gateway
gegen JSON von der Schnittstelle, XErr-Codes), der Umgang mit der
Rückleitungsadresse, das unteilbare Schreiben der Tokendatei und die
Sitzungskennung.

### Was dabei gemessen wurde

`bin/lg_beamer.py --selbsttest` vergleicht jetzt **neunzehn** Befehle byteweise
mit der Originalfassung statt fünf. Die Prüfwerte sind mit dem npm-Paket
`lgtv-ip-control` 4.4.0 erzeugt, nicht mit diesem Nachbau — und die fünf alten
haben sich dabei zeichengleich reproduziert, was zugleich die Gegenprobe ist,
dass der Erzeuger richtig angesetzt war.

Dazu prüft der Selbsttest die Gegenrichtung: neun unzulässige Werte müssen
abgewiesen werden (`FILMMAKER` statt `filmMaker`, Lautstärke 101, ein Eingang,
den es nicht gibt), ein kleingeschriebener Keycode ebenso, und ohne Keycode
darf nichts unverschlüsselt hinausgehen.

**Nicht gemessen: an einem Gerät.** Diese Fassung ist an Beamer und Konsole
nicht gelaufen. Von den neuen Befehlen ist belegt, dass sie zeichengleich mit
der Vorlage verschlüsselt werden — nicht, dass ein Beamer jeden davon annimmt.

## Änderungen

Die Freigabenotiz zu jeder Fassung steht bei den Releases:
<https://github.com/timanders22/LoxBerry-Plugin-Heimkino/releases>

Der folgende Abschnitt hieß bis 1.3.4 „Änderungen in 1.2.12“ — eine Fassungsnummer
in einer Überschrift wird mit jedem Release falscher. Der Inhalt bleibt, weil
er beschreibt, *warum* das Plugin so gebaut ist; er betrifft die Fassung 1.2.12.

Eine Durchsicht Zeile für Zeile, alle Befunde behoben. Die wichtigsten:

**Ein Netzfehler sah aus wie „Beamer ist aus".** Der Vorabtest auf
Erreichbarkeit fing jeden Betriebssystemfehler ab und lieferte nur wahr oder
falsch. Damit landeten eine falsche IP, ein unauflösbarer Name, eine
schweigende Firewall und „das Gerät ist aus" auf demselben Wert — der Dienst
meldete daraufhin `beamer/status=aus`, `beamer/an=0` und einen **leeren**
`last_error`. In Loxone sah ein Defekt damit genau aus wie der Normalzustand.
Die Unterscheidung gab es sogar schon in `lg_beamer._verbindungsfehler()`; sie
wurde nur nie erreicht, weil der Vorabtest sie abschnitt. Neu ist das Thema
`beamer/grund` mit `ok`, `aus`, `abgewiesen`, `kein_weg`,
`zeitueberschreitung`, `name_unbekannt` oder `keine_adresse`.

**`service/online` blieb nach einem harten Ausfall auf 1 stehen.** Der Wert
wurde nur beim *geordneten* Ende auf 0 gesetzt. Bei SIGKILL, Speichermangel
oder Stromausfall blieb die zurückbehaltene 1 dauerhaft stehen, und virtuelle
Eingänge behalten ohnehin ihren letzten Wert: ein toter Dienst war in Loxone
nicht von einem laufenden zu unterscheiden. Jetzt trägt die MQTT-Verbindung
einen **letzten Willen**; der Broker setzt den Wert selbst. Dazu kommt
`service/zeitstempel` — die Unix-Zeit der letzten Abfrage, damit Loxone einen
stehengebliebenen Dienst selbst erkennen kann.

**Es gab keinen Wächter.** Der Dienst wurde ausschließlich beim Systemstart
angeworfen. Starb er an einer unbehandelten Ausnahme, lief er bis zum nächsten
Neustart des Rechners nicht wieder an. Neu sind `bin/dienst.sh`
(start/stop/restart/status/waechter) und `cron/cron.01min`. Der Wächter tut
nichts, wenn das Plugin abgeschaltet ist oder der Dienst bewusst angehalten
wurde.

**Die Zweitschriften mit allen Geheimnissen überlebten die Deinstallation.**
`preupgrade.sh` legt Keycode, Aktionstoken, Anwendungskennung,
Clientgeheimnis und die Azure-Refresh-Token eine Ebene **über** dem Ordner ab,
den die Deinstallation entfernt. Beide Dateien blieben dort im Klartext liegen
— und die Selbstheilung in `postinstall.sh` holt sie von selbst zurück: eine
„saubere" Neuinstallation brachte das alte Aktionstoken wieder mit. Dazu lag
das Skript unter `uninstall` statt unter `uninstall/uninstall`, wie es alle
übrigen Linien führen.

**Der Autorisierungscode ging über die Kommandozeile.** Argumente stehen in
`/proc/<pid>/cmdline` und sind für jeden lokalen Benutzer lesbar; zusammen mit
dem Clientgeheimnis lässt sich daraus ein Erneuerungstoken lösen. Er geht
jetzt über eine Datei mit Rechten 0600, die nach dem Lesen gelöscht wird.

**Ein abgelaufenes Erneuerungstoken wurde nie erkannt.** `invalid_grant` fiel
in den allgemeinen Fehlerzweig, das tote Token blieb stehen, und
`xbox/angemeldet` meldete dauerhaft 1, während jeder Befehl scheiterte. Jetzt
wird die Anmeldung verworfen und der Grund genannt.

**Formulare tragen ein Merkmal gegen fremde Absender.** Der angemeldete
Bereich schützt gegen den unangemeldeten Aufruf, nicht dagegen, dass der
Browser eines angemeldeten Bedieners ein Formular abschickt, das auf einer
fremden Seite steht. Ohne dieses Merkmal ließ sich von außen „Neues Token
erzeugen" auslösen — danach beantwortet der Endpunkt jeden virtuellen Ausgang
mit 403, und ein virtueller Ausgang wertet die Antwort nicht aus: der Ausfall
bliebe still.

**Der Selbsttest hielt seinen festgelegten Wortlaut nicht ein.** Bei falschem
Token kam „Token falsch." statt `SELFTEST;OK=0;ERR=TOKEN`, ohne eingerichtetes
Token ein ganzer Ratschlag statt `SELFTEST;OK=0;ERR=KEIN_TOKEN_EINGERICHTET`.
Eine maschinelle Prüfung bekam gerade im Fehlerfall nichts Verwertbares. Dazu
schlug `?selftest=0` ebenfalls an, und bei abgeschaltetem Plugin ließ sich das
Token gar nicht mehr prüfen — also genau die Frage, für die der Selbsttest da
ist.

**Ein eingefügtes Zeichen konnte ein Feld löschen, ohne dass es auffiel.** Die
Eingabesäuberung lief mit `/u`; bei ungültigem UTF-8 gibt `preg_replace` dann
`NULL` zurück, und die Seite meldete „gespeichert", während IP, MAC, Keycode
oder Geräteidentität leer waren. Und der Themenpräfix wurde hart gefiltert:
aus `wohnzimmer kino#1` wurde wortlos `wohnzimmerkino1`, was in einem Zug alle
MQTT-Themen, das einzutragende Abo und alle Titel der virtuellen Eingänge
ändert. Beides wird jetzt **abgewiesen und gemeldet**; alle übrigen Felder
werden trotzdem gespeichert. *(Berichtigt: seit dem Verbesserungsbau vom
30.09.2026 wird bei einer Beanstandung **nichts** gespeichert, auch die übrigen
Felder nicht; die eingetippten Werte stehen wieder im Formular, das beanstandete
Feld ist rot umrandet.)*

**Der Keycode wird nicht mehr stillschweigend großgeschrieben.** Aus genau
diesen acht Zeichen leitet PBKDF2 den Schlüssel ab — eine Umschrift wäre eine
Umschrift des Schlüssels. Die Vorlage prüft `[A-Z0-9]{8}` und wandelt
ebenfalls nichts. Ein bereits gespeicherter kleingeschriebener Eintrag wird
**einmalig und mit Protokolleintrag** nachgezogen; wirksam war auch bisher die
große Fassung.

**Zwei Wahrheiten zusammengeführt.** Vorgabewerte und MQTT-Themen standen
zweimal — je einmal in Python und einmal in PHP. Sie stehen jetzt in
`bin/hk_vorgaben.json` und `bin/hk_themen.json`, die beide Seiten lesen. Der
Reiter *Test* hält sie gegeneinander und fragt den Dienst dabei über
`hk_service.py --themen` und `--vorgaben`, nicht die Datei.

**Textthemen standen in der Loxone-Vorlage.** `last_error`, `beamer/status`,
`beamer/app`, `xbox/status` und das Ablaufdatum landeten mit `Analog="true"`
und Zahlengrenzen in der Importdatei; das nachgebaute Format ist nur für
Zahlenwerte belegt. Sie bleiben jetzt draußen und stehen stattdessen in der
Tabelle. Dazu tragen die Einträge realistische Grenzen statt ±2147483647 und
eine Einheit; `xbox/geheimnis_tage` bekommt ein negatives `MinVal`, sonst
stünde bei „abgelaufen" eine 0 in der Visualisierung — und 0 heißt dort
„heute".

**Doppelt maskierte Umlaute.** Zeichenketten mit HTML-Entitäten liefen noch
einmal durch die Maskierfunktion — auf dem Bildschirm stand wörtlich
`l&auml;uft`, und dasselbe im `Comment` **jedes** virtuellen Eingangs der
erzeugten Loxone-Vorlage.

**Die Oberfläche ist zweisprachig.** Bis 1.2.11 waren rund 300 Stellen fest
deutsch eingetragen, `hk_test.php` vollständig. Alle Texte stehen jetzt in
`templates/lang/language_de.ini` und `language_en.ini`.

**Der Reiter MQTT hat jetzt Eingabefelder** (Haken und Themenpräfix, mit
eigenem Formular und eigenem Speicher-Handler), der Reiter *Einstellungen*
Knöpfe für Start, Neustart und Anhalten, und der Reiter *Test* eine stehende
Selbstprüfung mit Häkchen — darunter ein **echter Aufruf des eigenen
Endpunkts** auf 127.0.0.1. Ausgerechnet dieses Plugin war der Anlass für diese
Regel: bis 1.2.10 antwortete der Endpunkt immer mit einem leeren HTTP 500.

**Der Satz „Ohne diesen Eintrag kommt am Miniserver nichts an" gilt nur für
Gateway-Fassung 1.** Er stand bisher unbedingt da. Unter Fassung 2 sind die
Eingabefelder auf der Abonnement-Seite abgeschaltet — der Satz schickte jeden
V2-Anwender zu einem Feld, das es nicht mehr gibt. Ist die Fassung nicht
lesbar, stehen beide Sätze da.

**Und eine Behauptung, die nicht stimmte:** der Reiter MQTT verwies auf einen
UDP-Ausweichweg im Reiter *Einbindung in Loxone*. Einen solchen Weg gibt es in
diesem Plugin nicht und hat es nie gegeben. Der Satz ist weg.

**Weiteres.** Die Protokolldatei wird gekappt (sie liegt auf einer Ramdisk);
`xbox_auth.json` wird unteilbar geschrieben, mit Rechten 0600 schon beim
Anlegen und mit `fsync`; die Einfachlauf-Sperre hält eine echte Dateisperre
(`flock`) statt einer Prüfung mit einer Lücke dazwischen; Netzfehler zur
Xbox-Cloud werden übersetzt statt roh weitergereicht; ein fehlender Keycode
führt nicht mehr zu unverschlüsselt gesendeten Befehlen, sondern zu einer
Meldung; die Sitzungskennung wird gespeichert statt bei jedem Aufruf neu
gewürfelt; die angezeigte und die in die Vorlage geschriebene Adresse kommen
aus einer Quelle; die Vorlagendateien heißen jetzt `VI_Heimkino.xml` und
`VQ_Heimkino.xml`.

### Nicht behoben

Der Abfragedienst und ein Befehl aus dem Aktionsendpunkt öffnen **weiterhin
unabhängig voneinander** eine Verbindung zum Beamer. Das Gerät nimmt nur eine
zur Zeit an; treffen beide zusammen, wird eine davon abgewiesen. Aufgefallen
ist das bei der Durchsicht, nicht im Betrieb — eine gemeinsame Sperre über
beide Prozesse ist ein Eingriff in den Ablauf und gehört in eine eigene
Fassung, nicht in eine Fehlerbehebung.

> **Erledigt mit 1.3.0**, siehe oben unter *Dienst und Einzelbefehl kommen
> sich nicht mehr in die Quere*.

### Wie geprüft wurde

Ohne Gerät, gegen die SDK-Attrappe des Arbeitsordners, unter **PHP 7.4.33 und
8.4.24**: jeder Reiter einzeln gerendert (und einer mit erfundenem Namen —
dann muss *Einstellungen* offen sein), das Formular unverändert abgesendet,
der Aktionsendpunkt in neun Richtungen gefahren (Selbsttest richtig, falsch,
ohne eingerichtetes Token, `selftest=0`, ohne Token, falsches Token,
unbekannte Aktion, eingeschleuster Shell-Befehl im Wert, Token als Feld), und
das Formularmerkmal in drei Richtungen — ohne, mit falschem und mit richtigem,
jedes Mal mit der Gegenprobe am gespeicherten Wert. `lg_beamer.py
--selbsttest` vergleicht weiterhin Schlüsselableitung und fünf verschlüsselte
Befehle byteweise mit Werten der Originalfassung.

**Nicht geprüft: an einem echten Gerät.** Diese Fassung ist an Beamer und
Konsole noch nicht gelaufen.

## Änderungen in 1.2.11

**Token pruefbar, ohne etwas auszuloesen.** Neuer Aufruf
`?selftest=1&token=…` — antwortet `SELFTEST;OK=1;TOKEN=OK` beziehungsweise
HTTP 403 mit `SELFTEST;OK=0;ERR=TOKEN`. Es wird dabei nichts geschaltet und
nichts angefahren. Hausstandard fuer alle Aktionsendpunkte.

**Der Aktionsendpunkt lief immer in einen leeren HTTP 500.** `html/index.php`
band die Bibliothek mit `__DIR__ . '/../htmlauth/hk_lib.php'` ein. Das stimmt
im ausgepackten Archiv, wo `html/` und `htmlauth/` nebeneinanderliegen — auf
einem installierten LoxBerry aber nicht: dort werden beide in **getrennte
Bäume** gelegt (`webfrontend/html/plugins/<ordner>/` und
`webfrontend/htmlauth/plugins/<ordner>/`). Der Pfad zeigte ins Leere, PHP brach
mit einem schweren Fehler ab, und der Miniserver bekam eine leere Antwort ohne
jeden Hinweis.

Damit haben die beiden Loxone-Ausgänge **Beamer aus** und **Xbox wecken** seit
jeher nichts bewirkt. Aufgefallen ist es am 15.08.2026 bei einer Prüfung des
Endpunkts mit gültigem und mit falschem Token — beide Male HTTP 500, obwohl bei
falschem Token 403 hätte kommen müssen.

Der Endpunkt sucht die Bibliothek jetzt an den drei möglichen Stellen, wie es
das Intercom-Plugin aus demselben Grund seit längerem tut, und sagt im
Fehlerfall, **welche Datei wo fehlt**, statt mit einem leeren 500 zu enden.

## Warum die Xbox über die Cloud und nicht über das Netz vor Ort

Xbox-One-Konsolen ließen sich mit einem unauthentifizierten Weckpaket auf
UDP 5050 einschalten. Neuere Firmwarestände tun das nicht mehr. Nachgemessen an
einer Series X mit Firmware 10.0.26100:

| geprüft | Ergebnis |
|---|---|
| Paketinhalt | 25 Byte, am sendenden Gerät mitgeschnitten, byteweise korrekt |
| Zieladresse | per ARP gegen die MAC bestätigt |
| Erreichbarkeit im Ruhezustand | Ping antwortet |
| Energieoption | Ruhezustand aktiv |
| Remote-Features | eingeschaltet |
| Gerätekennung | die von der Konsole selbst angezeigte |
| fünffacher Versand | wirkungslos |

Dieselbe Konsole weckt die Xbox-App ohne Weiteres — und die geht über die
Cloud. Deshalb geht dieses Plugin denselben Weg.

**Nicht verschwiegen:** damit hängt das Wecken der Konsole an einer
Internetverbindung und an einer eigenen App-Registrierung bei Microsoft. Das
ist unschön, aber es ist der einzige Weg, der auf aktueller Firmware trägt —
am Gerät bestätigt, siehe *Am Gerät erprobt*.
Wer die Konsole ohnehin mit dem Controller weckt, braucht den Xbox-Teil nicht
und kann ihn abgeschaltet lassen.

Ein Hinweis für Leser, die auf Anleitungen mit `pip3 install openxbox` stoßen:
das Paket gibt es nicht. Die echte Bibliothek heißt `xbox-smartglass-core`, und
ihr `Console.power_on()` schickt **genau dasselbe UDP-Paket** — auf einer
aktuellen Konsole ändert sie also nichts.

## Herkunft

- Die Verschlüsselung der LG-IP-Steuerung ist ein Nachbau von
  [WesSouza/lgtv-ip-control](https://github.com/WesSouza/lgtv-ip-control) (MIT).
  Die Vorlage ist JavaScript; hier steht dieselbe Rechnung in Python.
  **Die Übereinstimmung ist nachgemessen:** `bin/lg_beamer.py --selbsttest`
  vergleicht Schlüsselableitung und **neunzehn** verschlüsselte Befehle mit
  Werten, die die Originalfassung (npm-Paket `lgtv-ip-control` 4.4.0) unter
  Node erzeugt hat — byteweise. Zusätzlich wurde gegen eine
  Attrappe geprüft, die die Originalfassung als Gegenstelle benutzt — und
  seit dem 30.07.2026 gegen ein echtes Gerät.
- Die Anmeldekette zu Xbox Live folgt
  [OpenXbox/xbox-webapi-python](https://github.com/OpenXbox/xbox-webapi-python) (MIT).

## Einrichtung

### Einstellungen am LG-Beamer

#### Das versteckte Menü — der Zugang, den man kennen muss

Mit der Fernbedienung *Alle Einstellungen → Allgemein → **Netzwerk*** ansteuern,
sodass *Netzwerk* markiert ist — und **nicht öffnen, nichts anklicken**. Dann
zügig die Ziffern **8 2 8 8 8** tippen. Es klappt ein Menü auf, das im normalen
Betrieb nicht sichtbar ist.

Klappt es nicht, liegt es fast immer an einem von zwei Dingen: zu langsam
getippt, oder man war schon eine Ebene tiefer. Einmal ganz aus dem Menü heraus
und neu ansteuern. Bei älteren Geräten heißt der Punkt *Netzwerkverbindung*
statt *Netzwerk*.

#### Die vier Einstellungen, ohne die das Plugin wirkungslos bleibt

| Einstellung | Wo | Warum |
|---|---|---|
| **Netzwerk-IP-Steuerung** ein, **Keycode erzeugen** (8 Zeichen) | verstecktes Menü (82888) | Ohne Keycode nimmt das Gerät keinen Befehl an. Ein neuer Keycode macht den alten ungültig. |
| **Schnellstart+** ein | *Allgemein → Geräte → Zusätzliche Einstellungen* | Ohne Schnellstart+ trennt das Gerät im Standby die Netzwerkschnittstelle. Dann antwortet Port 9761 nicht mehr — und Wake-on-LAN kommt gar nicht erst an. |
| **LAN statt WLAN** | *Netzwerk* | Kabel ist im Standby zuverlässiger. |
| **Feste IP** | Fritz!Box | Wandert die Adresse, schlägt alles fehl, ohne dass die Ursache sichtbar würde. |

Danach IP, MAC und Keycode im Reiter *Einstellungen* eintragen und im Reiter
*Test* → *Beamer-Verbindung prüfen* und *Beamer: IP-Steuerung* prüfen.

#### Zwei Automatiken, die Störungen vortäuschen

Unter *Allgemein → System → Zusätzliche Einstellungen*: die
**Ausschaltautomatik** schaltet nach vier Stunden ohne Bedienung ab, dazu der
**Bildschirmschoner**. Wer sich fragt, warum der Beamer „von selbst" ausgeht,
findet die Antwort meist hier und nicht in Loxone.

### Einstellungen an der Xbox

| Einstellung | Wo | Warum |
|---|---|---|
| **Energiesparmodus: Ruhezustand** | *Profil & System → Einstellungen → Allgemein → Energiesparmodus* | Steht dort *Energiesparen*, ist die Konsole im Aus wirklich aus und durch nichts zu wecken — auch nicht über die Cloud. |
| **Remote-Features aktivieren** | *Geräte & Verbindungen → Remote-Features* | Derselbe Schalter, den die Xbox-App braucht. |
| **HDMI-CEC** ein, *Konsole schaltet andere Geräte aus* | *Allgemein → TV- & A/V-Energieoptionen → HDMI-CEC* | Fürs Ausschalten des Verstärkers. Zum **Wecken** taugt CEC nicht, siehe unten. |
| **Feste IP**, möglichst LAN | Fritz!Box | Im Ruhezustand verlängert WLAN die Weckzeit merklich. |

Die **XBOX-Netzwerk-Geräteidentität** steht unter *System → Konsoleninfo* —
16 Zeichen. Nicht die *Konsolen-ID*, nicht die *Globale Geräte-ID*, nicht die
*Seriennummer*, die auf derselben Seite daneben stehen.

### Was HDMI-CEC bei der Xbox kann — und was nicht

Unter *Allgemein → TV- & A/V-Energieoptionen → HDMI-CEC* kennt die Konsole genau
diese Richtungen:

- Konsole schaltet andere Geräte **ein**
- Konsole schaltet andere Geräte **aus**
- Andere Geräte können die Konsole **deaktivieren**

Eine Zeile *andere Geräte können die Konsole einschalten* gibt es nicht. Von
außen nimmt die Konsole über CEC nur den Ausschaltbefehl an.

**Damit kann CEC die Xbox ausschalten, aber nicht wecken** — unabhängig von
Kabel und Verstärker. Zwei praktische Folgen:

- `xbox-aus` aus diesem Plugin ist oft überflüssig: schaltet der Verstärker ab,
  geht die Konsole über CEC mit.
- Für das **Wecken** bleiben der Controller oder der Cloud-Weg. Wer die Konsole
  ohnehin mit dem Controller weckt — ein Griff, den man beim Spielen macht —
  braucht den Xbox-Teil dieses Plugins nicht und lässt ihn abgeschaltet.

### Xbox über die Cloud

**Voraussetzung, an der die meisten scheitern: die Registrierung braucht ein
Verzeichnis (Mandant).** Ein persönliches Microsoft-Konto hat keines. Unter
*App-Registrierungen* erscheint dann der Hinweis „diesem Konto zugeordnet, jedoch
in keinem Verzeichnis enthalten", und *Neue Registrierung* öffnet kein Formular,
sondern ein Fenster mit einem einzigen Knopf: *Abbrechen*. Am Bildschirm
nachgesehen, nicht vermutet.

Ein Verzeichnis bekommt man über eine **Azure-Registrierung** (kostenloses Konto,
verlangt Zahlungsdaten zur Identitätsprüfung) oder das
**M365-Entwicklerprogramm** (kostenlos, Zugang eingeschränkt).

> **Nach der Azure-Registrierung abmelden und neu anmelden.** Die Portalsitzung
> trägt die Verzeichniszugehörigkeit in sich; eine Sitzung von vor der
> Registrierung kennt das neue Verzeichnis nicht. Symptome: das Portal meldet
> `AADSTS16000 … does not exist in tenant 'Microsoft Services'`, unter
> *Portaleinstellungen → Verzeichnisse + Abonnements* steht „Keine Verzeichnisse
> gefunden", und *Abonnements* ist leer. Das sieht nach einer fehlgeschlagenen
> Registrierung aus, ist aber oft nur die veraltete Sitzung.

0. **Prüfen, ob das Verzeichnis da ist.** Oben rechts auf den Kontonamen →
   *Verzeichnis wechseln*. Unter *Alle Verzeichnisse* muss eines aufgelistet und
   ausgewählt sein. Steht dort „Keine Verzeichnisse gefunden", ist alles Weitere
   zwecklos.
1. **Anwendung registrieren.** *App-Registrierungen → Neue Registrierung*:
   - **Name:** frei, z. B. `LoxBerry Heimkino`
   - **Kontotypen:** **Nur persönliche Microsoft-Konten** — die Konsole hängt an
     einem persönlichen Konto. Das Verzeichnis wird nur gebraucht, um die
     Anwendung anlegen zu dürfen.
   - **Umleitungs-URI:** Typ **Web**, Adresse genau
     `http://localhost/auth/callback`
2. **Anwendungs-ID (Client)** von der Übersichtsseite abschreiben. Kein
   Geheimnis. Nicht mit der Verzeichnis-ID oder der Objekt-ID verwechseln, die
   dort daneben stehen.
3. **Geheimnis erzeugen.** *Zertifikate & Geheimnisse → Geheime
   Clientschlüssel → Neuer geheimer Clientschlüssel*. Die Tabelle zeigt danach
   vier Spalten: *Beschreibung*, *Ablaufdatum*, **Wert** und *Geheime ID*.

   > **Gebraucht wird die Spalte „Wert".** Die Spalte **„Geheime ID" ist es
   > nicht** — sie sieht aus wie eine Kennung und wird deshalb regelmäßig
   > verwechselt. Und „Wert" ist **nur dieses eine Mal** sichtbar: wer die Seite
   > verlässt, sieht sie nie wieder und muss ein neues Geheimnis anlegen.

4. Kennung und Geheimnis im Reiter *Einstellungen* hinterlegen.

   > **Der geheime Clientschlüssel hält höchstens 24 Monate.** Azure vergibt
   > keine längere Frist — auch nicht mit eigenem Datum. Läuft er ab, antwortet
   > Microsoft mit `invalid_client` und die Konsole lässt sich nicht mehr aus
   > Loxone wecken. Das passiert zwei Jahre nach der Einrichtung, wenn niemand
   > mehr daran denkt.
   >
   > Deshalb steht in den Einstellungen das Feld **Clientgeheimnis gültig bis**.
   > Beim Speichern eines neuen Geheimnisses trägt das Plugin von sich aus
   > 24 Monate ein; wer in Azure kürzer gewählt hat, korrigiert das Datum. Das
   > Plugin zeigt die Restlaufzeit im Reiter *Test*, schreibt ab 60 Tagen eine
   > Warnung ins Protokoll und meldet Datum und Resttage per MQTT — damit Loxone
   > rechtzeitig eine Nachricht schicken kann, statt dass es beim nächsten
   > Filmabend auffällt.
   >
   > **Erneuern:** in Azure unter *Zertifikate & Geheimnisse* ein neues
   > Geheimnis anlegen, die Spalte *Wert* eintragen, die Anmeldung wiederholen,
   > das alte Geheimnis löschen. Anwendungskennung und Geräteidentität bleiben
   > unverändert.
5. *Anmeldeseite öffnen*, mit dem Microsoft-Konto anmelden, an dem die Konsole
   hängt. Der Browser landet auf einer Seite, die nicht lädt — das ist richtig.
   Die Adresszeile enthält `?code=…`; die ganze Adresse zurück in das Feld.
6. Reiter *Test* → *Konsolen suchen*. Die Kennung der gewünschten Konsole in
   die Einstellungen eintragen.

**Die XBOX-Netzwerk-Geräteidentität steht nicht in Azure.** Azure kennt nur die
Anwendung, nicht die Konsole. Zwei Quellen: *Test → Konsolen suchen* holt die
Liste aller Konsolen des Kontos samt Identität, oder man liest sie an der
Konsole ab (*System → Konsoleninfo*, siehe oben). In das Feld gehört die
**Geräteidentität**, nicht der **Name** der Konsole.

### Wenn ein Aufruf mit „403 Forbidden" und einer HTML-Seite antwortet

Vor der Schnittstelle `xccs.xboxlive.com` sitzt ein Azure Application Gateway.
Es weist Anfragen ohne brauchbare Kopfzeilen ab — und zwar mit einer
**HTML-Seite**, nicht mit einer Fehlermeldung der Schnittstelle. Der
Unterscheidungspunkt: kommt HTML zurück, hat das Gateway geantwortet; kommt JSON
zurück, die Schnittstelle.

Insbesondere genügt die Vorgabe von `python-requests` als `User-Agent` nicht.
Dieses Plugin setzt deshalb `User-Agent`, `Accept`, `Accept-Language` und
`Accept-Encoding` an **jeder** Anfrage — auch an denen zur Anmeldung.

**Wichtig zum Verständnis:** Ein solcher 403 heißt nicht, dass die Anmeldung
schiefging. Sie war bereits erfolgreich, sonst wäre der Aufruf nie so weit
gekommen.

## Einbindung in Loxone

Die Bausteine der vier Baustein-Listen aus dem Reiter *Einbindung in Loxone* stehen fertig verbunden auf
den Seiten „Heimkino“, „Heimkino Steuerung“, „Heimkino Geräte“ und „Heimkino Bild und Ton“ im
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt),
einer gemeinsamen Projektdatei mit allen Plugin-Seiten und Vorlagen.

### Zustand lesen — MQTT

Alle Themen liegen unter dem eingestellten Präfix (Vorgabe `heimkino`).
**Zustände sind retained.** Ohne Retain gehen nur die Themen hinaus, die in
`bin/hk_themen.json` `"retain": false` tragen: das Lebenszeichen
`service/zeitstempel`, die Werte, die von selbst altern (`beamer/laufzeit_heute`,
`xbox/laufzeit_heute`, `xbox/geheimnis_tage`), und alles, was der Dienst über
sich selbst sagt – der letzte Fehler `last_error`, Erreichbarkeit und Anmeldung
(`beamer/erreichbar`, `beamer/grund`, `xbox/erreichbar`, `xbox/angemeldet`),
die Ergebnisse der Befehle (`beamer/letzte_aktion`, `xbox/letzte_aktion`) und
der Ablauf der Szene (`szene/laeuft`, `szene/schritt`, `szene/ergebnis`). Ein
alter Wert sähe sonst frisch aus. Die Spalte *retained* im Reiter MQTT zeigt es
je Thema.

| Thema | Art | Bedeutung |
|---|---|---|
| `service/online` | digital | 1 = der Dienst läuft. Wird beim Verbindungsabbruch vom Broker selbst auf 0 gesetzt (Last Will). |
| `service/zeitstempel` | analog | Unix-Zeit der letzten Abfrage. Für Loxone 1230768000 abziehen. Bleibt der Wert stehen, arbeitet der Dienst nicht mehr. |
| `last_error` | Text | letzte Fehlermeldung mit vorangestellter Quelle, sonst ein Bindestrich |
| `beamer/aktiv` | digital | 1 = der Beamer ist in den Einstellungen eingeschaltet |
| `beamer/erreichbar` | digital | 1 = der Beamer antwortet auf seinem Steuerport |
| `beamer/grund` | Text | warum der Beamer nicht antwortet: ok, aus, abgewiesen, kein_weg, zeitueberschreitung, name_unbekannt, keine_adresse, besetzt, fehler |
| `beamer/status` | Text | an oder aus. Bleibt bei einem Ausfall stehen - dann gilt beamer/erreichbar = 0. Antwortet der Beamer 10 Minuten nicht, gilt er als aus, auch bei einem Netzausfall. - = Beamer in den Einstellungen abgeschaltet. |
| `beamer/an` | digital | 1 = der Beamer läuft. Bleibt bei einem Ausfall stehen - nur zusammen mit beamer/erreichbar = 1 gültig. Antwortet der Beamer 10 Minuten nicht: 0, auch bei einem Netzausfall. Beamer abgeschaltet: 0 (das zeigt beamer/aktiv = 0). |
| `beamer/app` | Text | laufende Quelle, zum Beispiel hdmi1. Bleibt bei einem Ausfall stehen. - = keine Quelle oder Beamer abgeschaltet. |
| `beamer/lautstaerke` | analog | Lautstärke 0 bis 100; -1 = nicht gelesen (Beamer aus, Zusatzwerte aus oder Befehl unbekannt) oder Beamer abgeschaltet. |
| `beamer/stumm` | analog | 1 = stumm, 0 = nicht stumm, -1 = nicht gelesen oder Beamer abgeschaltet |
| `beamer/betriebsstunden` | analog | geschätzte Betriebsstunden seit dem ersten Lauf dieser Fassung. Aus dem Abfragetakt hochgerechnet, keine Angabe des Geräts. -1 = Beamer abgeschaltet. |
| `beamer/laufzeit_heute` | analog | geschätzte Laufzeit des heutigen Tages in Minuten |
| `beamer/letzte_aktion` | Text | Ergebnis des letzten Schaltbefehls am Beamer, zum Beispiel beamer-aus gewirkt nach 14 s |
| `xbox/aktiv` | digital | 1 = die Xbox ist in den Einstellungen eingeschaltet |
| `xbox/status` | Text | Zustandstext der Cloud, zum Beispiel On oder ConnectedStandby. Bleibt bei einem Ausfall stehen - dann gilt xbox/erreichbar = 0. - = Xbox abgeschaltet. |
| `xbox/an` | digital | 1 = die Konsole läuft. Bleibt bei einem Ausfall stehen - nur zusammen mit xbox/erreichbar = 1 gültig. Xbox abgeschaltet: 0 (das zeigt xbox/aktiv = 0). |
| `xbox/name` | Text | Name der Konsole, wie ihn das Microsoft-Konto führt; - = nicht geliefert oder Xbox abgeschaltet |
| `xbox/angemeldet` | digital | 1 = die Anmeldung bei Microsoft trägt noch |
| `xbox/betriebsstunden` | analog | geschätzte Betriebsstunden der Konsole seit dem ersten Lauf dieser Fassung; -1 = Xbox abgeschaltet |
| `xbox/laufzeit_heute` | analog | geschätzte Laufzeit der Konsole am heutigen Tag in Minuten |
| `xbox/letzte_aktion` | Text | Ergebnis des letzten Schaltbefehls an der Konsole |
| `xbox/geheimnis_ablauf` | Text | Ablaufdatum des Clientgeheimnisses, JJJJ-MM-TT; - = kein Datum eingetragen oder Xbox abgeschaltet |
| `xbox/geheimnis_tage` | analog | Tage bis zum Ablauf des Clientgeheimnisses; negativ = abgelaufen; 9999 = kein Datum eingetragen (siehe xbox/geheimnis_datum_bekannt) |
| `szene/laeuft` | digital | 1 = eine Kino-Szene läuft gerade ab |
| `szene/schritt` | Text | der Schritt, bei dem die Szene gerade steht |
| `szene/ergebnis` | Text | Ergebnis der zuletzt gelaufenen Szene samt Dauer |
| `xbox/erreichbar` | digital | 1 = die letzte Abfrage bei der Xbox-Cloud ist gelungen; 0 = Ausfall, nicht angemeldet oder keine Geräteidentität. Die Xbox-Zustände gelten nur mit 1. |
| `xbox/geheimnis_datum_bekannt` | digital | 1 = ein Ablaufdatum des Clientgeheimnisses ist eingetragen, 0 = keines (dann steht xbox/geheimnis_tage auf 9999). Xbox abgeschaltet: 0 (das zeigt xbox/aktiv = 0). |

Der Reiter *Einbindung in Loxone* liefert eine Vorlage für die virtuellen
Eingänge zum Einlesen in Loxone Config. **Die Textthemen bleiben in der
Vorlage außen vor** — das nachgebaute Dateiformat ist nur für Zahlenwerte
belegt. Sie stehen in der Tabelle oben und werden bei Bedarf von Hand
angelegt.

Die Themenliste steht nur an **einer** Stelle: `bin/hk_themen.json`. Der
Dienst sendet daraus, die Oberfläche zeigt die Tabelle daraus, und die
Loxone-Vorlage entsteht daraus. Diese Tabelle hier ist daraus erzeugt.

### Schalten — virtuelle Ausgänge

Der Miniserver ruft eine Adresse im unangemeldeten Bereich auf. Damit das nicht
jedes Gerät im Netz kann, steckt in jeder Adresse ein **Aktionstoken**, das beim
ersten Speichern erzeugt wird. Der Reiter *Einbindung in Loxone* zeigt die
fertigen Adressen.

```
Adresse des Ausgangs:  http://<loxberry>
Befehl bei EIN:        /plugins/heimkino/index.php?token=<TOKEN>&aktion=beamer-aus
```

Erlaubte Aktionen ohne Wert: `beamer-aus`, `beamer-wol`, `beamer-bild-aus`,
`beamer-bild-an`, `beamer-stumm-an`, `beamer-stumm-aus`, `xbox-an`, `xbox-aus`,
`kino-an`, `kino-aus`.

Mit `&wert=…`: `beamer-taste`, `beamer-eingang`, `beamer-lautstaerke`,
`beamer-bildmodus`, `beamer-energie`, `beamer-app`.

Lautstärke setzen, die Eingänge HDMI 1 bis 4 und die sieben Bildmodi gibt es seit 1.3.26 als fertige
Vorlage „Heimkino Bild und Ton (LoxBerry-Plugin)“ (Knopf *Vorlage Bild und Ton erzeugen*). Die
Befehlstitel beider Ausgangsvorlagen stehen fest auf Deutsch.

Alles andere wird abgewiesen; der Wert darf nur Buchstaben, Ziffern und
Unterstrich enthalten. **Groß- und Kleinschreibung bleibt dabei erhalten** —
der Bildmodus heißt `filmMaker`, und ein Kleinschreiben zerstörte einen
gültigen Wert.

Ein virtueller Ausgangsbefehl feuert bei der Flanke 0→1, nicht dauerhaft.

**Derselbe Sollwert geht höchstens einmal je Minute hinaus.** Für
`beamer-aus`, `kino-an`/`kino-aus`, `beamer-lautstaerke`,
`beamer-eingang`, `beamer-bildmodus`, `beamer-energie`, `beamer-bild-an`/`-aus`,
`beamer-stumm-an`/`-aus` und `xbox-an`/`xbox-aus` (seit 1.3.35 für `beamer-aus` nur 15 s) gilt: Kommt derselbe
Befehl mit demselben Wert innerhalb von 60 s noch einmal, antwortet der Endpunkt
mit HTTP 200 und `UNVERAENDERT=1;AKTION=…;SEIT_S=…` und sendet nichts. Ein
anderer Wert geht sofort hinaus; ein 429 gibt es dafür nicht.

- Ein- und Ausschalten zählen als ein Sollwert: `kino-aus` nach `kino-an` geht
  hinaus, ebenso `xbox-aus` nach `xbox-an` (sofern 10 s vergangen sind).
- `beamer-wol` ist ausgenommen und geht immer hinaus: Wake-on-LAN hat keine
  Rückmeldung, ein verlorenes Paket muss sofort wiederholt werden können. Es
  zählt aber als Einschalten, `beamer-aus` danach geht also hinaus.
- Nach einem Ein- oder Ausschalten, einer Kino-Szene oder einer Taste gilt nichts
  mehr als gemerkt, nach `beamer-app` der Eingang nicht mehr. Ein gescheiterter
  Befehl wird nicht gemerkt; ein Wiederholen geht hinaus.
- `beamer-taste` und `beamer-app` sind Ereignisse und gehen immer hinaus.
- Für die Xbox gilt zusätzlich der Mindestabstand: ein *anderer* Wert geht
  höchstens alle 10 s hinaus (sonst 429). Nach einer Kino-Szene gilt auch für
  die Xbox nichts mehr als gemerkt.
- Der Merker liegt in `data/plugins/heimkino/befehl_gleichwert.json`, für die
  Xbox in `befehl_gleichwert_xbox.json`. Fehlt der
  Datenordner, antworten die Sollwert-Befehle mit 503 und senden nichts.

### Kino-Szene als Hausereignis — `haus/szene/kino` (Einstellung, ab Werk aus)

Hausvereinbarung für das Zusammenspiel mit anderen Linien (Beschattungswächter,
Licht) und mit Loxone: Ein festes Thema **ohne** Heimkino-Präfix sagt, ob gerade
Kino ist.

| Thema | Wert | retained | wann |
|---|---|---|---|
| `haus/szene/kino` | `1` | ja | beim Start der Szene `kino-an` |
| `haus/szene/kino` | `0` | ja | beim Start der Szene `kino-aus` |

- Einstellung *Kino-Szene als Hausereignis melden* im Reiter *Einstellungen*
  (`[szene] hausereignis`), **ab Werk aus** — eine eingerichtete Anlage verhält
  sich nach dem Update wie vorher.
- Gesendet wird nur, wenn auch die Kino-Szene und MQTT eingeschaltet sind. Der
  Wert ist ein Zustand und geht deshalb retained hinaus; nach einem Neustart des
  Brokers wiederholt der Dienst den zuletzt gesendeten Wert.
- Schaltet man die Einstellung (oder Kino-Szene, MQTT, das Plugin) ab, räumt der
  Dienst das Thema am Broker ab und liest nach. Die Deinstallation räumt es
  ebenso ab — aber nur, wenn das Plugin es laut seinem Merker
  (`config/plugins/heimkino.hausereignis`) gesendet hat; ein anderer Absender
  desselben Themas bleibt unberührt.
- Abnehmer lesen das Thema selbst, über MQTT. Ob einer es liest, sieht dieses
  Plugin nicht; der Reiter *Test* zeigt, was es zuletzt gesendet hat. Fehlt das
  Heimkino oder schweigt es, kommt beim Abnehmer schlicht kein Wechsel an — er
  bleibt bei seinem bisherigen Verhalten.

## Der Abfragetakt

Ein LG-Gerät nimmt **nur eine Verbindung zur Zeit** an. Ein zu kurzer Takt
sperrt die Fernbedienung der App aus. 60 Sekunden sind die Vorgabe; wer schneller
abfragen will, sollte wissen, was er dafür aufgibt. Der Dienst öffnet die
Verbindung deshalb je Befehl und schließt sie wieder, statt sie zu halten.

## Sicherheit

- Der Keycode steht in `config/plugins/heimkino/heimkino.cfg` (Rechte 0640).
- Anwendungskennung, Clientgeheimnis und die Token liegen getrennt in
  `xbox_auth.json` mit Rechten 0600 und werden nie über die Kommandozeile
  übergeben — Argumente sind in der Prozessliste sichtbar.
- Das Aktionstoken wird mit `hash_equals` verglichen, also in gleichbleibender
  Zeit. Ein einfaches `==` ließe sich über die Antwortzeit Zeichen für Zeichen
  erraten.
- Der Dienst läuft als `loxberry`, nicht als `root`. Das Plugin verändert keine
  Systemdatei.
- **Keine dieser Dateien gehört in ein öffentliches Repository.**

## Stand der Prüfung

Geprüft wurden:

- Schlüsselableitung und **neunzehn** verschlüsselte Befehle gegen die
  Originalfassung unter Node — byteweise gleich. Dazu neun unzulässige Werte,
  die abgewiesen werden müssen, ein kleingeschriebener Keycode und der Fall
  „kein Keycode eingetragen“, der nichts unverschlüsselt hinausgehen lässt.
- Der vollständige Ablauf gegen eine Attrappe, die die **Originalfassung** als
  Gegenstelle benutzt: `GET_IPCONTROL_STATE`, `CURRENT_APP`, `POWER off`,
  `KEY_ACTION`. Alle Antworten richtig gelesen.
- Ein **falscher Keycode** führt zu einem Fehler und nicht zu einer stillen
  Falschaussage. Das war zuerst anders: die Abfrage der IP-Steuerung meldete
  `aus`, obwohl die Antwort nur unlesbar war. Der Fehler ist behoben und der
  Selbsttest prüft ihn.
- Ein vollständiger Dienstlauf mit Zustandsdatei und geordnetem Abbruch.
- Die Oberfläche unter PHP 8.1: Erstaufruf, Speichern, und dass ungültige
  Eingaben abgewiesen werden — eine IP mit `;` und einem Shell-Befehl, eine zu
  kurze MAC, ein zu kurzer Keycode, Werte außerhalb der Grenzen.
- Der Aktionsendpunkt: ohne Token, mit falschem Token, mit unbekannter Aktion
  und mit einem eingeschleusten Shell-Befehl im Wert — alles abgewiesen.
- Die Loxone-Vorlage auf CRLF, Tabulatoren und Attributreihenfolge.

### Am Gerät erprobt — 30.07.2026

Bis Version 1.0.1 war die Gegenstelle in allen Prüfungen eine Attrappe. Das ist
vorbei: die Fassung läuft an einem **echten LG-Beamer** und einer **echten
Xbox Series X** im Zusammenspiel mit einem Loxone Miniserver. Erprobt sind alle
vier Schaltwege und die Rückmeldung:

| Weg | Ergebnis |
|---|---|
| Beamer **aus** über die verschlüsselte IP-Steuerung (TCP 9761) | läuft |
| Beamer **ein** per Wake-on-LAN, ausgelöst von Loxone selbst | läuft |
| Xbox **wecken** über den Cloud-Dienst von Microsoft | läuft |
| Xbox **ausschalten** | läuft |
| Zustandsmeldungen per MQTT an den Miniserver | kommen richtig an |

Damit ist auch belegt, was vorher nur begründet war: dass das nachgebaute
Verschlüsselungsverfahren von einem echten Gerät angenommen wird, und dass der
Cloud-Weg eine Konsole weckt, die auf das alte Weckpaket auf UDP 5050 nicht mehr
reagiert.

## Installation

Über *Plugin-Verwaltung → Plugin installieren* das ZIP oder die
Release-Adresse angeben. Danach Reiter *Test → Umgebung prüfen*.

## Lizenz

MIT. Siehe `LICENSE`.

## Änderungen in 1.2.0

**Sicherung beim Update.** `preupgrade.sh` legte `heimkino.cfg` und
`xbox_auth.json` unter `/tmp` ab — auf dem LoxBerry eine Ramdisk. Erzwingt die
Paketinstallation dazwischen einen Neustart oder fällt der Strom aus, ist beides
weg: der Keycode des Beamers, das Aktionstoken und vor allem die
Azure-Refresh-Token, deren Verlust die komplette Microsoft-Anmeldung von vorn
bedeutet. Gesichert wird jetzt nach `data/plugins/<Ordner>/upgrade_sicherung`.
Der alte Ort wird beim Update von 1.1.1 noch mitgelesen.

*Nicht übernommen* wurde der Vorschlag, statt dessen das Installationsverzeichnis
`$1` zu nehmen: das liegt unter `/tmp/uploads` und damit auf **derselben**
Ramdisk. Der Vorschlag hebt sich selbst auf — Bestand hat nur, was auf der Karte
liegt.

**Stiller Verlust der Xbox-Anmeldung.** `hk_xbox_auth_schreiben()` prüfte nur
`file_put_contents(...) === false`. `json_encode` liefert bei ungültigem UTF-8
aber `false`, und `file_put_contents($pfad, false)` schreibt 0 Bytes und gibt 0
zurück — nicht `false`. Die Prüfung hätte das für einen Erfolg gehalten und
`rename()` die geleerte Datei über die gültige gezogen. Dieselbe Datenverlust-
Folge wie oben, nur ohne Stromausfall.

**Prozesserkennung.** `pgrep -f "hk_service.py"` und `pkill -f` trafen jeden
Prozess, in dessen Kommandozeile die Zeichenkette irgendwo vorkam. Jetzt legt
der Dienst eine PID-Datei an, und geprüft wird über `/proc/<pid>/cmdline` —
**argumentweise**, nicht als Teilzeichenkette. Beim Erproben trat der Fehlerfall
prompt auf: die Kommandozeile eines fremden Prozesses enthielt den Namen, weil
er dort als Text vorkam. Von sieben geprüften Fällen liegt die alte Suche in
vier daneben, die neue in keinem.

**MQTT.**

- Der Dienst startet beim Systemstart, der Broker ist dann oft noch nicht so
  weit. Scheiterte der erste `connect()`, wurde `aktiv` dauerhaft auf `False`
  gesetzt — das Plugin meldete bis zum nächsten Neustart nichts, ohne dass
  irgendwo etwas dazu stand. Jetzt `connect_async` mit `reconnect_delay_set`,
  und nach jeder Wiederkehr werden **alle** Werte erneut gesendet: beim Neustart
  des Brokers sind die zurückbehaltenen Werte weg.
- Eine leere Nutzlast mit `retain` **löscht** den zurückbehaltenen Wert (MQTT
  3.1.1, Abschnitt 3.3.1.3). Betroffen waren `beamer/app` (leer, solange keine
  App läuft), `last_error` (fast immer leer) und `xbox/geheimnis_tage`. Wer sich
  später mit dem Broker verband, sah für diese Themen gar nichts. Jetzt steht
  dort ein Bindestrich.
- Der Themenpräfix wird gefiltert: ein `#` oder `+` daraus wäre ein
  MQTT-Platzhalter und im Thema unzulässig. Und er wird zur Laufzeit
  nachgezogen — bisher sendete der Dienst nach einer Änderung weiter unter dem
  alten Präfix, während die Oberfläche den neuen anzeigte.

**Weiteres.** `random_int()` kann eine Ausnahme werfen; abgefangen wurde sie
nicht, und die Oberfläche brach dann mitten im Speichern ab. Ein Rückfall auf
`mt_rand` wurde bewusst **nicht** eingebaut — dieses Token schützt den einzigen
schaltenden Endpunkt. Zwischendateien beim Schreiben tragen jetzt die
Prozessnummer statt eines festen `.neu`, und die Zustandsdatei wird mit `fsync`
abgesichert.

**Oberfläche.** Reiter als echte Verweise mit serverseitig gesetztem
`sm-active` — bis 1.1.1 setzte das ausschließlich JavaScript, und ohne
JavaScript stand jeder Bereich auf `display:none`: die Seite war leer.
37 Bedienelemente haben `data-role="none"` bekommen.

### Nicht bestätigt

- **Python-Pakete gehören in `dpkg/apt`.** Sie stehen dort bereits, seit dem
  ersten Release: `python3-cryptography`, `python3-paho-mqtt`,
  `python3-requests`. Der Block in `postinstall.sh` ist keine
  Installationsanweisung, sondern eine **Nachkontrolle** — ein gescheiterter
  apt-Lauf fällt sonst erst Wochen später auf. Die Formulierung war allerdings
  missverständlich und liest sich jetzt eindeutig als Ausnahmefall.

### Offen

Die Zweisprachigkeit, die hier bis 1.2.11 stand, ist mit 1.2.12 erledigt; die
gemeinsame Sperre zwischen Dienst und Aktionsendpunkt, die bis 1.2.12 hier
stand, mit 1.3.0 — und sie ist seit 06.09.2026 am Gerät gemessen. Dieser
Satz stand bis 1.3.4 falsch hier: er nannte die Sperre noch als offen.

Offen bleibt: **die neuen Beamer-Befehle sind an keinem Gerät erprobt.**
Belegt ist, dass sie zeichengleich mit der Vorlage verschlüsselt werden — der
Beamer hier ist seit dem 01.09.2026 nicht am Netz, siehe oben unter *Ein
Befund an der Anlage, nicht am Plugin*.
