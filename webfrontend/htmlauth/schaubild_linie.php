<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('hk_config_read')) { require_once __DIR__ . '/hk_lib.php'; }
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('hk_schaubild')) {

function hk_schaubild()
{
    $c = hk_config_read();
    $z = hk_zustand();
    $da = is_array($z) && isset($z['zeit']) && is_numeric($z['zeit']);
    $L = hk_schaubild_linie();
    $teil = function ($k) use ($z) { return is_array($z) && isset($z[$k]) && is_array($z[$k]) ? $z[$k] : array(); };
    $text = function ($a, $k) { return isset($a[$k]) && is_scalar($a[$k]) ? trim((string) $a[$k]) : ''; };
    $zahl = function ($a, $k) { return isset($a[$k]) && (is_int($a[$k]) || is_float($a[$k])) && $a[$k] >= 0 ? $a[$k] : null; };
    $betrieb = $teil('betrieb');
    $laufzeit = function ($g) use ($betrieb, $zahl, $L) {
        $h = $zahl($betrieb, $g . '_heute');
        return array(array(hk_t('BILD.HEUTE'), $h === null ? '–' : schaubild_dauer(60 * $h, $L)),
                     array(hk_t('BILD.GESAMT'), schaubild_mit($zahl($betrieb, $g . '_h'), array('einheit' => 'h'), $L)));
    };
    $karten = array();
    $regler = array();
    $ap = hk_an($c, 'beamer', 'aktiv');
    $xp = hk_an($c, 'xbox', 'aktiv');
    $sp = hk_an($c, 'szene', 'aktiv');
    $basis = function ($aktion) use ($c) { return 'http://' . hk_hostname() . hk_aktionsadresse($c, $aktion); };
    $worte = hk_bb_auswahl();
    if ($ap) {
        $b = $teil('beamer');
        $s = $text($b, 'status');
        $grund = $text($b, 'grund');
        $laut = $zahl($b, 'lautstaerke');
        $stumm = $zahl($b, 'stumm');
        $app = $text($b, 'app');
        $quelle = strtolower($app);
        $zusatz = hk_an($c, 'beamer', 'zusatzwerte');
        $werte = array(array(hk_t('BILD.QUELLE'), $app === '' ? '–' : $app));
        if ($zusatz) {
            $werte[] = array(hk_t('BILD.LAUT'), $laut === null ? '–' : schaubild_mit($laut, array('einheit' => '%'), $L));
            $werte[] = array(hk_t('BILD.TON'), $stumm === null ? '–' : hk_t($stumm ? 'BILD.STUMM' : 'BILD.TON_AN'));
        }
        $karten[] = array('name' => hk_t('BILD.K_BEAMER'), 'lage' => $s === 'an' ? 'an' : ($s === 'aus' ? 'aus' : ($da ? 'fehler' : 'weg')),
            'text' => $s === 'an' ? hk_t('BILD.AN') : ($s === 'aus' ? hk_t('BILD.AUS') : hk_schaubild_grund($da ? $grund : '')),
            'werte' => array_merge($werte, $laufzeit('beamer')),
            'regler' => array('lautstaerke', 'stumm', 'bild', 'eingang', 'bildmodus', 'beamer_wol', 'beamer_aus'));
        $regler[] = array('id' => 'lautstaerke', 'name' => hk_t('BILD.LAUT'), 'befehl' => 'beamer/lautstaerke', 'einheit' => '%', 'wert' => $laut, 'rueckmeldung' => $zusatz && $s === 'an', 'http' => $basis('beamer-lautstaerke') . '&wert={w}');
        $regler[] = array('id' => 'stumm', 'name' => hk_t('BILD.R_STUMM'), 'befehl' => 'beamer/stumm', 'wert' => $stumm, 'rueckmeldung' => $zusatz && $s === 'an');
        $regler[] = array('id' => 'bild', 'name' => hk_t('BILD.R_BILD'), 'befehl' => 'beamer/bild', 'rueckmeldung' => false);
        $regler[] = array('id' => 'eingang', 'name' => hk_t('BILD.EINGANG'), 'befehl' => 'beamer/eingang', 'werte' => $worte['eingang'], 'wert' => isset($worte['eingang'][$quelle]) ? $quelle : null, 'rueckmeldung' => false, 'http' => $basis('beamer-eingang') . '&wert={w}');
        $regler[] = array('id' => 'bildmodus', 'name' => hk_t('BILD.BILDMODUS'), 'befehl' => 'beamer/bildmodus', 'werte' => $worte['bildmodus'], 'rueckmeldung' => false);
        $regler[] = array('id' => 'beamer_wol', 'name' => hk_t('BILD.R_WOL'), 'befehl' => 'beamer/wol', 'frage' => hk_t('BILD.F_WOL'), 'rueckmeldung' => false, 'http' => $basis('beamer-wol'));
        $regler[] = array('id' => 'beamer_aus', 'name' => hk_t('BILD.R_BEAMER_AUS'), 'befehl' => 'beamer/aus', 'frage' => hk_t('BILD.F_BEAMER_AUS'), 'rueckmeldung' => false, 'http' => $basis('beamer-aus'));
    }
    if ($xp) {
        $x = $teil('xbox');
        $s = $text($x, 'status');
        $ein = in_array($s, array('On', 'on'), true);
        $fehlt = empty($x['angemeldet']);
        $tage = $z !== null && isset($z['geheimnis_tage']) && is_int($z['geheimnis_tage']) ? $z['geheimnis_tage'] : null;
        $werte = array(array(hk_t('BILD.KONSOLE'), $text($x, 'name') === '' ? '–' : $text($x, 'name')));
        if ($tage !== null) { $werte[] = array(hk_t('BILD.GEHEIMNIS'), sprintf(hk_t($tage < 0 ? 'BILD.ABGELAUFEN' : 'BILD.NOCH_TAGE'), abs($tage))); }
        $karten[] = array('name' => 'Xbox', 'lage' => !$da ? 'weg' : ($fehlt || empty($x['erreichbar']) ? 'fehler' : ($tage !== null && $tage <= 60 ? 'warn' : ($ein ? 'an' : 'aus'))),
            'text' => !$da ? hk_schaubild_grund('') : ($fehlt ? hk_t('BILD.NICHT_ANGEMELDET') : (empty($x['erreichbar']) ? hk_t('BILD.CLOUD_STUMM') : ($ein ? hk_t('BILD.AN') : ($s === 'unbekannt' ? hk_t('BILD.UNKLAR') : hk_t('BILD.AUS'))))),
            'werte' => array_merge($werte, $laufzeit('xbox')), 'regler' => array('xbox_an', 'xbox_aus'));
        $regler[] = array('id' => 'xbox_an', 'name' => hk_t('BILD.R_XBOX_AN'), 'befehl' => 'xbox/an', 'frage' => hk_t('BILD.F_XBOX_AN'), 'rueckmeldung' => false, 'http' => $basis('xbox-an'));
        $regler[] = array('id' => 'xbox_aus', 'name' => hk_t('BILD.R_XBOX_AUS'), 'befehl' => 'xbox/aus', 'frage' => hk_t('BILD.F_XBOX_AUS'), 'rueckmeldung' => false, 'http' => $basis('xbox-aus'));
    }
    $spuren = array();
    $von = time();
    $bis = $von;
    if ($sp && ($ap || $xp)) {
        $e = hk_cfg($c, 'szene', 'eingang');
        $m = hk_cfg($c, 'szene', 'bildmodus');
        $h = $teil('hausereignis');
        $ereignis = !empty($h['wirksam']) && isset($h['wert']) && in_array((string) $h['wert'], array('0', '1'), true) ? (int) $h['wert'] : null;
        $karten[] = array('name' => hk_t('BILD.K_KINO'), 'lage' => $ereignis === 1 ? 'an' : 'aus',
            'text' => $ereignis === null ? '' : hk_t($ereignis ? 'BILD.KINO_AN' : 'BILD.KINO_AUS') . (empty($h['zeit']) ? '' : ' ' . sprintf(hk_t('BILD.SEIT'), date('H:i', (int) $h['zeit']))),
            'werte' => array(array(hk_t('BILD.EINGANG'), $e === '' ? hk_t('BILD.BLEIBT') : $e), array(hk_t('BILD.BILDMODUS'), $m === '' ? hk_t('BILD.BLEIBT') : $m)),
            'regler' => array('kino'));
        $regler[] = array('id' => 'kino', 'name' => hk_t('BILD.K_KINO'), 'befehl' => 'kino', 'wert' => $ereignis, 'frage' => hk_t('BILD.F_KINO'), 'rueckmeldung' => false);
        foreach (array(array($ap, 'warten_beamer', 'BILD.W_BEAMER', 1), array($xp, 'warten_xbox', 'BILD.W_XBOX', 2)) as $w) {
            if (!$w[0]) { continue; }
            $s = (int) hk_cfg($c, 'szene', $w[1], '0');
            $dazu = $w[1] === 'warten_beamer' ? implode(', ', array_filter(array($e === '' ? '' : hk_t('BILD.EINGANG') . ' ' . $e, $m === '' ? '' : hk_t('BILD.BILDMODUS') . ' ' . $m), 'strlen')) : '';
            $spuren[] = array('name' => hk_t($w[2]), 'unter' => sprintf(hk_t('BILD.HOECHSTENS'), $s) . ($dazu === '' ? '' : ', ' . sprintf(hk_t('BILD.DANN'), $dazu)),
                'strecken' => array(array('von' => $bis, 'bis' => $bis + $s, 'art' => $w[3], 'text' => sprintf(hk_t('BILD.HOECHSTENS'), $s))));
            $bis += $s;
        }
    }
    $teile = array(
        array('art' => 'karten', 'id' => 'geraete', 'titel' => hk_t('BILD.T_GERAETE'), 'text' => hk_t('BILD.X_GERAETE'), 'karten' => $karten, 'leer' => hk_t('BILD.LEER_GERAETE')),
        array('art' => 'zeitleiste', 'id' => 'kette', 'titel' => hk_t('BILD.T_KETTE'), 'text' => hk_t('BILD.X_KETTE'), 'von' => $von, 'bis' => $bis, 'spuren' => $spuren, 'leer' => hk_t($sp ? 'BILD.LEER_GERAETE' : 'BILD.LEER_KETTE')));
    $hinweis = '';
    if (!hk_an($c, 'heimkino', 'enabled')) { $hinweis = hk_t('BILD.G_ABGESCHALTET'); }
    elseif (hk_dienst_pid() === 0) { $hinweis = hk_t('BILD.G_DIENST_LAEUFT_NICHT'); }
    $takt = $da && isset($z['takt']) ? max(10, (int) $z['takt']) : 60;
    return array('stand' => $da ? (int) $z['zeit'] : null, 'alt_ab' => 3 * $takt + 60, 'hinweis' => $hinweis, 'teile' => $teile, 'regler' => $regler);
}

function hk_schaubild_grund($g)
{
    $t = array('' => 'BILD.OHNE_ZUSTAND', 'keine_adresse' => 'BILD.OHNE_ADRESSE', 'kein_weg' => 'BILD.KEIN_WEG', 'zeitueberschreitung' => 'BILD.KEINE_ANTWORT',
               'name_unbekannt' => 'BILD.NAME_UNBEKANNT', 'besetzt' => 'BILD.BESETZT');
    return hk_t(isset($t[$g]) ? $t[$g] : 'BILD.STOERUNG');
}

function hk_schaubild_code($code)
{
    $t = array('ABGESCHALTET' => 'BILD.G_ABGESCHALTET', 'AKTUALISIERUNG' => 'BILD.G_AKTUALISIERUNG', 'DIENST_LAEUFT_NICHT' => 'BILD.G_DIENST_LAEUFT_NICHT',
               'SZENE_AUS' => 'BILD.LEER_KETTE', 'GERAET_AUS' => 'BILD.G_GERAET_AUS', 'BELEGT' => 'BILD.G_BELEGT', 'BREMSE' => 'BILD.G_BREMSE',
               'WERT' => 'BILD.G_WERT', 'UNVERAENDERT' => 'BILD.G_UNVERAENDERT');
    return isset($t[$code]) ? hk_t($t[$code]) : sprintf(hk_t('BILD.G_SONST'), $code);
}

function hk_schaubild_speichern($block)
{
    $c = hk_config_read();
    $c['schaubild'] = array_map('strval', $block);
    return hk_config_write($c) ? true : sprintf(hk_t('BILD.G_SONST'), basename(hk_paths()['config']));
}

function hk_schaubild_sperre($befehl, $wert)
{
    list($aktion, $arg) = hk_bb_aktion($befehl, $wert);
    if ($aktion === '' && (string) $wert !== '') { return hk_schaubild_code($arg); }
    $g = hk_bb_sperre($aktion === '' ? strtr($befehl, '/', '-') : $aktion);
    if ($g === '' && $aktion !== '' && hk_gleichwert_lage($aktion, $arg) >= 0) { $g = 'UNVERAENDERT'; }
    return $g === '' ? '' : hk_schaubild_code($g);
}

function hk_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'hk_t',
        'titel' => 'Heimkino',
        'bild' => 'hk_schaubild',
        'cfg' => 'hk_config_read',
        'speichern' => 'hk_schaubild_speichern',
        'befehle' => function () {
            $z = hk_bb_zuordnung();
            if (!is_array($z) || empty($z['befehle'])) { return array(); }
            foreach (array_keys($z['befehle']) as $n) {
                $z['befehle'][$n]['tun'] = function ($w, $t) use ($n) {
                    $q = hk_bb_tun($n, $w, 'oberflaeche');
                    return array($q[0], $q[1] === '' ? '' : hk_schaubild_code($q[1]));
                };
            }
            return $z;
        },
        'sperre' => 'hk_schaubild_sperre',
    );
    return $L;
}

}
return hk_schaubild_linie();
