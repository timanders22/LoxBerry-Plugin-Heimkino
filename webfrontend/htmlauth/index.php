<?php
/**
 * Heimkino - Admin-Oberflaeche
 * Reiter: Einstellungen | Schaubild | MQTT | Einbindung in Loxone | Test | Logdateien
 *
 * Die Versionsnummer steht hier bewusst NICHT. Sie kommt aus der
 * Plugindatenbank von LoxBerry, siehe hk_version() in hk_lib.php.
 *
 * WICHTIG: LBWeb::lbheader() setzt SDK-Globals (u.a. $cfg als stdClass) und
 * wuerde gleichnamige Plugin-Variablen ueberschreiben - deshalb tragen hier
 * ALLE Variablen ein hk_-Praefix.
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1, 'tts_ziel_loeschen' => 1,
    'tts_ziel_sprache' => 1, 'tts_ziel_wo' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
// '0', nicht '1'. Eine PHP-Warnung mitten in der Seite nennt Pfade und
// Zeilennummern und verschiebt das Markup; der unangemeldete Endpunkt macht
// es seit jeher richtig.
ini_set('display_errors', '0');

require_once __DIR__ . '/hk_lib.php';

$hk_p = hk_paths();
if ($hk_p['home'] !== '' && file_exists($hk_p['home'] . '/libs/phplib/loxberry_system.php')) {
    require_once $hk_p['home'] . '/libs/phplib/loxberry_system.php';
    require_once $hk_p['home'] . '/libs/phplib/loxberry_web.php';
    $hk_p = hk_paths();   // nach dem Einbinden neu holen
}

$hk_saved   = false;
$hk_fehler  = array();   // alle Beanstandungen, nicht nur die letzte
$hk_hinweis = array();
// X-2 (Verbesserungsbau 30.09.2026): welches Formular, welche Felder
// beanstandet wurden - daraus reisen die Eingaben mit der Einmalmeldung.
$hk_eingaben_form = '';
$hk_beanstandet   = array();

/* ==================================================================
 * Beschaedigte Konfiguration - VOR dem Lesen und vor dem Token (seit 1.3.15)
 *
 * Bis 1.3.14 genuegte ein Seitenaufruf mit "[beamer" statt "[beamer]": die
 * Oberflaeche las die Vorgaben, wuerfelte ein neues Aktionstoken und schrieb
 * die Werkseinstellungen in die Datei. Jetzt wird bei einer beschaedigten
 * Datei nichts geschrieben; traegt die Zweitschrift Inhalt, wird geheilt
 * (der Stand bleibt als .kaputt liegen), sonst bleibt alles, wie es ist.
 * ================================================================== */
list($hk_heil, $hk_heil_pfad) = hk_config_heilen();
if ($hk_heil === 'geheilt') {
    $hk_fehler[] = hk_tf('MELD.CFG_GEHEILT', array('%1' => hk_e($hk_heil_pfad)));
} elseif ($hk_heil === 'geheilt_leer') {
    // E5 (1.3.30): fehlende Datei oder Paketvorlage aus der Zweitschrift geheilt - vor dem Token (H14).
    $hk_fehler[] = hk_tf('MELD.CFG_GEHEILT_LEER', array('%1' => hk_e($hk_heil_pfad)));
} elseif ($hk_heil !== 'nichts') {
    $hk_fehler[] = hk_tf('FEHLER.CFG_KAPUTT', array('%1' => hk_e($hk_heil_pfad)));
}
hk_xbox_auth_heilen();

$hk_cfg = hk_config_read();

/* ==================================================================
 * Aktionstoken beim ersten Oeffnen erzeugen.
 *
 * Es steckt in den Adressen im Miniserver - danach wird es nur auf
 * ausdruecklichen Wunsch neu gewuerfelt. Und es ist die Wurzel des
 * Formularmerkmals unten, muss also VOR dem Wachposten feststehen.
 * ================================================================== */
if (trim((string) hk_cfg($hk_cfg, 'heimkino', 'aktionstoken', '')) === ''
    && in_array(hk_config_lage(), array('fehlt', 'ok'), true)) {
    try {
        $hk_cfg['heimkino']['aktionstoken'] = hk_token_erzeugen();
        hk_config_write($hk_cfg);
        $hk_cfg = hk_config_read();
    } catch (RuntimeException $e) {
        // Lieber gar kein Token als ein erratbares: der Aktionsendpunkt
        // weist dann jeden Aufruf ab, und das ist die richtige Antwort.
        $hk_fehler[] = hk_tf('FEHLER.KEIN_ZUFALL', array('%1' => hk_e($e->getMessage())));
    }
}

/* ==================================================================
 * Wachposten gegen fremde Absender - VOR allen Handlern.
 *
 * htmlauth/ schuetzt gegen den unangemeldeten Aufruf, NICHT dagegen, dass
 * der Browser eines ANGEMELDETEN Bedieners ein Formular abschickt, das auf
 * einer fremden Seite steht: die Anmeldung schickt er automatisch mit,
 * SameSite greift nicht. Ohne dieses Merkmal liesse sich von aussen
 * "Neues Token erzeugen" ausloesen - danach beantwortet der Endpunkt jeden
 * virtuellen Ausgang mit 403, und ein virtueller Ausgang wertet die Antwort
 * nicht aus: der Ausfall bliebe still.
 *
 * Einen einzelnen Handler kann man beim Erweitern vergessen, einen
 * Wachposten am Eingang nicht.
 * ================================================================== */
$hk_fmt = hk_formtoken($hk_cfg);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hk_csrf_ok = true;
    if ($hk_fmt === '') {
        $hk_csrf_ok = false;
        $hk_fehler[] = hk_t('FEHLER.CSRF_KEIN_TOKEN');
    } elseif (!hk_formtoken_ok($hk_cfg)) {
        $hk_csrf_ok = false;
        $hk_fehler[] = hk_t('FEHLER.CSRF');
    }
    if (!$hk_csrf_ok) {
        // $_POST leeren, damit danach KEIN Handler mehr anlaeuft, ohne dass
        // jeder einzelne davon wissen muesste. Den aktiven Reiter behalten -
        // die Meldung soll dort stehen, wo der Bediener war.
        $hk_behalten = isset($_POST['activetab']) ? $_POST['activetab'] : null;
        $_POST = array();
        if ($hk_behalten !== null) { $_POST['activetab'] = $hk_behalten; }
    }
}

/* Aktiver Reiter. Die Positivliste steht ausgeschrieben - so findet
 * hausstandard_pruefen.py sie; dass sie von Leiste und Bereichen abweichen
 * KANN, ist der Preis, und dagegen steht keine Hoffnung, sondern die
 * Pruefzeile "Passen Reiterleiste, Bereiche und Positivliste zusammen?" im
 * Reiter Test. */
$hk_reiter = array('tab-settings', 'tab-schaubild', 'tab-mqtt', 'tab-loxone', 'tab-test', 'tab-log');
$hk_tab = 'tab-settings';
if (isset($_POST['activetab']) && is_string($_POST['activetab'])
    && in_array((string) $_POST['activetab'], $hk_reiter, true)) {
    $hk_tab = (string) $_POST['activetab'];
} elseif (isset($_GET['form']) && is_string($_GET['form'])
          && in_array('tab-' . (string) $_GET['form'], $hk_reiter, true)) {
    $hk_tab = 'tab-' . (string) $_GET['form'];
}

$hk_schau = require __DIR__ . '/schaubild_linie.php';
$hk_schau_felder = '<input data-role="none" type="hidden" name="hk_schaubild" value="1"><input data-role="none" type="hidden" name="activetab" value="tab-schaubild"><input data-role="none" type="hidden" name="fmt" value="' . hk_e($hk_fmt) . '">';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { schaubild_abruf($hk_schau, $hk_schau_felder); }

/* ==================================================================
 * DIE HANDLER STEHEN VOR lbheader() - DAS IST BAUVORSCHRIFT
 * ==================================================================
 *
 * Stand der Kopf davor, war er beim Aufruf von header() schon
 * geschrieben - "Cannot modify header information", und der Knopf
 * "Einstellungen sichern" lieferte eine Seite mit angehaengtem JSON
 * statt einer Datei.
 *
 * Am PHP-CLI ist das unsichtbar: header() ist dort wirkungslos und
 * headers_sent() immer falsch. Und wer OHNE gueltiges Formularmerkmal
 * misst, wird vom Wachposten abgewiesen, bevor der Handler anlaeuft.
 * Beides hat den Fehler lange verdeckt.
 *
 * Reihenfolge: Bibliothek, Konfiguration, Wachposten, Reiterwahl,
 * ALLE Handler samt Downloads, dann erst lbheader(), dann HTML.
 *
 * Seit 1.3.15 (O1, Regeln/04) endet JEDER POST mit einer Umleitung 303 auf
 * index.php?form=<reiter>; Meldungen und das Ergebnis eines Testknopfs
 * reisen als Einmalmeldung. Bis 1.3.14 antwortete jeder POST mit 200, und F5
 * wiederholte Speichern samt Dienstneustart, Zurueckspielen und die
 * Schaltknoepfe im Reiter Test (Befund oberflaeche 5, Bauart D). Ausgenommen
 * sind nur die Downloads: sie liefern ihre Datei unmittelbar.
 * ================================================================== */
/* ============ Loxone-Vorlage herunterladen ============ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['download'])
    && in_array($_POST['download'], array('vo', 'bt', 'mqtt'), true)) {
    // Seit 1.3.26 dazu 'bt' (Vorlage "Heimkino Bild und Ton"). Gruppe 9 (1.3.30, E8): die Eingangsvorlage
    // VI_Heimkino.xml (VirtualInHttp mit Scheinadresse - der Kunstgriff) entfaellt; die Werte kommen als
    // Virtuelle Eingaenge ueber das MQTT-Gateway (Namenstabelle). Neu 'mqtt': die Vorlage der MQTT-Befehle
    // (Entwurf 3.8). 'vo' und 'bt' (HTTP mit Token) bleiben fuer bestehende Anlagen. Ein anderer Wert liefert
    // nichts (bis 1.3.29: die Eingangsvorlage).
    if ($_POST['download'] === 'vo') {
        list($hk_dname, $hk_dinhalt) = hk_vo_vorlage($hk_cfg);
    } elseif ($_POST['download'] === 'bt') {
        list($hk_dname, $hk_dinhalt) = hk_bt_vorlage($hk_cfg);
    } else {
        list($hk_dname, $hk_dinhalt) = hk_vorlage_mqtt_out($hk_cfg);
    }
    // H21 (1.3.30, Hausangleichung - keine Wirkung belegbar): eine gepufferte Ausgabe vor dem Datenstrom verwerfen.
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/x-download');
    // Die Anfuehrungszeichen um den Dateinamen sind Pflicht: ohne sie
    // bricht jeder Name, der ein Leerzeichen enthaelt.
    header('Content-Disposition: attachment; filename="' . $hk_dname . '"');
    header('Content-Length: ' . strlen($hk_dinhalt));
    echo $hk_dinhalt;
    exit;
}

/* ============ Test-Aktionen ============ */
$hk_test_titel = '';
$hk_test_text  = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test'])
    && is_string($_POST['test'])) {
    require_once __DIR__ . '/hk_test.php';
    list($hk_test_titel, $hk_test_text) = hk_test_ausfuehren((string) $_POST['test']);
    $hk_tab = 'tab-test';
}

/* ============ Xbox: Anwendungskennung ============ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['xbox_app'])) {
    $hk_geheim_roh = isset($_POST['client_secret']) ? $_POST['client_secret'] : '';
    $hk_geheim = is_string($hk_geheim_roh) ? trim($hk_geheim_roh) : '';
    // Nr. 19 (B-Nachzug 01.10.2026): Anwendungskennung und Umleitungs-URI
    // werden mit derselben Pruefung wie beim Zurueckspielen gehalten
    // (hk_anmeldung_wert_gueltig). Bis 1.3.17 wurden sie ungeprueft
    // gespeichert, ein Feld statt einer Zeichenkette wurde zu "Array", und
    // eine leere Umleitungs-URI wurde still auf die Vorgabe gesetzt. Nur der
    // Rand wird still beschnitten; ein leeres Geheimnis heisst "unveraendert".
    $hk_cid = isset($_POST['client_id']) ? $_POST['client_id'] : '';
    $hk_cid = is_string($hk_cid) ? trim($hk_cid) : $hk_cid;
    if (!hk_anmeldung_wert_gueltig('client_id', $hk_cid)) {
        $hk_fehler[] = hk_t('FEHLER.CLIENT_ID');
        $hk_eingaben_form = 'xbox_app';
        $hk_beanstandet[] = 'client_id';
    }
    $hk_rl = isset($_POST['rueckleitung']) ? $_POST['rueckleitung'] : '';
    $hk_rl = is_string($hk_rl) ? trim($hk_rl) : $hk_rl;
    if ($hk_rl === '' || !hk_anmeldung_wert_gueltig('redirect_uri', $hk_rl)) {
        $hk_fehler[] = hk_tf('FEHLER.RUECKLEITUNG', array('%1' => hk_e(HK_RUECKLEITUNG)));
        $hk_eingaben_form = 'xbox_app';
        $hk_beanstandet[] = 'rueckleitung';
    }
    if (!is_string($hk_geheim_roh) || !hk_anmeldung_wert_gueltig('client_secret', $hk_geheim)) {
        $hk_fehler[] = hk_t('FEHLER.CLIENT_SECRET');
        $hk_geheim = '';
        $hk_eingaben_form = 'xbox_app';
        $hk_beanstandet[] = 'client_secret';
    }
    // Eine GUID kann nicht die Spalte "Wert" sein. Lieber hier abweisen als
    // den Benutzer in ein invalid_client von Microsoft laufen lassen.
    //
    // Bei einer Beanstandung wird NICHTS gespeichert, auch Anwendungskennung
    // und Umleitungs-URI nicht (Entscheidung des Hausherrn 30.09.2026,
    // Regeln/04): die Eingaben kommen ueber X-2 zurueck ins Formular. Bis zum
    // Verbesserungsbau wurden die uebrigen Felder trotzdem gespeichert.
    if (!in_array('client_secret', $hk_beanstandet, true) && $hk_geheim !== '' && hk_ist_guid($hk_geheim)) {
        $hk_fehler[] = hk_t('FEHLER.GEHEIMNIS_GUID');
        $hk_geheim = '';
        $hk_eingaben_form = 'xbox_app';
        $hk_beanstandet[] = 'client_secret';
    }
    $hk_ok = $hk_beanstandet ? null : hk_xbox_app_speichern($hk_cid, $hk_geheim, $hk_rl);
    if ($hk_ok === null) {
        // beanstandet: nichts gespeichert (Hinweis SET.EINGABEN_ZURUECK beim GET)
    } elseif ($hk_ok) {
        $hk_hinweis[] = hk_t('MELD.KENNUNG_GESPEICHERT');
    } else {
        $hk_fehler[] = hk_tf('FEHLER.AUTH_SCHREIBEN', array('%1' => hk_e($hk_p['auth'])));
    }
    // Wurde ein neues Geheimnis hinterlegt und steht noch kein Ablaufdatum in
    // der Konfiguration, wird das Azure-Hoechstmass von 24 Monaten eingetragen.
    // Niemand soll sich einen Termin zwei Jahre im Voraus merken muessen.
    if ($hk_ok && $hk_geheim !== ''
        && trim(hk_cfg($hk_cfg, 'xbox', 'geheimnis_ablauf', '')) === '') {
        $hk_mit = $hk_cfg;
        $hk_mit['xbox']['geheimnis_ablauf'] = hk_ablauf_vorschlag();
        if (hk_config_write($hk_mit)) {
            $hk_cfg = hk_config_read();
            $hk_hinweis[] = hk_tf('MELD.FRIST_EINGETRAGEN', array(
                '%1' => hk_e(date('d.m.Y', strtotime(hk_cfg($hk_cfg, 'xbox', 'geheimnis_ablauf', ''))))));
        }
    }
    $hk_tab = 'tab-settings';
}

/* ============ Xbox: Code einloesen ============ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['xbox_code'])) {
    $hk_code = trim((string) (isset($_POST['code']) ? $_POST['code'] : ''));
    if ($hk_code === '') {
        $hk_fehler[] = hk_t('FEHLER.KEIN_CODE');
    } elseif (!hk_xbox_code_hinterlegen($hk_code)) {
        $hk_fehler[] = hk_tf('FEHLER.CODE_SCHREIBEN', array('%1' => hk_e($hk_p['code'])));
    } else {
        // Der Code geht ueber eine Datei mit Rechten 0600, NICHT als
        // Argument: Argumente stehen in /proc/<pid>/cmdline und sind fuer
        // jeden lokalen Benutzer lesbar. Zusammen mit dem Clientgeheimnis
        // laesst sich aus dem Code ein Erneuerungstoken loesen.
        list($hk_rc, $hk_aus) = hk_cmd(array('xbox-code'));
        if ($hk_rc === 0) {
            $hk_hinweis[] = hk_t('MELD.ANMELDUNG_OK');
        } else {
            $hk_fehler[] = hk_tf('FEHLER.ANMELDUNG', array('%1' => hk_e($hk_aus)));
        }
    }
    $hk_tab = 'tab-settings';
}

/* ============ Xbox: Anmeldung loeschen ============ */
/* 1.3.32: Sprachansagen, eigenes Formular. Die Testansage spricht immer. */
/* 1.3.46: Testmeldung an SignalBot (Knopf unter den Sprachansagen) - wie die Testansage darunter. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['meld_test'])) {
    list($hk_at, $hk_ag) = hk_meld_test();
    if ($hk_at) { $hk_hinweis[] = hk_e(hk_t('SIGNALMELDUNG.T_OK')); } else { $hk_fehler[] = hk_e($hk_ag); }
    $hk_tab = 'tab-settings';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ansage_test'])) {
    list($hk_at, $hk_ag) = hk_ansage_test();
    if ($hk_at) { $hk_hinweis[] = hk_e(hk_t('ANSAGEPLUGIN.M_TEST_OK')); } else { $hk_fehler[] = hk_e(hk_t('ANSAGEPLUGIN.M_TEST_FEHL') . ' ' . $hk_ag); }
    $hk_tab = 'tab-settings';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ansage_speichern'])) {
    list($hk_ao, $hk_af, $hk_ah) = hk_ansage_post($_POST);
    if ($hk_af) { foreach ($hk_af as $hk_ax) { $hk_fehler[] = hk_e($hk_ax); } }
    elseif ($hk_ao) { $hk_hinweis[] = hk_e(trim(hk_t('ANSAGEPLUGIN.M_OK') . ' ' . implode(' ', $hk_ah))); }
    else { $hk_fehler[] = hk_e(hk_t('ANSAGEPLUGIN.M_FEHL')); }
    $hk_tab = 'tab-settings';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['xbox_vergessen'])) {
    list($hk_rc, $hk_aus) = hk_cmd(array('xbox-vergessen'));
    if ($hk_rc === 0) {
        $hk_hinweis[] = hk_t('MELD.ANMELDUNG_GELOESCHT');
    } else {
        $hk_fehler[] = hk_e($hk_aus);
    }
    $hk_tab = 'tab-settings';
}

/* ============ MQTT speichern - eigener Handler, eigener Reiter ============
 *
 * MQTT wohnt vollstaendig im Reiter MQTT (Beschluss 14.08.2026). Bis 1.2.11
 * lagen Haken und Themenpraefix im Einstellungsformular, waehrend der
 * MQTT-Reiter kein einziges Eingabefeld hatte.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mqtt'])) {
    $hk_neu = $hk_cfg;
    $hk_neu['heimkino']['mqtt'] = isset($_POST['mqtt']) ? '1' : '0';

    $hk_praefix_roh = isset($_POST['themenpraefix']) && is_string($_POST['themenpraefix'])
        ? trim((string) $_POST['themenpraefix']) : '';
    // ABWEISEN, nicht zurechtbiegen. Bis 1.2.11 wurden unerlaubte Zeichen
    // stillschweigend entfernt und ein vollstaendig weggefilterter Wert
    // wortlos auf "heimkino" zurueckgesetzt - damit aenderten sich in einem
    // Zug alle MQTT-Themen, das einzutragende Abo und saemtliche Titel der
    // virtuellen Eingaenge, und der Bediener sah nur "gespeichert".
    if ($hk_praefix_roh === '') {
        $hk_fehler[] = hk_t('FEHLER.PRAEFIX_LEER');
        $hk_eingaben_form = 'mqtt';
        $hk_beanstandet[] = 'themenpraefix';
    } elseif (!hk_wert_pruefen('heimkino', 'themenpraefix', $hk_praefix_roh)[0]) {
        $hk_fehler[] = hk_t('FEHLER.PRAEFIX');
        $hk_eingaben_form = 'mqtt';
        $hk_beanstandet[] = 'themenpraefix';
    } elseif (hb_bereich($hk_praefix_roh) !== ''
              && $hk_praefix_roh !== (string) hk_cfg(hk_config_read(), 'heimkino', 'themenpraefix', '')) {   // nur NEUE Eingaben: ein schon gespeichertes Praefix sperrt das Speichern
        // des Reiters nicht (Regeln/07; Bauart Einspeisebremse 0.9.25)
        /* 1.3.46 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix auf einem
         * gemeinsamen Bereich unter haus/ - nur hier und beim Zurueckspielen, nicht in der Pruefung beim Lesen der
         * Konfiguration: ein schon gespeichertes bleibt in Betrieb, der Reiter Test meldet es. */
        $hk_fehler[] = sprintf(hk_t('HAUSBEREICH.FEHLER'), hk_e($hk_praefix_roh), hk_e(hb_bereich($hk_praefix_roh)));
        $hk_eingaben_form = 'mqtt';
        $hk_beanstandet[] = 'themenpraefix';
    } else {
        $hk_neu['heimkino']['themenpraefix'] = $hk_praefix_roh;
    }

    // Gruppe 9 (1.3.30, Entwurf 3.3/3.9): die beiden Haken der Befehlsbruecke. Mit "Befehle ueber MQTT
    // annehmen" muss der Praefix in die Grenze der Bruecke passen (hoechstens 5 Ebenen zu 40 Zeichen, zusammen
    // 100) - das Plugin erlaubt laengere; dann wird beanstandet, nicht gekuerzt.
    $hk_neu['heimkino']['befehle_mqtt_ein'] = isset($_POST['befehle_mqtt_ein']) ? '1' : '0';
    $hk_neu['heimkino']['befehle_mqtt_steuern'] = isset($_POST['befehle_mqtt_steuern']) ? '1' : '0';
    if (!$hk_beanstandet && $hk_neu['heimkino']['befehle_mqtt_ein'] === '1' && hk_bruecke_laden()
        && !bb_praefix_gueltig($hk_neu['heimkino']['themenpraefix'])) {
        $hk_fehler[] = hk_t('FEHLER.PRAEFIX_BRUECKE');
        $hk_eingaben_form = 'mqtt';
        $hk_beanstandet[] = 'themenpraefix';
    }
    $hk_praefix_alt = hk_cfg($hk_cfg, 'heimkino', 'themenpraefix', 'heimkino');

    if ($hk_beanstandet) {
        // Nichts gespeichert, auch der Haken nicht (Entscheidung 30.09.2026).
    } elseif (hk_config_write($hk_neu)) {
        $hk_saved = true;
        $hk_cfg = hk_config_read();
        $hk_pid_neu = hk_dienst('restart');
        $hk_hinweis[] = hk_dienst_sperre() ?: ($hk_pid_neu ? hk_t('MELD.DIENST_NEU') : hk_t('MELD.DIENST_AUS'));
        // Gruppe 9: die Befehlsbruecke direkt starten bzw. anhalten (Bauart mt/ic/cc); bei gewechseltem Praefix
        // neu starten. Der Waechter in cron.01min holt einen gescheiterten Start nach.
        $hk_bs = hk_bruecke_schalten($hk_praefix_alt !== hk_cfg($hk_cfg, 'heimkino', 'themenpraefix', 'heimkino'));
        $hk_bss = hk_bruecke_satz($hk_bs);
        if ($hk_bss !== '') {
            if ($hk_bs[0] === 'start_fehl' || $hk_bs[0] === 'stop_fehl') {
                $hk_fehler[] = $hk_bss;
            } else {
                $hk_hinweis[] = $hk_bss;
            }
        }
    } else {
        $hk_fehler[] = hk_tf('FEHLER.CFG_SCHREIBEN', array('%1' => hk_e($hk_p['config'])));
    }
    $hk_tab = 'tab-mqtt';
}

/* ============ Schaubild ============ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hk_schaubild'])) {
    list($hk_schau_ok, $hk_schau_satz) = schaubild_absenden($hk_schau, $_POST);
    if ($hk_schau_ok) { $hk_hinweis[] = hk_e($hk_schau_satz); } else { $hk_fehler[] = hk_e($hk_schau_satz); }
    $hk_tab = 'tab-schaubild';
}

/* ============ HTTP-Endpunkt ein/aus (Gruppe 9, 1.3.30, Entwurf 3.7) ============
 *
 * Eigenes kleines Formular im zugeklappten HTTP-Abschnitt des Reiters Einbindung (Formulartoken im Block). Der
 * Dienst braucht den Haken nicht - kein Neustart. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_endpunkt'])) {
    $hk_neu = $hk_cfg;
    $hk_neu['heimkino']['endpunkt_ein'] = isset($_POST['endpunkt_ein']) ? '1' : '0';
    if (hk_config_write($hk_neu)) {
        $hk_saved = true;
        $hk_cfg = hk_config_read();
        $hk_hinweis[] = $hk_neu['heimkino']['endpunkt_ein'] === '1' ? hk_t('MELD.ENDPUNKT_AN') : hk_t('MELD.ENDPUNKT_AUS');
    } else {
        $hk_fehler[] = hk_tf('FEHLER.CFG_SCHREIBEN', array('%1' => hk_e($hk_p['config'])));
    }
    $hk_tab = 'tab-loxone';
}

/* ============ Dienst steuern ============ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dienst'])
    && is_string($_POST['dienst'])
    && in_array($_POST['dienst'], array('start', 'stop', 'restart'), true)) {
    $hk_pid_neu = hk_dienst((string) $_POST['dienst']);
    $hk_hinweis[] = hk_dienst_sperre((string) $_POST['dienst']) ?: ($hk_pid_neu
        ? hk_tf('PRUEF.DIENST_JA', array('%1' => (string) $hk_pid_neu))
        : hk_t('PRUEF.DIENST_NEIN'));
    $hk_tab = 'tab-settings';
}

/* ============ Einstellungen speichern ============ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    $hk_neu = $hk_cfg;

    /* Steuerzeichen entfernen - und zwar OHNE /u.
     *
     * Bis 1.2.11 stand hier preg_replace('/[\x00-\x1F\x7F"\']+/u', ...). Mit
     * /u gibt preg_replace bei ungueltigem UTF-8 NULL zurueck, trim(null)
     * ergibt '' - und ein aus einer Latin-1-Quelle eingefuegtes Zeichen
     * loeschte das ganze Feld, waehrend die Seite "gespeichert" meldete.
     * Der Zweig "war da, ist jetzt weg" konnte das nicht auffangen, weil
     * der Ausgangswert selbst schon leer war.
     */
    /* Seit 1.3.15 (O2) wird nur noch der Rand beschnitten. Bis 1.3.14
     * entfernte diese Stelle Anfuehrungszeichen und Steuerzeichen still:
     * aus FD00"1234'5678 wurde FD0012345678 und aus 192.168.178."50 eine
     * gueltige Adresse, beide ohne Meldung (Befund oberflaeche 6). Jetzt
     * scheitert ein solcher Wert an der Positivliste (hk_wert_pruefen, dieselbe
     * wie beim Zurueckspielen) und wird gemeldet; der alte Wert bleibt.
     * Ein Feld statt einer Zeichenkette ergibt einen Wert, der sicher
     * scheitert - bis 1.3.14 wurde daraus ein leeres Feld. */
    $hk_saeubern = function ($s) {
        if (!is_string($s)) { return "\x00"; }
        return trim($s);
    };
    $hk_ganz = function ($wert, $vorgabe, $min, $max, &$fehler, $schluessel) {
        // Nr. 19 (B-Nachzug 01.10.2026): ein Feld statt einer Zeichenkette
        // behielt bis 1.3.17 STILL den alten Wert - jetzt beanstandet.
        if (!is_string($wert) && !is_numeric($wert)) {
            $fehler[] = hk_t($schluessel);
            return (string) $vorgabe;
        }
        if (!preg_match('/^-?[0-9]+\z/', trim((string) $wert))) {
            $fehler[] = hk_t($schluessel);
            return (string) $vorgabe;
        }
        $n = (int) $wert;
        if ($n < $min || $n > $max) {
            $fehler[] = hk_t($schluessel);
            return (string) $vorgabe;
        }
        return (string) $n;
    };
    // X-2: neue Beanstandungen seit dem letzten Merken gehoeren zu $feld.
    // '' setzt nur den Zaehler (eine Meldung, die zu keinem Feld gehoert).
    $hk_n0 = count($hk_fehler);
    $hk_merk = function ($feld) use (&$hk_fehler, &$hk_beanstandet, &$hk_n0) {
        if ($feld !== '' && count($hk_fehler) > $hk_n0) {
            $hk_beanstandet[] = $feld;
        }
        $hk_n0 = count($hk_fehler);
    };

    $hk_neu['heimkino']['enabled'] = isset($_POST['enabled']) ? '1' : '0';
    $hk_neu['heimkino']['nachfassen'] = isset($_POST['nachfassen']) ? '1' : '0';
    $hk_neu['heimkino']['intervall'] = $hk_ganz(
        isset($_POST['intervall']) ? $_POST['intervall'] : '',
        hk_cfg($hk_cfg, 'heimkino', 'intervall', '60'), 10, 3600,
        $hk_fehler, 'FEHLER.INTERVALL');
    $hk_merk('intervall');

    // Token nur auf ausdruecklichen Wunsch neu wuerfeln - es steckt in den
    // Adressen im Miniserver.
    if (isset($_POST['token_neu'])) {
        try {
            $hk_neu['heimkino']['aktionstoken'] = hk_token_erzeugen();
            $hk_hinweis[] = hk_t('MELD.TOKEN_NEU');
        } catch (RuntimeException $e) {
            $hk_fehler[] = hk_tf('FEHLER.KEIN_ZUFALL', array('%1' => hk_e($e->getMessage())));
        }
    }
    $hk_merk('');

    /* --- Beamer --- */
    $hk_neu['beamer']['aktiv'] = isset($_POST['beamer_aktiv']) ? '1' : '0';

    $hk_ip = $hk_saeubern(isset($_POST['beamer_ip']) ? $_POST['beamer_ip'] : '');
    if (hk_wert_pruefen('beamer', 'ip', $hk_ip)[0]) {
        $hk_neu['beamer']['ip'] = $hk_ip;
    } else {
        $hk_fehler[] = hk_t('FEHLER.BEAMER_IP');
    }
    $hk_merk('beamer_ip');

    // Die MAC wird zur Anzeige in Zweiergruppen gesetzt - das ist eine
    // Darstellungsfrage und keine Umschrift des Wertes: Hexziffern sind
    // gross wie klein derselbe Wert, und die Trennzeichen sind bedeutungslos.
    // Anders als beim Keycode, wo genau diese acht Zeichen in die
    // Schluesselableitung gehen.
    $hk_mac_roh = $hk_saeubern(isset($_POST['beamer_mac']) ? $_POST['beamer_mac'] : '');
    if ($hk_mac_roh === '') {
        $hk_neu['beamer']['mac'] = '';
    } elseif (hk_wert_pruefen('beamer', 'mac', $hk_mac_roh)[0]) {
        $hk_hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $hk_mac_roh));
        $hk_neu['beamer']['mac'] = implode(':', str_split($hk_hex, 2));
    } else {
        $hk_fehler[] = hk_t('FEHLER.BEAMER_MAC');
    }
    $hk_merk('beamer_mac');

    // Der Keycode wird NICHT grossgeschrieben, sondern geprueft. Aus genau
    // diesen acht Zeichen leitet PBKDF2 den Schluessel ab; eine stille
    // Umschrift waere eine Umschrift des Schluessels. Die Vorlage
    // (lgtv-ip-control) prueft ebenfalls /[A-Z0-9]{8}/ und wandelt nichts.
    // H23 (1.3.30, Regeln/04): Kennwortfeld ohne gespeicherten Wert. Leer heisst unveraendert; geloescht wird nur
    // mit dem Haken "Keycode loeschen". Bis 1.3.29 stand der Keycode im Klartext im HTML (value=...).
    $hk_key = $hk_saeubern(isset($_POST['beamer_keycode']) ? $_POST['beamer_keycode'] : '');
    if ($hk_key === '') {
        if (isset($_POST['beamer_keycode_loeschen'])) {
            $hk_neu['beamer']['keycode'] = '';
        }
    } elseif (hk_wert_pruefen('beamer', 'keycode', $hk_key)[0]) {
        $hk_neu['beamer']['keycode'] = $hk_key;
    } else {
        $hk_fehler[] = hk_t('FEHLER.BEAMER_KEYCODE');
    }
    $hk_merk('beamer_keycode');

    $hk_neu['beamer']['port'] = $hk_ganz(
        isset($_POST['beamer_port']) ? $_POST['beamer_port'] : '',
        hk_cfg($hk_cfg, 'beamer', 'port', '9761'), 1, 65535,
        $hk_fehler, 'FEHLER.BEAMER_PORT');
    $hk_merk('beamer_port');
    $hk_neu['beamer']['zeitgrenze'] = $hk_ganz(
        isset($_POST['beamer_zeitgrenze']) ? $_POST['beamer_zeitgrenze'] : '',
        hk_cfg($hk_cfg, 'beamer', 'zeitgrenze', '5'), 1, 60,
        $hk_fehler, 'FEHLER.BEAMER_ZEITGRENZE');
    $hk_merk('beamer_zeitgrenze');
    $hk_neu['beamer']['zusatzwerte'] = isset($_POST['beamer_zusatzwerte']) ? '1' : '0';

    /* --- Kino-Szene ---
     *
     * Eingang und Bildmodus werden gegen die Wortliste der Vorlage gehalten,
     * nicht gegen ein Muster: ein Wert, den das Geraet nicht kennt, kaeme als
     * unlesbare Antwort zurueck statt als Fehler. Leer heisst "diesen Schritt
     * ueberspringen". Laesst sich die Liste nicht holen (lg_beamer.py nicht
     * aufrufbar), wird nur die Form geprueft - und die Oberflaeche sagt das
     * dann auch, statt eine Auswahl vorzutaeuschen, die sie nicht hat.
     */
    $hk_neu['szene']['aktiv'] = isset($_POST['szene_aktiv']) ? '1' : '0';
    // Kino-1 (Verbesserungsbau 30.09.2026): Hausereignis haus/szene/kino.
    $hk_neu['szene']['hausereignis'] = isset($_POST['szene_hausereignis']) ? '1' : '0';
    $hk_woerter_h = hk_woerter();
    $hk_pruefe_wort = function ($feld, $art, $schluessel) use (&$hk_fehler, $hk_woerter_h) {
        $liste = isset($hk_woerter_h[$art]) ? $hk_woerter_h[$art] : array();
        // Nr. 19 (B-Nachzug 01.10.2026): ein Feld statt einer Zeichenkette
        // wurde bis 1.3.17 still zu "" (Schritt ueberspringen) und gespeichert.
        if (isset($_POST[$feld]) && !is_string($_POST[$feld])) {
            $hk_fehler[] = hk_tf($schluessel, array('%1' => '[]', '%2' => hk_e(implode(', ', $liste))));
            return null;
        }
        $w = isset($_POST[$feld]) ? trim((string) $_POST[$feld]) : '';
        if ($w === '') { return ''; }
        if ($liste) {
            if (in_array($w, $liste, true)) { return $w; }
        } elseif (preg_match('/^[A-Za-z0-9_]{1,32}\z/', $w)) {
            return $w;
        }
        $hk_fehler[] = hk_tf($schluessel, array('%1' => hk_e($w),
            '%2' => hk_e(implode(', ', $liste))));
        return null;
    };
    $hk_se = $hk_pruefe_wort('szene_eingang', 'eingang', 'FEHLER.SZENE_EINGANG');
    if ($hk_se !== null) { $hk_neu['szene']['eingang'] = $hk_se; }
    $hk_merk('szene_eingang');
    $hk_sb = $hk_pruefe_wort('szene_bildmodus', 'bildmodus', 'FEHLER.SZENE_BILDMODUS');
    if ($hk_sb !== null) { $hk_neu['szene']['bildmodus'] = $hk_sb; }
    $hk_merk('szene_bildmodus');
    $hk_neu['szene']['warten_beamer'] = $hk_ganz(
        isset($_POST['szene_warten_beamer']) ? $_POST['szene_warten_beamer'] : '',
        hk_cfg($hk_cfg, 'szene', 'warten_beamer', '120'), 10, 600,
        $hk_fehler, 'FEHLER.SZENE_WARTEN');
    $hk_merk('szene_warten_beamer');
    $hk_neu['szene']['warten_xbox'] = $hk_ganz(
        isset($_POST['szene_warten_xbox']) ? $_POST['szene_warten_xbox'] : '',
        hk_cfg($hk_cfg, 'szene', 'warten_xbox', '90'), 10, 600,
        $hk_fehler, 'FEHLER.SZENE_WARTEN');
    $hk_merk('szene_warten_xbox');

    /* --- Xbox --- */
    $hk_neu['xbox']['aktiv'] = isset($_POST['xbox_aktiv']) ? '1' : '0';
    // Die Kennung ist eine undurchsichtige Zeichenkette. Sie wird NICHT in
    // Grossbuchstaben gewandelt und es werden keine Zeichen entfernt; nur der
    // Rand wird beschnitten. Die erste Fassung warf Bindestriche weg und
    // schrieb alles gross. BERICHTIGT 1.3.15: bis 1.3.14 stand dieser Satz
    // hier, waehrend $hk_saeubern Anfuehrungszeichen doch still entfernte
    // (Befund oberflaeche 6). Jetzt scheitert ein Anfuehrungszeichen an der
    // Positivliste und wird gemeldet.
    $hk_kennung = $hk_saeubern(isset($_POST['xbox_geraete_id']) ? $_POST['xbox_geraete_id'] : '');
    if (hk_wert_pruefen('xbox', 'geraete_id', $hk_kennung)[0]) {
        $hk_neu['xbox']['geraete_id'] = $hk_kennung;
    } else {
        $hk_fehler[] = hk_t('FEHLER.XBOX_ID');
    }
    $hk_merk('xbox_geraete_id');

    // Ablaufdatum. Leer ist erlaubt - dann warnt das Plugin nicht. Ein
    // unlesbares Datum wird abgewiesen, statt still eine Warnung zu
    // verschlucken, die in zwei Jahren gebraucht wird.
    // Nr. 19 (B-Nachzug 01.10.2026): ein Feld statt einer Zeichenkette wurde
    // bis 1.3.17 still zu "" und loeschte das gespeicherte Datum.
    $hk_frist_roh = isset($_POST['xbox_geheimnis_ablauf']) ? $_POST['xbox_geheimnis_ablauf'] : '';
    $hk_frist = is_string($hk_frist_roh) ? trim($hk_frist_roh) : '';
    if (!is_string($hk_frist_roh)) {
        $hk_fehler[] = hk_t('FEHLER.FRIST');
    } elseif ($hk_frist === '') {
        $hk_neu['xbox']['geheimnis_ablauf'] = '';
    } elseif (hk_datum_gueltig($hk_frist)) {
        // checkdate seit 1.3.15 (O2): bis 1.3.14 genuegte strtotime(), und
        // aus 2027-02-31 wurde still der 03.03.2027.
        $hk_neu['xbox']['geheimnis_ablauf'] = $hk_frist;
    } else {
        $hk_fehler[] = hk_t('FEHLER.FRIST');
    }
    $hk_merk('xbox_geheimnis_ablauf');
    if ($hk_beanstandet) {
        $hk_eingaben_form = 'settings';
    }

    // Bei einer Beanstandung wird NICHTS gespeichert (Entscheidung des
    // Hausherrn 30.09.2026, Regeln/04 "Nach einer Beanstandung stehen die
    // eingetippten Werte wieder im Formular"). Bis zum Verbesserungsbau
    // wurden die uebrigen Felder trotzdem uebernommen, damit niemand alles
    // neu tippen musste - das leistet jetzt X-2. Ein angekreuztes "neues
    // Token" wird dann ebenfalls nicht erzeugt, und sein Hinweis entfaellt.
    if ($hk_beanstandet) {
        $hk_hinweis = array_values(array_diff($hk_hinweis, array(hk_t('MELD.TOKEN_NEU'))));
    } elseif (hk_config_write($hk_neu)) {
        $hk_saved = true;
        $hk_cfg = hk_config_read();
        $hk_fmt = hk_formtoken($hk_cfg);   // wechselt mit dem Aktionstoken
        $hk_pid_neu = hk_dienst('restart');
        $hk_hinweis[] = hk_dienst_sperre() ?: ($hk_pid_neu ? hk_t('MELD.DIENST_NEU') : hk_t('MELD.DIENST_AUS'));
    } else {
        $hk_fehler[] = hk_tf('FEHLER.CFG_SCHREIBEN', array('%1' => hk_e($hk_p['config'])));
    }
    $hk_tab = 'tab-settings';
}

/* ---------------- Einstellungen sichern ----------------
 *
 * Ausgegeben wird die VOLLE Konfiguration samt Aktionstoken, dazu die
 * Xbox-Anmeldung und ein lesbarer Kopf (hk_sicherung_bauen). Ohne Token und
 * Anmeldung stuenden nach dem Zurueckspielen alle Felder richtig, und das
 * Plugin kaeme trotzdem nicht an die Anlage. Die Datei ist damit ein
 * Geheimnis: der Kopf sagt es, der Hinweis am Knopf sagt es, und die Antwort
 * darf von keinem Zwischenspeicher behalten werden.
 * Bis 1.3.14 stand hier json_encode(hk_cfg()) - hk_cfg verlangt drei
 * Argumente, und der Knopf endete unter 7.4 und 8.5 in HTTP 500 mit leerem
 * Rumpf (Befund code 1, oberflaeche 1). */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hk_sichern'])) {
    // X-3 (Verbesserungsbau 30.09.2026): bestuende ein gespeicherter Wert das
    // eigene Zurueckspielen nicht, sagt es der Kopf der Datei - mit den
    // NAMEN, nie den Werten. Geliefert wird trotzdem, vollstaendig.
    // 1.3.39: das gemeinsame Sicherungsmodul setzt _warnung selbst (dieselbe Pruefung wie beim Zurueckspielen).
    $hk_js = sicherung_json(hk_sicherung_bauen());
    if ($hk_js !== '') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="heimkino_einstellungen_'
               . date('Ymd_His') . '.json"');
        header('Cache-Control: no-store, private');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($hk_js));
        echo $hk_js;
        exit;
    }
    $hk_fehler[] = hk_t('SET.SICH_SCHREIBFEHLER');
    $hk_tab = 'tab-settings';
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * is_uploaded_file() ZUERST: ohne diese Pruefung liesse sich jede Datei des
 * Servers unterschieben. Dann die Groessengrenze - seit 1.3.39 die des Moduls (256 kB), bis 1.3.38
 * waren es hier 64 kB; eine Sicherung dieses Plugins ist kaum zwei Kilobyte gross.
 *
 * Seit 1.3.15 (C2/C3) wird jeder Wert geprueft (hk_sicherung_lesen), der
 * Zweig steht VOR "Anzeige vorbereiten", die Meldung geht in $hk_hinweis und
 * zaehlt Werte, und der Dienst wird nachgezogen. Bis 1.3.14 lief der Zweig
 * erst nach dem Seitenaufbau, die Meldung landete in einer Variablen, die
 * nie ausgegeben wurde, die Seite zeigte die alten Werte - und wer danach
 * "Speichern" drueckte, schrieb sie zurueck (Befund code 3, oberflaeche 3). */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hk_zurueck'])) {
    /* 1.3.39: Haken, hochgeladene Datei und Groessengrenze prueft das gemeinsame Sicherungsmodul
     * (sicherung_eingang(), Modul 1.1.0, Entscheidung des Hausherrn 12.11.2026) - in jeder Linie gleich, und
     * vor is_uploaded_file() steht der Haken zurueck_ok: ohne ihn wird nichts gelesen und nichts geaendert. */
    list($hk_ein_roh, $hk_ein_ab) = sicherung_eingang(hk_sicherung_beschreibung(), $_POST, $_FILES, 'hk_sicherung');
    if ($hk_ein_ab !== null) {
        $hk_ein_m = sicherung_meldungen(hk_sicherung_beschreibung(), $hk_ein_ab);
        foreach ($hk_ein_m['fehler'] as $hk_ein_x) { $hk_fehler[] = $hk_ein_x; }
    } else {
        /* 1.3.39: das gemeinsame Sicherungsmodul liest und prueft (Kennzeichen, jeder Wert), verwirft Unbekanntes
         * mit Namen (oben, in den Abschnitten, im Teil xbox_anmeldung), laesst bei einem leeren Wert den bisherigen
         * stehen (auch das Aktionstoken, wie bis 1.3.38) und aendert bei einer Beanstandung GAR NICHTS - alle
         * Beanstandungen, nicht nur die erste. Die Schritte davor und danach stehen in den Rueckrufen, dieselben wie
         * bis 1.3.38: Vermerke aus dem geltenden Stand, die Sprachansagen zurueck in den Abschnitt ansage, Speichern
         * samt Zweitschrift (hk_config_write()), Xbox-Anmeldung, dann den Dienst nachziehen und sagen, was mit ihm
         * geschah (Regeln/05 Punkt 7; ein bewusst angehaltener Dienst bleibt angehalten). */
        $hk_b = hk_sicherung_beschreibung();
        $hk_b['vorbereiten'] = function ($neu) {
            $j = hk_ansage_cfg();
            $neu['ansage_token_herkunft'] = isset($j['ansage_token_herkunft']) && is_array($j['ansage_token_herkunft'])
                ? $j['ansage_token_herkunft'] : array();
            $neu['ansage_aus_datei'] = 1;
            return hk_sicherung_ansage_einbetten($neu);
        };
        $hk_b['speichern'] = function ($neu) { return hk_config_write($neu, false); };     // Modul 1.2.9: ohne Unbekanntes
        $hk_b['zweitschrift'] = function () { $q = hk_paths(); return array($q['config'], $q['zweit']); };
        $hk_b['nachziehen'] = function ($neu, $vorher, $r) use (&$hk_cfg, &$hk_fmt, &$hk_fehler, $hk_p) {
            $h = array();
            $hk_cfg = hk_config_read();
            $hk_fmt = hk_formtoken($hk_cfg);
            $anm = isset($r['teile']['xbox_anmeldung']) ? $r['teile']['xbox_anmeldung'] : null;
            $bisher = array();
            $auth = hk_xbox_auth_lesen();
            foreach (hk_sicherung_anmeldeschluessel() as $k) {
                $bisher[$k] = (isset($auth[$k]) && is_scalar($auth[$k])) ? (string) $auth[$k] : '';
            }
            // Gleich der geltenden (auch nach Regel 3: leere Felder tragen den geltenden Wert) heisst: keine neue.
            $lage = (is_array($anm) && $anm != $bisher) ? hk_xbox_anmeldung_uebernehmen($anm) : 'keine';
            if ($lage === 'ok') {
                $h[] = hk_t('SET.SICH_ANMELDUNG_OK');
            } elseif ($lage === 'fehler') {
                $hk_fehler[] = hk_tf('FEHLER.AUTH_SCHREIBEN', array('%1' => hk_e($hk_p['auth'])));
            } else {
                $h[] = hk_t('SET.SICH_ANMELDUNG_KEINE');
            }
            if (hk_dienst_pid()) {
                $pid = hk_dienst('restart');
                $h[] = hk_dienst_sperre() ?: ($pid ? hk_tf('SET.SICH_DIENST_NEU', array('%1' => (string) $pid)) : hk_t('SET.SICH_DIENST_WEG'));
            } else {
                $h[] = hk_t('SET.SICH_DIENST_AUS');
            }
            return $h;
        };
        $hk_r = sicherung_zurueckspielen($hk_b, $hk_ein_roh);
        $hk_m = sicherung_meldungen($hk_b, $hk_r);
        foreach ($hk_m['fehler'] as $hk_x) { $hk_fehler[] = $hk_x; }
        foreach ($hk_m['hinweise'] as $hk_x) { $hk_hinweis[] = $hk_x; }
    }
    $hk_tab = 'tab-settings';
}

/* ============ Jeder POST endet mit einer Umleitung (PRG, seit 1.3.15) ============
 *
 * Auch ein abgewiesener POST (Formularmerkmal falsch) und "Neu laden". Laesst
 * sich die Einmalmeldung nicht ablegen, wird wie bis 1.3.14 unmittelbar
 * gerendert - eine verschluckte Meldung waere schlimmer als ein F5-Risiko. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (hk_einmal_schreiben(array(
            'saved'      => $hk_saved,
            'hinweis'    => $hk_hinweis,
            'fehler'     => $hk_fehler,
            'test_titel' => $hk_test_titel,
            'test_text'  => $hk_test_text,
            'eingaben'   => hk_eingaben_sammeln($hk_eingaben_form, $hk_beanstandet),
        ))) {
        header('Location: index.php?form=' . substr($hk_tab, 4), true, 303);
        exit;
    }
} else {
    // Die Einmalmeldung wird NUR beim GET gelesen (Regeln/04) und dabei
    // geloescht.
    $hk_einmal = hk_einmal_lesen();
    if ($hk_einmal) {
        $hk_saved = !empty($hk_einmal['saved']);
        foreach (array('hinweis' => 'hk_hinweis', 'fehler' => 'hk_fehler') as $hk_q => $hk_z) {
            if (isset($hk_einmal[$hk_q]) && is_array($hk_einmal[$hk_q])) {
                foreach ($hk_einmal[$hk_q] as $hk_m) {
                    if (is_string($hk_m)) { ${$hk_z}[] = $hk_m; }
                }
            }
        }
        if (isset($hk_einmal['test_titel'], $hk_einmal['test_text'])
            && is_string($hk_einmal['test_titel']) && is_string($hk_einmal['test_text'])) {
            $hk_test_titel = $hk_einmal['test_titel'];
            $hk_test_text = $hk_einmal['test_text'];
        }
        // X-2: nach einer Beanstandung die eingetippten Werte zeigen.
        if (isset($hk_einmal['eingaben']) && is_array($hk_einmal['eingaben'])) {
            hk_eingaben_setzen($hk_einmal['eingaben']);
            if (hk_eingaben_aktiv() !== '') {
                $hk_hinweis[] = hk_t('SET.EINGABEN_ZURUECK');
            }
        }
    }
}

/* ============ Anzeige vorbereiten ============ */
hk_cfg_vervollstaendigen($hk_cfg);
$hk_ablauf = hk_cfg($hk_cfg, 'xbox', 'geheimnis_ablauf', '');
list($hk_ablauf_art, $hk_ablauf_tage, $hk_ablauf_datum) = hk_ablauf_lage($hk_ablauf);
$hk_praefix = hk_cfg($hk_cfg, 'heimkino', 'themenpraefix', 'heimkino');
$hk_pid     = hk_dienst_pid();
$hk_z       = hk_zustand();
$hk_alter   = hk_zustand_alter();
$hk_broker  = hk_mqtt_broker();
$hk_gwf     = hk_mqtt_fassung();
$hk_zeilen  = hk_log_ende();
$hk_xb      = hk_xbox_zustand();
$hk_anmelde = hk_xbox_anmeldeadresse();
$hk_token   = hk_cfg($hk_cfg, 'heimkino', 'aktionstoken', '');
$hk_host    = hk_hostname();

require_once __DIR__ . '/hk_test.php';
// Die Pruefzeilen, die einen Prozess starten oder das Netz fragen, laufen nur,
// wenn der Reiter Test serverseitig offen ist (seit 1.3.15, O8; Regeln/04).
$hk_pruefzeilen = hk_test_zeilen($hk_cfg, $hk_tab === 'tab-test');

$hk_frame = class_exists('LBWeb', false);

if ($hk_frame) {
    // H22 (1.3.30): die eigene Wiki-Seite, nicht die Startseite.
    require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
    LBWeb::lbheader(plugin_kopftitel('Heimkino', __DIR__), 'https://wiki.loxberry.de/plugins/heimkino/start', 'help.html');
}

?>
<style>
/* Hausstandard: eigener Behaelter, kein Schattenwurf, Reiter im Fluss.
   Wortgleich aus VORLAGE_hausstandard.css.html uebernommen. */
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap *, .sm-tabs, .sm-tabs * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0;
          padding: 9px 18px; font-size: 0.95em; color: #444 !important; text-decoration: none; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-feld { margin: 14px 0; }
.sm-feld > label { display: block; font-weight: 600; font-size: 0.9em; color: #555; margin: 0 0 4px; }
/* Bedienelemente werden von jQuery Mobile umgebaut und bekommen einen eigenen
   Behaelter. Begrenzt man das Feld selbst, bleibt der Behaelter breit - man
   sieht ein schmales Feld in einem breiten weissen Kasten. Deshalb wird
   ausschliesslich der Behaelter begrenzt. */
.sm-feld .ui-input-text, .sm-feld .ui-select, .sm-feld .ui-textinput { max-width: 520px; }
.sm-feld .ui-input-text input, .sm-feld .ui-input-text textarea { font-size: 0.95em; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-step { border: 1px solid #ddd; border-left: 4px solid #6dac20; background: #fafafa;
    border-radius: 6px; padding: 12px 14px; margin: 12px 0; font-size: 0.92em; line-height: 1.5; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 0.9em; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
.sm-tbl th { background: #eef3e6; font-weight: 600; }
.sm-mono { font-family: Consolas, "Courier New", monospace; background: #f0f0f0;
    padding: 1px 4px; border-radius: 3px; font-size: 0.94em; word-break: break-all; }
.sm-pre { background: #f4f4f4; border: 1px solid #ccc; padding: 10px; font-size: 0.85em;
    overflow: auto; margin: 8px 0; white-space: pre-wrap; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
/* LoxBerry bringt jQuery Mobile mit. Das formatiert JEDEN Knopf mit eigenem
   Hintergrund UND eigenen Hover-Regeln. Ohne !important steht weisse Schrift
   auf hellgrauem Grund - und beim Ueberfahren weiss auf weiss. Die
   Hover-Farben unten sind kein Feinschliff, sondern Pflicht. */
.sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn {
    flex: 0 0 auto; min-width: 250px; text-align: center; display: inline-flex;
    align-items: center; justify-content: center; line-height: 1.25;
    padding: 10px 14px !important; border-radius: 6px !important;
    color: #fff !important; text-decoration: none !important; font-size: 0.92em;
    border: 0 !important; cursor: pointer; font-weight: 600 !important;
    text-shadow: none !important; box-shadow: none !important;
    opacity: 1 !important; margin: 0 !important; width: auto !important; }
/* Statuskacheln - bewusst ein anderer Name als sm-knopfreihe. */
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }
.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
/* Eigene Hover- und Fokusfarben je Gruppe - sonst uebernimmt der Rahmen. */
.sm-wrap .sm-btn.sm-b-lesen:hover,   .sm-wrap .sm-btn.sm-b-lesen:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-technik:hover, .sm-wrap .sm-btn.sm-b-technik:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-aktion:hover,  .sm-wrap .sm-btn.sm-b-aktion:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
/* Reiterinhalte: nur der aktive ist sichtbar. MIT diesen zwei Zeilen und
   OHNE serverseitiges sm-active ist die Seite vollstaendig leer, sobald das
   Skript nicht laeuft. Die Klasse steht deshalb schon im ausgelieferten
   HTML - an der Leiste UND am Bereich. */
.sm-seite { display: none; padding-top: 4px; }
.sm-seite.sm-active { display: block; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-an  { color: #1a7f1a; font-weight: 700; }
.sm-aus { color: #b00000; font-weight: 700; }
/* Jede Tabelle mit mehr als sechs Spalten oder mit Eingabefeldern kommt in
   einen Rollbehaelter: .sm-tbl hat width:100% und .sm-wrap ein max-width
   ohne Ueberlauf - eine zu breite Spalte waere sonst UNERREICHBAR. */
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
/* Ein <select> ueber die volle Breite mit data-role="none" sieht aus wie ein
   Textfeld. Die Raute im SVG wird als %23 geschrieben: eine rohe Raute
   beendet in einer CSS-Adresse den Wert. */
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
/* Eigene Zutaten dieses Plugins - erlaubt, aber sie gehoeren benannt (Regel
   vom 22.08.2026, die Klassenliste gegen die Vorlage zaehlen):
   sm-check   - Beschriftung neben einem Haken, kein eigenes Feld-Label
   sm-reihe   - zwei bis drei Felder nebeneinander
   sm-scheibe - runder Zustandspunkt vor einer Zeile, dazu die drei
                Farbvarianten sm-gruen, sm-rot und sm-grau
   sm-log     - dunkler Protokollkasten
   sm-beanstandet - rot umrandetes Feld nach einer Beanstandung (X-2,
                Verbesserungsbau 30.09.2026)
   Umgekehrt fehlt aus der Vorlage nur sm-tabelle - die tote Klasse, die am
   19.08.2026 zurueckgenommen wurde. Gemessen mit dem Zweizeiler aus der
   Vorlage. */
.sm-check { display: block; font-weight: 400; font-size: 0.95em; color: #333; margin: 10px 0 4px; }
.sm-wrap input[type=checkbox] { width: 17px; height: 17px; margin: 0 6px 0 0; vertical-align: middle; }
.sm-wrap input[type=text], .sm-wrap input[type=password], .sm-wrap input[type=number], .sm-wrap input[type=date] {
  width: 100%; padding: 8px 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 0.95em; box-sizing: border-box; }
.sm-reihe { display: flex; gap: 12px; flex-wrap: wrap; }
.sm-wrap input.sm-beanstandet, .sm-wrap select.sm-beanstandet {
  border: 2px solid #c62828 !important; background-color: #fff5f5; }
.sm-reihe > div { flex: 1; min-width: 180px; }
.sm-scheibe { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; vertical-align: middle; }
.sm-scheibe.sm-gruen { background: #6dac20; }
.sm-scheibe.sm-rot   { background: #c62828; }
.sm-scheibe.sm-grau  { background: #9e9e9e; }
.sm-log { background: #1e1e1e; color: #d4d4d4; font-family: Consolas, "Courier New", monospace;
    font-size: 0.82em; padding: 12px; border-radius: 8px; max-height: 480px; overflow: auto; white-space: pre-wrap; }
/* Ergaenzung (Welle Bild, Entscheidung 45): Bild der Bausteine aus dem gemeinsamen Musterprojekt. */
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
/* Welle Bild 12 VOLL (1.3.26): Abschnitte, Schritte und Hinweise je Baustein-Liste. */
.sm-wrap h4.sm-h4 { color: #4f7d17; font-size: 0.98em; font-weight: 700; margin: 22px 0 4px;
    padding-top: 10px; border-top: 1px solid #e0e0e0; }
.sm-schritte { margin: 6px 0 0 18px; padding: 0; }
.sm-schritte li { margin: 3px 0; }
</style>

<div class="sm-wrap">
<h1 style="font-size:1.4em;margin:0 0 2px;">Heimkino</h1>
<p class="sm-hilfe"><?= hk_te('KOPF.UNTERTITEL') ?><?php
  $hk_ver = hk_version();
  echo $hk_ver !== '' ? ' &mdash; ' . hk_te('KOPF.VERSION') . ' ' . hk_e($hk_ver) : ''; ?></p>

<?php if ($hk_saved) { ?>
  <div class="sm-hinweis"><?= hk_te('MELD.GESPEICHERT') ?></div>
<?php } ?>
<?php if ($hk_hinweis) { ?>
  <div class="sm-hinweis"><?php echo implode('<br>', $hk_hinweis); ?></div>
<?php } ?>
<?php if ($hk_fehler) { ?>
  <div class="sm-warnung"><?php
    echo count($hk_fehler) === 1
        ? $hk_fehler[0]
        : '<ul style="margin:0 0 0 18px;padding:0;"><li>'
          . implode('</li><li>', $hk_fehler) . '</li></ul>';
  ?></div>
<?php } ?>

<div class="sm-kacheln">
  <div class="sm-kachel"><b><?php
    echo $hk_pid ? '<span class="sm-an">' . hk_te('ALLGEMEIN.LAEUFT') . '</span>'
                 : '<span class="sm-aus">' . hk_te('ALLGEMEIN.GESTOPPT') . '</span>'; ?></b>
    <?= hk_te('KACHEL.DIENST') ?><?php echo $hk_pid ? ' &middot; PID ' . (int) $hk_pid : ''; ?></div>
  <div class="sm-kachel"><b><?php
    echo $hk_alter === null ? '&ndash;' : (int) $hk_alter . '&nbsp;s'; ?></b>
    <?= hk_te('KACHEL.LETZTE_ABFRAGE') ?></div>
  <div class="sm-kachel"><b><?php
    echo $hk_broker ? hk_e($hk_broker['host']) : '&ndash;'; ?></b>
    <?= hk_te('KACHEL.BROKER') ?></div>
</div>

<!-- Reiterleiste: echte Verweise, JavaScript faengt den Klick ab. Der Link
     traegt die Adresse - jeder Reiter ist damit verlinkbar und die
     Zurueck-Taste tut das Erwartete. Das Skript verhindert nur das Neuladen.
     WELCHER REITER OFFEN IST, ENTSCHEIDET DER SERVER: sm-active steht schon
     im ausgelieferten HTML. Ausgeschrieben, nicht in einer Schleife erzeugt -
     eine Schleife macht hausstandard_pruefen.py blind. -->
<div class="sm-tabs">
	<a class="sm-tab<?= $hk_tab === 'tab-settings' ? ' sm-active' : '' ?>" data-ziel="tab-settings"
	   href="index.php?form=settings"><?= hk_te('REITER.EINSTELLUNGEN') ?></a>
	<a class="sm-tab<?= $hk_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" data-ziel="tab-schaubild"
	   href="index.php?form=schaubild"><?= hk_te('SCHAUBILD.REITER') ?></a>
	<a class="sm-tab<?= $hk_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" data-ziel="tab-mqtt"
	   href="index.php?form=mqtt">MQTT</a>
	<a class="sm-tab<?= $hk_tab === 'tab-loxone' ? ' sm-active' : '' ?>" data-ziel="tab-loxone"
	   href="index.php?form=loxone"><?= hk_te('REITER.LOXONE') ?></a>
	<a class="sm-tab<?= $hk_tab === 'tab-test' ? ' sm-active' : '' ?>" data-ziel="tab-test"
	   href="index.php?form=test"><?= hk_te('REITER.TEST') ?></a>
	<a class="sm-tab<?= $hk_tab === 'tab-log' ? ' sm-active' : '' ?>" data-ziel="tab-log"
	   href="index.php?form=log"><?= hk_te('REITER.LOG') ?></a>
</div>

<!-- ============================ Einstellungen ============================ -->
<div class="sm-seite<?= $hk_tab === 'tab-settings' ? ' sm-active' : '' ?>" id="tab-settings">
<div class="sm-hinweis"><?= hk_t('SET.WAS_IST_DAS') ?></div>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= hk_te('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= hk_te('LEGENDE.AKTION') ?></span>
</div>

<h2><?= hk_te('SET.H_DIENST') ?></h2>
<p class="sm-hilfe"><?php
  echo $hk_pid ? hk_tf('PRUEF.DIENST_JA', array('%1' => (string) $hk_pid))
               : hk_t('PRUEF.DIENST_NEIN'); ?></p>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="dienst" value="start"><?= hk_te('ALLGEMEIN.K_DIENST_START') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="restart"><?= hk_te('ALLGEMEIN.K_DIENST_NEU') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="stop"><?= hk_te('ALLGEMEIN.K_DIENST_STOP') ?></button>
  </form>
</div>
<p class="sm-hilfe"><?php echo hk_t('SET.WAECHTER_HINWEIS'); ?></p>

<form method="post" action="index.php">
<input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">

<h2><?= hk_te('SET.H_ALLGEMEIN') ?></h2>
<label class="sm-check"><input data-role="none" type="checkbox" name="enabled" value="1"
  <?php echo hk_eingabe_an('settings', 'enabled', hk_an($hk_cfg, 'heimkino', 'enabled')) ? 'checked' : ''; ?>>
  <?= hk_te('SET.EINGESCHALTET') ?></label>
<label class="sm-check"><input data-role="none" type="checkbox" name="nachfassen" value="1"
  <?php echo hk_eingabe_an('settings', 'nachfassen', hk_an($hk_cfg, 'heimkino', 'nachfassen')) ? 'checked' : ''; ?>>
  <?= hk_te('SET.NACHFASSEN') ?></label>
<div class="sm-hilfe"><?php echo hk_t('SET.NACHFASSEN_HILFE'); ?></div>

<div class="sm-feld">
  <label for="intervall"><?= hk_te('SET.INTERVALL') ?></label>
  <input data-role="none" type="number" id="intervall" name="intervall" min="10" max="3600"
    value="<?= hk_e(hk_eingabe('settings', 'intervall', hk_cfg($hk_cfg, 'heimkino', 'intervall', '60'))) ?>"<?= hk_markierung('intervall') ?>>
  <div class="sm-hilfe"><?php echo hk_t('SET.INTERVALL_HILFE'); ?></div>
</div>

<h2><?= hk_te('SET.H_BEAMER') ?></h2>
<div class="sm-hinweis"><?php echo hk_t('BEAMER.EINRICHTUNG'); ?></div>

<label class="sm-check"><input data-role="none" type="checkbox" name="beamer_aktiv" value="1"
  <?php echo hk_eingabe_an('settings', 'beamer_aktiv', hk_an($hk_cfg, 'beamer', 'aktiv')) ? 'checked' : ''; ?>>
  <?= hk_te('SET.BEAMER_VERWENDEN') ?></label>
<div class="sm-reihe">
  <div class="sm-feld">
    <label for="beamer_ip"><?= hk_te('FELD.BEAMER_IP') ?></label>
    <input data-role="none" type="text" id="beamer_ip" name="beamer_ip" placeholder="192.168.x.y"
      value="<?= hk_e(hk_eingabe('settings', 'beamer_ip', hk_cfg($hk_cfg, 'beamer', 'ip', ''))) ?>"<?= hk_markierung('beamer_ip') ?>>
  </div>
  <div class="sm-feld">
    <label for="beamer_mac"><?= hk_te('FELD.BEAMER_MAC') ?></label>
    <input data-role="none" type="text" id="beamer_mac" name="beamer_mac" placeholder="AA:BB:CC:DD:EE:FF"
      value="<?= hk_e(hk_eingabe('settings', 'beamer_mac', hk_cfg($hk_cfg, 'beamer', 'mac', ''))) ?>"<?= hk_markierung('beamer_mac') ?>>
    <div class="sm-hilfe"><?php echo hk_t('FELD.BEAMER_MAC_HILFE'); ?></div>
  </div>
</div>
<div class="sm-reihe">
  <div class="sm-feld">
    <label for="beamer_keycode"><?= hk_te('FELD.BEAMER_KEYCODE') ?></label>
    <input data-role="none" type="password" autocomplete="new-password" id="beamer_keycode" name="beamer_keycode" maxlength="8"
      placeholder="<?php echo hk_cfg($hk_cfg, 'beamer', 'keycode', '') !== ''
          ? hk_e(hk_tf('FELD.BEAMER_KEYCODE_DA', array('%1' => (string) strlen(hk_cfg($hk_cfg, 'beamer', 'keycode', '')))))
          : 'ABCD1234'; ?>"<?= hk_markierung('beamer_keycode') ?>>
    <label class="sm-check"><input data-role="none" type="checkbox" name="beamer_keycode_loeschen" value="1">
      <?= hk_te('FELD.BEAMER_KEYCODE_LOESCHEN') ?></label>
    <div class="sm-hilfe"><?php echo hk_t('FELD.BEAMER_KEYCODE_HILFE'); ?></div>
  </div>
  <div class="sm-feld">
    <label for="beamer_port"><?= hk_te('FELD.BEAMER_PORT') ?></label>
    <input data-role="none" type="number" id="beamer_port" name="beamer_port" min="1" max="65535"
      value="<?= hk_e(hk_eingabe('settings', 'beamer_port', hk_cfg($hk_cfg, 'beamer', 'port', '9761'))) ?>"<?= hk_markierung('beamer_port') ?>>
  </div>
  <div class="sm-feld">
    <label for="beamer_zeitgrenze"><?= hk_te('FELD.BEAMER_ZEITGRENZE') ?></label>
    <input data-role="none" type="number" id="beamer_zeitgrenze" name="beamer_zeitgrenze" min="1" max="60"
      value="<?= hk_e(hk_eingabe('settings', 'beamer_zeitgrenze', hk_cfg($hk_cfg, 'beamer', 'zeitgrenze', '5'))) ?>"<?= hk_markierung('beamer_zeitgrenze') ?>>
  </div>
</div>
<label class="sm-check"><input data-role="none" type="checkbox" name="beamer_zusatzwerte" value="1"
  <?php echo hk_eingabe_an('settings', 'beamer_zusatzwerte', hk_an($hk_cfg, 'beamer', 'zusatzwerte')) ? 'checked' : ''; ?>>
  <?= hk_te('SET.ZUSATZWERTE') ?></label>
<div class="sm-hilfe"><?php echo hk_t('SET.ZUSATZWERTE_HILFE'); ?></div>

<h2><?= hk_te('SET.H_SZENE') ?></h2>
<div class="sm-hinweis"><?php echo hk_t('SET.SZENE_HILFE'); ?></div>
<label class="sm-check"><input data-role="none" type="checkbox" name="szene_aktiv" value="1"
  <?php echo hk_eingabe_an('settings', 'szene_aktiv', hk_an($hk_cfg, 'szene', 'aktiv')) ? 'checked' : ''; ?>>
  <?= hk_te('SET.SZENE_AKTIV') ?></label>
<label class="sm-check"><input data-role="none" type="checkbox" name="szene_hausereignis" value="1"
  <?php echo hk_eingabe_an('settings', 'szene_hausereignis', hk_an($hk_cfg, 'szene', 'hausereignis')) ? 'checked' : ''; ?>>
  <?= hk_te('SET.SZENE_HAUSEREIGNIS') ?></label>
<div class="sm-hilfe"><?php echo hk_t('SET.SZENE_HAUSEREIGNIS_HILFE'); ?></div>
<?php $hk_w = hk_woerter(); ?>
<div class="sm-reihe">
  <div class="sm-feld">
    <label for="szene_eingang"><?= hk_te('FELD.SZENE_EINGANG') ?></label>
<?php if (!empty($hk_w['eingang'])) { ?>
    <select data-role="none" id="szene_eingang" name="szene_eingang"<?= hk_markierung('szene_eingang') ?>>
      <option value=""><?= hk_te('ALLGEMEIN.KEINE_AUSWAHL') ?></option>
<?php   foreach ($hk_w['eingang'] as $hk_o) { ?>
      <option value="<?= hk_e($hk_o) ?>"<?php
        echo hk_eingabe('settings', 'szene_eingang', hk_cfg($hk_cfg, 'szene', 'eingang', '')) === $hk_o ? ' selected' : ''; ?>><?= hk_e($hk_o) ?></option>
<?php   } ?>
    </select>
<?php } else { ?>
    <input data-role="none" type="text" id="szene_eingang" name="szene_eingang"
      value="<?= hk_e(hk_eingabe('settings', 'szene_eingang', hk_cfg($hk_cfg, 'szene', 'eingang', ''))) ?>"<?= hk_markierung('szene_eingang') ?>>
    <div class="sm-hilfe"><?php echo hk_t('FELD.SZENE_KEINE_WOERTER'); ?></div>
<?php } ?>
  </div>
  <div class="sm-feld">
    <label for="szene_bildmodus"><?= hk_te('FELD.SZENE_BILDMODUS') ?></label>
<?php if (!empty($hk_w['bildmodus'])) { ?>
    <select data-role="none" id="szene_bildmodus" name="szene_bildmodus"<?= hk_markierung('szene_bildmodus') ?>>
      <option value=""><?= hk_te('ALLGEMEIN.KEINE_AUSWAHL') ?></option>
<?php   foreach ($hk_w['bildmodus'] as $hk_o) { ?>
      <option value="<?= hk_e($hk_o) ?>"<?php
        echo hk_eingabe('settings', 'szene_bildmodus', hk_cfg($hk_cfg, 'szene', 'bildmodus', '')) === $hk_o ? ' selected' : ''; ?>><?= hk_e($hk_o) ?></option>
<?php   } ?>
    </select>
<?php } else { ?>
    <input data-role="none" type="text" id="szene_bildmodus" name="szene_bildmodus"
      value="<?= hk_e(hk_eingabe('settings', 'szene_bildmodus', hk_cfg($hk_cfg, 'szene', 'bildmodus', ''))) ?>"<?= hk_markierung('szene_bildmodus') ?>>
<?php } ?>
  </div>
</div>
<div class="sm-reihe">
  <div class="sm-feld">
    <label for="szene_warten_beamer"><?= hk_te('FELD.SZENE_WARTEN_BEAMER') ?></label>
    <input data-role="none" type="number" id="szene_warten_beamer" name="szene_warten_beamer" min="10" max="600"
      value="<?= hk_e(hk_eingabe('settings', 'szene_warten_beamer', hk_cfg($hk_cfg, 'szene', 'warten_beamer', '120'))) ?>"<?= hk_markierung('szene_warten_beamer') ?>>
  </div>
  <div class="sm-feld">
    <label for="szene_warten_xbox"><?= hk_te('FELD.SZENE_WARTEN_XBOX') ?></label>
    <input data-role="none" type="number" id="szene_warten_xbox" name="szene_warten_xbox" min="10" max="600"
      value="<?= hk_e(hk_eingabe('settings', 'szene_warten_xbox', hk_cfg($hk_cfg, 'szene', 'warten_xbox', '90'))) ?>"<?= hk_markierung('szene_warten_xbox') ?>>
  </div>
</div>

<h2><?= hk_te('SET.H_XBOX') ?></h2>
<div class="sm-hinweis"><?php echo hk_t('XBOX.EINRICHTUNG'); ?></div>

<label class="sm-check"><input data-role="none" type="checkbox" name="xbox_aktiv" value="1"
  <?php echo hk_eingabe_an('settings', 'xbox_aktiv', hk_an($hk_cfg, 'xbox', 'aktiv')) ? 'checked' : ''; ?>>
  <?= hk_te('SET.XBOX_VERWENDEN') ?></label>
<div class="sm-feld">
  <label for="xbox_geraete_id"><?= hk_te('FELD.XBOX_ID') ?></label>
  <input data-role="none" type="text" id="xbox_geraete_id" name="xbox_geraete_id"
    value="<?= hk_e(hk_eingabe('settings', 'xbox_geraete_id', hk_cfg($hk_cfg, 'xbox', 'geraete_id', ''))) ?>"<?= hk_markierung('xbox_geraete_id') ?>>
  <div class="sm-hilfe"><?php echo hk_t('FELD.XBOX_ID_HILFE'); ?></div>
</div>

<div class="sm-feld">
  <label for="xbox_geheimnis_ablauf"><?= hk_te('FELD.FRIST') ?></label>
  <input data-role="none" type="date" id="xbox_geheimnis_ablauf" name="xbox_geheimnis_ablauf"
    value="<?= hk_e(hk_eingabe('settings', 'xbox_geheimnis_ablauf', $hk_ablauf)) ?>"<?= hk_markierung('xbox_geheimnis_ablauf') ?>>
  <div class="<?php echo in_array($hk_ablauf_art, array('abgelaufen', 'bald', 'unlesbar'), true)
      ? 'sm-warnung' : 'sm-hinweis'; ?>">
    <?php echo hk_t('FELD.FRIST_HILFE'); ?>
    <div style="margin-top:6px;"><?php echo hk_tf('FRIST.' . strtoupper($hk_ablauf_art),
        array('%1' => hk_e($hk_ablauf_datum),
              '%2' => (string) (int) abs((int) $hk_ablauf_tage))); ?></div>
  </div>
</div>

<h2><?= hk_te('SET.H_TOKEN') ?></h2>
<p class="sm-hilfe"><?php echo hk_t('TOKEN.HILFE'); ?></p>
<div class="sm-mono"><?php echo $hk_token !== '' ? hk_e($hk_token) : hk_te('TOKEN.KEINES'); ?></div>
<label class="sm-check" style="margin-top:8px;">
  <input data-role="none" type="checkbox" name="token_neu" value="1">
  <?= hk_te('TOKEN.NEU') ?></label>

<div style="margin-top:28px;">
  <div class="sm-knopfreihe">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save" value="1"><?= hk_te('ALLGEMEIN.K_SPEICHERN') ?></button>
  </div>
</div>
</form>

<h2 style="margin-top:60px;"><?= hk_te('XBOX.H_ANMELDUNG') ?></h2>
<div class="sm-hinweis"><?php echo hk_t('XBOX.CLOUD_WARUM'); ?></div>
<div class="sm-warnung"><?php echo hk_t('XBOX.VERZEICHNIS'); ?></div>
<div class="sm-step"><?php echo hk_t('XBOX.SCHRITT0'); ?></div>
<div class="sm-step"><?php echo hk_tf('XBOX.SCHRITT1',
    array('%1' => hk_e($hk_xb['rueckleitung']))); ?></div>
<div class="sm-step"><?php echo hk_t('XBOX.SCHRITT2'); ?></div>
<div class="sm-step"><?php echo hk_t('XBOX.SCHRITT3'); ?></div>

<form method="post" action="index.php">
<input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-reihe">
  <div class="sm-feld">
    <label for="client_id"><?= hk_te('FELD.CLIENT_ID') ?></label>
    <input data-role="none" type="text" id="client_id" name="client_id"
      value="<?= hk_e(hk_eingabe('xbox_app', 'client_id', $hk_xb['client_id'])) ?>"<?= hk_markierung('client_id') ?>>
  </div>
  <div class="sm-feld">
    <label for="client_secret"><?= hk_te('FELD.CLIENT_SECRET') ?></label>
    <input data-role="none" type="password" id="client_secret" name="client_secret"
      placeholder="<?php echo $hk_xb['geheim'] ? hk_te('FELD.CLIENT_SECRET_DA') : ''; ?>"<?= hk_markierung('client_secret') ?>>
  </div>
</div>
<div class="sm-feld">
  <label for="rueckleitung"><?= hk_te('FELD.RUECKLEITUNG') ?></label>
  <input data-role="none" type="text" id="rueckleitung" name="rueckleitung"
    value="<?= hk_e(hk_eingabe('xbox_app', 'rueckleitung', $hk_xb['rueckleitung'])) ?>"<?= hk_markierung('rueckleitung') ?>>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="xbox_app" value="1"><?= hk_te('ALLGEMEIN.K_KENNUNG_SPEICHERN') ?></button>
</div>
</form>

<?php if ($hk_anmelde !== '') { ?>
<div class="sm-step"><?php echo hk_t('XBOX.SCHRITT4'); ?>
  <p><a data-role="none" class="sm-btn sm-b-lesen" href="<?= hk_e($hk_anmelde) ?>"
     target="_blank" rel="noopener"><?= hk_te('ALLGEMEIN.K_ANMELDESEITE') ?></a></p>
  <div class="sm-hilfe"><?php echo hk_t('XBOX.SCHRITT4_HILFE'); ?></div>
</div>

<form method="post" action="index.php">
<input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-feld">
  <label for="code"><?= hk_te('FELD.CODE') ?></label>
  <input data-role="none" type="text" id="code" name="code"
    placeholder="http://localhost/auth/callback?code=...">
  <div class="sm-hilfe"><?php echo hk_t('FELD.CODE_HILFE'); ?></div>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="xbox_code" value="1"><?= hk_te('ALLGEMEIN.K_ANMELDUNG_FERTIG') ?></button>
</div>
</form>
<div class="sm-hinweis"><?php echo hk_t('XBOX.INVALID_CLIENT'); ?></div>
<?php } ?>

<p style="margin-top:14px;">
  <span class="sm-scheibe <?php echo $hk_xb['angemeldet'] ? 'sm-gruen' : 'sm-grau'; ?>"></span>
  <?php echo $hk_xb['angemeldet'] ? hk_te('XBOX.ANGEMELDET') : hk_te('XBOX.NICHT_ANGEMELDET'); ?>
</p>
<?php if ($hk_xb['angemeldet']) { ?>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="xbox_vergessen" value="1"><?= hk_te('ALLGEMEIN.K_ANMELDUNG_LOESCHEN') ?></button>
  </form>
</div>
<?php } ?>

<?= hk_ansage_form_html('<input data-role="none" type="hidden" name="fmt" value="' . hk_e($hk_fmt) . '"><input data-role="none" type="hidden" name="activetab" value="tab-settings">') ?>
<h2><?= hk_t('SET.H_SICHERUNG') ?></h2>
<div class="sm-hinweis"><?= hk_t('SET.SICH_ERKLAERUNG') ?></div>
<div class="sm-warnung"><?= hk_t('SET.SICH_WARNUNG') ?></div>
<?php $hk_altwerte = hk_rueckspiel_altwerte(); if ($hk_altwerte) { ?>
<div class="sm-warnung"><?php echo hk_tf('SET.SICH_ALTWERT',
    array('%1' => hk_e(implode(', ', $hk_altwerte)))); ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="hk_sichern" value="1"><?= hk_t('SET.K_SICHERN') ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="file" name="hk_sicherung" accept=".json">
    <?= sicherung_haken_zeile(hk_sicherung_beschreibung()) ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="hk_zurueck" value="1"><?= hk_t('SET.K_ZURUECK') ?></button>
  </form>
</div>
</div>

<!-- ============================== Schaubild ============================== -->
<div class="sm-seite<?= $hk_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" id="tab-schaubild">
<h2><?= hk_te('SCHAUBILD.REITER') ?></h2>
<?= schaubild_reiter_html($hk_schau, $hk_schau_felder) ?>
</div>

<!-- ================================= MQTT ================================= -->
<div class="sm-seite<?= $hk_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" id="tab-mqtt">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?= hk_te('LEGENDE.AKTION') ?></span>
</div>

<h2><?= hk_te('MQTT.H_EINSTELLUNGEN') ?></h2>
<p class="sm-hilfe"><?php echo hk_t('MQTT.KERNBESTANDTEIL'); ?></p>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<label class="sm-check"><input data-role="none" type="checkbox" name="mqtt" value="1"
  <?php echo hk_eingabe_an('mqtt', 'mqtt', hk_an($hk_cfg, 'heimkino', 'mqtt')) ? 'checked' : ''; ?>>
  <?= hk_te('MQTT.MELDEN') ?></label>
<div class="sm-feld">
  <label for="themenpraefix"><?= hk_te('MQTT.PRAEFIX') ?></label>
  <input data-role="none" type="text" id="themenpraefix" name="themenpraefix"
    value="<?= hk_e(hk_eingabe('mqtt', 'themenpraefix', $hk_praefix)) ?>"<?= hk_markierung('themenpraefix') ?>>
  <div class="sm-hilfe"><?php echo hk_t('MQTT.PRAEFIX_HILFE'); ?></div>
</div>
<h3><?= hk_te('MQTT.H_BEFEHLE') ?></h3>
<p class="sm-hilfe"><?php echo hk_t('MQTT.BEFEHLE_HILFE'); ?></p>
<label class="sm-check"><input data-role="none" type="checkbox" name="befehle_mqtt_ein" value="1"
  <?php echo hk_eingabe_an('mqtt', 'befehle_mqtt_ein', hk_an($hk_cfg, 'heimkino', 'befehle_mqtt_ein')) ? 'checked' : ''; ?>>
  <?= hk_te('MQTT.BEFEHLE_EIN') ?></label>
<label class="sm-check"><input data-role="none" type="checkbox" name="befehle_mqtt_steuern" value="1"
  <?php echo hk_eingabe_an('mqtt', 'befehle_mqtt_steuern', hk_an($hk_cfg, 'heimkino', 'befehle_mqtt_steuern')) ? 'checked' : ''; ?>>
  <?= hk_te('MQTT.BEFEHLE_STEUERN') ?></label>
<div class="sm-warnung"><?php echo hk_t('MQTT.BEFEHLE_HEIMNETZ'); ?></div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save_mqtt" value="1"><?= hk_te('ALLGEMEIN.K_SPEICHERN') ?></button>
</div>
</form>

<h2><?= hk_te('MQTT.H_ZUSTAND') ?></h2>
<?php if (!$hk_broker) { ?>
<div class="sm-warnung"><?php echo hk_t('MQTT.KEIN_BROKER'); ?></div>
<?php } else { ?>
<table class="sm-tbl">
<tr><th style="width:34%"><?= hk_te('MQTT.SP_GROESSE') ?></th><th><?= hk_te('MQTT.SP_WERT') ?></th></tr>
<tr><td><?= hk_te('MQTT.BROKER') ?></td><td class="sm-mono"><?= hk_e($hk_broker['host'] . ':' . $hk_broker['port']) ?></td></tr>
<tr><td><?= hk_te('MQTT.FASSUNG') ?></td><td><?php
  echo $hk_gwf > 0 ? (int) $hk_gwf : hk_te('MQTT.FASSUNG_UNBEKANNT'); ?></td></tr>
<tr><td><?= hk_te('MQTT.LOKAL') ?></td><td><?php
  echo $hk_broker['lokal'] ? hk_te('ALLGEMEIN.JA') : hk_t('MQTT.LOKAL_NEIN'); ?></td></tr>
<tr><td><?= hk_te('MQTT.AUTOSTART') ?></td><td><?php
  echo $hk_broker['autostart'] ? hk_te('ALLGEMEIN.JA') : hk_t('MQTT.AUTOSTART_NEIN'); ?></td></tr>
<tr><td><?= hk_te('MQTT.BENUTZER') ?></td><td class="sm-mono"><?php
  echo $hk_broker['benutzer'] !== '' ? hk_e($hk_broker['benutzer']) : '&ndash;'; ?></td></tr>
<tr><td><?= hk_te('MQTT.MELDUNG') ?></td><td><?php
  echo hk_an($hk_cfg, 'heimkino', 'mqtt') ? hk_te('MQTT.MELDUNG_AN') : hk_t('MQTT.MELDUNG_AUS'); ?></td></tr>
</table>
<?php } ?>

<h2><?= hk_te('MQTT.H_ABO') ?></h2>
<?php
/* Der Satz "Ohne diesen Eintrag kommt am Miniserver nichts an" gilt NUR fuer
   Gateway V1. Unter V2 schaltet der LoxBerry-Kern auf der Abonnement-Seite
   die Knoepfe ab - von Hand eintragen kann man dort nichts mehr, und der
   unbedingte Satz schickte jeden V2-Anwender zu einem Eingabefeld, das es
   nicht mehr gibt. Ist die Fassung nicht lesbar, stehen BEIDE Saetze da:
   einen von beiden zu behaupten waere fuer die Haelfte der Anlagen falsch. */
if ($hk_gwf >= 2) { ?>
<div class="sm-hinweis"><?php echo hk_t('MQTT.ABO_V2'); ?></div>
<?php } elseif ($hk_gwf === 1) { ?>
<div class="sm-warnung"><?php echo hk_t('MQTT.ABO_PFLICHT'); ?></div>
<?php } else { ?>
<div class="sm-warnung"><?php echo hk_t('MQTT.ABO_PFLICHT'); ?></div>
<div class="sm-hinweis"><?php echo hk_t('MQTT.ABO_V2'); ?></div>
<div class="sm-hilfe"><?php echo hk_t('MQTT.ABO_UNBEKANNT'); ?></div>
<?php } ?>
<pre class="sm-pre"><?= hk_e($hk_praefix) ?>/#</pre>

<h2><?= hk_te('MQTT.H_THEMEN') ?></h2>
<p class="sm-hilfe"><?php echo hk_t('MQTT.THEMEN_RETAINED'); ?></p>
<table class="sm-tbl">
<tr><th style="width:36%"><?= hk_te('MQTT.SP_THEMA') ?></th><th style="width:9%"><?= hk_te('MQTT.SP_ART') ?></th><th style="width:9%"><?= hk_te('MQTT.SP_RETAIN') ?></th><th><?= hk_te('MQTT.SP_BEDEUTUNG') ?></th></tr>
<?php foreach (hk_themen() as $hk_thema => $hk_e_thema) { ?>
<tr><td class="sm-mono"><?= hk_e($hk_praefix . '/' . $hk_thema) ?></td>
    <td><?= hk_te('ART.' . strtoupper($hk_e_thema['art'])) ?></td>
    <td><?= $hk_e_thema['retain'] ? hk_te('MQTT.RETAIN_JA') : '&ndash;' ?></td>
    <td><?= hk_e($hk_e_thema['text']) ?></td></tr>
<?php } ?>
</table>
<p class="sm-hilfe"><?php echo hk_an($hk_cfg, 'szene', 'hausereignis')
    ? hk_t('MQTT.HAUS_AN') : hk_t('MQTT.HAUS_AUS'); ?></p>
</div>

<!-- ========================= Einbindung in Loxone ========================= -->
<div class="sm-seite<?= $hk_tab === 'tab-loxone' ? ' sm-active' : '' ?>" id="tab-loxone">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i> <?= hk_te('LEGENDE.TECHNIK') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= hk_te('LEGENDE.AKTION') ?></span>
</div>

<h2><?= hk_te('LOX.H_SCHRITTWEISE') ?></h2>
<?php /* Gruppe 9 (1.3.30, Entwurf 2.5): Werte ueber MQTT als Virtuelle Eingaenge (Namenstabelle), Befehle ueber die
 * Befehlsbruecke (Vorlage MQTT-Befehle); der HTTP-Weg mit Aktionstoken steht zugeklappt fuer bestehende Anlagen und
 * wirkt nur mit "HTTP-Endpunkt fuer Loxone annehmen" (endpunkt_ein). Die Eingangsvorlage VI_Heimkino.xml entfaellt
 * (E8). */ ?>
<div class="sm-hinweis"><?php echo hk_t('LOX.S0'); ?></div>

<h2><?= hk_te('LOX.H_SCHRITT1') ?></h2>
<?php if ($hk_gwf >= 2) { ?>
<div class="sm-hinweis"><?php echo hk_t('LOX.S1_V2'); ?></div>
<?php } elseif ($hk_gwf === 1) { ?>
<div class="sm-hinweis"><?php echo hk_t('LOX.S1_V1'); ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?php echo hk_t('LOX.S1_V1'); ?></div>
<div class="sm-hinweis"><?php echo hk_t('LOX.S1_V2'); ?></div>
<div class="sm-hilfe"><?php echo hk_t('MQTT.ABO_UNBEKANNT'); ?></div>
<?php } ?>
<pre class="sm-pre"><?= hk_e($hk_praefix) ?>/#</pre>
<?php $hk_namen = hk_mqtt_namen($hk_cfg); ?>
<p class="sm-hilfe"><?php echo hk_t('LOX.S1_HAKEN'); ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= hk_te('LOX.SP_GATEWAY') ?></th><th><?= hk_te('MQTT.SP_ART') ?></th><th><?= hk_te('LOX.SP_NONCACHED') ?></th></tr>
<?php foreach ($hk_namen as $hk_n) { if (!$hk_n['muster']) { continue; } ?>
<tr><td class="sm-mono"><?= hk_e($hk_n['name']) ?></td><td><?= hk_te('LOX.ART_' . strtoupper($hk_n['art'])) ?></td>
    <td><?= $hk_n['v2'] === 'N' ? hk_te('ALLGEMEIN.JA') : '&ndash;' ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?php echo hk_t('LOX.S1_RECONNECT'); ?></p>

<h2><?= hk_te('LOX.H_SCHRITT2') ?></h2>
<p class="sm-hilfe"><?php echo hk_t('LOX.S2'); ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= hk_te('LOX.SP_GATEWAY') ?></th><th><?= hk_te('MQTT.SP_THEMA') ?></th><th><?= hk_te('MQTT.SP_ART') ?></th><th><?= hk_te('MQTT.SP_RETAIN') ?></th><th><?= hk_te('LOX.SP_NONCACHED') ?></th><th><?= hk_te('LOX.SP_MUSTER') ?></th><th><?= hk_te('MQTT.SP_BEDEUTUNG') ?></th></tr>
<?php foreach ($hk_namen as $hk_n) { ?>
<tr><td class="sm-mono"><?= hk_e($hk_n['name']) ?></td><td class="sm-mono"><?= hk_e($hk_n['voll']) ?></td>
    <td><?= hk_te('LOX.ART_' . strtoupper($hk_n['art'])) ?></td>
    <td><?= $hk_n['retained'] ? hk_te('MQTT.RETAIN_JA') : '&ndash;' ?></td>
    <td><?= $hk_n['v2'] === 'N' ? hk_te('ALLGEMEIN.JA') : '&ndash;' ?></td>
    <td><?= $hk_n['muster'] ? hk_te('ALLGEMEIN.JA') : '&ndash;' ?></td>
    <td><?= hk_e($hk_n['bedeutung']) ?></td></tr>
<?php } ?>
</table>
</div>
<pre class="sm-pre" id="hk-namen-liste"><?php foreach ($hk_namen as $hk_n) { echo hk_e($hk_n['name']) . "\n"; } ?></pre>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-technik" type="button" id="hk-namen-kopieren"><?= hk_te('LOX.K_NAMEN_KOPIEREN') ?></button>
</div>
<p class="sm-hilfe"><?php echo hk_t('LOX.S2_HINWEIS'); ?></p>

<h2><?= hk_te('LOX.H_SCHRITT3') ?></h2>
<p class="sm-hilfe"><?php echo hk_t('LOX.S3'); ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= hk_te('LOX.SP_TITEL') ?></th><th><?= hk_te('LOX.SP_EIN_MQTT') ?></th><th><?= hk_te('LOX.SP_EINGREIFEND') ?></th></tr>
<?php foreach (hk_mqtt_befehle() as $hk_b) { ?>
<tr><td><?= hk_e($hk_b['titel']) ?></td><td class="sm-mono"><?= hk_e(hk_mqtt_befehl_text($hk_praefix, $hk_b['name'], $hk_b['wert'])) ?></td>
    <td><?= hk_mqtt_eingreifend($hk_b['name']) ? hk_te('LOX.EINGREIFEND_JA') : hk_te('LOX.EINGREIFEND_NEIN') ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="download" value="mqtt"><?= hk_te('ALLGEMEIN.K_VORLAGE_MQTT') ?></button>
  </form>
</div>
<div class="sm-hinweis"><?php echo hk_t('LOX.S3_GATEWAY'); ?></div>
<div class="sm-warnung"><?php echo hk_t('MQTT.BEFEHLE_HEIMNETZ'); ?></div>

<details class="sm-step">
<summary><b><?= hk_te('LOX.H_HTTP') ?></b></summary>
<p class="sm-hilfe"><?php echo hk_t('LOX.HTTP_TEXT'); ?></p>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-loxone">
<label class="sm-check"><input data-role="none" type="checkbox" name="endpunkt_ein" value="1"
  <?php echo hk_endpunkt_an($hk_cfg) ? 'checked' : ''; ?>>
  <?= hk_te('LOX.ENDPUNKT_EIN') ?></label>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save_endpunkt" value="1"><?= hk_te('ALLGEMEIN.K_SPEICHERN') ?></button>
</div>
</form>
<?php if (!hk_endpunkt_an($hk_cfg)) { ?>
<div class="sm-hinweis"><?php echo hk_t('LOX.ENDPUNKT_AUS_TEXT'); ?></div>
<?php } elseif ($hk_token === '') { ?>
<div class="sm-warnung"><?php echo hk_t('LOX.KEIN_TOKEN'); ?></div>
<?php } else { ?>
<h3><?= hk_te('LOX.H_HTTP_AUSGANG') ?></h3>
<p class="sm-hilfe"><?php echo hk_t('LOX.SCHRITT3'); ?></p>
<table class="sm-tbl">
<tr><th style="width:26%"><?= hk_te('LOX.SP_FELD') ?></th><th><?= hk_te('LOX.SP_WERT') ?></th></tr>
<tr><td><?= hk_te('LOX.ADRESSE_AUSGANG') ?></td><td class="sm-mono">http://<?= hk_e($hk_host) ?></td></tr>
</table>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="download" value="vo"><?= hk_te('ALLGEMEIN.K_VORLAGE_VO') ?></button>
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="download" value="bt"><?= hk_te('ALLGEMEIN.K_VORLAGE_BT') ?></button>
  </form>
</div>
<p class="sm-hilfe"><?php echo hk_t('LOX.BT_HINWEIS'); ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:26%"><?= hk_te('LOX.SP_BEFEHL') ?></th><th><?= hk_te('LOX.SP_EIN') ?></th></tr>
<?php $hk_vot = hk_vo_titel(); /* seit 1.3.26: Name in Config = fester Titel */ ?>
<?php foreach (hk_aktionen() as $hk_a => $hk_s) { ?>
<tr><td><?= isset($hk_vot[$hk_a]) ? hk_e($hk_vot[$hk_a]) : hk_te($hk_s) ?></td>
    <td class="sm-mono"><?= hk_e(hk_aktionsadresse($hk_cfg, $hk_a)) ?></td></tr>
<?php } ?>
<?php foreach (hk_aktionen_mit_wert() as $hk_a => $hk_s) { ?>
<tr><td><?= hk_te($hk_s) ?></td>
    <td class="sm-mono"><?= hk_e(hk_aktionsadresse($hk_cfg, $hk_a, 'WERT')) ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-hinweis"><?php echo hk_t('LOX.FLANKE'); ?></div>
<div class="sm-hinweis"><?php echo hk_t('LOX.BREMSE'); ?></div>
<?php if (hk_an($hk_cfg, 'szene', 'aktiv')) { ?>
<div class="sm-hinweis"><?php echo hk_t('LOX.SZENE'); ?></div>
<?php } ?>
<h3><?= hk_te('LOX.H_SCHRITT4') ?></h3>
<p class="sm-hilfe"><?php echo hk_t('LOX.SCHRITT4'); ?></p>
<pre class="sm-pre">http://<?= hk_e($hk_host) . hk_e(hk_selftestadresse($hk_cfg)) ?></pre>
<p class="sm-hilfe"><?php echo hk_t('LOX.SELFTEST_ANTWORT'); ?></p>
<?php } ?>
</details>

<h2><?= hk_te('LOX.H_SCHRITT5') ?></h2>
<div class="sm-warnung"><?php echo hk_tf('LOX.AUSFALL', array('%1' => hk_e(hk_vi_name($hk_praefix, 'status/zaehler')),
    '%2' => hk_e(hk_vi_name($hk_praefix, 'status/ok')))); ?></div>

<h2><?= hk_te('LOX.H_SCHRITT6') ?></h2>
<p class="sm-hilfe"><?php echo hk_t('LOX.SCHRITT6'); ?></p>

<h2><?= hk_te('LOX.H_SCHRITT7') ?></h2>
<p class="sm-hilfe"><?php echo hk_t('LOX.BAUSTEINE_EINLEITUNG'); ?></p>
<?php /* Welle Bild 12 VOLL (1.3.26, Hausherr 11.10.2026: Vollausstattung, ein absoluter Laie soll
 * das Maximum leicht uebernehmen koennen): vier Seiten aus dem LoxBerry-Plugins Musterprojekt, dort
 * in Loxone Config gebaut und mit leitungen_setzen.py verbunden (Musterprojekt/baustein_listen.txt,
 * Abschnitte "Heimkino" 31, "Heimkino Steuerung" 24, "Heimkino Geraete" 26, "Heimkino Bild und
 * Ton" 24 Zeilen). Je Seite: Ueberschrift, Kasten "So uebernehmen Sie diese Seite", Tabelle,
 * Hinweise, Bild, Link - alle immer sichtbar.
 * Gruppe 9 (1.3.30, Entwurf Abschnitt 9, E11): Werte als Virtuelle Eingaenge ueber das MQTT-Gateway (Name =
 * hk_vi_name() mit dem Praefix des Anwenders), Befehle als "Heimkino: ..." am gemeinsamen Ausgang "LoxBerry
 * MQTT-Gateway" (Titel aus hk_mqtt_befehle(), Befehl mit dem Praefix des Anwenders). Mit dem Werkspraefix heimkino
 * steht jede Zelle wortgleich wie in der Liste (Stand 23.10.2026). Keine Umnummerierung.
 * Texte aus [BAUSTEIN]; jede Zelle ist fertiges, maskiertes HTML.
 * Zeile: array(Nr, Typ, Name, Parameter, Eingaenge). */
$hk_bs_mb = hk_mqtt_befehle();
$hk_bs_gw = function ($thema) use ($hk_praefix) { return hk_vi_name($hk_praefix, $thema); };
/* Texte ohne Platzhalter; jede Stelle MIT Platzhalter steht woertlich als sprintf(hk_t(...), ...) da
 * (erst einsetzen, dann maskieren: eingesetzte Namen kommen nie roh heraus). */
$hk_bs_k = function ($schluessel) { return hk_te('BAUSTEIN.' . $schluessel); };
$hk_bs_m = '&mdash;';
$hk_bs_mono = function ($s) { return '<span class="sm-mono">' . hk_e($s) . '</span>'; };
$hk_bs_ein = function ($nr) { return hk_e(sprintf(hk_t('BAUSTEIN.E_EIN'), $nr)); };
$hk_bs_aus = function ($pin, $nr) { return hk_e(sprintf(hk_t('BAUSTEIN.E_AUSGANG'), $pin, $nr)); };
$hk_bs_einaus = function ($pin, $nr) { return hk_e(sprintf(hk_t('BAUSTEIN.E_EIN_AUSGANG'), $pin, $nr)); };
$hk_bs_typ = array('vi' => hk_te('BAUSTEIN.TYP_VI'), 'vq' => hk_te('BAUSTEIN.TYP_VQ'));
$hk_bs_p = function ($param) use ($hk_bs_k, $hk_bs_m) { return $param === '' ? $hk_bs_m : $hk_bs_k($param); };
/* Virtueller Eingang ueber das MQTT-Gateway: Name = Gateway-Name des Themas. $param: Schluessel ohne Platzhalter
 * oder fertiges, maskiertes HTML (array('html' => ...)). */
$hk_bs_vi_z = function ($nr, $thema, $param) use ($hk_bs_typ, $hk_bs_gw, $hk_bs_mono, $hk_bs_m, $hk_bs_p) {
    return array($nr, $hk_bs_typ['vi'], $hk_bs_mono($hk_bs_gw($thema)),
                 is_array($param) ? $param['html'] : $hk_bs_p($param), $hk_bs_m);
};
/* Virtueller Texteingang (keine Vorlage, Regeln/07): Name = Gateway-Name des Themas. */
$hk_bs_tx_z = function ($nr, $thema, $param) use ($hk_bs_k, $hk_bs_gw, $hk_bs_mono, $hk_bs_m, $hk_bs_p) {
    return array($nr, $hk_bs_k('T_TEXTEIN'), $hk_bs_mono($hk_bs_gw($thema)), $hk_bs_p($param), $hk_bs_m);
};
/* Befehl am gemeinsamen Ausgang "LoxBerry MQTT-Gateway": Name = Titel aus hk_mqtt_befehle() (Index $i), Parameter
 * fertiges HTML (mit dem Befehl samt Praefix). */
$hk_bs_vq_z = function ($nr, $i, $param_html, $verb) use ($hk_bs_typ, $hk_bs_mb) {
    $t = isset($hk_bs_mb[$i]) ? $hk_bs_mb[$i]['titel'] : '{' . $i . '}';
    return array($nr, $hk_bs_typ['vq'], hk_e($t), $param_html, $verb);
};
/* Uebriger Baustein: Typ-Schluessel, Name <S>_NAME, Parameter <S>_PARAM (oder fertiges HTML). */
$hk_bs_zl = function ($nr, $typ, $s, $param, $verb) use ($hk_bs_k, $hk_bs_p) {
    return array($nr, $hk_bs_k($typ), $hk_bs_k($s . '_NAME'), is_array($param) ? $param['html'] : $hk_bs_p($param), $verb);
};
$hk_bs_pr = $hk_praefix;
$hk_bs_seiten = array(
    array('kopf' => 'BL_KINO', 'seite' => 'Heimkino', 'bild' => 'einbindung_loxone.png', 'zeilen' => array(
        $hk_bs_vi_z(1, 'beamer/an', array('html' => hk_e(sprintf(hk_t('BAUSTEIN.S1_01_PARAM'), $hk_bs_gw('beamer/erreichbar'))))),
        $hk_bs_vi_z(2, 'xbox/an', 'S1_02_PARAM'),
        $hk_bs_vi_z(3, 'xbox/geheimnis_tage', 'S1_03_PARAM'),
        $hk_bs_zl(4, 'T_VSCHALTER', 'S1_04', 'S1_04_PARAM', $hk_bs_m),
        $hk_bs_zl(5, 'T_FLANKE', 'S1_05', '', $hk_bs_ein(4)),
        $hk_bs_vq_z(6, 0, hk_e(sprintf(hk_t('BAUSTEIN.S1_06_PARAM'), $hk_bs_pr)), $hk_bs_einaus('On', 5)),
        $hk_bs_vq_z(7, 1, hk_e(sprintf(hk_t('BAUSTEIN.S1_07_PARAM'), $hk_bs_pr)), $hk_bs_einaus('Off', 5)),
        $hk_bs_zl(8, 'T_UND', 'S1_08', '', 'I1 = #4, I2 = #1' . $hk_bs_k('E_NEGIERT')),
        $hk_bs_zl(9, 'T_EVZ', 'S1_09', 'S1_09_PARAM', $hk_bs_ein(8)),
        $hk_bs_zl(10, 'T_BENACHR', 'S1_10', 'S1_10_PARAM', $hk_bs_ein(9)),
        $hk_bs_zl(11, 'T_SCHWELLE', 'S1_11', 'S1_11_PARAM', $hk_bs_ein(3)),
        $hk_bs_zl(12, 'T_BENACHR', 'S1_12', 'S1_12_PARAM', $hk_bs_ein(11)),
        $hk_bs_zl(13, 'T_STATUS', 'S1_13', 'S1_13_PARAM', 'V1 = #1, V2 = #2'),
        $hk_bs_vi_z(14, 'status/ok', 'S1_14_PARAM'),
        $hk_bs_vi_z(15, 'status/zaehler', 'S1_15_PARAM'),
        $hk_bs_tx_z(16, 'last_error', 'S1_16_PARAM'),
        $hk_bs_zl(17, 'T_KONSTANTE', 'S1_17', 'S1_17_PARAM', $hk_bs_m),
        $hk_bs_zl(18, 'T_VALID', 'S1_18', 'S1_18_PARAM', 'V = #15, En = #17'),
        $hk_bs_zl(19, 'T_NICHT', 'S1_19', 'S1_19_PARAM', 'I = #14'),
        $hk_bs_zl(20, 'T_ODER', 'S1_20', '', 'I1 = ' . $hk_bs_aus('E', 18) . ', I2 = #19'),
        $hk_bs_zl(21, 'T_EVZ', 'S1_21', 'S1_21_PARAM', $hk_bs_ein(20)),
        $hk_bs_zl(22, 'T_BENACHR', 'S1_22', 'S1_22_PARAM', $hk_bs_ein(21)),
        $hk_bs_zl(23, 'T_STATUS', 'S1_23', array('html' => hk_e(sprintf(hk_t('BAUSTEIN.S1_23_PARAM'), $hk_bs_pr . '/#'))),
                  'V1 = #14, V2 = #21, V3 = #15, V4 = #16'),
        $hk_bs_vi_z(24, 'szene/laeuft', 'S1_24_PARAM'),
        $hk_bs_tx_z(25, 'szene/schritt', 'S1_25_PARAM'),
        $hk_bs_tx_z(26, 'szene/ergebnis', 'S1_26_PARAM'),
        $hk_bs_zl(27, 'T_STATUS', 'S1_27', 'S1_27_PARAM', 'V1 = #24, V2 = #25, V3 = #26'),
        $hk_bs_zl(28, 'T_BENACHR', 'S1_28', 'S1_28_PARAM', $hk_bs_einaus('AQ', 27)),
        $hk_bs_vi_z(29, 'xbox/geheimnis_datum_bekannt', 'S1_29_PARAM'),
        $hk_bs_tx_z(30, 'xbox/geheimnis_ablauf', 'S1_30_PARAM'),
        $hk_bs_zl(31, 'T_STATUS', 'S1_31', 'S1_31_PARAM', 'V1 = #29, V2 = #3, V3 = #30'),
        ),
        'schritte' => array(
            hk_e(sprintf(hk_t('BAUSTEIN.S1_SCHRITT1'), hk_t('REITER.EINSTELLUNGEN'), hk_t('FELD.BEAMER_IP'), hk_t('FELD.BEAMER_MAC'), hk_t('FELD.XBOX_ID'), hk_t('FELD.FRIST'), hk_t('SET.SZENE_AKTIV'))),
            hk_e(sprintf(hk_t('BAUSTEIN.S1_SCHRITT2'), hk_t('MQTT.BEFEHLE_EIN'), hk_t('MQTT.BEFEHLE_STEUERN'), $hk_bs_pr . '/#')),
            hk_e(sprintf(hk_t('BAUSTEIN.S1_SCHRITT3'), implode(', ', array_map($hk_bs_gw, array('beamer/an', 'xbox/an', 'xbox/geheimnis_tage', 'status/ok', 'status/zaehler', 'szene/laeuft', 'xbox/geheimnis_datum_bekannt'))))),
            hk_e(sprintf(hk_t('BAUSTEIN.S1_SCHRITT4'), implode(', ', array_map($hk_bs_gw, array('last_error', 'szene/schritt', 'szene/ergebnis', 'xbox/geheimnis_ablauf'))))),
            hk_e(sprintf(hk_t('BAUSTEIN.S1_SCHRITT5'), $hk_bs_mb[0]['titel'], $hk_bs_mb[1]['titel'])),
            hk_te('BAUSTEIN.S1_SCHRITT7'),
            hk_te('BAUSTEIN.S1_SCHRITT8'),
            hk_e(sprintf(hk_t('BAUSTEIN.S1_SCHRITT9'), hk_t('LOX.SP_VERBINDEN'), hk_t('LOX.SP_PARAMETER'))),
            hk_te('BAUSTEIN.S1_SCHRITT10'),
        ),
        'hinweise' => array(
            hk_te('BAUSTEIN.S1_H1'),
            hk_e(sprintf(hk_t('BAUSTEIN.S1_H2'), $hk_bs_mb[0]['titel'], $hk_bs_mb[1]['titel'], hk_t('REITER.EINSTELLUNGEN'), hk_t('SET.SZENE_AKTIV'))),
            hk_te('BAUSTEIN.S1_H3'),
            hk_te('BAUSTEIN.S1_H4'),
            hk_e(sprintf(hk_t('BAUSTEIN.S1_H5'), hk_t('SET.SZENE_AKTIV'))),
            hk_te('BAUSTEIN.S1_H6'),
            hk_te('BAUSTEIN.S1_H7'),
            hk_te('BAUSTEIN.S1_H8'),
            hk_e(sprintf(hk_t('BAUSTEIN.S1_H9'), hk_t('SET.SZENE_HAUSEREIGNIS'))),
            hk_te('BAUSTEIN.S1_H10'),
        )),
    array('kopf' => 'BL_STEUERUNG', 'seite' => 'Heimkino Steuerung', 'bild' => 'einbindung_loxone_steuerung.png', 'zeilen' => array(
        $hk_bs_zl(1, 'T_VTASTE', 'S2_01', 'S2_01_PARAM', $hk_bs_m),
        $hk_bs_vq_z(2, 2, hk_e(sprintf(hk_t('BAUSTEIN.S2_02_PARAM'), $hk_bs_pr)), $hk_bs_ein(1)),
        $hk_bs_zl(3, 'T_VTASTE', 'S2_03', 'S2_03_PARAM', $hk_bs_m),
        $hk_bs_vq_z(4, 3, hk_e(sprintf(hk_t('BAUSTEIN.S2_04_PARAM'), $hk_bs_pr)), $hk_bs_ein(3)),
        $hk_bs_zl(5, 'T_VTASTE', 'S2_05', 'S2_05_PARAM', $hk_bs_m),
        $hk_bs_zl(6, 'T_VTASTE', 'S2_06', 'S2_06_PARAM', $hk_bs_m),
        $hk_bs_vi_z(7, 'beamer/an', 'S2_07_PARAM'),
        $hk_bs_zl(8, 'T_UND', 'S2_08', 'S2_08_PARAM', 'I1 = #6, I2 = #7'),
        $hk_bs_zl(9, 'T_ODER', 'S2_09', 'S2_09_PARAM', 'I1 = #5, I2 = #8'),
        $hk_bs_vq_z(10, 4, hk_e(sprintf(hk_t('BAUSTEIN.S2_10_PARAM'), $hk_bs_pr)), $hk_bs_ein(9)),
        $hk_bs_zl(11, 'T_VTASTE', 'S2_11', 'S2_11_PARAM', $hk_bs_m),
        $hk_bs_vq_z(12, 5, hk_e(sprintf(hk_t('BAUSTEIN.S2_12_PARAM'), $hk_bs_pr)), $hk_bs_ein(11)),
        $hk_bs_zl(13, 'T_VTASTE', 'S2_13', 'S2_13_PARAM', $hk_bs_m),
        $hk_bs_vq_z(14, 6, hk_e(sprintf(hk_t('BAUSTEIN.S2_14_PARAM'), $hk_bs_pr)), $hk_bs_ein(13)),
        $hk_bs_zl(15, 'T_VTASTE', 'S2_15', 'S2_15_PARAM', $hk_bs_m),
        $hk_bs_vq_z(16, 7, hk_e(sprintf(hk_t('BAUSTEIN.S2_16_PARAM'), $hk_bs_pr)), $hk_bs_ein(15)),
        $hk_bs_zl(17, 'T_VTASTE', 'S2_17', 'S2_17_PARAM', $hk_bs_m),
        $hk_bs_vq_z(18, 8, hk_e(sprintf(hk_t('BAUSTEIN.S2_18_PARAM'), $hk_bs_pr)), $hk_bs_ein(17)),
        $hk_bs_zl(19, 'T_VTASTE', 'S2_19', 'S2_19_PARAM', $hk_bs_m),
        $hk_bs_vq_z(20, 9, hk_e(sprintf(hk_t('BAUSTEIN.S2_20_PARAM'), $hk_bs_pr)), $hk_bs_ein(19)),
        $hk_bs_tx_z(21, 'beamer/letzte_aktion', 'S2_21_PARAM'),
        $hk_bs_tx_z(22, 'xbox/letzte_aktion', 'S2_22_PARAM'),
        $hk_bs_zl(23, 'T_STATUS', 'S2_23', 'S2_23_PARAM', 'V1 = #21, V2 = #22'),
        $hk_bs_zl(24, 'T_BENACHR', 'S2_24', 'S2_24_PARAM', $hk_bs_einaus('AQ', 23)),
        ),
        'schritte' => array(
            hk_te('BAUSTEIN.S2_SCHRITT1'),
            hk_e(sprintf(hk_t('BAUSTEIN.S2_SCHRITT2'), implode(', ', array($hk_bs_mb[2]['titel'], $hk_bs_mb[3]['titel'], $hk_bs_mb[4]['titel'], $hk_bs_mb[5]['titel'], $hk_bs_mb[6]['titel'], $hk_bs_mb[7]['titel'], $hk_bs_mb[8]['titel'], $hk_bs_mb[9]['titel'])))),
            hk_te('BAUSTEIN.S2_SCHRITT3'),
            hk_e(sprintf(hk_t('BAUSTEIN.S2_SCHRITT4'), $hk_bs_gw('beamer/an'))),
            hk_e(sprintf(hk_t('BAUSTEIN.S2_SCHRITT5'), implode(', ', array_map($hk_bs_gw, array('beamer/letzte_aktion', 'xbox/letzte_aktion'))))),
            hk_e(sprintf(hk_t('BAUSTEIN.S2_SCHRITT6'), hk_t('LOX.SP_VERBINDEN'), hk_t('LOX.SP_PARAMETER'))),
            hk_te('BAUSTEIN.S2_SCHRITT7'),
        ),
        'hinweise' => array(
            hk_te('BAUSTEIN.S2_H1'),
            hk_te('BAUSTEIN.S2_H2'),
            hk_e(sprintf(hk_t('BAUSTEIN.S2_H3'), hk_t('REITER.TEST'), hk_t('TEST.K_MAC'))),
            hk_e(sprintf(hk_t('BAUSTEIN.S2_H4'), hk_t('SET.NACHFASSEN'))),
        )),
    array('kopf' => 'BL_GERAETE', 'seite' => 'Heimkino Geräte', 'bild' => 'einbindung_loxone_geraete.png', 'zeilen' => array(
        $hk_bs_vi_z(1, 'beamer/aktiv', 'S3_01_PARAM'),
        $hk_bs_vi_z(2, 'beamer/erreichbar', 'S3_02_PARAM'),
        $hk_bs_tx_z(3, 'beamer/grund', 'S3_03_PARAM'),
        $hk_bs_zl(4, 'T_STATUS', 'S3_04', 'S3_04_PARAM', 'V1 = #3, V2 = #1, V3 = #2'),
        $hk_bs_zl(5, 'T_EVZ', 'S3_05', 'S3_05_PARAM', $hk_bs_einaus('AQ', 4)),
        $hk_bs_zl(6, 'T_BENACHR', 'S3_06', 'S3_06_PARAM', $hk_bs_ein(5)),
        $hk_bs_vi_z(7, 'beamer/an', 'S3_07_PARAM'),
        $hk_bs_tx_z(8, 'beamer/app', 'S3_08_PARAM'),
        $hk_bs_vi_z(9, 'beamer/lautstaerke', 'S3_09_PARAM'),
        $hk_bs_vi_z(10, 'beamer/stumm', 'S3_10_PARAM'),
        $hk_bs_zl(11, 'T_STATUS', 'S3_11', 'S3_11_PARAM', 'V1 = #7, V2 = #8, V3 = #9, V4 = #10'),
        $hk_bs_vi_z(12, 'beamer/betriebsstunden', 'S3_12_PARAM'),
        $hk_bs_vi_z(13, 'beamer/laufzeit_heute', 'S3_13_PARAM'),
        $hk_bs_vi_z(14, 'xbox/aktiv', 'S3_14_PARAM'),
        $hk_bs_vi_z(15, 'xbox/angemeldet', 'S3_15_PARAM'),
        $hk_bs_vi_z(16, 'xbox/erreichbar', 'S3_16_PARAM'),
        $hk_bs_tx_z(17, 'xbox/status', 'S3_17_PARAM'),
        $hk_bs_zl(18, 'T_STATUS', 'S3_18', 'S3_18_PARAM', 'V1 = #14, V2 = #15, V3 = #16, V4 = #17'),
        $hk_bs_zl(19, 'T_EVZ', 'S3_19', 'S3_19_PARAM', $hk_bs_einaus('AQ', 18)),
        $hk_bs_zl(20, 'T_BENACHR', 'S3_20', 'S3_20_PARAM', $hk_bs_ein(19)),
        $hk_bs_vi_z(21, 'xbox/an', 'S3_21_PARAM'),
        $hk_bs_tx_z(22, 'xbox/name', 'S3_22_PARAM'),
        $hk_bs_vi_z(23, 'xbox/betriebsstunden', 'S3_23_PARAM'),
        $hk_bs_vi_z(24, 'xbox/laufzeit_heute', 'S3_24_PARAM'),
        $hk_bs_zl(25, 'T_STATUS', 'S3_25', 'S3_25_PARAM', 'V1 = #12, V2 = #13, V3 = #23, V4 = #24'),
        $hk_bs_zl(26, 'T_STATUS', 'S3_26', 'S3_26_PARAM', 'V1 = #21, V2 = #22, V3 = #17'),
        ),
        'schritte' => array(
            hk_te('BAUSTEIN.S3_SCHRITT1'),
            hk_e(sprintf(hk_t('BAUSTEIN.S3_SCHRITT2'), $hk_bs_gw('beamer/an'), $hk_bs_gw('xbox/an'), $hk_bs_gw('beamer/laufzeit_heute'), $hk_bs_gw('xbox/laufzeit_heute'))),
            hk_e(sprintf(hk_t('BAUSTEIN.S3_SCHRITT3'), implode(', ', array_map($hk_bs_gw, array('beamer/grund', 'beamer/app', 'xbox/status', 'xbox/name'))))),
            hk_te('BAUSTEIN.S3_SCHRITT4'),
            hk_e(sprintf(hk_t('BAUSTEIN.S3_SCHRITT5'), hk_t('LOX.SP_VERBINDEN'), hk_t('LOX.SP_PARAMETER'))),
            hk_te('BAUSTEIN.S3_SCHRITT6'),
        ),
        'hinweise' => array(
            hk_te('BAUSTEIN.S3_H1'),
            hk_e(sprintf(hk_t('BAUSTEIN.S3_H2'), hk_t('SET.ZUSATZWERTE'))),
            hk_te('BAUSTEIN.S3_H3'),
        )),
    array('kopf' => 'BL_BILDTON', 'seite' => 'Heimkino Bild und Ton', 'bild' => 'einbindung_loxone_bild_und_ton.png', 'zeilen' => array(
        $hk_bs_zl(1, 'T_VREGLER', 'S4_01', 'S4_01_PARAM', $hk_bs_m),
        $hk_bs_vq_z(2, 10, hk_e(sprintf(hk_t('BAUSTEIN.S4_02_PARAM'), $hk_bs_pr)), $hk_bs_ein(1)),
        $hk_bs_zl(3, 'T_VTASTE', 'S4_03', 'S4_03_PARAM', $hk_bs_m),
        $hk_bs_vq_z(4, 11, hk_e(sprintf(hk_t('BAUSTEIN.S4_04_PARAM'), $hk_bs_pr)), $hk_bs_ein(3)),
        $hk_bs_zl(5, 'T_VTASTE', 'S4_05', 'S4_05_PARAM', $hk_bs_m),
        $hk_bs_vq_z(6, 12, hk_e(sprintf(hk_t('BAUSTEIN.S4_06_PARAM'), $hk_bs_pr)), $hk_bs_ein(5)),
        $hk_bs_zl(7, 'T_VTASTE', 'S4_07', 'S4_07_PARAM', $hk_bs_m),
        $hk_bs_vq_z(8, 13, hk_e(sprintf(hk_t('BAUSTEIN.S4_08_PARAM'), $hk_bs_pr)), $hk_bs_ein(7)),
        $hk_bs_zl(9, 'T_VTASTE', 'S4_09', 'S4_09_PARAM', $hk_bs_m),
        $hk_bs_vq_z(10, 14, hk_e(sprintf(hk_t('BAUSTEIN.S4_10_PARAM'), $hk_bs_pr)), $hk_bs_ein(9)),
        $hk_bs_zl(11, 'T_VTASTE', 'S4_11', 'S4_11_PARAM', $hk_bs_m),
        $hk_bs_vq_z(12, 15, hk_e(sprintf(hk_t('BAUSTEIN.S4_12_PARAM'), $hk_bs_pr)), $hk_bs_ein(11)),
        $hk_bs_zl(13, 'T_VTASTE', 'S4_13', 'S4_13_PARAM', $hk_bs_m),
        $hk_bs_vq_z(14, 16, hk_e(sprintf(hk_t('BAUSTEIN.S4_14_PARAM'), $hk_bs_pr)), $hk_bs_ein(13)),
        $hk_bs_zl(15, 'T_VTASTE', 'S4_15', 'S4_15_PARAM', $hk_bs_m),
        $hk_bs_vq_z(16, 17, hk_e(sprintf(hk_t('BAUSTEIN.S4_16_PARAM'), $hk_bs_pr)), $hk_bs_ein(15)),
        $hk_bs_zl(17, 'T_VTASTE', 'S4_17', 'S4_17_PARAM', $hk_bs_m),
        $hk_bs_vq_z(18, 18, hk_e(sprintf(hk_t('BAUSTEIN.S4_18_PARAM'), $hk_bs_pr)), $hk_bs_ein(17)),
        $hk_bs_zl(19, 'T_VTASTE', 'S4_19', 'S4_19_PARAM', $hk_bs_m),
        $hk_bs_vq_z(20, 19, hk_e(sprintf(hk_t('BAUSTEIN.S4_20_PARAM'), $hk_bs_pr)), $hk_bs_ein(19)),
        $hk_bs_zl(21, 'T_VTASTE', 'S4_21', 'S4_21_PARAM', $hk_bs_m),
        $hk_bs_vq_z(22, 20, hk_e(sprintf(hk_t('BAUSTEIN.S4_22_PARAM'), $hk_bs_pr)), $hk_bs_ein(21)),
        $hk_bs_zl(23, 'T_VTASTE', 'S4_23', 'S4_23_PARAM', $hk_bs_m),
        $hk_bs_vq_z(24, 21, hk_e(sprintf(hk_t('BAUSTEIN.S4_24_PARAM'), $hk_bs_pr)), $hk_bs_ein(23)),
        ),
        'schritte' => array(
            hk_e(sprintf(hk_t('BAUSTEIN.S4_SCHRITT1'), implode(', ', array($hk_bs_mb[10]['titel'], $hk_bs_mb[11]['titel'], $hk_bs_mb[15]['titel'])))),
            hk_e(sprintf(hk_t('BAUSTEIN.S4_SCHRITT2'), hk_t('LOX.SP_VERBINDEN'))),
            hk_te('BAUSTEIN.S4_SCHRITT3'),
        ),
        'hinweise' => array(
            hk_te('BAUSTEIN.S4_H1'),
            hk_e(sprintf(hk_t('BAUSTEIN.S4_H2'), hk_t('REITER.EINSTELLUNGEN'), hk_t('FELD.SZENE_BILDMODUS'))),
            hk_te('BAUSTEIN.S4_H3'),
        )),
);
?>
<?php foreach ($hk_bs_seiten as $hk_bs_s) { ?>
<h4 class="sm-h4"><?= hk_te('LOX.' . $hk_bs_s['kopf']) ?></h4>
<div class="sm-hinweis"><b><?= $hk_bs_k('SCHRITTE_TITEL') ?></b>
<ol class="sm-schritte">
<?php foreach ($hk_bs_s['schritte'] as $hk_bs_x) { ?>
<li><?= $hk_bs_x ?></li>
<?php } ?>
</ol></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th>#</th><th><?= hk_te('LOX.SP_BAUSTEIN') ?></th><th><?= hk_te('LOX.SP_NAME') ?></th><th><?= hk_te('LOX.SP_PARAMETER') ?></th><th><?= hk_te('LOX.SP_VERBINDEN') ?></th></tr>
<?php foreach ($hk_bs_s['zeilen'] as $hk_bs_z) { ?>
<tr><td><?= (int) $hk_bs_z[0] ?></td><td><?= $hk_bs_z[1] ?></td><td><?= $hk_bs_z[2] ?></td><td><?= $hk_bs_z[3] ?></td><td><?= $hk_bs_z[4] ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-warnung"><b><?= $hk_bs_k('HINWEISE_TITEL') ?></b>
<ul class="sm-schritte">
<?php foreach ($hk_bs_s['hinweise'] as $hk_bs_x) { ?>
<li><?= $hk_bs_x ?></li>
<?php } ?>
</ul></div>
<figure class="sm-bild">
<img src="<?= hk_e($hk_bs_s['bild']) ?>" alt="<?= hk_e(sprintf(hk_t('LOX.BILD_ALT'), $hk_bs_s['seite'])) ?>" loading="lazy">
<figcaption><?= hk_e(sprintf(hk_t('LOX.BILD_UNTERSCHRIFT'), $hk_bs_s['seite'])) ?></figcaption>
</figure>
<p class="sm-hilfe"><?php echo hk_t('LOX.MUSTERPROJEKT'); ?></p>
<?php } ?>

<h2><?= hk_te('LOX.H_SCHRITT8') ?></h2>
<p class="sm-hilfe"><?php echo hk_tf('LOX.GEGENPROBE', array('%1' => hk_e($hk_praefix))); ?></p>
</div>

<!-- ================================ Test ================================ -->
<div class="sm-seite<?= $hk_tab === 'tab-test' ? ' sm-active' : '' ?>" id="tab-test">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= hk_te('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?= hk_te('LEGENDE.TECHNIK') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= hk_te('LEGENDE.AKTION') ?></span>
</div>

<h2><?= hk_te('TEST.H_SELBSTPRUEFUNG') ?></h2>
<table class="sm-tbl">
<tr><th style="width:6%"></th><th style="width:40%"><?= hk_te('TEST.SP_FRAGE') ?></th><th><?= hk_te('TEST.SP_ANTWORT') ?></th></tr>
<?php foreach ($hk_pruefzeilen as $hk_zeile) { ?>
<tr><td style="text-align:center;"><?php
  echo isset($hk_zeile[3]) ? uhr_zeichen($hk_zeile[3]) : ($hk_zeile[0] === 1 ? '<span class="sm-an">&#10004;</span>'
     : ($hk_zeile[0] === 2 ? '<span style="color:#546e7a;">?</span>'
                           : '<span class="sm-aus">&#10008;</span>')); ?></td>
  <td><?= hk_e($hk_zeile[1]) ?></td><td><?= hk_e($hk_zeile[2]) ?></td></tr>
<?php } ?>
</table>
<p class="sm-hilfe"><?php echo hk_t('TEST.SELBSTPRUEFUNG_HINWEIS'); ?></p>

<?php if ($hk_test_titel !== '') { ?>
<h2><?= hk_e($hk_test_titel) ?></h2>
<?php echo $hk_test_text; ?>
<?php } ?>

<h2><?= hk_te('TEST.H_NACHSEHEN') ?></h2>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="umgebung"><?= hk_te('TEST.K_UMGEBUNG') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="anmeldedaten"><?= hk_te('TEST.K_ANMELDEDATEN') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="krypto"><?= hk_te('TEST.K_KRYPTO') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="beamer_status"><?= hk_te('TEST.K_STATUS') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="beamer_ipcontrol"><?= hk_te('TEST.K_IPCONTROL') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="xbox_status"><?= hk_te('TEST.K_XBOX_STATUS') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="xbox_konsolen"><?= hk_te('TEST.K_KONSOLEN') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="beamer_mac"><?= hk_te('TEST.K_MAC') ?></button>
  </form>
</div>

<h2><?= hk_te('TEST.H_TECHNIK') ?></h2>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="download" value="mqtt"><?= hk_te('ALLGEMEIN.K_VORLAGE_MQTT') ?></button>
  </form>
<?php if (hk_endpunkt_an($hk_cfg)) { /* Gruppe 9: die HTTP-Vorlagen nur mit dem Haken endpunkt_ein */ ?>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="download" value="vo"><?= hk_te('ALLGEMEIN.K_VORLAGE_VO') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="download" value="bt"><?= hk_te('ALLGEMEIN.K_VORLAGE_BT') ?></button>
  </form>
<?php } ?>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="xbox_roh"><?= hk_te('TEST.K_XBOX_ROH') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="beamer_verbindung"><?= hk_te('TEST.K_VERBINDUNG') ?></button>
  </form>
</div>
<p class="sm-hilfe"><?php echo hk_t('TEST.VERBINDUNG_HILFE'); ?></p>

<h2><?= hk_te('TEST.H_SCHALTEN') ?></h2>
<p class="sm-hilfe"><?= hk_te('TEST.SCHALTEN_HINWEIS') ?></p>
<div class="sm-knopfreihe">
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="beamer_aus"><?= hk_te('AKTION.BEAMER_AUS') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="beamer_wol"><?= hk_te('AKTION.BEAMER_WOL') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="xbox_an"><?= hk_te('AKTION.XBOX_AN') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="xbox_aus"><?= hk_te('AKTION.XBOX_AUS') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="beamer_bild_aus"><?= hk_te('AKTION.BEAMER_BILD_AUS') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="beamer_bild_an"><?= hk_te('AKTION.BEAMER_BILD_AN') ?></button>
  </form>
<?php if (hk_an($hk_cfg, 'szene', 'aktiv')) { ?>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="kino_an"><?= hk_te('AKTION.KINO_AN') ?></button>
  </form>
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="kino_aus"><?= hk_te('AKTION.KINO_AUS') ?></button>
  </form>
<?php } ?>
</div>

<h2><?= hk_te('TEST.H_LETZTER_STAND') ?></h2>
<?php if ($hk_z === null) { ?>
<div class="sm-hinweis"><?= hk_te('TEST.KEIN_ZUSTAND') ?></div>
<?php } else { ?>
<table class="sm-tbl">
<tr><th style="width:34%"><?= hk_te('MQTT.SP_GROESSE') ?></th><th><?= hk_te('MQTT.SP_WERT') ?></th></tr>
<tr><td><?= hk_te('STAND.ZEITPUNKT') ?></td><td><?= hk_e(isset($hk_z['zeit_text']) ? $hk_z['zeit_text'] : '') ?></td></tr>
<tr><td><?= hk_te('STAND.BEAMER_VERWENDET') ?></td><td><?= hk_te(!empty($hk_z['beamer']['aktiv']) ? 'ALLGEMEIN.JA' : 'ALLGEMEIN.NEIN') ?></td></tr>
<tr><td><?= hk_te('STAND.BEAMER_ERREICHBAR') ?></td><td><?= hk_te(!empty($hk_z['beamer']['erreichbar']) ? 'ALLGEMEIN.JA' : 'ALLGEMEIN.NEIN') ?></td></tr>
<tr><td><?= hk_te('STAND.BEAMER_ZUSTAND') ?></td><td><?= hk_e(isset($hk_z['beamer']['status']) ? $hk_z['beamer']['status'] : '') ?></td></tr>
<tr><td><?= hk_te('STAND.BEAMER_GRUND') ?></td><td><?= hk_e(isset($hk_z['beamer']['grund_text']) ? $hk_z['beamer']['grund_text'] : '') ?></td></tr>
<tr><td><?= hk_te('STAND.BEAMER_QUELLE') ?></td><td><?= hk_e(isset($hk_z['beamer']['app']) ? $hk_z['beamer']['app'] : '') ?></td></tr>
<tr><td><?= hk_te('STAND.XBOX_VERWENDET') ?></td><td><?= hk_te(!empty($hk_z['xbox']['aktiv']) ? 'ALLGEMEIN.JA' : 'ALLGEMEIN.NEIN') ?></td></tr>
<tr><td><?= hk_te('STAND.XBOX_ZUSTAND') ?></td><td><?= hk_e(isset($hk_z['xbox']['status']) ? $hk_z['xbox']['status'] : '') ?></td></tr>
<tr><td><?= hk_te('STAND.XBOX_ANGEMELDET') ?></td><td><?= hk_te(!empty($hk_z['xbox']['angemeldet']) ? 'ALLGEMEIN.JA' : 'ALLGEMEIN.NEIN') ?></td></tr>
<?php if (isset($hk_z['betrieb']) && is_array($hk_z['betrieb'])) { ?>
<tr><td><?= hk_te('STAND.BETRIEB_BEAMER') ?></td><td><?php
  echo hk_e((string) $hk_z['betrieb']['beamer_h']) . ' h &middot; '
     . hk_e((string) $hk_z['betrieb']['beamer_heute']) . ' min'; ?></td></tr>
<tr><td><?= hk_te('STAND.BETRIEB_XBOX') ?></td><td><?php
  echo hk_e((string) $hk_z['betrieb']['xbox_h']) . ' h &middot; '
     . hk_e((string) $hk_z['betrieb']['xbox_heute']) . ' min'; ?></td></tr>
<?php } ?>
<?php if (!empty($hk_z['xbox']['quelle'])) { ?>
<tr><td><?= hk_te('STAND.XBOX_QUELLE') ?></td><td><?php
  echo $hk_z['xbox']['quelle'] === 'liste' ? hk_te('STAND.QUELLE_LISTE') : hk_te('STAND.QUELLE_DIREKT'); ?></td></tr>
<?php } ?>
<?php $hk_f = (isset($hk_z['beamer']['fehler']) ? $hk_z['beamer']['fehler'] : '');
  if ($hk_f === '' && isset($hk_z['xbox']['fehler'])) { $hk_f = $hk_z['xbox']['fehler']; }
  if ($hk_f !== '') { ?>
<tr><td><?= hk_te('STAND.LETZTER_FEHLER') ?></td><td class="sm-aus"><?= hk_e($hk_f) ?></td></tr>
<?php } ?>
</table>
<?php } ?>
</div>

<!-- ============================== Logdateien ============================== -->
<div class="sm-seite<?= $hk_tab === 'tab-log' ? ' sm-active' : '' ?>" id="tab-log">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= hk_te('LEGENDE.LESEN') ?></span>
</div>
<h2><?= hk_te('REITER.LOG') ?></h2>
<?php
/* Die Protokollverwaltung von LoxBerry zeigt ALLE Dateien dieses Plugins,
   nicht nur heimkino.log - also auch cron.err des Waechters. */
if (class_exists('LBWeb', false) && method_exists('LBWeb', 'loglist_html')) {
    echo LBWeb::loglist_html();
}
?>
<p class="sm-hilfe"><?= hk_te('LOG.NEUESTE_OBEN') ?>&#32;
<span class="sm-mono"><?= hk_e($hk_p['log']) ?></span></p>
<?php if (!$hk_zeilen) { ?>
<div class="sm-hinweis"><?= hk_te('LOG.LEER') ?></div>
<?php } else { ?>
<div class="sm-log"><?php
  foreach ($hk_zeilen as $hk_zl) { echo hk_e($hk_zl) . "\n"; }
?></div>
<?php } ?>
<div class="sm-knopfreihe" style="margin-top:12px;">
  <form method="post" action="index.php">
    <input data-role="none" type="hidden" name="fmt" value="<?= hk_e($hk_fmt) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-log">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="nichts" value="1"><?= hk_te('ALLGEMEIN.K_NEU_LADEN') ?></button>
  </form>
</div>
</div>

</div>

<script>
(function () {
	var reiter = document.querySelectorAll('.sm-tab');
	function zeige(id) {
		reiter.forEach(function (r) { r.classList.toggle('sm-active', r.dataset.ziel === id); });
		document.querySelectorAll('.sm-seite').forEach(function (s) { s.classList.toggle('sm-active', s.id === id); });
		document.querySelectorAll('input[name="activetab"]').forEach(function (f) { f.value = id; });
		if (history.replaceState) { history.replaceState(null, '', 'index.php?form=' + id.replace('tab-', '')); }
	}
	reiter.forEach(function (r) {
		// H18 (1.3.30): der Reiter Test laedt die Seite neu (?form=test) - seine Pruefzeilen rechnet der Server
		// nur bei offenem Reiter (O8); abgefangen zeigte er fuenf Platzhalterzeilen.
		r.addEventListener('click', function (e) {
			if (r.dataset.ziel === 'tab-test') { return; }
			e.preventDefault(); zeige(r.dataset.ziel);
		});
	});
	// Der Server hat sm-active bereits gesetzt; dieser Aufruf richtet nur die
	// versteckten activetab-Felder aus und ist ansonsten wirkungslos.
	zeige(<?= json_encode($hk_tab) ?>);
	// Gruppe 9 (1.3.30): Namenstabelle in die Zwischenablage (Reiter Einbindung, Schritt 2).
	var hkKopie = document.getElementById('hk-namen-kopieren');
	if (hkKopie) {
		hkKopie.addEventListener('click', function () {
			var t = document.getElementById('hk-namen-liste');
			if (t && navigator.clipboard) { navigator.clipboard.writeText(t.textContent); }
		});
	}
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>

<?php
if ($hk_frame) {
    LBWeb::lbfooter();
}
