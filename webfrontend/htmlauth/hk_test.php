<?php
/**
 * Heimkino - Reiter Test
 *
 * Zwei Teile:
 *
 *  1. hk_test_zeilen()  - die stehende Selbstpruefung. Je Zeile eine Frage
 *     mit Haken, Kreuz oder Fragezeichen. Sie laeuft bei jedem Oeffnen und
 *     kostet keine Netzverbindung ausser dem einen, zwischengespeicherten
 *     Aufruf des eigenen Endpunkts.
 *
 *  2. hk_test_ausfuehren() - die Knoepfe. Geben array(titel, html) zurueck.
 *
 * Kein deutscher Text mehr in dieser Datei: alles kommt aus
 * templates/lang/language_*.ini. Bis 1.2.11 standen hier rund 190 Zeilen
 * fest eingetragenes Deutsch, teils mit HTML-Entitaeten, die anschliessend
 * noch einmal durch hk_e() liefen und dann woertlich auf dem Bildschirm
 * standen.
 */

require_once __DIR__ . '/hk_lib.php';

function hk_block($text)
{
    return '<pre class="sm-pre">' . hk_e($text) . '</pre>';
}

/**
 * Die stehende Selbstpruefung.
 *
 * Rueckgabe: Liste von array(zustand, frage, antwort).
 * zustand: 1 = in Ordnung, 0 = Befund, 2 = nicht feststellbar.
 *
 * "Nicht feststellbar" ist ein eigener Zustand und sieht auch so aus - ein
 * "ich kann es nicht messen" darf nicht wie ein Haken wirken.
 */
function hk_test_zeilen($cfg, $voll = true)
{
    $zeilen = array();
    $p = hk_paths();
    // Seit 1.3.15 (O8): was einen Python-Prozess startet oder das Netz
    // fragt, laeuft nur, wenn der Reiter Test serverseitig offen ist. Bis
    // 1.3.14 startete JEDER Seitenaufruf vier bis fuenf Python-Prozesse
    // (Befund oberflaeche 12; Regeln/04 EVCC 0.9.29: 19,37 s).
    $nur_test = hk_t('PRUEF.NUR_IM_TEST');

    // --- Laeuft der Dienst? Die Grundfrage.
    $pid = hk_dienst_pid();
    $zeilen[] = array($pid ? 1 : 0, hk_t('PRUEF.DIENST'),
        $pid ? hk_tf('PRUEF.DIENST_JA', array('%1' => (string) $pid))
             : hk_t('PRUEF.DIENST_NEIN'));

    // --- Laeuft gerade eine Aktualisierung? Die Marke aus preupgrade.sh
    // sperrt jeden Startweg, solange sie gilt; postupgrade.sh entfernt sie
    // als Letztes. Zu jeder Regel gehoert das Werkzeug, das sie findet
    // (Hausregeln 6) - ohne diese Zeile waere ein abgewiesener Start nur im
    // Protokoll zu sehen. Eine liegengebliebene, nicht mehr gueltige Marke
    // ist ein Befund: sie stammt aus einer abgebrochenen Installation.
    list($hk_mz, $hk_malter) = hk_marke_lage();
    $zeilen[] = array($hk_mz === 0 ? 1 : ($hk_mz === 1 ? 2 : 0),
        hk_t('PRUEF.MARKE'),
        $hk_mz === 0 ? hk_t('PRUEF.MARKE_KEINE')
        : ($hk_mz === 1
           ? hk_tf('PRUEF.MARKE_GILT', array('%1' => (string) (int) $hk_malter))
           : hk_t('PRUEF.MARKE_ALT')));

    // --- Steht der Cron-Eintrag des Waechters? (seit 1.3.15, O4) Ohne ihn
    // startet ein abgestuerzter Dienst nie neu. Gesucht an allen Cron-Orten.
    list($zu, $tx) = hk_cron_probe();
    $zeilen[] = array($zu, hk_t('PRUEF.CRON'),
        $zu === 1 ? hk_tf('PRUEF.CRON_JA', array('%1' => $tx))
        : ($zu === 0 ? hk_tf('PRUEF.CRON_FEHLT', array('%1' => $tx))
                     : hk_t('PRUEF.CRON_OHNE_ANLAGE')));

    // --- Arbeitet er noch? Ein Prozess kann dastehen und nichts tun.
    // Ueber einen Dienst, der gar nicht laeuft, wird kein Herzschlag
    // beurteilt - sonst steht dort zweimal derselbe Befund.
    $alter = hk_zustand_alter();
    $takt = 60;
    $z = hk_zustand();
    if (is_array($z) && isset($z['takt'])) { $takt = max(10, (int) $z['takt']); }
    $grenze = 3 * $takt + 60;
    if (!$pid) {
        $zeilen[] = array(2, hk_t('PRUEF.HERZ'), hk_t('PRUEF.HERZ_KEIN_DIENST'));
    } elseif ($alter === null) {
        $zeilen[] = array(0, hk_t('PRUEF.HERZ'), hk_t('PRUEF.HERZ_NIE'));
    } else {
        $zeilen[] = array($alter <= $grenze ? 1 : 0, hk_t('PRUEF.HERZ'),
            hk_tf('PRUEF.HERZ_ALTER', array('%1' => (string) (int) $alter,
                                            '%2' => (string) $grenze)));
    }

    // --- Ist die Konfiguration heil? Jeder Zustand, den der Code erzeugen
    // kann, braucht seinen eigenen Satz.
    $lage = hk_config_lage();
    $heil = hk_heilung_lage();
    if ($heil === 'geheilt' && $lage === 'ok') {
        $zeilen[] = array(0, hk_t('PRUEF.CFG'), hk_t('PRUEF.CFG_GEHEILT'));
    } else {
        $zeilen[] = array($lage === 'ok' ? 1 : 0, hk_t('PRUEF.CFG'),
            hk_t('PRUEF.CFG_' . strtoupper($lage)));
    }

    // --- Ist sie vollstaendig? "fehlt" darf nicht dasselbe sein wie
    // "steht auf dem Vorgabewert".
    list($zu, $tx) = hk_vollstaendig_probe();
    // Fremde Schluessel bleiben stehen und werden genannt (Regeln/05, seit
    // 1.3.15) - ein Hinweis, kein Befund.
    $fremd = hk_config_fremde_namen();
    if ($fremd) {
        $tx .= ' ' . hk_tf('PRUEF.CFG_FREMD', array('%1' => implode(', ', $fremd)));
    }
    $zeilen[] = array($zu, hk_t('PRUEF.CFG_VOLL'), $tx);

    // --- Kennen Oberflaeche und Dienst dieselben Vorgaben?
    if (!$voll) {
        $zeilen[] = array(2, hk_t('PRUEF.VORGABEN'), $nur_test);
    } else {
        list($zu, $tx) = hk_vorgaben_probe();
        $zeilen[] = array($zu, hk_t('PRUEF.VORGABEN'),
            $zu === 2 ? hk_t('PRUEF.NICHT_MESSBAR') : hk_tf('PRUEF.ANZAHL', array('%1' => $tx)));
    }

    // --- Antwortet der eigene Endpunkt? Der echte Aufruf auf 127.0.0.1 -
    // nur er findet die getrennten Baeume, die keine Leseprobe sieht.
    if (!hk_endpunkt_an($cfg)) {
        // Gruppe 9 (1.3.30, Entwurf 3.7): der Endpunkt ist aus - gewollt, kein Befund.
        $zeilen[] = array(2, hk_t('PRUEF.ENDPUNKT'), hk_t('BEFEHL.T_ENDPUNKT_AUS'));
    } elseif (!$voll) {
        $zeilen[] = array(2, hk_t('PRUEF.ENDPUNKT'), $nur_test);
    } else {
        list($zu, $tx) = hk_endpunkt_probe($cfg);
        $zeilen[] = array($zu, hk_t('PRUEF.ENDPUNKT'),
            $zu === 1 ? hk_t('PRUEF.ENDPUNKT_OK')
            : ($zu === 2 ? ($tx === 'KEIN_TOKEN' ? hk_t('PRUEF.ENDPUNKT_KEIN_TOKEN')
                                                 : hk_t('PRUEF.ENDPUNKT_UNKLAR'))
            : hk_tf('PRUEF.ENDPUNKT_FALSCH', array('%1' => $tx))));
    }

    // --- Nennt die Themen-Tabelle, was der Dienst wirklich sendet?
    if (!$voll) {
        $zeilen[] = array(2, hk_t('PRUEF.THEMEN'), $nur_test);
    } else {
        list($zu, $tx) = hk_themen_probe();
        $zeilen[] = array($zu, hk_t('PRUEF.THEMEN'),
            $zu === 1 ? hk_tf('PRUEF.ANZAHL', array('%1' => $tx))
            : ($zu === 2 ? hk_t('PRUEF.NICHT_MESSBAR')
                         : hk_tf('PRUEF.THEMEN_ABW', array('%1' => $tx))));
    }

    // --- Setzt der Server das sm-active? Ohne das ist die Seite ohne
    // JavaScript leer.
    list($zu, $tx) = hk_smactive_probe();
    $zeilen[] = array($zu, hk_t('PRUEF.SMACTIVE'),
        $zu === 1 ? hk_tf('PRUEF.REITER_ZAHL', array('%1' => $tx))
                  : hk_tf('PRUEF.SMACTIVE_NEIN', array('%1' => $tx)));

    // --- Passen Reiterleiste, Bereiche und Positivliste zusammen?
    list($zu, $tx) = hk_kongruenz_probe();
    $zeilen[] = array($zu, hk_t('PRUEF.KONGRUENZ'),
        hk_tf('PRUEF.KONGRUENZ_ZAHL', array('%1' => $tx)));

    // --- Tragen alle Formulare das Merkmal gegen fremde Absender?
    list($zu, $tx) = hk_formularprobe();
    $zeilen[] = array($zu, hk_t('PRUEF.FORMULARE'),
        hk_tf('PRUEF.FORMULARE_ZAHL', array('%1' => $tx)));

    // --- Schreibt der Dienst ins Protokoll? Ueber einen Dienst, der gar
    // nicht laeuft, wird nicht geurteilt - dann steht der Befund schon oben.
    if (!$pid) {
        $zeilen[] = array(2, hk_t('PRUEF.PROTOKOLL'), hk_t('PRUEF.HERZ_KEIN_DIENST'));
    } elseif (!$voll) {
        $zeilen[] = array(2, hk_t('PRUEF.PROTOKOLL'), $nur_test);
    } else {
        list($zu, $tx) = hk_protokoll_probe();
        // Eine fehlende oder leere Datei ist KEIN Befund: der Dienst legt sie
        // bei seiner naechsten Meldung von selbst wieder an. Bis 1.3.9 stand
        // hier "protokolliert nicht" samt Rat zum Neustart - ein falscher
        // Alarm, am Geraet geeicht am 17.09.2026 (siehe log_lage()).
        $zeilen[] = array($zu, hk_t('PRUEF.PROTOKOLL'),
            $zu === 1 ? $tx
            : ($tx === 'fehlt' || $tx === 'leer' ? hk_t('PRUEF.PROTOKOLL_WARTET')
            : hk_t('PRUEF.NICHT_MESSBAR')));
    }

    // --- Wirkt die Geraetesperre? Ohne sie koennen Dienst und
    // Einzelbefehl gleichzeitig mit dem Beamer sprechen, und das Geraet
    // nimmt nur eine Verbindung zur Zeit an.
    if (!$voll) {
        $zeilen[] = array(2, hk_t('PRUEF.SPERRE'), $nur_test);
    } else {
        list($zu, $tx) = hk_sperre_probe();
        $zeilen[] = array($zu, hk_t('PRUEF.SPERRE'),
            $zu === 1 ? hk_tf('PRUEF.SPERRE_JA', array('%1' => $tx))
            : ($zu === 2 ? hk_t('PRUEF.NICHT_MESSBAR') : hk_t('PRUEF.SPERRE_NEIN')));
    }

    // --- Sind die erzeugbaren Loxone-Vorlagen wohlgeformt?
    list($zu, $tx) = hk_vorlagen_probe($cfg);
    $zeilen[] = array($zu, hk_t('PRUEF.VORLAGEN'),
        $zu === 1 ? hk_tf('PRUEF.ANZAHL', array('%1' => $tx))
        : ($zu === 2 ? hk_t('PRUEF.NICHT_MESSBAR')
                     : hk_tf('PRUEF.VORLAGEN_KAPUTT', array('%1' => $tx))));

    // --- Gruppe 9 / MQTT (1.3.30, Entwurf 3.9): Befehlsbruecke, Praefixgrenze, Auswahlwerte, Warteschlange,
    // HTTP-Endpunkt, Herzschlag, Namenstabelle, Abo-Datei. Alle lesen nur; was einen Prozess startet, nur bei
    // offenem Reiter Test.
    list($zu, $tx) = hk_pruef_bruecke($cfg);
    $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_BRUECKE'), $tx);
    if (!$voll) {
        $zeilen[] = array(2, hk_t('BEFEHL.T_FRAGE_EINRICHTUNG'), $nur_test);
    } else {
        list($zu, $tx) = hk_pruef_bruecke_einrichtung($cfg);
        $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_EINRICHTUNG'), $tx);
    }
    // 1.3.46: faellt das Themen-Praefix auf einen gemeinsamen Bereich unter haus/ (Regeln/07)?
    $hk_hb = hk_pruef_praefix_haus($cfg);
    $zeilen[] = array($hk_hb[0] === -1 ? 2 : $hk_hb[0], hk_t('HAUSBEREICH.F_TEST'), $hk_hb[1]);
    list($zu, $tx) = hk_pruef_praefix($cfg);
    $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_PRAEFIX'), $tx);
    if (!$voll) {
        $zeilen[] = array(2, hk_t('BEFEHL.T_FRAGE_AUSWAHL'), $nur_test);
    } else {
        list($zu, $tx) = hk_pruef_auswahl();
        $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_AUSWAHL'), $tx);
    }
    list($zu, $tx) = hk_pruef_warteschlange();
    $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_WS'), $tx);
    list($zu, $tx) = hk_pruef_endpunkt_ein($cfg);
    $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_ENDPUNKT'), $tx);
    list($zu, $tx) = hk_pruef_herzschlag();
    $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_HERZ'), $tx);
    if (!$voll) {
        $zeilen[] = array(2, hk_t('BEFEHL.T_FRAGE_NAMEN'), $nur_test);
    } else {
        list($zu, $tx) = hk_pruef_namen();
        $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_NAMEN'), $tx);
    }
    // Nachtwelle N7 (1.3.31): stehen unter MQTT-Gateway V2 die Haken der Hakenliste mit dem richtigen Noncached?
    // Liest nur config/system/subscriptions.json (kein Prozess, kein Netz); unter V1 und bei ausgeschaltetem MQTT
    // "trifft nicht zu" (Zustand 2).
    list($zu, $tx) = hk_v2_haken_lage($cfg);
    $zeilen[] = array($zu, hk_t('PRUEF.F_V2_HAKEN'), $tx);
    list($zu, $tx) = hk_pruef_abo($cfg);
    $zeilen[] = array($zu, hk_t('BEFEHL.T_FRAGE_ABO'), $tx);

    // --- Wertebereich der Vorlage (seit 1.3.24, Regeln/03): liegt jeder
    // Wert, den der Dienst senden kann, in [MinVal, MaxVal], und bekommt ein
    // digitaler Eingang nur 0/1? Startet einen Python-Prozess, deshalb nur
    // bei offenem Reiter Test. Sendet nichts, schaltet nichts.
    if (!$voll) {
        $zeilen[] = array(2, hk_t('PRUEF.WERTEBEREICH'), $nur_test);
    } else {
        list($zu, $wb) = hk_wertebereich_probe();
        if ($zu === 1) {
            $tx = hk_tf('PRUEF.WERTEBEREICH_OK', array(
                '%1' => (string) $wb[0], '%2' => (string) $wb[1],
                '%3' => $wb[2] > 0
                    ? hk_tf('PRUEF.WERTEBEREICH_STAND', array('%1' => date('d.m.Y H:i:s', $wb[2])))
                    : hk_t('PRUEF.WERTEBEREICH_OHNE_STAND')));
        } elseif ($zu === 0) {
            $teile = array();
            foreach ($wb as $b) {
                $quelle = hk_t($b[5] === 'aus' ? 'PRUEF.WERTEBEREICH_AUS' : 'PRUEF.WERTEBEREICH_LETZTE');
                $teile[] = $b[4]
                    ? hk_tf('PRUEF.WERTEBEREICH_WERT_DIGITAL', array('%1' => $b[0], '%2' => $b[1], '%3' => $quelle))
                    : hk_tf('PRUEF.WERTEBEREICH_WERT', array('%1' => $b[0], '%2' => $b[1],
                          '%3' => (string) $b[2], '%4' => (string) $b[3], '%5' => $quelle));
            }
            $tx = hk_tf('PRUEF.WERTEBEREICH_ABW', array('%1' => implode('; ', $teile)));
        } else {
            $tx = hk_t('PRUEF.NICHT_MESSBAR');
        }
        $zeilen[] = array($zu, hk_t('PRUEF.WERTEBEREICH'), $tx);
    }

    // --- Zustand des MQTT-Gateways.
    $broker = hk_mqtt_broker();
    $zeilen[] = array($broker ? 1 : 0, hk_t('PRUEF.BROKER'),
        $broker ? ($broker['host'] . ':' . $broker['port']
                   . ($broker['autostart'] ? '' : ' - ' . hk_t('MQTT.AUTOSTART_NEIN')))
                : hk_t('PRUEF.BROKER_KEIN'));

    // --- Kino-Szene als Hausereignis (Verbesserungsbau 30.09.2026, Kino-1).
    // Ob ein Abnehmer (Beschattungswaechter, Licht, Loxone) das Thema liest,
    // sieht dieses Plugin nicht; gesagt wird, was es selbst sendet.
    $hz = hk_zustand();
    $hs = (is_array($hz) && isset($hz['hausereignis']) && is_array($hz['hausereignis']))
        ? $hz['hausereignis'] : array();
    if (!hk_an($cfg, 'szene', 'hausereignis')) {
        $zeilen[] = array(2, hk_t('PRUEF.HAUS'), hk_t('PRUEF.HAUS_AUS'));
    } elseif (!hk_an($cfg, 'szene', 'aktiv') || !hk_an($cfg, 'heimkino', 'mqtt')) {
        $zeilen[] = array(0, hk_t('PRUEF.HAUS'), hk_t('PRUEF.HAUS_WIRKUNGSLOS'));
    } elseif (isset($hs['wert']) && in_array((string) $hs['wert'], array('0', '1'), true)) {
        // V2 (1.3.30): dazu, wann das Kinoende zuletzt erkannt wurde (Beamer ging aus, ohne Szene).
        $zeilen[] = array(1, hk_t('PRUEF.HAUS'), hk_tf('PRUEF.HAUS_ZULETZT', array(
            '%1' => (string) $hs['wert'],
            '%2' => !empty($hs['zeit']) ? date('d.m.Y H:i:s', (int) $hs['zeit'])
                                        : hk_t('PRUEF.HAUS_VOR_START')))
            . (!empty($hs['ende']) ? ' ' . hk_tf('PRUEF.HAUS_ENDE', array('%1' => date('d.m.Y H:i:s', (int) $hs['ende'])))
                                   : ''));
    } else {
        $zeilen[] = array(2, hk_t('PRUEF.HAUS'), hk_t('PRUEF.HAUS_NOCH_NICHT'));
    }

    // --- Pflichtfelder je eingeschaltetem Geraet. Ueber eine leere Menge
    // wird nicht geurteilt: ist nichts eingeschaltet, gibt es nichts zu
    // pruefen, und das steht dann auch da.
    if (!hk_an($cfg, 'beamer', 'aktiv') && !hk_an($cfg, 'xbox', 'aktiv')) {
        $zeilen[] = array(2, hk_t('PRUEF.FELDER'), hk_t('PRUEF.FELDER_NICHTS'));
    } else {
        $fehlt = array();
        if (hk_an($cfg, 'beamer', 'aktiv')) {
            if (hk_cfg($cfg, 'beamer', 'ip', '') === '') { $fehlt[] = hk_t('FELD.BEAMER_IP'); }
            if (hk_cfg($cfg, 'beamer', 'keycode', '') === '') { $fehlt[] = hk_t('FELD.BEAMER_KEYCODE'); }
        }
        if (hk_an($cfg, 'xbox', 'aktiv')) {
            $xb = hk_xbox_zustand();
            if (hk_cfg($cfg, 'xbox', 'geraete_id', '') === '') { $fehlt[] = hk_t('FELD.XBOX_ID'); }
            if (!$xb['eingerichtet']) { $fehlt[] = hk_t('FELD.XBOX_APP'); }
            if (!$xb['angemeldet']) { $fehlt[] = hk_t('FELD.XBOX_ANMELDUNG'); }
        }
        $zeilen[] = array($fehlt ? 0 : 1, hk_t('PRUEF.FELDER'),
            $fehlt ? implode(', ', $fehlt) : hk_t('PRUEF.FELDER_OK'));
    }

    // --- Frist des Clientgeheimnisses.
    if (!hk_an($cfg, 'xbox', 'aktiv')) {
        $zeilen[] = array(2, hk_t('PRUEF.FRIST'), hk_t('PRUEF.FRIST_XBOX_AUS'));
    } else {
        list($art, $tage, $hin) = hk_ablauf_lage(hk_cfg($cfg, 'xbox', 'geheimnis_ablauf', ''));
        // Eigene Schluessel ohne Auszeichnung (seit 1.3.15, O3): die Zeile
        // wird maskiert ausgegeben, und bis 1.3.14 stand dort woertlich
        // "<b>30.06.2027</b>" (Befund oberflaeche 7; Regeln/04 "Texte fuer
        // maskierte Meldungen tragen keine Auszeichnung").
        $zeilen[] = array(
            $art === 'ok' ? 1 : ($art === 'leer' ? 2 : 0),
            hk_t('PRUEF.FRIST'),
            hk_tf('PRUEF.FRIST_' . strtoupper($art), array(
                '%1' => $hin, '%2' => (string) (int) abs((int) $tage))));
    }

    /* Gemeinsames Uhrmodul (Frage 95): Systemuhr gegen Xbox Live - nur melden (2 = ?). */
    list($uhr_s, $uhr_t) = uhr_pruefzeile(array('ordner' => $p['daten'], 'dienst' => 'Xbox Live', 't' => 'hk_t'));
    $zeilen[] = array($uhr_s === 1 ? 1 : 2, uhr_frage(array('t' => 'hk_t')), $uhr_t, $uhr_s);

    list($sb_ok, $sb_satz) = schaubild_pruefzeile(require __DIR__ . '/schaubild_linie.php');
    $zeilen[] = array($sb_ok ? 1 : 0, hk_t('SCHAUBILD.PRUEFUNG'), $sb_satz);
    return $zeilen;
}

function hk_test_ausfuehren($was)
{
    $cfg = hk_config_read();
    $p = hk_paths();

    switch ($was) {

        case 'umgebung':
            $z = array();
            $z[] = hk_t('UMG.WURZEL') . ': ' . $p['home'];
            $z[] = hk_t('UMG.CONFIG') . ': ' . $p['config']
                 . '  (' . hk_t(is_readable($p['config']) ? 'UMG.LESBAR' : 'UMG.FEHLT') . ')';
            $z[] = hk_t('UMG.LOG') . ': ' . $p['log']
                 . '  (' . hk_t(is_writable(dirname($p['log'])) ? 'UMG.SCHREIBBAR' : 'UMG.NICHT_SCHREIBBAR') . ')';
            $z[] = hk_t('UMG.BIN') . ': ' . $p['bin'];
            $z[] = hk_t('UMG.WAECHTER') . ': '
                 . ($p['bin'] !== '' && is_file($p['bin'] . '/dienst.sh')
                    ? hk_t('UMG.VORHANDEN') : hk_t('UMG.FEHLT'));
            $z[] = hk_t('UMG.SOLL') . ': '
                 . hk_t(is_file($p['soll']) ? 'ALLGEMEIN.JA' : 'ALLGEMEIN.NEIN');
            $z[] = '';
            foreach (array('cryptography' => 'python3-cryptography',
                           'paho.mqtt.client' => 'python3-paho-mqtt',
                           'requests' => 'python3-requests') as $modul => $paket) {
                $aus = array(); $code = 0;
                @exec('python3 -c ' . escapeshellarg('import ' . $modul) . ' 2>&1', $aus, $code);
                $z[] = sprintf('%-22s %s', $paket,
                    $code === 0 ? hk_t('UMG.VORHANDEN')
                                : hk_t('UMG.FEHLT') . '  (sudo apt-get install -y ' . $paket . ')');
            }
            $z[] = '';
            $broker = hk_mqtt_broker();
            $z[] = hk_t('UMG.BROKER') . ': ' . ($broker
                ? $broker['host'] . ':' . $broker['port']
                  . '  (' . hk_t('MQTT.FASSUNG') . ' '
                  . ($broker['fassung'] > 0 ? (string) $broker['fassung']
                                            : hk_t('MQTT.FASSUNG_UNBEKANNT')) . ')'
                : hk_t('PRUEF.BROKER_KEIN'));
            $pid = hk_dienst_pid();
            $z[] = hk_t('UMG.DIENST') . ': ' . ($pid
                ? hk_tf('PRUEF.DIENST_JA', array('%1' => (string) $pid))
                : hk_t('PRUEF.DIENST_NEIN'));
            return array(hk_t('TEST.T_UMGEBUNG'), hk_block(implode("\n", $z)));

        case 'krypto':
            list($code, $aus) = hk_cmd_python('lg_beamer.py', array('--selbsttest'));
            return array(hk_t('TEST.T_KRYPTO'),
                hk_block($aus)
                . ($code === 0
                    ? '<div class="sm-hinweis">' . hk_t('TEST.KRYPTO_OK') . '</div>'
                    : '<div class="sm-warnung">' . hk_t('TEST.KRYPTO_ABW') . '</div>'));

        case 'beamer_verbindung':
            // Verbesserungsbau 30.09.2026 (Heimkino-b1): TCP und LG-Handshake
            // (eine verschluesselte Leseanfrage), kein Schaltbefehl. Ueber
            // hk_cmd, NICHT mit einem eigenen fsockopen: derselbe Port 9761,
            // dieselbe Geraetesperre wie Dienst und Einzelbefehl. Ersetzt den
            // Knopf "Beamer erreichbar?" (nur TCP; Entscheidung 30.09.2026).
            if (hk_cfg($cfg, 'beamer', 'ip', '') === '') {
                return array(hk_t('TEST.T_VERBINDUNG'),
                    '<div class="sm-warnung">' . hk_t('TEST.KEINE_IP') . '</div>');
            }
            list($code, $aus) = hk_cmd(array('beamer-verbindung'));
            return array(hk_t('TEST.T_VERBINDUNG'), hk_block($aus)
                . ($code === 0
                   ? '<div class="sm-hinweis">' . hk_t('TEST.VERBINDUNG_OK') . '</div>'
                   : '<div class="sm-warnung">' . hk_t('TEST.VERBINDUNG_NEIN') . '</div>'
                     . '<p class="sm-hilfe">' . hk_t('TEST.ANTWORTET_NICHT_GRUENDE') . '</p>'));

        case 'beamer_ipcontrol':
            list($code, $aus) = hk_cmd(array('beamer-ipcontrol'));
            return array(hk_t('TEST.T_IPCONTROL'), hk_block($aus));

        case 'beamer_status':
            list($code, $aus) = hk_cmd(array('beamer-status'));
            // Lautstaerke und Stummschaltung nur mitfragen, wenn das Geraet
            // laeuft - und ein Fehlschlag bleibt eine Zeile, kein Befund:
            // ob ein Beamer diese Befehle kennt, ist nicht gemessen.
            $zusatz = '';
            if (trim($aus) === 'an') {
                list($c1, $a1) = hk_cmd(array('beamer-lautstaerke-lesen'));
                list($c2, $a2) = hk_cmd(array('beamer-stumm-lesen'));
                $zusatz = "\n\n" . hk_t('TEST.LAUTSTAERKE') . ': '
                        . ($c1 === 0 ? trim($a1) : hk_t('PRUEF.NICHT_MESSBAR'))
                        . "\n" . hk_t('TEST.STUMM') . ': '
                        . ($c2 === 0 ? trim($a2) : hk_t('PRUEF.NICHT_MESSBAR'));
            }
            return array(hk_t('TEST.T_STATUS'),
                hk_block($aus . $zusatz . "\n\n" . hk_t('TEST.STATUS_LEGENDE')));

        case 'beamer_aus':
            list($code, $aus) = hk_cmd(array('beamer-aus'));
            return array(hk_t('AKTION.BEAMER_AUS'), hk_block($aus));

        case 'beamer_wol':
            list($code, $aus) = hk_cmd(array('beamer-wol'));
            return array(hk_t('AKTION.BEAMER_WOL'),
                hk_block($aus . "\n\n" . hk_t('TEST.WOL_HINWEIS')));

        case 'beamer_mac':
            // Die MAC AM GERAET auslesen und mit der eingetragenen
            // vergleichen. Bisher merkte niemand, wenn sie falsch war:
            // Wake-on-LAN verpufft dann lautlos, und in Loxone sieht es aus,
            // als ginge der Beamer nicht an.
            list($code, $aus) = hk_cmd(array('beamer-mac', 'wired'));
            return array(hk_t('TEST.T_MAC'), hk_block($aus)
                . ($code === 0
                    ? '<div class="sm-hinweis">' . hk_t('TEST.MAC_GLEICH') . '</div>'
                    : '<div class="sm-warnung">' . hk_t('TEST.MAC_ABWEICHUNG') . '</div>'));

        case 'beamer_bild_aus':
            list($code, $aus) = hk_cmd(array('beamer-bild-aus'));
            return array(hk_t('AKTION.BEAMER_BILD_AUS'), hk_block($aus));

        case 'beamer_bild_an':
            list($code, $aus) = hk_cmd(array('beamer-bild-an'));
            return array(hk_t('AKTION.BEAMER_BILD_AN'), hk_block($aus));

        case 'kino_an':
            list($code, $aus) = hk_cmd(array('kino-an'));
            return array(hk_t('AKTION.KINO_AN'), hk_block($aus)
                . '<div class="sm-hinweis">' . hk_t('TEST.SZENE_HINWEIS') . '</div>');

        case 'kino_aus':
            list($code, $aus) = hk_cmd(array('kino-aus'));
            return array(hk_t('AKTION.KINO_AUS'), hk_block($aus)
                . '<div class="sm-hinweis">' . hk_t('TEST.SZENE_HINWEIS') . '</div>');

        case 'xbox_roh':
            // Erst messen, dann festlegen, was als eigenes Thema hinausgeht.
            list($code, $aus) = hk_cmd(array('xbox-roh'));
            return array(hk_t('TEST.T_XBOX_ROH'), hk_block($aus)
                . '<p class="sm-hilfe">' . hk_t('TEST.XBOX_ROH_HINWEIS') . '</p>');

        case 'anmeldedaten':
            $a = hk_xbox_auth_lesen();
            $z = array();
            $z[] = hk_t('ANM.CLIENT_ID') . ': '
                 . (empty($a['client_id']) ? hk_t('UMG.FEHLT')
                    : $a['client_id'] . '   ('
                      . hk_t(hk_ist_guid($a['client_id']) ? 'ANM.GUID_OK' : 'ANM.GUID_NEIN') . ')');
            $z[] = hk_t('ANM.RUECKLEITUNG') . ': '
                 . (isset($a['redirect_uri']) ? $a['redirect_uri'] : hk_t('ANM.VORGABE'));
            $z[] = hk_t('ANM.DIENST') . ': '
                 . (isset($a['dienst']) && $a['dienst'] === 'v2'
                    ? 'login.microsoftonline.com (v2.0)' : 'login.live.com');
            $z[] = hk_t('ANM.ANGEMELDET') . ': '
                 . hk_t(empty($a['refresh_token']) ? 'ALLGEMEIN.NEIN' : 'ALLGEMEIN.JA');
            $txt = hk_block(implode("\n", $z));
            list($art, $laenge) = hk_geheimnis_form(
                isset($a['client_secret']) ? $a['client_secret'] : '');
            $klasse = $art === 'ok' ? 'sm-hinweis' : 'sm-warnung';
            $txt .= '<div class="' . $klasse . '"><b>' . hk_te('ANM.GEHEIMNIS') . ':</b> '
                  . hk_tf('GEHEIM.' . strtoupper($art),
                          array('%1' => (string) $laenge)) . '</div>';
            $txt .= '<p class="sm-hilfe">' . hk_t('ANM.NICHT_ANGEZEIGT') . '</p>';
            return array(hk_t('TEST.T_ANMELDEDATEN'), $txt);

        case 'xbox_konsolen':
            list($code, $aus) = hk_cmd(array('xbox-konsolen'));
            if ($code !== 0) {
                return array(hk_t('TEST.T_KONSOLEN'), hk_block($aus));
            }
            $zeilen = preg_split('/\R/', trim($aus));
            $t = '<div class="sm-breit"><table class="sm-tbl"><tr>'
               . '<th>' . hk_te('KONSOLE.KENNUNG') . '</th>'
               . '<th>' . hk_te('KONSOLE.NAME') . '</th>'
               . '<th>' . hk_te('KONSOLE.TYP') . '</th>'
               . '<th>' . hk_te('KONSOLE.ZUSTAND') . '</th></tr>';
            $gefunden = 0;
            foreach ($zeilen as $zeile) {
                if (trim($zeile) === '') { continue; }
                $gefunden++;
                $teile = explode("\t", $zeile);
                $t .= '<tr>';
                for ($i = 0; $i < 4; $i++) {
                    $t .= '<td>' . hk_e(isset($teile[$i]) ? $teile[$i] : '') . '</td>';
                }
                $t .= '</tr>';
            }
            $t .= '</table></div>';
            // Die leere Menge zuerst: eine Tabelle ohne Zeilen sieht aus wie
            // ein Ergebnis und ist keines.
            if ($gefunden === 0) {
                return array(hk_t('TEST.T_KONSOLEN'),
                    '<div class="sm-warnung">' . hk_t('KONSOLE.KEINE') . '</div>');
            }
            $t .= '<p class="sm-hilfe">' . hk_t('KONSOLE.HINWEIS') . '</p>';
            return array(hk_t('TEST.T_KONSOLEN'), $t);

        case 'xbox_status':
            list($code, $aus) = hk_cmd(array('xbox-status'));
            return array(hk_t('TEST.T_XBOX_STATUS'), hk_block($aus));

        case 'xbox_an':
            list($code, $aus) = hk_cmd(array('xbox-an'));
            return array(hk_t('AKTION.XBOX_AN'), hk_block($aus));

        case 'xbox_aus':
            list($code, $aus) = hk_cmd(array('xbox-aus'));
            return array(hk_t('AKTION.XBOX_AUS'), hk_block($aus));

        case 'dienst_start':
            $pid = hk_dienst('start');
            return array(hk_t('ALLGEMEIN.K_DIENST_START'), hk_block(hk_dienst_sperre() ?: ($pid
                ? hk_tf('PRUEF.DIENST_JA', array('%1' => (string) $pid))
                : hk_t('PRUEF.DIENST_NEIN'))));

        case 'dienst_stop':
            hk_dienst('stop');
            $pid = hk_dienst_pid();
            return array(hk_t('ALLGEMEIN.K_DIENST_STOP'), hk_block($pid
                ? hk_tf('PRUEF.DIENST_JA', array('%1' => (string) $pid))
                : hk_t('PRUEF.DIENST_NEIN')));

        case 'dienst_neu':
            $pid = hk_dienst('restart');
            return array(hk_t('ALLGEMEIN.K_DIENST_NEU'), hk_block(hk_dienst_sperre() ?: ($pid
                ? hk_tf('PRUEF.DIENST_JA', array('%1' => (string) $pid))
                : hk_t('PRUEF.DIENST_NEIN'))));
    }
    return array('', '');
}
