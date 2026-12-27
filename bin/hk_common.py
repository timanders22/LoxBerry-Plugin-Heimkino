#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Heimkino - gemeinsame Grundlage

Pfade, Konfiguration, Protokoll und MQTT. Enthaelt bewusst keine
Geraetelogik; die steht in lg_beamer.py und xbox_cloud.py.
"""

import configparser
import errno
import json
import logging
import logging.handlers
import os
import re
import socket
import sys
import time


def lb_wurzel_ermitteln():
    """Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.

    Vom eigenen Ablageort aufwaerts, bis ein Verzeichnis gefunden ist, das
    config/plugins, data/plugins UND config/system/general.json enthaelt.
    Trifft die uebliche Installation genauso wie eine an einem anderen Ort.

    general.json ist die entscheidende Bedingung (Regeln/06, Raumklima-
    Vorfall 05.09.2026): config/plugins und webfrontend hinterlaesst auch
    ein Pruefstand auf einem Arbeitsrechner. Bis 1.3.13 genuegten diese
    beiden.
    """
    d = os.path.dirname(os.path.abspath(__file__))
    for _ in range(8):
        if os.path.isdir(os.path.join(d, "config", "plugins")) \
                and os.path.isdir(os.path.join(d, "data", "plugins")) \
                and os.path.isfile(os.path.join(d, "config", "system", "general.json")):
            return d
        eltern = os.path.dirname(d)
        if eltern == d:
            break
        d = eltern
    return ""


def _ordner_bestimmen():
    """H8 (1.3.30, Pruefbericht Fremdbefunde mit E2): der Ordnername der eigenen Ablage, wenn diese Datei unter
    .../bin/plugins/<ordner>/ liegt; im Zweig "ausdruecklich" (LBHOMEDIR und LBPPLUGINDIR, so arbeiten die
    Pruefwerkzeuge) der aus $LBPPLUGINDIR; "heimkino" nur noch als Archivrueckfall. Bis 1.3.29 stand hier fest
    "heimkino": mit LBPPLUGINDIR=heimkino01 zeigte P["config"] auf die Konfiguration eines FREMDEN gleichnamigen
    Plugins, waehrend bin/dienst.sh heimkino01 nahm. Dieselbe Regel steht in hk_paths() (H13)."""
    eigen = os.path.dirname(os.path.abspath(__file__))
    if os.path.basename(os.path.dirname(eigen)) == "plugins":
        return os.path.basename(eigen)
    lbp = os.path.basename(os.environ.get("LBPPLUGINDIR", "").rstrip("/"))
    if lbp not in ("", ".", "/", "bin", "html", "plugins") and os.environ.get("LBHOMEDIR"):
        return lbp
    return "heimkino"


ORDNER = _ordner_bestimmen()

# Groesse, ab der die Protokolldatei gekappt wird, und was danach stehen
# bleibt. log/plugins liegt auf einem LoxBerry im Arbeitsspeicher (tmpfs) -
# eine Datei, die dort unbegrenzt waechst, frisst keinen Plattenplatz,
# sondern RAM. Bis 1.2.11 gab es gar keine Kappung.
LOG_HOECHSTGROESSE = 512 * 1024
LOG_BEHALTEN = 256 * 1024


# --------------------------------------------------------------------------
# Pfade
# --------------------------------------------------------------------------

def _lbhome():
    """Wurzel der LoxBerry-Installation ermitteln.

    Reihenfolge: Umgebungsvariable, /etc/environment, Suche vom Ablageort
    aufwaerts - und DANACH NICHTS MEHR. Rueckgabe "" heisst "keine Wurzel".

    Eine Wurzel aus der Umgebung gilt, wenn config/plugins UND data/plugins
    darunter liegen (general.json wird dort nicht verlangt, damit die
    Attrappen der Pruefwerkzeuge weiter tragen - Bauart Spotpreis-Tibber
    0.9.19). Bis 1.3.13 stand hier als letzte Stufe ein fest verdrahteter
    Systempfad (das Heimatverzeichnis des Benutzers loxberry): er macht die
    Suche wirkungslos und trifft auf einem anders installierten LoxBerry die
    falsche Anlage (Muster 1 der Nachlese 24.09.2026).
    """
    def _brauchbar(pfad):
        return bool(pfad) and os.path.isdir(os.path.join(pfad, "config", "plugins")) \
            and os.path.isdir(os.path.join(pfad, "data", "plugins"))

    heim = os.environ.get("LBHOMEDIR")
    if _brauchbar(heim):
        return heim.rstrip("/") or heim
    try:
        with open("/etc/environment", "r", encoding="utf-8", errors="replace") as datei:
            for zeile in datei:
                if zeile.strip().startswith("LBHOMEDIR"):
                    wert_roh = zeile.split("=", 1)[1].strip().strip('"').strip("'")
                    if _brauchbar(wert_roh):
                        return wert_roh.rstrip("/") or wert_roh
    except OSError:
        pass
    return lb_wurzel_ermitteln()


def _anlage_oder_archiv():
    """(heim, archiv): heim ist die Wurzel, auf der gearbeitet werden darf,
    sonst ""; archiv ist die gefundene Wurzel, wenn diese Datei NICHT darin
    installiert liegt (fuer die Meldung), sonst "".

    Die Anlage gilt nur, wenn diese Datei physisch unter
    <Wurzel>/bin/plugins/heimkino liegt oder der Aufrufer Wurzel UND Ordner
    ausdruecklich nennt ($LBHOMEDIR und $LBPPLUGINDIR - so arbeiten die
    Pruefwerkzeuge mit ihrer Attrappe). Sonst ist das ein ausgepacktes Archiv
    oder eine Kopie, und hk_cmd.py/hk_service.py steigen aus
    (wurzel_oder_abbruch). Bis 1.3.13 nahm eine Kopie unterhalb einer echten
    Wurzel - mit $LBHOMEDIR allein, wie es am Geraet in /etc/environment
    steht - Konfiguration, Auftraege und PID-Datei der Anlage (Muster 3,
    Bauart Spotpreis-Tibber 0.9.19).
    """
    heim = _lbhome()
    if not heim:
        return "", ""
    eigen = os.path.realpath(os.path.dirname(os.path.abspath(__file__)))
    soll = os.path.realpath(os.path.join(heim, "bin", "plugins", ORDNER))
    lbp = os.path.basename(os.environ.get("LBPPLUGINDIR", "").rstrip("/"))
    umgebung = os.environ.get("LBHOMEDIR", "")
    ausdruecklich = (lbp not in ("", ".", "/", "bin", "html", "plugins")
                     and bool(umgebung)
                     and os.path.realpath(umgebung) == os.path.realpath(heim))
    if soll == eigen or ausdruecklich:
        return heim, ""
    return "", heim


def pfade():
    heim, archiv = _anlage_oder_archiv()
    eigen = os.path.dirname(os.path.abspath(__file__))
    # Ohne Wurzel (oder aus einem Archiv) liegt alles NEBEN dem Plugin, nie
    # an der Laufwerkswurzel und nie im Arbeitsverzeichnis. Bis 1.3.13 wurden
    # die Pfade hier mit leerem heim zusammengesetzt und lauteten
    # "config/plugins/..." - relativ zum Arbeitsverzeichnis des Aufrufers
    # (Muster 2). Die Programme, die schreiben, steigen vorher aus.
    basis = heim or os.path.join(os.path.dirname(eigen), "ohne_loxberry")
    return {
        "home": heim,
        "archiv": archiv,
        "bin": eigen,
        "config": os.path.join(basis, "config", "plugins", ORDNER, "heimkino.cfg"),
        "zweit": os.path.join(basis, "config", "plugins", ORDNER + ".backup.heimkino.cfg"),
        "auth": os.path.join(basis, "config", "plugins", ORDNER, "xbox_auth.json"),
        # Der Code aus der Microsoft-Rueckleitung wird hier abgelegt, statt
        # ihn ueber die Kommandozeile zu uebergeben - Argumente stehen in der
        # Prozessliste und sind fuer jeden lokalen Benutzer lesbar.
        "code": os.path.join(basis, "config", "plugins", ORDNER, "xbox_code.tmp"),
        "zustand": os.path.join(basis, "data", "plugins", ORDNER, "zustand.json"),
        # Auftragswarteschlange (seit 1.3.30, H6/E4): je Auftrag eine Datei - Szenen (HTTP und MQTT),
        # Einzelbefehle ueber MQTT und Nachfassen. Bis 1.3.29 EINE Datei auftrag.json, die ein neuer
        # Auftrag ueberschrieb. Der Dienst ist die einzige Stelle, die den Beamer befragen darf.
        "auftraege": os.path.join(basis, "data", "plugins", ORDNER, "auftraege"),
        # Gleichwert-Merker der Oberflaeche (hk_lib.php) - der Dienst nimmt einen Eintrag zurueck, wenn ein
        # ueber MQTT eingereihter Befehl scheitert oder verfaellt (seit 1.3.30, E5).
        "gleichwert": os.path.join(basis, "data", "plugins", ORDNER, "befehl_gleichwert.json"),
        "gleichwert_xbox": os.path.join(basis, "data", "plugins", ORDNER, "befehl_gleichwert_xbox.json"),
        # Abo-Datei des MQTT-Gateways (seit 1.3.30, Entwurf 2.4): "<praefix>/#", gepflegt vom Dienst.
        "abo": os.path.join(basis, "config", "plugins", ORDNER, "mqtt_subscriptions.cfg"),
        # Betriebszaehler. Neustartfest, deshalb unter data/ und nicht
        # unter log/ - log/plugins ist eine Ramdisk.
        "betrieb": os.path.join(basis, "data", "plugins", ORDNER, "betrieb.json"),
        # Geraetesperre: Dienst UND Einzelbefehl nehmen sie, damit nicht zwei
        # Prozesse gleichzeitig mit dem Beamer sprechen. Siehe hk_sperre.py.
        "sperre": os.path.join(basis, "data", "plugins", ORDNER, "beamer.lock"),
        "soll": os.path.join(basis, "data", "plugins", ORDNER, "soll_laufen"),
        "logdir": os.path.join(basis, "log", "plugins", ORDNER),
        "log": os.path.join(basis, "log", "plugins", ORDNER, "heimkino.log"),
        "pid": os.path.join(basis, "data", "plugins", ORDNER, "hk_service.pid"),
        "general": os.path.join(basis, "config", "system", "general.json"),
        # Die gemerkten Themenpraefixe (seit 1.3.15, M1). NEBEN dem
        # Konfigordner, damit die Liste ein Update uebersteht (der Installer
        # raeumt config/plugins/<ordner>/ bei jedem Upgrade ab).
        "praefixe": os.path.join(basis, "config", "plugins", ORDNER + ".mqtt_praefixe"),
        # Zuletzt gesendeter Wert des Hausereignisses haus/szene/kino
        # (Verbesserungsbau 30.09.2026, Kino-1). Ebenfalls NEBEN dem
        # Konfigordner: die Deinstallation raeumt das Thema nur ab, wenn
        # sie weiss, dass es gesendet wurde.
        "hausereignis": os.path.join(basis, "config", "plugins", ORDNER + ".hausereignis"),
        "vorgaben": os.path.join(eigen, "hk_vorgaben.json"),
        "themen": os.path.join(eigen, "hk_themen.json"),
    }


P = pfade()


def wurzel_oder_abbruch(programm):
    """Fuer alles, was schreibt oder schaltet: ohne Anlage nichts tun.

    Gibt True zurueck, wenn eine Wurzel gilt. Sonst steht eine Meldung auf
    stderr, und der Aufrufer endet mit 1 - bevor er ein Protokoll, einen
    Auftrag oder eine PID-Datei anlegt.
    """
    if P["home"]:
        return True
    if P["archiv"]:
        sys.stderr.write(
            "%s: Diese Datei liegt nicht in der Installation unter %s\n"
            "(ausgepacktes Archiv oder Kopie). Damit nichts in die Anlage kommt,\n"
            "wurde nichts geschaltet und nichts geschrieben. Abhilfe: das Programm\n"
            "aus %s/bin/plugins/%s aufrufen oder LBHOMEDIR und LBPPLUGINDIR\n"
            "ausdruecklich setzen.\n" % (programm, P["archiv"], P["archiv"], ORDNER))
    else:
        sys.stderr.write(
            "%s: Es wurde kein LoxBerry-Wurzelverzeichnis gefunden. $LBHOMEDIR ist\n"
            "nicht brauchbar, und oberhalb dieser Datei traegt kein Verzeichnis\n"
            "config/plugins, data/plugins und config/system/general.json.\n"
            "Es wurde nichts geschaltet und nichts geschrieben.\n" % programm)
    return False


# --------------------------------------------------------------------------
# Protokoll
# --------------------------------------------------------------------------

def log_lage():
    """Wie steht es um die Protokolldatei? Gibt (zustand, text).

    zustand: 1 = Datei da und beschrieben, 2 = nicht beurteilbar.
    text bei 2: "fehlt", "leer" oder der Lesefehler.

    Einen Befund (0) liefert diese Funktion seit 1.3.10 NICHT mehr. Bis 1.3.9
    galt eine fehlende oder leere Datei als "der Dienst protokolliert nicht",
    samt Rat zum Neustart. Das war ein falscher Alarm. Am Geraet geeicht
    (17.09.2026, dieser Code im Sandkasten, Gegenrichtung ein blanker
    FileHandler): der WatchedFileHandler legt die Datei erst bei der NAECHSTEN
    Zeile wieder an. Zwischen dem Leeren der Ramdisk und dieser Zeile sieht
    ein richtiger Dienst von aussen genau so aus wie ein kaputter - und
    Heimkino schreibt nur bei Ereignissen, das kann Tage dauern.

    Gefragt wird aus einem EIGENEN Prozess (hk_service.py --protokoll), nicht
    vom laufenden Dienst; dieser Prozess sieht nur die Datei. Mehr als "da"
    oder "nicht beurteilbar" kann er nicht ehrlich sagen.
    """
    pfad = P["log"]
    if not os.path.isfile(pfad):
        return 2, "fehlt"
    try:
        groesse = os.path.getsize(pfad)
        alter = time.time() - os.path.getmtime(pfad)
    except OSError as fehler:
        return 2, "nicht lesbar (%s)" % fehler
    if groesse == 0:
        return 2, "leer"
    return 1, "%d Byte, zuletzt vor %d min geschrieben" % (groesse, alter / 60)


def log_kappen(pfad=None):
    """Die Protokolldatei kappen, bevor sie den Arbeitsspeicher auffrisst.

    Es wird nicht rotiert, sondern die zweite Haelfte behalten und der Rest
    verworfen - ein zweiter Dateiname waere ein zweiter Ort, an dem jemand
    suchen muss. Der Schnitt liegt auf einem Zeilenanfang.
    """
    pfad = pfad or P["log"]
    try:
        if os.path.getsize(pfad) <= LOG_HOECHSTGROESSE:
            return False
    except OSError:
        return False
    try:
        with open(pfad, "rb") as datei:
            datei.seek(-LOG_BEHALTEN, os.SEEK_END)
            rest = datei.read()
        schnitt = rest.find(b"\n")
        if 0 <= schnitt < len(rest) - 1:
            rest = rest[schnitt + 1:]
        vorlaeufig = "%s.%d.kappen" % (pfad, os.getpid())
        with open(vorlaeufig, "wb") as datei:
            datei.write(b"# ... aeltere Zeilen wurden gekappt ...\n")
            datei.write(rest)
            datei.flush()
            os.fsync(datei.fileno())
        os.replace(vorlaeufig, pfad)
        return True
    except OSError:
        return False


def protokoll_einrichten(name="heimkino", stufe=logging.INFO):
    os.makedirs(P["logdir"], exist_ok=True)
    log_kappen()
    log = logging.getLogger(name)
    if log.handlers:
        return log
    log.setLevel(stufe)
    form = logging.Formatter("%(asctime)s %(levelname)-7s %(message)s",
                             "%Y-%m-%d %H:%M:%S")
    # Nur in die Datei, nicht nach stdout. Zwei Gruende:
    #   - stdout und stderr des Dienstes leitet das Startskript seit 1.3.7 in
    #     eine EIGENE Datei (heimkino_start.log), die bei jedem Start geleert
    #     wird. Protokollzeilen haben dort nichts verloren. Umgekehrt darf das
    #     Startskript nicht wieder hierher leiten: dann hielte die Schale einen
    #     zweiten Deskriptor auf diese Datei, den kein Handler nachfassen kann
    #     (bis 1.3.6 so, am Geraet gemessen);
    #   - hk_cmd.py antwortet dem Aktionsendpunkt auf stdout, und dort hat
    #     eine Protokollzeile nichts zu suchen.
    # Faellt das Schreiben aus, geht es nach stderr - sonst waere man blind.
    #
    # WatchedFileHandler, NICHT FileHandler.
    #
    # Am Geraet gemessen (06.09.2026, LoxBerry 4.0.0.15): der Dienst lief
    # sieben Stunden, schrieb seine Zustandsdatei weiter - und es gab KEIN
    # heimkino.log. Das Verzeichnis log/plugins liegt auf einer Ramdisk
    # (gemessen: /dev/zram0 on <LoxBerry-Wurzel>/log/plugins), und es war um
    # 21:13 geleert worden. Ein FileHandler oeffnet die Datei EINMAL beim
    # Start; verschwindet sie danach, schreibt der Prozess bis zum naechsten
    # Neustart in einen geloeschten Inode. Sichtbar wird davon nichts.
    #
    # Denselben Inode tauscht log_kappen() weiter unten selbst weg
    # (os.replace) - der Fehler war also auch ohne fremdes Aufraeumen
    # eingebaut.
    #
    # WatchedFileHandler sieht bei jeder Zeile nach, ob Geraetenummer und
    # Inode noch dieselben sind, und oeffnet sonst neu. Er ist genau fuer
    # diesen Fall gebaut (logrotate) und steht in der Standardbibliothek.
    # Unter Windows greift die Pruefung nicht - dort laesst sich eine offene
    # Datei ohnehin nicht umbenennen; auf dem LoxBerry (Linux) greift sie.
    try:
        datei = logging.handlers.WatchedFileHandler(P["log"], encoding="utf-8")
        datei.setFormatter(form)
        log.addHandler(datei)
    except OSError:
        notfall = logging.StreamHandler(sys.stderr)
        notfall.setFormatter(form)
        log.addHandler(notfall)
    return log


# --------------------------------------------------------------------------
# Konfiguration
#
# Die Vorgaben stehen NICHT hier, sondern in bin/hk_vorgaben.json - derselben
# Datei, die auch die Oberflaeche liest. Bis 1.2.11 gab es zwei getrennt
# gepflegte Listen; die eine kannte geheimnis_ablauf, die andere nicht.
# --------------------------------------------------------------------------

def _vorgaben_datei():
    try:
        with open(P["vorgaben"], "r", encoding="utf-8") as datei:
            inhalt = json.load(datei)
    except (OSError, ValueError):
        return None
    abschnitte = inhalt.get("abschnitte") if isinstance(inhalt, dict) else None
    if not isinstance(abschnitte, list):
        return None
    ergebnis = {}
    for abschnitt in abschnitte:
        if not isinstance(abschnitt, dict):
            continue
        name = str(abschnitt.get("name", "")).strip()
        if not name:
            continue
        werte = {}
        for schluessel in abschnitt.get("schluessel", []):
            if isinstance(schluessel, dict) and schluessel.get("name"):
                werte[str(schluessel["name"])] = str(schluessel.get("vorgabe", ""))
        ergebnis[name] = werte
    return ergebnis or None


def vorgaben():
    """Vorgabewerte, aus der gemeinsamen Datei gelesen.

    Faellt die Datei aus, gibt es keinen Rueckfall auf eine zweite Liste im
    Quelltext - genau die waere die zweite Wahrheit, die hier abgeschafft
    wurde. Stattdessen ein leeres Ergebnis; der Aufrufer merkt es und meldet
    es, statt still mit erfundenen Vorgaben weiterzulaufen.
    """
    zwischen = getattr(vorgaben, "_zwischen", None)
    if zwischen is None:
        zwischen = _vorgaben_datei() or {}
        vorgaben._zwischen = zwischen
    return dict((a, dict(w)) for a, w in zwischen.items())


def themen():
    """MQTT-Themen aus der gemeinsamen Datei. Liste von Woerterbuechern."""
    zwischen = getattr(themen, "_zwischen", None)
    if zwischen is None:
        try:
            with open(P["themen"], "r", encoding="utf-8") as datei:
                inhalt = json.load(datei)
            zwischen = [t for t in inhalt.get("themen", []) if isinstance(t, dict)]
        except (OSError, ValueError):
            zwischen = []
        themen._zwischen = zwischen
    return list(zwischen)


def retain_themen():
    """Die Themen, die retained hinausgehen - aus der Spalte "retain" der
    Themenliste. Ein Thema ohne Eintrag gehoert NICHT dazu: was niemand
    beschrieben hat, soll nicht auf Dauer im Broker stehen (Regeln/07)."""
    return frozenset(str(t.get("thema")) for t in themen() if t.get("retain") is True)


def config_lesen(log=None):
    """Konfiguration lesen. Gibt (cfg, lage) zurueck.

    lage: "ok" | "fehlt" | "kaputt" | "keine_vorgaben"

    Bis 1.2.11 wurde ein Lesefehler mit "pass" verschluckt. Eine kaputte
    Datei - ein doppelter Schluessel genuegt - liess den Dienst mit
    aktiv=0 weiterlaufen und melden, beide Geraete seien abgeschaltet.
    Ohne eine Zeile im Protokoll.
    """
    vg = vorgaben()
    cfg = configparser.ConfigParser()
    cfg.optionxform = str
    for abschnitt, werte in vg.items():
        cfg[abschnitt] = dict(werte)
    if not vg:
        if log:
            log.error("bin/hk_vorgaben.json fehlt oder ist unlesbar (%s). "
                      "Ohne Vorgaben kann der Dienst nicht beurteilen, was "
                      "eingestellt ist - Plugin neu installieren.", P["vorgaben"])
        return cfg, "keine_vorgaben"
    if not os.path.isfile(P["config"]):
        if log:
            log.warning("Konfiguration %s fehlt - es gelten die Vorgaben.",
                        P["config"])
        return cfg, "fehlt"
    try:
        cfg.read(P["config"], encoding="utf-8")
    except (OSError, configparser.Error) as fehler:
        if log:
            log.error("Konfiguration %s ist unlesbar (%s). Es gelten die "
                      "Vorgaben - beide Geraete gelten damit als abgeschaltet, "
                      "obwohl sie es vielleicht nicht sind.",
                      P["config"], fehler)
        return cfg, "kaputt"
    # Fehlende Abschnitte nachziehen, damit kein Zugriff scheitert.
    for abschnitt, werte in vg.items():
        if not cfg.has_section(abschnitt):
            cfg.add_section(abschnitt)
        for schluessel, vorgabe in werte.items():
            if not cfg.has_option(abschnitt, schluessel):
                cfg.set(abschnitt, schluessel, vorgabe)
    if _abgebrochen(_text(P["config"]), _text(P["zweit"])):
        if log:
            log.error("Konfiguration %s ist beschaedigt. Die Oberflaeche einmal "
                      "oeffnen, dann kommt sie aus der Zweitschrift zurueck.", P["config"])
        return cfg, "kaputt"
    return cfg, "ok"


def _text(pfad):
    try:
        with open(pfad, "r", encoding="utf-8", errors="replace", newline="") as datei:
            return datei.read()
    except OSError:
        return ""


def _felder(text):
    """Zahl der ausgefuellten Anwenderfelder, wie hk_cfg_felder_zahl() in hk_lib.php."""
    return sum(1 for f in ("keycode", "ip", "mac", "geraete_id")
               if re.search(r"^[ \t]*%s[ \t]*=[ \t]*\S" % f, text, re.M))


def _abgebrochen(ist, soll):
    """Nullbytes oder nur ein Anfangsstueck der heilen Zweitschrift, wie hk_cfg_abgebrochen() in hk_lib.php."""
    if "\0" in soll or _felder(soll) == 0:
        return False
    if "\0" in ist:
        return True
    ist, soll = ist.rstrip(), soll.rstrip()
    return ist not in ("", soll) and soll.startswith(ist)


def config_fremde():
    """Schluessel der Datei, die die Vorgaben nicht kennen (seit 1.3.15, C9).

    Regeln/05: "fremd -> NENNEN, stehen lassen". Liste "abschnitt.schluessel".
    """
    gelesen = configparser.ConfigParser(interpolation=None)
    gelesen.optionxform = str
    try:
        gelesen.read(P["config"], encoding="utf-8")
    except (OSError, configparser.Error):
        return []
    vg = vorgaben()
    fremd = []
    for abschnitt in gelesen.sections():
        for schluessel in gelesen.options(abschnitt):
            if schluessel not in vg.get(abschnitt, {}):
                fremd.append("%s.%s" % (abschnitt, schluessel))
    return fremd


def config_fehlende():
    """Welche Schluessel fehlen in der Datei? Liste "abschnitt.schluessel"."""
    gelesen = configparser.ConfigParser()
    gelesen.optionxform = str
    try:
        gelesen.read(P["config"], encoding="utf-8")
    except (OSError, configparser.Error):
        return []
    fehlen = []
    for abschnitt, werte in vorgaben().items():
        for schluessel in werte:
            if not gelesen.has_option(abschnitt, schluessel):
                fehlen.append("%s.%s" % (abschnitt, schluessel))
    return fehlen


def config_schreiben(cfg, log=None):
    """Konfiguration unteilbar schreiben, Rechte 0600 VOR dem Inhalt.

    os.open mit dem Rechtemuster legt die Datei gleich geschuetzt an. Ein
    chmod NACH dem Schreiben laesst sie fuer die Dauer des Schreibens mit
    den Vorgaben der umask dastehen - in dieser Datei steht der Keycode des
    Beamers und das Aktionstoken.

    Seit 1.3.15 (C9): 0600 statt 0640 (Regeln/05, "Wer das Aktionstoken in
    der Konfiguration fuehrt, fuehrt eine 0600-Datei"), und fremde Schluessel
    werden mitgeschrieben. Bis 1.3.14 verschwand ein fremder Schluessel beim
    ersten Ergaenzen, und die Datei lag danach mit 640 da (in WSL gemessen,
    Befund code 10). Ein Wert mit Zeilenumbruch wird nicht geschrieben - er
    erzeugte eine zweite Zeile oder einen Abschnitt.
    """
    ziel = P["config"]
    os.makedirs(os.path.dirname(ziel), exist_ok=True)
    text = ("; Heimkino\n"
            "; Wird von der Plugin-Oberflaeche und vom Dienst geschrieben.\n"
            "; ACHTUNG: enthaelt den Keycode des Beamers - nicht veroeffentlichen.\n\n")
    vg = vorgaben()

    def zeile(k, v):
        v = "" if v is None else str(v)
        if "\n" in v or "\r" in v or "\0" in v:
            raise ValueError("Zeilenumbruch oder Nullbyte im Wert von %s" % k)
        return "%s=%s\n" % (k, v)

    try:
        for abschnitt, werte in vg.items():
            text += "[%s]\n" % abschnitt
            for schluessel in werte:
                text += zeile(schluessel, wert(cfg, abschnitt, schluessel, ""))
            if cfg.has_section(abschnitt):
                for schluessel, inhalt in cfg.items(abschnitt, raw=True):
                    if schluessel not in werte:
                        text += zeile(schluessel, inhalt)
            text += "\n"
        for abschnitt in cfg.sections():
            if abschnitt in vg:
                continue
            text += "[%s]\n" % abschnitt
            for schluessel, inhalt in cfg.items(abschnitt, raw=True):
                text += zeile(schluessel, inhalt)
            text += "\n"
    except (ValueError, configparser.Error):
        return False
    if not _ablegen(ziel, text):
        return False
    if (wert(cfg, "heimkino", "aktionstoken", "") and _felder(text) >= _felder(_text(P["zweit"]))
            and not _ablegen(P["zweit"], text) and log):
        log.warning("Die Zweitschrift %s liess sich nicht schreiben; heimkino.cfg selbst "
                    "ist gespeichert.", P["zweit"])
    return True


def _ablegen(ziel, text):
    vorlaeufig = "%s.%d.neu" % (ziel, os.getpid())
    try:
        kennung = os.open(vorlaeufig, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
        with os.fdopen(kennung, "w", encoding="utf-8") as datei:
            datei.write(text)
            datei.flush()
            os.fsync(datei.fileno())
        os.replace(vorlaeufig, ziel)
        return True
    except OSError:
        try:
            os.unlink(vorlaeufig)
        except OSError:
            pass
        return False


def config_vervollstaendigen(cfg, log=None):
    """Fehlende Schluessel EINMAL in die Datei schreiben.

    Ergaenzen beim Lesen genuegt nicht: die Datei bleibt dann lueckenhaft,
    und "fehlt" ist von "steht auf dem Vorgabewert" nicht zu unterscheiden.
    Geschrieben wird nur, wenn wirklich etwas gefehlt hat - sonst aendert
    sich die Datei bei jedem Lauf ohne Anlass.
    """
    fehlten = config_fehlende()
    if fehlten and config_schreiben(cfg, log) and log:
        log.info("Konfiguration ergaenzt: %s", ", ".join(fehlten))
    # Fremde Schluessel bleiben stehen und werden genannt (seit 1.3.15, C9).
    fremd = config_fremde()
    if fremd and log:
        log.info("Konfiguration: diese Schluessel kennt diese Fassung nicht, sie "
                 "bleiben stehen: %s", ", ".join(fremd))
    return fehlten


def wert(cfg, abschnitt, schluessel, vorgabe=""):
    try:
        return cfg.get(abschnitt, schluessel).strip()
    except (configparser.Error, AttributeError):
        return vorgabe


def zahl(cfg, abschnitt, schluessel, vorgabe, mindest=None, hoechst=None):
    try:
        n = int(float(cfg.get(abschnitt, schluessel).strip()))
    except (configparser.Error, ValueError, AttributeError):
        return vorgabe
    if mindest is not None and n < mindest:
        return vorgabe
    if hoechst is not None and n > hoechst:
        return vorgabe
    return n


def ja(cfg, abschnitt, schluessel):
    return wert(cfg, abschnitt, schluessel, "0") in ("1", "true", "yes", "on")


# --------------------------------------------------------------------------
# Zustandsdatei - die Oberflaeche liest sie, statt selbst zu messen
# --------------------------------------------------------------------------

def version():
    """Version aus der Plugindatenbank von LoxBerry.

    Bewusst nicht fest eingetragen: eine Versionsnummer im Quelltext bleibt
    beim naechsten Release stehen. Bis 1.0.2 ist genau das passiert - die
    Oberflaeche zeigte 1.0.0, obwohl 1.0.2 lief. Massgeblich ist, was LoxBerry
    bei der Installation aus plugin.cfg uebernommen hat.

    Gibt "" zurueck, wenn sich die Version nicht ermitteln laesst. Dann steht
    im Protokoll keine Nummer - besser als eine falsche.
    """
    # Ohne Wurzel gibt es keine Plugindatenbank - nicht ab "/" suchen.
    if not P["home"]:
        return ""
    datei = os.path.join(P["home"], "data", "system", "plugindatabase.json")
    try:
        with open(datei, "r", encoding="utf-8") as f:
            inhalt = json.load(f)
    except (OSError, ValueError):
        return ""
    liste = inhalt.get("plugins", inhalt) if isinstance(inhalt, dict) else inhalt
    if isinstance(liste, dict):
        liste = list(liste.values())
    if not isinstance(liste, list):
        return ""
    for eintrag in liste:
        if not isinstance(eintrag, dict):
            continue
        if eintrag.get("folder") == ORDNER or eintrag.get("PLUGINDB_FOLDER") == ORDNER:
            return str(eintrag.get("version")
                       or eintrag.get("PLUGINDB_VERSION") or "").strip()
    return ""


def zustand_schreiben(daten):
    """Zustand unteilbar schreiben.

    Der Zwischenname enthaelt die Prozessnummer. Bis 1.1.1 hiess er fest
    ".neu" - schrieben der Dienst und ein hk_cmd-Aufruf gleichzeitig, zog
    einer dem anderen die Datei unter den Fuessen weg, und os.replace lief
    auf eine halb geschriebene Datei.

    flush + fsync vor dem Umbenennen: ohne sie steht der Name nach einem
    Stromausfall schon da, der Inhalt aber noch im Puffer - die Oberflaeche
    liest dann eine leere Datei.
    """
    os.makedirs(os.path.dirname(P["zustand"]), exist_ok=True)
    vorlaeufig = "%s.%d.neu" % (P["zustand"], os.getpid())
    try:
        with open(vorlaeufig, "w", encoding="utf-8") as datei:
            json.dump(daten, datei, ensure_ascii=False, indent=1)
            datei.flush()
            os.fsync(datei.fileno())
        os.replace(vorlaeufig, P["zustand"])
        return True
    except OSError:
        try:
            os.unlink(vorlaeufig)
        except OSError:
            pass
        return False


def zustand_lesen():
    try:
        with open(P["zustand"], "r", encoding="utf-8") as datei:
            return json.load(datei)
    except (OSError, ValueError):
        return None


# --------------------------------------------------------------------------
# Kleine JSON-Ablagen: Auftraege und Betriebszaehler
#
# Beide werden mit demselben unteilbaren Schreibweg abgelegt wie die
# Zustandsdatei - Zwischenname mit Prozessnummer, fsync, dann umbenennen.
# --------------------------------------------------------------------------

def json_lesen(pfad, vorgabe=None):
    try:
        with open(pfad, "r", encoding="utf-8") as datei:
            inhalt = json.load(datei)
    except (OSError, ValueError):
        return vorgabe
    return inhalt if isinstance(inhalt, dict) else vorgabe


def json_schreiben(pfad, daten, rechte=0o640):
    os.makedirs(os.path.dirname(pfad), exist_ok=True)
    vorlaeufig = "%s.%d.neu" % (pfad, os.getpid())
    try:
        text = json.dumps(daten, ensure_ascii=False, indent=1)
    except (TypeError, ValueError):
        return False
    try:
        kennung = os.open(vorlaeufig, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, rechte)
        with os.fdopen(kennung, "w", encoding="utf-8") as datei:
            datei.write(text)
            datei.flush()
            os.fsync(datei.fileno())
        os.replace(vorlaeufig, pfad)
        return True
    except OSError:
        try:
            os.unlink(vorlaeufig)
        except OSError:
            pass
        return False


# --------------------------------------------------------------------------
# Auftragswarteschlange (Gruppe 9 / MQTT, 1.3.30; Entwurf 3.4/3.5, E4)
#
# Bis 1.3.29 lag EIN Auftrag in data/plugins/<ordner>/auftrag.json, und jeder
# neue ueberschrieb den alten: nach "kino-an" und unmittelbar "xbox-an" lag nur
# noch xbox-an, die Szene lief nie (Pruefbericht H6); und zwischen Lesen und
# Loeschen beim Nachfassen ging ein neuer kino-an verloren (H9, Race). Jetzt
# ist jede Uebergabe eine eigene Datei in data/plugins/<ordner>/auftraege/:
# <sek10><usek6>_<hex8>.json, atomar ueber ".<name>.tmp" + rename, 0640, der
# Ordner 0750. Dieselbe Form schreibt hk_auftrag_einreihen() in hk_lib.php
# (MQTT ueber die Befehlsbruecke). Der Dienst beansprucht eine Datei per
# os.replace(f, f + ".inarbeit") und arbeitet alles im HAUPTFADEN ab (F1: die
# Geraetesperre trennt Prozesse, nicht Faeden). Fremde Namen fasst er nie an.
#
# Inhalt: {"art": "befehl"|"szene"|"nachfassen", "aktion", "wert", "quelle":
# "http"|"mqtt", "gestellt": Unix-Sekunden mit Bruch, "verfall_s",
# "ziel"/"frist" (nur nachfassen), "gw" (nur mqtt: welchen Gleichwert-Merker der
# Dienst bei Fehlschlag oder Verfall zuruecknimmt)}.
# --------------------------------------------------------------------------

KENNUNG = re.compile(r"^[0-9]{16}_[0-9a-f]{8}\.json$")


def auftrag_einreihen(daten):
    """Einen Auftrag ablegen. Rueckgabe: Dateiname oder "" (nichts abgelegt)."""
    ordner = P["auftraege"]
    if not P["home"] or not os.path.isdir(os.path.dirname(ordner)):
        return ""
    try:
        os.makedirs(ordner, mode=0o750, exist_ok=True)
    except OSError:
        return ""
    jetzt = time.time()
    sek = int(jetzt)
    name = "%010d%06d_%s.json" % (sek, min(999999, int(round((jetzt - sek) * 1000000))),
                                  os.urandom(4).hex())
    inhalt = dict(daten)
    inhalt["gestellt"] = jetzt
    try:
        text = json.dumps(inhalt, ensure_ascii=False) + "\n"
    except (TypeError, ValueError):
        return ""
    vorlaeufig = os.path.join(ordner, "." + name + ".tmp")
    try:
        kennung = os.open(vorlaeufig, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o640)
        with os.fdopen(kennung, "w", encoding="utf-8") as datei:
            datei.write(text)
            datei.flush()
            os.fsync(datei.fileno())
        os.replace(vorlaeufig, os.path.join(ordner, name))
        return name
    except OSError:
        try:
            os.unlink(vorlaeufig)
        except OSError:
            pass
        return ""


def auftraege_namen(mit_inarbeit=False):
    """Die Namen der Auftraege in der Warteschlange (nur KENNUNG, sortiert)."""
    try:
        eintraege = os.listdir(P["auftraege"])
    except OSError:
        return []
    aus = []
    for name in eintraege:
        if KENNUNG.match(name):
            aus.append(name)
        elif mit_inarbeit and name.endswith(".inarbeit") and KENNUNG.match(name[:-len(".inarbeit")]):
            aus.append(name)
    return sorted(aus)


def auftrag_liegt():
    """Liegt ein Auftrag? (ein listdir je Aufruf - fuer das Wecken aus dem Warten)"""
    return bool(auftraege_namen())


def auftraege_holen(nur_art=None, beim_start=False):
    """Auftraege beanspruchen, lesen und loeschen; nach "gestellt" sortiert.

    nur_art: nur diese Art (z. B. "szene" fuer den Abbruch einer laufenden
    Szene) - die uebrigen bleiben unberuehrt liegen. beim_start: auch
    *.inarbeit eines frueheren Prozesses. Eine unlesbare Datei wird
    verworfen (mit Eintrag {"art": "unlesbar"}).
    """
    aus = []
    for name in auftraege_namen(mit_inarbeit=beim_start):
        pfad = os.path.join(P["auftraege"], name)
        inhalt = json_lesen(pfad)
        if nur_art is not None and (not isinstance(inhalt, dict) or inhalt.get("art") != nur_art):
            continue
        if name.endswith(".inarbeit"):
            beansprucht = pfad
        else:
            beansprucht = pfad + ".inarbeit"
            try:
                os.replace(pfad, beansprucht)
            except OSError:
                continue
            inhalt = json_lesen(beansprucht)
        try:
            os.unlink(beansprucht)
        except OSError:
            pass
        if not isinstance(inhalt, dict):
            inhalt = {"art": "unlesbar", "aktion": name}
        inhalt["_name"] = name
        aus.append(inhalt)
    def _zeit(a):
        try:
            return float(a.get("gestellt", 0))
        except (TypeError, ValueError):
            return 0.0
    return sorted(aus, key=_zeit)


def gleichwert_zuruecknehmen(gw):
    """Den Gleichwert-Merker eines gescheiterten oder verfallenen MQTT-Befehls
    zuruecknehmen (E5) - genau diesen Eintrag, nur wenn dort noch derselbe Wert
    steht, unter derselben Sperre wie hk_lib.php (flock, hoechstens 3 s).
    Danach geht ein Wiederholen hinaus, wie nach einem HTTP-Fehlschlag."""
    if not isinstance(gw, dict) or gw.get("datei") not in ("gleichwert", "gleichwert_xbox"):
        return False
    pfad = P[gw["datei"]]
    schluessel = str(gw.get("schluessel", ""))
    wert = str(gw.get("wert", ""))
    try:
        import fcntl
    except ImportError:
        fcntl = None
    try:
        with open(pfad, "r+", encoding="utf-8") as datei:
            if fcntl is not None:
                ende = time.monotonic() + 3.0
                while True:
                    try:
                        fcntl.flock(datei.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
                        break
                    except OSError:
                        if time.monotonic() >= ende:
                            return False
                        time.sleep(0.1)
            try:
                merker = json.loads(datei.read() or "{}")
            except ValueError:
                merker = {}
            if not isinstance(merker, dict):
                return False
            e = merker.get(schluessel)
            if not isinstance(e, dict) or str(e.get("w", "")) != wert:
                return False
            del merker[schluessel]
            datei.seek(0)
            datei.truncate(0)
            datei.write(json.dumps(merker, separators=(",", ":")))
            datei.flush()
            return True
    except OSError:
        return False


def abo_datei_pflegen(praefix, mqtt_an, log=None):
    """Die Abo-Datei des MQTT-Gateways (config/plugins/<ordner>/mqtt_subscriptions.cfg) pflegen (Gruppe 9,
    Entwurf 2.4, E8; Regeln/07 "Ein Plugin mit einstellbarem Praefix fuehrt seine mqtt_subscriptions.cfg selbst
    nach", Bauart Matter2Lox 0.9.35): Inhalt "<praefix>/#", geschrieben nur, wenn er abweicht; mit MQTT aus
    entfernt. Bis 1.3.29 musste das Abo unter Gateway V1 von Hand eingetragen werden. Nicht im Paket: eine
    statische Datei stimmte nur fuer "heimkino" (eine zweite Wahrheit). Rueckgabe: "geschrieben", "entfernt",
    "gleich" oder "fehler"."""
    ziel = P["abo"]
    if not mqtt_an:
        if os.path.isfile(ziel):
            try:
                os.unlink(ziel)
            except OSError:
                return "fehler"
            if log:
                log.info("MQTT: Abo-Datei %s entfernt (MQTT ist abgeschaltet).", ziel)
            return "entfernt"
        return "gleich"
    soll = "%s/#\n" % praefix
    try:
        with open(ziel, "r", encoding="utf-8") as datei:
            if datei.read() == soll:
                return "gleich"
    except OSError:
        pass
    vorlaeufig = "%s.%d.neu" % (ziel, os.getpid())
    try:
        os.makedirs(os.path.dirname(ziel), exist_ok=True)
        kennung = os.open(vorlaeufig, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o644)
        with os.fdopen(kennung, "w", encoding="utf-8") as datei:
            datei.write(soll)
        os.replace(vorlaeufig, ziel)
    except OSError as fehler:
        try:
            os.unlink(vorlaeufig)
        except OSError:
            pass
        if log:
            log.warning("MQTT: Abo-Datei %s liess sich nicht schreiben (%s).", ziel, fehler)
        return "fehler"
    if log:
        log.info("MQTT: Abo-Datei %s gesetzt auf %s/# (das MQTT-Gateway abonniert die Themen damit selbst).",
                 ziel, praefix)
    return "geschrieben"


def _heute():
    return time.strftime("%Y-%m-%d", time.localtime())


def betrieb_fortschreiben(laeuft, vergangen, geraet):
    """Betriebszeit fortschreiben. Gibt (stunden, minuten_heute) zurueck.

    AUSDRUECKLICH eine Schaetzung: gezaehlt wird die Zeit zwischen zwei
    Abfragen, wenn das Geraet bei der zweiten lief. Bei einem Takt von 60 s
    liegt der Fehler je Ein- und Ausschaltvorgang bei bis zu einer Minute.
    Das Geraet selbst wird nicht gefragt - es liefert diese Zahl nicht.

    Ein Sprung in der Systemzeit oder eine lange Pause wird nicht mitgezaehlt:
    was laenger als das Dreifache eines langen Takts her ist, gilt als Luecke.
    """
    daten = json_lesen(P["betrieb"], {}) or {}
    eintrag = daten.get(geraet)
    if not isinstance(eintrag, dict):
        eintrag = {"sekunden": 0.0, "tag": _heute(), "tag_sekunden": 0.0}
    if eintrag.get("tag") != _heute():
        eintrag["tag"] = _heute()
        eintrag["tag_sekunden"] = 0.0
    if laeuft and 0 < vergangen <= 3 * 3600:
        eintrag["sekunden"] = float(eintrag.get("sekunden", 0.0)) + vergangen
        eintrag["tag_sekunden"] = float(eintrag.get("tag_sekunden", 0.0)) + vergangen
    daten[geraet] = eintrag
    json_schreiben(P["betrieb"], daten)
    return (round(eintrag["sekunden"] / 3600.0, 1),
            int(eintrag["tag_sekunden"] / 60.0))


# --------------------------------------------------------------------------
# MQTT
# --------------------------------------------------------------------------

def mqtt_zugangsdaten():
    """Broker, Port, Benutzer und Passwort aus general.json holen.

    LoxBerry 2 und neuer fuehrt die Zugangsdaten des MQTT-Gateways dort. Wer
    sie im Plugin noch einmal eintragen muesste, haette zwei Wahrheiten.
    """
    try:
        with open(P["general"], "r", encoding="utf-8") as datei:
            allgemein = json.load(datei)
    except (OSError, ValueError):
        return None
    mqtt = allgemein.get("Mqtt") or allgemein.get("mqtt") or {}
    if not mqtt:
        return None
    adresse = (mqtt.get("Brokerhost") or mqtt.get("brokerhost") or "").strip()
    if not adresse:
        return None
    port = mqtt.get("Brokerport") or mqtt.get("brokerport") or 1883
    try:
        port = int(port)
    except (TypeError, ValueError):
        port = 1883
    return {
        "host": adresse,
        "port": port,
        "user": (mqtt.get("Brokeruser") or mqtt.get("brokeruser") or "").strip(),
        "pass": (mqtt.get("Brokerpass") or mqtt.get("brokerpass") or ""),
    }


def praefix_saeubern(roh):
    """Themenpraefix auf zulaessige Zeichen bringen.

    Muss zeichengleich zu dem sein, was die Oberflaeche zulaesst - sonst
    vergleicht der Dienst spaeter einen gesaeuberten mit einem rohen Wert
    und baut die MQTT-Verbindung bei jeder Konfigurationsaenderung ohne Not
    neu auf. Genau das war bis 1.2.11 der Fall: die Oberflaeche ENTFERNTE
    unerlaubte Zeichen, der Dienst ERSETZTE sie durch einen Unterstrich.

    Ein # oder + waere ein MQTT-Platzhalter und im Thema unzulaessig; der
    Broker wiese die Nachricht ab.
    """
    sauber = "".join(z if (z.isalnum() or z in "_-/") else "_"
                     for z in (roh or "").strip())
    while "//" in sauber:
        sauber = sauber.replace("//", "/")
    return sauber.strip("/") or "heimkino"


class Melder:
    """Duenne Huelle um paho-mqtt.

    Faellt still auf Nichtstun zurueck, wenn MQTT aus ist oder das Modul
    fehlt. Ein Plugin, das ohne Broker gar nicht mehr startet, waere schlimmer
    als eines, das ohne Broker nur nicht meldet.
    """

    def __init__(self, praefix, log, aktiv=True, haus=None):
        self.praefix = praefix_saeubern(praefix)
        self.log = log
        self.aktiv = aktiv
        self.client = None
        self._gemeldet = {}
        self._letzte = {}          # fuer das erneute Melden nach Wiederkehr
        self._fluechtig = set()    # Themen, deren letzter Wert ein Platzhalter war
        # Hausereignisse (Kino-1): volle Themen AUSSERHALB des Praefixes,
        # retained. Vor dem Verbinden gesetzt, damit schon das erste
        # Verbinden sie wiederholt.
        self._haus = dict(haus or {})
        if aktiv:
            self._verbinden()

    def _verbinden(self):
        zugang = mqtt_zugangsdaten()
        if not zugang:
            self.log.warning("Kein MQTT-Broker in general.json gefunden - "
                             "melde nichts. Ist das MQTT-Gateway eingerichtet?")
            self.aktiv = False
            return
        try:
            import paho.mqtt.client as mqtt
        except ImportError:
            self.log.warning("python3-paho-mqtt fehlt - melde nichts.")
            self.aktiv = False
            return
        try:
            # Die Fassung wird abgetastet, nicht angenommen: paho-mqtt 2.x schreibt
            # bei VERSION1 eine DeprecationWarning in JEDES Protokoll (am Geraet an
            # 2.1.0 gemessen, 06.09.2026), paho 1.x kennt die Aufzaehlung gar nicht.
            try:
                self.client = mqtt.Client(
                    mqtt.CallbackAPIVersion.VERSION2,
                    client_id="loxberry-heimkino")
            except (AttributeError, TypeError):
                try:
                    self.client = mqtt.Client(
                        mqtt.CallbackAPIVersion.VERSION1,
                        client_id="loxberry-heimkino")
                except (AttributeError, TypeError):
                    # paho 1.x kennt CallbackAPIVersion nicht.
                    self.client = mqtt.Client(client_id="loxberry-heimkino")
            if zugang["user"]:
                self.client.username_pw_set(zugang["user"], zugang["pass"])
            # Letzter Wille. Bis 1.2.11 wurde service/online nur beim
            # GEORDNETEN Ende auf 0 gesetzt. Bei SIGKILL, Speichermangel oder
            # Stromausfall blieb die zurueckbehaltene 1 dauerhaft stehen - in
            # Loxone sah ein toter Dienst aus wie ein laufender, und
            # virtuelle Eingaenge behalten ihren letzten Wert. Der Broker
            # setzt sie jetzt selbst, sobald die Verbindung wegbricht.
            self.client.will_set("%s/service/online" % self.praefix, "0",
                                 qos=0, retain=True)
            self.client.on_connect = self._bei_verbindung
            self.client.reconnect_delay_set(min_delay=1, max_delay=60)
            # connect_async statt connect, und loop_start IMMER.
            #
            # Bis 1.1.1 wurde blockierend verbunden; scheiterte das, wurde
            # aktiv auf False gesetzt - und zwar dauerhaft. Genau dieser Fall
            # ist der wahrscheinlichste ueberhaupt: der Dienst startet beim
            # Systemstart, und der MQTT-Broker ist dann oft noch nicht so
            # weit. Das Plugin meldete danach bis zum naechsten Neustart
            # nichts mehr, ohne dass irgendwo etwas dazu stand.
            #
            # Mit connect_async kuemmert sich die Netzschleife von paho um
            # den Verbindungsaufbau UND um jedes spaetere Wiederverbinden.
            self.client.connect_async(zugang["host"], zugang["port"], 30)
            self.client.loop_start()
            self.log.info("MQTT: Verbindung zu %s:%s wird aufgebaut.",
                          zugang["host"], zugang["port"])
        except (OSError, ValueError) as fehler:
            self.log.warning("MQTT nicht einzurichten: %s", fehler)
            self.client = None
            self.aktiv = False

    def _bei_verbindung(self, client, benutzerdaten, kennzeichen, ergebnis, *rest):
        # noqa: ARG002
        if ergebnis != 0:
            self.log.warning("MQTT abgewiesen (Code %s) - Benutzer und Passwort "
                             "im MQTT-Gateway pruefen.", ergebnis)
            return
        self.log.info("MQTT verbunden.")
        # ALLES noch einmal senden.
        #
        # Beim Neustart des Brokers sind die zurueckbehaltenen Werte weg. Wer
        # sich darauf verlaesst, dass sie schon einmal gesendet wurden,
        # bekommt sie nie wieder - bis sich der Wert von sich aus aendert.
        # Bei "beamer/an" kann das Tage dauern.
        #
        # BERICHTIGT 1.3.15 (M6): bis 1.3.14 gingen hier bei JEDER Verbindung
        # 13 leere Nutzlasten mit retain hinaus, um Altwerte der Themen ohne
        # retain abzuraeumen. Das Gateway reicht eine leere Nachricht als
        # leeren Wert an den Miniserver weiter; nach vier davon folgte kein
        # Wert (letzte_aktion, szene/schritt, szene/ergebnis) - Loxone wurde
        # bei jedem Start geleert (gemessen, Befund mqtt 6). Abgeraeumt wird
        # jetzt nur, was WIRKLICH behalten im Broker liegt, mit Nachlesen,
        # einmal je Prozess: hk_service.altwerte_abraeumen() ueber
        # broker_leeren() (Bauart Gardena 1.2.10).
        behalten = retain_themen()
        # Ein Platzhalter aus eigenem Fehlschlag (sende(..., behalten=False),
        # vermerkt in _fluechtig) darf auch beim Wiederholen den behaltenen
        # Geraetestand nicht ueberschreiben (seit 1.3.14, Fall W3).
        for thema, inhalt in list(self._letzte.items()):
            try:
                client.publish("%s/%s" % (self.praefix, thema), inhalt,
                               qos=0, retain=(thema in behalten and thema not in self._fluechtig))
            except (OSError, ValueError):
                pass
        # Das Hausereignis ist ein Zustand: nach einem Neustart des Brokers
        # waere es sonst bis zur naechsten Szene weg (Kino-1).
        for thema, inhalt in list(self._haus.items()):
            try:
                client.publish(thema, inhalt, qos=0, retain=True)
            except (OSError, ValueError):
                pass

    def sende(self, thema, inhalt, behalten=None):
        if not self.aktiv or self.client is None:
            return
        if isinstance(inhalt, bool):
            inhalt = "1" if inhalt else "0"
        inhalt = "" if inhalt is None else str(inhalt)
        # Eine LEERE Nutzlast mit retain LOESCHT den zurueckbehaltenen Wert.
        #
        # Das steht so in der MQTT-Festlegung (3.1.1, Abschnitt 3.3.1.3): der
        # Broker verwirft bei einer Nachricht ohne Inhalt die zuvor
        # zurueckbehaltene. Bis 1.1.1 traf das mehrere Themen regelmaessig -
        # "beamer/app" ist leer, solange keine App laeuft, "last_error" fast
        # immer, "xbox/geheimnis_tage" wenn kein Ablaufdatum eingetragen ist.
        # Wer sich spaeter mit dem Broker verband, sah fuer diese Themen
        # ueberhaupt nichts, statt eines leeren Wertes.
        #
        # Deshalb ein Bindestrich statt nichts. Loxone liest ihn bei einem
        # Analogeingang als 0 und zeigt ihn bei einem Texteingang an - beides
        # ist besser als ein Thema, das es scheinbar gar nicht gibt.
        if inhalt == "":
            inhalt = "-"
        # Umbrueche raus: bei paho waeren sie zwar zulaessig, aber die Werte
        # gehen weiter an Loxone, und dort wird zeilenweise ausgewertet.
        inhalt = inhalt.replace("\r\n", " ").replace("\r", " ").replace("\n", " ")
        self._letzte[thema] = inhalt
        # Retain je Thema aus der Themenliste (seit 1.3.11; bis dahin
        # pauschal). Der Inhalt ist hier nie leer - der Bindestrich oben -,
        # eine leere Nutzlast geht also auch retained nicht hinaus.
        #
        # behalten=False (seit 1.3.14) stuft EINEN Wert auf fluechtig herab:
        # ein Platzhalter, den der Dienst aus eigenem Fehlschlag setzt
        # (beamer/status "unbekannt", an 0, lautstaerke -1 ...), geht an die
        # Abonnenten wie bisher, ueberschreibt aber den letzten Geraetestand
        # im Broker nicht (Muster 12 der Nachlese, Bauart KODI-NG 1.2.10).
        # Hochstufen kann der Aufrufer nichts: was die Tabelle nicht
        # retained nennt, bleibt fluechtig.
        # Seit 1.3.15 (Entscheidung 8) setzt der Dienst keine solchen
        # Platzhalter mehr: im Ausfall gehen die Zustaende gar nicht hinaus
        # (hk_service.ausfall_themen), nur <geraet>/erreichbar geht auf 0.
        # Der Schalter behalten=False bleibt, wird vom Dienst aber nicht
        # mehr gerufen.
        mit_retain = (thema in retain_themen()) and behalten is not False
        if behalten is False:
            self._fluechtig.add(thema)
        else:
            self._fluechtig.discard(thema)
        try:
            auskunft = self.client.publish("%s/%s" % (self.praefix, thema),
                                           inhalt, qos=0,
                                           retain=mit_retain)
        except (OSError, ValueError) as fehler:
            self.log.debug("MQTT-Versand fehlgeschlagen: %s", fehler)
            return
        # publish() wirft bei getrennter Verbindung KEINE Ausnahme, sondern
        # liefert rc = MQTT_ERR_NO_CONN; bei QoS 0 ist die Nachricht damit
        # verworfen. Bis 1.2.11 stand deshalb nie etwas im Protokoll, wenn
        # nichts ankam - wer nachsah, warum, fand keine Spur. Die Meldung
        # laeuft ueber die Bremse, sonst schreibt sie jeden Takt.
        rc = getattr(auskunft, "rc", 0)
        if rc:
            einmal_melden(self._gemeldet, "mqtt_kein_versand",
                          "MQTT: Nachrichten werden verworfen (Code %s) - "
                          "die Verbindung zum Broker steht nicht." % rc,
                          self.log, "warning")

    def sende_haus(self, thema, inhalt):
        """Ein Hausereignis senden (Kino-1): volles Thema ohne Praefix,
        retained, nie leer. Rueckgabe: True, wenn paho es angenommen hat."""
        inhalt = str(inhalt)
        if not self.aktiv or self.client is None or inhalt == "":
            return False
        self._haus[thema] = inhalt
        try:
            auskunft = self.client.publish(thema, inhalt, qos=0, retain=True)
        except (OSError, ValueError) as fehler:
            self.log.debug("MQTT-Versand %s fehlgeschlagen: %s", thema, fehler)
            return False
        return not getattr(auskunft, "rc", 0)

    def haus_werte(self):
        return dict(self._haus)

    def haus_vergessen(self):
        self._haus.clear()

    def sende_viele(self, paare, fluechtig=()):
        """fluechtig: Themen, deren Wert in DIESEM Durchgang ein Platzhalter
        ist - sie gehen ohne Retain hinaus (siehe sende)."""
        for thema, inhalt in paare.items():
            self.sende(thema, inhalt, False if thema in fluechtig else None)

    def schliessen(self):
        if self.client is not None:
            try:
                self.client.loop_stop()
                self.client.disconnect()
            except (OSError, ValueError):
                pass


# --------------------------------------------------------------------------
# Behaltene Themen am Broker loeschen - UND NACHLESEN (seit 1.3.14)
#
# Zwei Aufrufer: uninstall/uninstall ("hk_service.py --mqtt-leeren") und der
# Dienst beim Wechsel des Themenpraefixes (das alte Praefix). Entschieden am
# 18.09.2026 (Regeln/07, Abschnitt 3): der Letzte Wille service/online darf
# retained sein, wenn die Deinstallation das Thema abraeumt - sonst bliebe
# die 0 eines entfernten Plugins fuer immer stehen. Bis 1.3.13 enthielt
# uninstall keinen MQTT-Aufruf, und ein Praefixwechsel liess das alte Praefix
# samt service/online=1 stehen (ein sauberes Trennen loest keinen Letzten
# Willen aus).
#
# Geloescht wird nur, was WIRKLICH behalten im Broker liegt und dieser Linie
# gehoert (Name aus bin/hk_themen.json) - ein fremdes Thema unter demselben
# Praefix bleibt stehen. Danach wird NACHGELESEN: ein neues Abonnement
# bekommt alles, was noch behalten ist. Beide Abonnements gelten erst mit
# ihrem SUBACK; 0x80 heisst "nicht zu fragen", ebenso ein CONNACK ungleich 0
# - nie "nichts belegt" (Muster 11). Bauart: APC-UPS 1.2.13
# mqtt_behaltene_leeren(), Ultraschall 1.2.8 broker_leeren().
#
# Rueckgabe {"rc", "geleert", "rest", "grund"}: rc 0 = nichts (mehr)
# behalten, 1 = nach dem Loeschen stand noch etwas, 2 = nicht zu fragen.
# --------------------------------------------------------------------------

CONNACK_TEXT = {
    1: "Protokollfassung nicht angenommen",
    2: "Kennung abgelehnt",
    3: "Broker nicht verfuegbar",
    4: "Benutzer oder Kennwort falsch",
    5: "nicht berechtigt",
}


def broker_leeren(praefix, namen, warten=2.0):
    erg = {"rc": 2, "geleert": [], "rest": [], "grund": ""}
    praefix = str(praefix or "").strip("/")
    if not praefix or "#" in praefix or "+" in praefix:
        erg["grund"] = "das Themenpraefix '%s' taugt nicht fuer ein Abonnement" % praefix
        return erg
    soll = set("%s/%s" % (praefix, n) for n in namen if n)
    if not soll:
        erg["rc"] = 0
        return erg
    try:
        import paho.mqtt.client as mqtt
    except ImportError:
        erg["grund"] = "das Paket paho-mqtt fehlt"
        return erg
    import threading
    zugang = mqtt_zugangsdaten()
    if not zugang:
        erg["grund"] = "kein MQTT-Broker in general.json"
        return erg
    wo = "%s:%s" % (zugang["host"], zugang["port"])
    gesehen = set()
    angemeldet = threading.Event()
    code = {"wert": None}
    subacks = {}

    def bei_verbindung(_k, _d, _f, *rest):
        # paho 1.x und VERSION1: rc als Zahl; VERSION2: ReasonCode mit .value
        try:
            code["wert"] = int(getattr(rest[0], "value", rest[0]) or 0) if rest else 0
        except (TypeError, ValueError):
            code["wert"] = 0
        angemeldet.set()

    def bei_nachricht(_k, _d, n):
        # Nur BEHALTENES mit Inhalt: ein live gesendeter Wert ist keine
        # Altlast, und ein leeres Thema ist schon geloescht.
        if n.retain and n.payload and n.topic in soll:
            gesehen.add(n.topic)

    def bei_abo(_k, _d, mid, codes, *_rest):
        werte = []
        try:
            for c in (codes or ()):
                werte.append(int(getattr(c, "value", c)))
        except (TypeError, ValueError):
            werte = [0x80]
        subacks[mid] = werte or [0x80]

    def abonnieren():
        """praefix/# abonnieren und den SUBACK abwarten. "" = bestaetigt."""
        auskunft = k.subscribe(praefix + "/#")
        try:
            rc_sub, mid = int(auskunft[0]), auskunft[1]
        except (TypeError, ValueError, IndexError):
            return "das Abonnement liess sich nicht absenden (%r)" % (auskunft,)
        if rc_sub != 0:
            return "das Abonnement liess sich nicht absenden (rc %d)" % rc_sub
        ende = time.time() + 10
        while mid not in subacks and time.time() < ende:
            time.sleep(0.05)
        if mid not in subacks:
            return "der Broker %s hat das Abonnement nicht bestaetigt (kein SUBACK)" % wo
        schlecht = [w for w in subacks[mid] if w >= 0x80]
        if schlecht:
            return ("der Broker %s verweigert das Lesen von '%s/#' (SUBACK 0x%02X)"
                    % (wo, praefix, schlecht[0]))
        return ""

    name = "loxberry-heimkino-leeren-%d" % os.getpid()
    k = None
    for art in ("VERSION2", "VERSION1"):
        api = getattr(getattr(mqtt, "CallbackAPIVersion", None), art, None)
        if api is None:
            continue
        try:
            k = mqtt.Client(api, client_id=name)
            break
        except (AttributeError, TypeError, ValueError):
            k = None
    if k is None:
        k = mqtt.Client(client_id=name)     # paho-mqtt 1.x
    k.on_connect = bei_verbindung
    k.on_message = bei_nachricht
    k.on_subscribe = bei_abo
    if zugang["user"]:
        k.username_pw_set(zugang["user"], zugang["pass"] or None)
    try:
        k.connect(zugang["host"], zugang["port"], 30)
    except Exception as fehler:  # noqa: BLE001
        erg["grund"] = "der Broker %s ist nicht erreichbar (%s: %s)" % (
            wo, type(fehler).__name__, fehler)
        return erg
    k.loop_start()
    try:
        if not angemeldet.wait(10):
            erg["grund"] = "der Broker %s hat auf die Verbindung nicht geantwortet" % wo
            return erg
        if code["wert"]:
            erg["grund"] = "der Broker %s hat die Anmeldung abgewiesen (CONNACK %d: %s)" % (
                wo, code["wert"], CONNACK_TEXT.get(code["wert"], "unbekannter Grund"))
            return erg
        grund = abonnieren()
        if grund:
            erg["grund"] = grund
            return erg
        time.sleep(warten)
        k.unsubscribe(praefix + "/#")
        zu_leeren = sorted(gesehen)
        for thema in zu_leeren:
            info = k.publish(thema, b"", qos=1, retain=True)
            try:
                info.wait_for_publish(5)
            except TypeError:           # paho 1.x vor 1.6 kennt kein timeout
                info.wait_for_publish()
        erg["geleert"] = zu_leeren
        # NACHLESEN: ein neues Abonnement bekommt alles, was noch behalten ist.
        gesehen.clear()
        grund = abonnieren()
        if grund:
            erg["grund"] = "Nachlesen nicht moeglich - " + grund
            return erg
        time.sleep(warten)
        erg["rest"] = sorted(gesehen)
        erg["rc"] = 1 if erg["rest"] else 0
    except Exception as fehler:  # noqa: BLE001
        erg["rc"] = 2
        erg["grund"] = "das Loeschen am Broker %s scheiterte (%s: %s)" % (
            wo, type(fehler).__name__, fehler)
    finally:
        # ERST abmelden, DANN den Netzstrang anhalten.
        try:
            k.disconnect()
        except Exception:  # noqa: BLE001
            pass
        k.loop_stop()
    return erg


# --------------------------------------------------------------------------
# Gemerkte Themenpraefixe (seit 1.3.15, M1)
#
# Bis 1.3.14 raeumte nur der LAUFENDE Dienst das alte Praefix ab, wenn er die
# Aenderung selbst bemerkte. Die Oberflaeche schreibt aber die Konfiguration
# und startet den Dienst neu - der beendete Dienst liest nichts mehr, und der
# neue kannte das alte Praefix nicht: 14 behaltene Themen blieben fuer immer
# stehen, auch die Deinstallation erreichte sie nicht (gemessen, Befund
# mqtt 1). Jetzt merkt sich der Dienst jedes Praefix, unter dem er gesendet
# hat, in einer Datei NEBEN dem Konfigordner; beim Start raeumt er jedes
# andere ab (mit Nachlesen) und vergisst es erst nach Erfolg. Die
# Deinstallation (--mqtt-leeren) raeumt alle gemerkten ab.
# --------------------------------------------------------------------------

def praefixe_lesen():
    """Die gemerkten Praefixe, in der Reihenfolge der Datei, ohne Dubletten."""
    try:
        with open(P["praefixe"], "r", encoding="utf-8") as datei:
            zeilen = [z.strip() for z in datei.read().splitlines()]
    except OSError:
        return []
    aus = []
    for z in zeilen:
        if z and not z.startswith("#") and z not in aus:
            aus.append(z)
    return aus


def praefixe_schreiben(liste):
    """Die Liste unteilbar schreiben; eine leere Liste entfernt die Datei."""
    ziel = P["praefixe"]
    if not liste:
        try:
            os.unlink(ziel)
        except OSError:
            pass
        return True
    text = ("# Heimkino: Themenpraefixe, unter denen der Dienst gesendet hat.\n"
            "# Ein Praefix, das nicht mehr gilt, raeumt der Dienst beim Start ab.\n"
            + "".join("%s\n" % p for p in liste))
    os.makedirs(os.path.dirname(ziel), exist_ok=True)
    vorlaeufig = "%s.%d.neu" % (ziel, os.getpid())
    try:
        kennung = os.open(vorlaeufig, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o640)
        with os.fdopen(kennung, "w", encoding="utf-8") as datei:
            datei.write(text)
            datei.flush()
            os.fsync(datei.fileno())
        os.replace(vorlaeufig, ziel)
        return True
    except OSError:
        try:
            os.unlink(vorlaeufig)
        except OSError:
            pass
        return False


def praefix_merken(praefix):
    liste = praefixe_lesen()
    if praefix and praefix not in liste:
        liste.append(praefix)
        return praefixe_schreiben(liste)
    return True


def praefix_vergessen(praefix):
    liste = [p for p in praefixe_lesen() if p != praefix]
    return praefixe_schreiben(liste)


# --------------------------------------------------------------------------
# Hausereignis Kino-Szene (Verbesserungsbau 30.09.2026, Kino-1)
#
# Hausvereinbarung: haus/szene/kino = 1 beim Start von kino-an, 0 beim Start
# von kino-aus, retained. Ab Werk aus (szene.hausereignis). Der Merker haelt
# den zuletzt gesendeten Wert; liegt er, wurde das Thema gesendet und wird
# beim Abschalten und bei der Deinstallation abgeraeumt (mit Nachlesen).
# --------------------------------------------------------------------------

HAUS_KINO = "haus/szene/kino"


def hausereignis_gemerkt():
    """None = nie gesendet (kein Merker). Sonst "0"/"1" oder "" (Merker
    unlesbar - dann wurde gesendet, der Wert ist unbekannt)."""
    try:
        with open(P["hausereignis"], "r", encoding="utf-8") as datei:
            zeilen = [z.strip() for z in datei.read().splitlines()]
    except OSError:
        return None if not os.path.lexists(P["hausereignis"]) else ""
    for z in zeilen:
        if z in ("0", "1"):
            return z
    return ""


def hausereignis_merken(wert):
    ziel = P["hausereignis"]
    text = ("# Heimkino: zuletzt gesendeter Wert von %s (retained).\n"
            "# Solange diese Datei liegt, raeumen das Abschalten der Einstellung\n"
            "# und die Deinstallation das Thema am Broker ab.\n%s\n" % (HAUS_KINO, wert))
    os.makedirs(os.path.dirname(ziel), exist_ok=True)
    vorlaeufig = "%s.%d.neu" % (ziel, os.getpid())
    try:
        kennung = os.open(vorlaeufig, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o640)
        with os.fdopen(kennung, "w", encoding="utf-8") as datei:
            datei.write(text)
            datei.flush()
            os.fsync(datei.fileno())
        os.replace(vorlaeufig, ziel)
        return True
    except OSError:
        try:
            os.unlink(vorlaeufig)
        except OSError:
            pass
        return False


def hausereignis_vergessen():
    try:
        os.unlink(P["hausereignis"])
    except OSError:
        pass
    return not os.path.lexists(P["hausereignis"])


def hausereignis_leeren():
    """haus/szene/kino am Broker loeschen und nachlesen (broker_leeren).
    Den Merker nur bei Erfolg vergessen. Rueckgabe wie broker_leeren."""
    vorn, _, name = HAUS_KINO.rpartition("/")
    erg = broker_leeren(vorn, [name])
    if erg["rc"] == 0:
        hausereignis_vergessen()
    return erg


# --------------------------------------------------------------------------
# Hilfen
# --------------------------------------------------------------------------

def einmal_melden(speicher, schluessel, text, log, stufe="error", wieder_nach=3600):
    """Gleiche Meldung nicht in jedem Takt wiederholen.

    Ohne diese Bremse laeuft die Logdatei bei einem dauerhaft nicht
    erreichbaren Geraet in einer Nacht auf Hunderte gleicher Zeilen zu.
    """
    jetzt = time.time()
    alt = speicher.get(schluessel)
    if alt and alt[0] == text and (jetzt - alt[1]) < wieder_nach:
        return False
    speicher[schluessel] = (text, jetzt)
    getattr(log, stufe)("%s", text)
    return True


# Warum eine Verbindung nicht zustande kam. Diese Woerter gehen als
# beamer/grund an Loxone und stehen so in bin/hk_themen.json.
GRUND_TEXT = {
    "ok": "Das Geraet antwortet.",
    "aus": "Das Geraet ist in den Einstellungen abgeschaltet.",
    "keine_adresse": "Es ist keine Adresse des Beamers eingetragen.",
    "abgewiesen": "Das Geraet ist im Netz erreichbar, aber auf diesem Port "
                  "hoert nichts. Haeufigster Grund und voellig harmlos: der "
                  "Beamer ist aus - die IP-Steuerung laeuft nur im "
                  "eingeschalteten Zustand. Ist er an, steht die "
                  "Netzwerk-IP-Steuerung am Geraet auf aus.",
    "kein_weg": "Kein Weg zu dieser Adresse. Stimmt die IP noch? Ohne feste "
                "Adresse in der Fritz!Box wandert sie irgendwann.",
    "zeitueberschreitung": "Niemand antwortet innerhalb der Zeitgrenze. Das "
                          "Geraet ist vom Netz, oder eine Firewall verwirft "
                          "die Pakete stillschweigend.",
    "name_unbekannt": "Der Rechnername laesst sich nicht aufloesen. Steht dort "
                      "ein Name statt einer IP-Adresse?",
    "besetzt": "Ein anderer Vorgang sprach gerade mit dem Geraet. Der "
               "Durchgang wurde uebersprungen - das ist kein Ausfall, und "
               "die zuletzt gemeldeten Werte bleiben stehen.",
    "fehler": "Die Verbindung kam aus einem anderen Grund nicht zustande.",
}


def erreichbarkeit(host, port, zeitgrenze=2.0, sperre=None, warten=10.0):
    """Antwortet an host:port etwas - und wenn nicht, WARUM nicht?

    Gibt (erreichbar, grund, text) zurueck.

    Bis 1.2.11 gab es hier nur True/False. Damit landeten eine falsche IP,
    ein unaufloesbarer Name, eine schweigende Firewall und "das Geraet ist
    aus" auf demselben Wert - und der Dienst meldete daraufhin
    beamer/status = aus, beamer/an = 0 und einen LEEREN last_error. In
    Loxone sah ein Defekt damit genau aus wie der Normalzustand. Das ist
    die stille Falschaussage, die der Hausstandard als schwerste
    Fehlerklasse fuehrt.

    Die Unterscheidung selbst gab es sogar schon - in
    lg_beamer._verbindungsfehler(). Sie wurde nur nie erreicht, weil dieser
    Vorabtest sie abschnitt.
    """
    if not host:
        return False, "keine_adresse", GRUND_TEXT["keine_adresse"]
    # Auch dieser Griff geht an denselben Port und muss deshalb dieselbe
    # Sperre nehmen. Sie ist im selben Prozess wiedereintrittsfaehig, der
    # Dienst darf sie also schon halten.
    from hk_sperre import Sperre, SperreBesetzt
    try:
        with Sperre(sperre, warten=warten), \
                socket.create_connection((host, int(port)), timeout=zeitgrenze):
            return True, "ok", GRUND_TEXT["ok"]
    except SperreBesetzt:
        return False, "besetzt", GRUND_TEXT["besetzt"]
    except socket.gaierror:
        return False, "name_unbekannt", GRUND_TEXT["name_unbekannt"]
    except socket.timeout:
        return False, "zeitueberschreitung", GRUND_TEXT["zeitueberschreitung"]
    except ValueError:
        return False, "keine_adresse", GRUND_TEXT["keine_adresse"]
    except OSError as fehler:
        nummer = getattr(fehler, "errno", None)
        if nummer == errno.ECONNREFUSED:
            return False, "abgewiesen", GRUND_TEXT["abgewiesen"]
        if nummer in (errno.EHOSTUNREACH, errno.ENETUNREACH, errno.EHOSTDOWN):
            return False, "kein_weg", GRUND_TEXT["kein_weg"]
        if nummer == errno.ETIMEDOUT:
            return False, "zeitueberschreitung", GRUND_TEXT["zeitueberschreitung"]
        return False, "fehler", "%s (%s)" % (GRUND_TEXT["fehler"], fehler)


def erreichbar(host, port, zeitgrenze=2.0):
    """Nur die Ja-Nein-Frage. Wer den Grund braucht, nimmt erreichbarkeit()."""
    return erreichbarkeit(host, port, zeitgrenze)[0]


def wol_senden(mac, adresse="255.255.255.255", port=9):
    """Magic Packet verschicken.

    Loxone kann Wake-on-LAN selbst (wol://). Dieser Weg steht trotzdem als
    Aktion bereit, damit sich die MAC pruefen laesst, ohne den Miniserver
    anzufassen.
    """
    ziffern = "".join(zeichen for zeichen in mac if zeichen in "0123456789abcdefABCDEF")
    if len(ziffern) != 12:
        raise ValueError("MAC-Adresse hat nicht 12 Hexstellen: %r" % mac)
    rohmac = bytes.fromhex(ziffern)
    paket = b"\xff" * 6 + rohmac * 16
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as buchse:
        buchse.setsockopt(socket.SOL_SOCKET, socket.SO_BROADCAST, 1)
        buchse.sendto(paket, (adresse, port))
    return len(paket)


# --------------------------------------------------------------------------
# Nur ein Dienst gleichzeitig
# --------------------------------------------------------------------------

_SPERRE = None      # bleibt offen, solange der Prozess laeuft


def _ist_unser_dienst(pid):
    """Gehoert diese Prozessnummer wirklich zu hk_service.py?

    Verglichen werden die EINZELNEN Argumente, nicht die Kommandozeile als
    Zeichenkette. Eine Teilzeichenkettensuche ist hier untauglich, und das
    ist keine Theorie: beim Erproben dieser Funktion enthielt die
    Kommandozeile von Prozess 1 den Namen "hk_service.py" - weil das
    Pruefskript selbst mit diesem Pfad gestartet worden war. Die Pruefung
    haette den Dienst also fuer laufend gehalten und sich beendet.

    Genau dieselbe Schwaeche hatte pgrep -f, nur unbegrenzt: dort traf sie
    jeden Prozess im System.
    """
    try:
        with open("/proc/%s/cmdline" % pid, "rb") as datei:
            roh = datei.read()
    except OSError:
        return False       # Prozessnummer gibt es nicht mehr - verwaiste Datei
    teile = [t for t in roh.decode("utf-8", "replace").split("\0") if t]
    # Argumentweise nach Regeln/06 (seit 1.3.14): GENAU zwei Argumente,
    # argv[0] ein python-Interpreter, argv[1] zeichengenau DIESES
    # hk_service.py (ein relativer Start wird gegen das Arbeitsverzeichnis
    # DES PROZESSES aufgeloest), und der Prozess gehoert diesem Benutzer.
    # Bis 1.3.13 genuegte "eines der ersten drei Argumente heisst
    # hk_service.py" - ein Editor auf der Datei, eine Kopie in einem anderen
    # Ordner oder der Einmallauf "hk_service.py --themen" galten als Dienst
    # (Muster 4 der Nachlese).
    if len(teile) != 2:
        return False
    programm = os.path.basename(teile[0])
    if not (programm == "python" or programm.startswith("python3")):
        return False
    pfad = teile[1]
    if not os.path.isabs(pfad):
        try:
            pfad = os.path.join(os.readlink("/proc/%s/cwd" % pid), pfad)
        except OSError:
            return False
    soll = os.path.join(os.path.dirname(os.path.abspath(__file__)), "hk_service.py")
    if os.path.realpath(pfad) != os.path.realpath(soll):
        return False
    try:
        return os.stat("/proc/%s" % pid).st_uid == os.getuid()
    except OSError:
        return False


def dienst_laeuft():
    """Laeuft der Dienst dieser Installation? Ueber die PID-Datei und die
    argumentweise Gegenprobe - fuer hk_cmd.py, das ohne Dienst keinen Auftrag
    mehr ablegt (Muster 5)."""
    try:
        with open(P["pid"], "r", encoding="utf-8") as datei:
            alt = datei.read().strip()
    except OSError:
        return False
    return alt.isdigit() and _ist_unser_dienst(alt)


def pid_belegen(log):
    """Prozessnummer hinterlegen - und pruefen, ob schon einer laeuft.

    Die Sperre haelt jetzt eine echte Dateisperre (flock). Bis 1.2.11 lagen
    zwischen dem Lesen und dem Schreiben der PID-Datei mehrere Anweisungen
    ohne jede Unteilbarkeit: starteten der Systemstart und der Startknopf
    der Oberflaeche gleichzeitig, sahen BEIDE "keine PID da", schrieben
    beide und liefen beide weiter. Der Beamer nimmt aber nur EINE Verbindung
    zur Zeit an - zwei Dienste im Wechsel sperren die Fernbedienung der App
    aus. Das ist genau der Fall, den der alte Kommentar zu verhindern
    behauptete.

    Faellt flock aus (kein fcntl, Dateisystem ohne Sperren), wird auf die
    alte Pruefung ueber /proc zurueckgefallen - und das steht dann im
    Protokoll, statt so auszusehen, als sei gesperrt worden.

    Rueckgabe: True, wenn dieser Prozess weitermachen darf.
    """
    global _SPERRE
    pfad = P["pid"]
    os.makedirs(os.path.dirname(pfad), exist_ok=True)
    try:
        import fcntl
    except ImportError:
        fcntl = None

    if fcntl is not None:
        try:
            _SPERRE = open(pfad, "a+", encoding="utf-8")
            try:
                fcntl.flock(_SPERRE.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
            except OSError:
                _SPERRE.seek(0)
                alt = _SPERRE.read().strip()
                _SPERRE.close()
                _SPERRE = None
                log.warning("Es laeuft bereits ein Dienst (PID %s) - beende mich.",
                            alt or "unbekannt")
                return False
            _SPERRE.seek(0)
            _SPERRE.truncate(0)
            _SPERRE.write("%d\n" % os.getpid())
            _SPERRE.flush()
            return True
        except OSError as fehler:
            log.warning("PID-Datei %s nicht sperrbar (%s) - es gilt die "
                        "schwaechere Pruefung ueber /proc.", pfad, fehler)
            if _SPERRE is not None:
                try:
                    _SPERRE.close()
                except OSError:
                    pass
                _SPERRE = None
    else:
        log.warning("fcntl steht nicht zur Verfuegung - es gilt die schwaechere "
                    "Pruefung ueber /proc.")

    try:
        with open(pfad, "r", encoding="utf-8") as datei:
            alt = datei.read().strip()
    except OSError:
        alt = ""
    if alt.isdigit() and int(alt) != os.getpid() and _ist_unser_dienst(alt):
        log.warning("Es laeuft bereits ein Dienst (PID %s) - beende mich.", alt)
        return False
    try:
        with open(pfad, "w", encoding="utf-8") as datei:
            datei.write("%d\n" % os.getpid())
        return True
    except OSError as fehler:
        # Kein Grund abzubrechen: ohne PID-Datei laeuft der Dienst, nur das
        # Beenden aus der Oberflaeche wird ungenauer.
        log.warning("PID-Datei %s nicht schreibbar (%s).", pfad, fehler)
        return True


def pid_freigeben():
    global _SPERRE
    if _SPERRE is not None:
        try:
            _SPERRE.close()
        except OSError:
            pass
        _SPERRE = None
    try:
        with open(P["pid"], "r", encoding="utf-8") as datei:
            if datei.read().strip() == str(os.getpid()):
                os.unlink(P["pid"])
    except OSError:
        pass
