#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Heimkino - Xbox ueber den Cloud-Dienst von Microsoft wecken

Warum nicht ueber das Netz vor Ort: das unauthentifizierte Weckpaket auf
UDP 5050, das Xbox-One-Konsolen annahmen, wird von neueren Firmwarestaenden
ignoriert. Nachgemessen an einer Series X - Paketinhalt, Zieladresse und
Geraetekennung waren nachweislich richtig, die Konsole reagierte nicht. Die
Xbox-App weckt dieselbe Konsole ohne Weiteres, und die geht ueber die Cloud.
Also geht dieses Plugin denselben Weg.

Der Preis: es braucht eine eigene App-Registrierung bei Microsoft, eine
einmalige Anmeldung und eine Internetverbindung. Ohne Netz nach draussen
laesst sich die Konsole nicht wecken - eine unangenehme, aber ehrliche
Eigenschaft dieses Wegs.

Anmeldekette (wie bei OpenXbox/xbox-webapi-python)
--------------------------------------------------
1. OAuth2 bei login.live.com  -> Zugriffs- und Erneuerungstoken
2. user.auth.xboxlive.com     -> Benutzertoken
3. xsts.auth.xboxlive.com     -> XSTS-Token und Benutzerkennung
4. xccs.xboxlive.com/commands -> der eigentliche Befehl

Schritt 2 und 3 werden bei jedem Ablauf wiederholt; Schritt 1 nur, wenn das
Erneuerungstoken nicht mehr zieht - dann ist eine neue Anmeldung faellig.
"""

import json
import uhrabgleich  # gemeinsames Uhrmodul (Frage 95), Abschrift bin/uhrabgleich.py
import os
import re
import time
import urllib.parse

# Zwei Anmeldedienste. Welcher zieht, haengt daran, wie die Anwendung
# registriert wurde:
#   live - die alten Endpunkte. Nehmen Registrierungen aus dem
#          Live-App-Portal an und in vielen Faellen auch Entra-Registrierungen
#          mit dem Kontotyp "nur persoenliche Microsoft-Konten".
#   v2   - die Endpunkte von Microsoft Entra. Manche Registrierungen
#          akzeptieren ihr Geheimnis nur hier; bei den anderen antwortet
#          login.live.com mit invalid_client, obwohl das Geheimnis stimmt.
# Umschaltbar ueber den Eintrag "dienst" in xbox_auth.json.
DIENSTE = {
    "live": {
        "anmelden": "https://login.live.com/oauth20_authorize.srf",
        "token": "https://login.live.com/oauth20_token.srf",
        "bereich": "Xboxlive.signin Xboxlive.offline_access",
    },
    "v2": {
        "anmelden": "https://login.microsoftonline.com/consumers/oauth2/v2.0/authorize",
        "token": "https://login.microsoftonline.com/consumers/oauth2/v2.0/token",
        "bereich": "XboxLive.signin offline_access",
    },
}

ANMELDE_URL = DIENSTE["live"]["anmelden"]
TOKEN_URL = DIENSTE["live"]["token"]
USER_AUTH_URL = "https://user.auth.xboxlive.com/user/authenticate"
XSTS_URL = "https://xsts.auth.xboxlive.com/xsts/authorize"
XCCS_URL = "https://xccs.xboxlive.com"
BEREICH = "Xboxlive.signin Xboxlive.offline_access"
RUECKLEITUNG_VORGABE = "http://localhost/auth/callback"

# Vor der eigentlichen Schnittstelle sitzt ein Azure Application Gateway. Es
# weist Anfragen ohne brauchbare Kopfzeilen ab - und zwar mit einer
# HTML-Seite "403 Forbidden", nicht mit einer Fehlermeldung der Schnittstelle.
# Insbesondere reicht die Vorgabe von python-requests als User-Agent nicht.
# Diese Kopfzeilen gehen deshalb an jede Anfrage.
KOPF_BASIS = {
    "User-Agent": ("Mozilla/5.0 (XboxReplay; XboxLiveAPI/3.1) "
                   "AppleWebKit/537.36 (KHTML, like Gecko) "
                   "Chrome/71.0.3578.98 Safari/537.36"),
    "Accept": "application/json",
    "Accept-Language": "de-DE, de, en-US, en",
    "Accept-Encoding": "gzip, deflate",
}

KOPF_SG = {
    "x-xbl-contract-version": "4",
    "skillplatform": "RemoteManagement",
}

# Die haeufigsten XSTS-Abweisungen im Klartext. Der nackte Zahlencode im
# Antwortrumpf sagt niemandem etwas, und die Ursache liegt jedes Mal am
# Konto - nicht an der Anmeldung, die bis dahin funktioniert hat.
XERR_TEXT = {
    "2148916233": "Zu diesem Microsoft-Konto gehoert kein Xbox-Profil. Einmal "
                  "auf xbox.com anmelden und ein Profil anlegen, dann hier "
                  "erneut anmelden.",
    "2148916235": "Xbox Live ist im Land dieses Kontos nicht verfuegbar.",
    "2148916236": "Das Konto verlangt eine zusaetzliche Bestaetigung "
                  "(Erwachsenenpruefung).",
    "2148916238": "Das Konto gehoert einem Kind und muss einer Familie "
                  "zugeordnet sein.",
}

# Token-Werte in zitierten Antworten schwaerzen (Verbesserungsbau 30.09.2026,
# Heimkino-a1). Bis hierher wurde eine Antwort, die in eine Fehlermeldung
# wanderte, nur GEKUERZT (str(inhalt)[:200]). Eine XSTS-Antwort ohne
# DisplayClaims stand damit samt Token im Protokoll, in last_error, per MQTT
# und in der Antwort des Endpunkts an den Miniserver (gemessen im Durchgang
# 30.09.2026, Fall 1 der Xbox-Probe). Geschwaerzt wird VOR dem Kuerzen und
# danach noch einmal: ein abgeschnittener Wert traegt seinen Schluessel nicht
# mehr immer mit.
_GEHEIM_SCHLUESSEL = (r"(?:access_token|refresh_token|id_token|xsts_token|token"
                      r"|client_secret|authorization|rpsticket|usertokens)")
# "Schluessel": "Wert" (JSON) und 'Schluessel': 'Wert' (Python-Darstellung
# eines Woerterbuchs, str(inhalt)); der Wert darf auch eine Liste sein
# (UserTokens) und darf am Schnitt offen enden.
# H11 (1.3.30, Pruefbericht; eigener Fund F4 des Entwurfs): im JSON-Zitat zusaetzlich code, uhs und session_id -
# NUR hier, nicht im Feldmuster: dort schwaerzte "code" auch "HTTP-Antwort Code: 400" in last_error.
_GEHEIM_ZITAT_SCHLUESSEL = r"(?:" + _GEHEIM_SCHLUESSEL + r"|code|uhs|session_id)"
_GEHEIM_ZITAT = re.compile(
    r"""(["']""" + _GEHEIM_ZITAT_SCHLUESSEL + r"""["']\s*:\s*)"""
    r"""(\[[^\]]*\]?|"[^"]*"?|'[^']*'?|[^,}\s]+)""", re.I)
# Formularfeld oder Kopfzeile: access_token=...&  Authorization: ...
_GEHEIM_FELD = re.compile(
    r"(\b" + _GEHEIM_SCHLUESSEL + r"\s*[=:]\s*)([^&\s\"',}]+)", re.I)
_GEHEIM_FREI = (
    re.compile(r"XBL3\.0 x=[^;\s\"']*;[^\s\"',}]+"),
    re.compile(r"\bBearer\s+[^\s\"',}]+", re.I),
    re.compile(r"\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_.-]*"),
)
# Microsoft-Token sind lange Zeichenketten ohne Leerraum (EwA..., M.C5_...).
# Ab 64 Zeichen wird geschwaerzt; Pfade einer Adresse ("//login...") nicht.
_GEHEIM_LANG = re.compile(r"(?<![A-Za-z0-9_.!*$%~+/=-])[A-Za-z0-9_.!*$%~+/=-]{64,}")


def _lang_schwaerzen(m):
    """Eine lange Zeichenkette ohne Leerraum schwaerzen. Bei einer "//"-Adresse bleibt seit 1.3.30 (H11) nur der
    Rechnername stehen; bis 1.3.29 blieb die ganze Adresse samt Token im Pfad stehen."""
    t = m.group(0)
    if t.startswith("//"):
        i = t.find("/", 2)
        return t if i < 0 else t[:i + 1] + "***"
    return "***"


def _ohne_token(text, laenge=None):
    """Token-Werte in einem zitierten Antworttext durch *** ersetzen und
    danach auf <laenge> Zeichen kuerzen (Heimkino-a1)."""
    def schwaerzen(t):
        t = _GEHEIM_ZITAT.sub(lambda m: m.group(1) + "'***'", t)
        for muster in _GEHEIM_FREI:
            t = muster.sub("***", t)
        t = _GEHEIM_FELD.sub(lambda m: m.group(1) + "***", t)
        return _GEHEIM_LANG.sub(_lang_schwaerzen, t)
    text = schwaerzen("" if text is None else str(text))
    if laenge is not None and len(text) > laenge:
        text = schwaerzen(text[:laenge])
    return text


def _kopf(*zusatz):
    """Kopfzeilen zusammensetzen: Grundlage plus das Uebergebene."""
    kopf = dict(KOPF_BASIS)
    for teil in zusatz:
        if teil:
            kopf.update(teil)
    return kopf


class XboxFehler(Exception):
    pass


class XboxAnmeldungAbgelaufen(XboxFehler):
    """Das Erneuerungstoken zieht nicht mehr - es ist eine neue Anmeldung faellig."""


def _fehlertext(antwort, was):
    """Eine Fehlermeldung, die sagt, wer geantwortet hat.

    Kommt HTML zurueck, hat nicht die Xbox-Schnittstelle geantwortet, sondern
    das Gateway davor. Das ist ein anderer Fehler und braucht eine andere
    Suche - deshalb wird es unterschieden.
    """
    text = (antwort.text or "").strip()
    if text[:1] == "<" or "<html" in text[:200].lower():
        return ("%s: Das Gateway vor der Xbox-Schnittstelle hat die Anfrage "
                "abgewiesen (HTTP %d) und eine HTML-Seite geschickt statt einer "
                "Antwort der Schnittstelle. Das liegt nicht an der Anmeldung - "
                "die hat funktioniert, sonst waeren wir nicht so weit gekommen - "
                "sondern an den Kopfzeilen der Anfrage oder an einer Sperre. "
                "Wenn dieses Plugin aktuell ist, sind die Kopfzeilen gesetzt; "
                "dann hilft es, es spaeter noch einmal zu versuchen."
                % (was, antwort.status_code))
    for code, satz in XERR_TEXT.items():
        if code in text:
            return "%s (%d): %s (XErr %s)" % (was, antwort.status_code, satz, code)
    return "%s (%d): %s" % (was, antwort.status_code, _ohne_token(text, 300))


def _requests():
    try:
        import requests
    except ImportError as fehler:
        raise XboxFehler(
            "python3-requests fehlt. Nachinstallieren: "
            "sudo apt-get install -y python3-requests") from fehler
    return requests


def _uhr_merken(antwort):
    """Gemeinsames Uhrmodul (Frage 95): die Kopfzeile Date nach data/plugins/<ordner>/uhr.json. Nur, wenn der
    Dienst hk_common schon geladen hat (kein Import hier: dessen Wurzelsuche gehoert dem Aufrufer). Wirft nie."""
    try:
        import sys as _sys
        hk = _sys.modules.get("hk_common")
        if hk is not None and getattr(hk, "P", None):
            uhrabgleich.uhr_aus_requests(os.path.dirname(hk.P["zustand"]), antwort)
    except Exception:  # noqa: BLE001 - ein Abgleich darf den Abruf nie stoeren
        pass


def _ruf(methode, url, was, **argumente):
    """Eine HTTP-Anfrage mit uebersetzten Netzfehlern.

    Bis 1.2.11 wurde hier gar nichts abgefangen. Ohne Internetverbindung
    lautete die Meldung woertlich "HTTPSConnectionPool(host='login.live.com',
    port=443): Max retries exceeded ... Temporary failure in name
    resolution" - und diese Zeile ging als HTTP-Antwort an den Miniserver.
    Die Regel "eine Meldung muss sagen, WER nicht geantwortet hat" war fuer
    den Beamer vorbildlich umgesetzt und fuer die Xbox gar nicht.
    """
    requests = _requests()
    ziel = urllib.parse.urlparse(url).netloc or url
    try:
        antwort = getattr(requests, methode)(url, **argumente)
        _uhr_merken(antwort)
        return antwort
    except requests.exceptions.SSLError as fehler:
        raise XboxFehler(
            "%s: Die verschluesselte Verbindung zu %s kam nicht zustande (%s). "
            "Haeufigste Ursache auf einem LoxBerry: die Uhr geht falsch - ein "
            "Zertifikat gilt dann als noch nicht gueltig." % (was, ziel, fehler)
        ) from fehler
    except requests.exceptions.ConnectTimeout as fehler:
        raise XboxFehler(
            "%s: %s hat innerhalb der Zeitgrenze nicht geantwortet. Steht die "
            "Internetverbindung?" % (was, ziel)) from fehler
    except requests.exceptions.ReadTimeout as fehler:
        raise XboxFehler(
            "%s: %s hat die Verbindung angenommen, aber nicht geantwortet."
            % (was, ziel)) from fehler
    except requests.exceptions.ConnectionError as fehler:
        text = str(fehler)
        if "Name or service not known" in text or "Temporary failure in name" in text:
            grund = ("Der Name %s laesst sich nicht aufloesen. Der LoxBerry "
                     "erreicht keinen Namensdienst - haeufigste Ursache ist "
                     "eine fehlende Internetverbindung." % ziel)
        else:
            grund = "Zu %s kam keine Verbindung zustande (%s)." % (ziel, _ohne_token(text, 200))
        raise XboxFehler("%s: %s" % (was, grund)) from fehler
    except requests.exceptions.RequestException as fehler:
        raise XboxFehler("%s: Anfrage an %s fehlgeschlagen (%s)."
                         % (was, ziel, _ohne_token(fehler, 200))) from fehler


def _json_oder_fehler(antwort, was):
    """JSON aus einer Antwort holen - oder sagen, was stattdessen kam."""
    try:
        return antwort.json()
    except ValueError as fehler:
        text = (antwort.text or "").strip()
        if text[:1] == "<" or "<html" in text[:200].lower():
            raise XboxFehler(
                "%s: Es kam eine HTML-Seite zurueck, keine Antwort der "
                "Schnittstelle - davor sitzt ein Gateway. Die Anmeldung selbst "
                "ist damit nicht das Problem." % was) from fehler
        raise XboxFehler("%s: Die Antwort war kein JSON (%s)."
                         % (was, _ohne_token(text, 200))) from fehler


class XboxCloud:
    """Zugang zum Fernsteuerungsdienst von Xbox Live.

    Alle Token liegen in einer eigenen Datei mit Rechten 0600 - nicht in der
    Plugin-Konfiguration, die die Oberflaeche anzeigt.
    """

    def __init__(self, auth_pfad, log=None, zeitgrenze=15.0):
        self.pfad = auth_pfad
        self.zweit = self._zweitpfad(auth_pfad)
        self.log = log
        self.zeitgrenze = zeitgrenze
        self.daten = self._laden()

    # ---------------- Ablage ----------------

    @staticmethod
    def _zweitpfad(pfad):
        """Die Zweitschrift liegt neben dem Ordner des Plugins; ausserhalb von config/plugins gibt es keine."""
        ordner = os.path.dirname(os.path.abspath(pfad))
        if os.path.basename(os.path.dirname(ordner)) != "plugins":
            return ""
        return "%s.backup.%s" % (ordner, os.path.basename(pfad))

    @staticmethod
    def _lesen(pfad):
        try:
            with open(pfad, "r", encoding="utf-8") as datei:
                daten = json.load(datei)
        except (OSError, ValueError):
            return {}
        return daten if isinstance(daten, dict) else {}

    def _zweitstand(self):
        """Der Stand der Zweitschrift, solange die Anmeldedatei fehlt, leer oder beschaedigt ist, sonst None."""
        if not self.zweit or "client_id" in self._lesen(self.pfad):
            return None
        zweit = self._lesen(self.zweit)
        return zweit if str(zweit.get("client_id") or "").strip() else None

    def _laden(self):
        return self._zweitstand() or self._lesen(self.pfad)

    def _beiseite(self):
        """Eine beschaedigte Anmeldedatei bleibt als .kaputt liegen; gemeldet wird die Fortsetzung mit der Zweitschrift."""
        name = os.path.basename(self.pfad)
        daneben = ""
        try:
            with open(self.pfad, "rb") as datei:
                roh = datei.read()
            if roh.strip(b" \t\r\n") not in (b"", b"{}", b"[]"):
                os.replace(self.pfad, self.pfad + ".kaputt")
                os.chmod(self.pfad + ".kaputt", 0o600)
                daneben = " Die beschaedigte Datei liegt als %s.kaputt daneben." % name
        except OSError:
            pass
        if self.log:
            self.log.warning("Xbox-Anmeldung (%s) aus der Zweitschrift wiederhergestellt.%s", name, daneben)

    @staticmethod
    def _ablegen(ziel, text):
        vorlaeufig = "%s.%d.neu" % (ziel, os.getpid())
        try:
            kennung = os.open(vorlaeufig,
                              os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
            with os.fdopen(kennung, "w", encoding="utf-8") as datei:
                datei.write(text)
                datei.flush()
                os.fsync(datei.fileno())
            os.replace(vorlaeufig, ziel)
        except OSError:
            try:
                os.unlink(vorlaeufig)
            except OSError:
                pass
            raise

    def _zweitschrift(self, text):
        if not self.zweit:
            return
        try:
            self._ablegen(self.zweit, text)
        except OSError as fehler:
            if not self.daten.get("refresh_token"):
                # eine geloeschte Anmeldung darf dort nicht stehen bleiben
                try:
                    os.unlink(self.zweit)
                except OSError:
                    try:
                        open(self.zweit, "w").close()
                    except OSError:
                        pass
            if self.log:
                self.log.warning("Die Zweitschrift %s liess sich nicht schreiben (%s); xbox_auth.json selbst "
                                 "ist gespeichert.", self.zweit, fehler)

    def _speichern(self):
        """Die Tokendatei unteilbar und von Anfang an geschuetzt schreiben.

        Drei Aenderungen gegenueber 1.2.11, alle an derselben Datei - der
        wertvollsten des Plugins, denn ihr Verlust bedeutet die komplette
        Microsoft-Anmeldung von vorn:

        1. Der Nebenname traegt die Prozessnummer. Fest ".neu" hiess: der
           Dienst (XSTS-Erneuerung) und ein hk_cmd-Aufruf aus dem
           Aktionsendpunkt konnten gleichzeitig schreiben, und os.replace zog
           eine Mischung ueber die gueltige Datei. In hk_common war genau das
           schon behoben, hier nicht.
        2. Die Rechte 0600 stehen am ANLEGEN, nicht dahinter. Ein chmod nach
           dem Schreiben laesst client_secret und refresh_token fuer die
           Dauer des Schreibens mit den Vorgaben der umask dastehen.
        3. flush + fsync vor dem Umbenennen. Ohne sie steht nach einem
           Stromausfall der Name schon da und der Inhalt noch im Puffer.
        """
        ordner = os.path.dirname(self.pfad)
        if ordner:
            os.makedirs(ordner, exist_ok=True)
        try:
            text = json.dumps(self.daten, indent=1)
        except (TypeError, ValueError) as fehler:
            raise XboxFehler("Die Anmeldedaten liessen sich nicht in JSON "
                             "umsetzen (%s) - es wurde NICHTS geschrieben, "
                             "die bisherige Datei bleibt unangetastet."
                             % fehler) from fehler
        try:
            self._ablegen(self.pfad, text)
        except OSError as fehler:
            raise XboxFehler("Die Anmeldedatei %s liess sich nicht schreiben "
                             "(%s)." % (self.pfad, fehler)) from fehler
        self._zweitschrift(text)

    def _aendern(self, aendern):
        """Lesen, aendern und schreiben unter EINER Dateisperre (seit 1.3.15, C7).

        Dienst, Aktionsendpunkt und Oberflaeche schrieben die Datei bis 1.3.14
        jeweils als Ganzes aus ihrem beim Laden gelesenen Stand. Gemessen
        (Befund code 8): eine waehrend der Erneuerung gespeicherte Anwendung
        stand danach wieder auf dem alten Stand, und eine frische Anmeldung
        verschwand, weil der Dienst nach invalid_grant die ganze Datei
        schrieb. Jetzt wird unter der Sperre NEU gelesen, nur das Eigene
        geaendert und geschrieben. Die Sperre ist <auth>.lock - dieselbe, die
        hk_xbox_auth_aendern() in PHP nimmt - und sie wird nie ueber einen
        Netzaufruf gehalten. Ohne fcntl (Windows) ohne Sperre.
        """
        try:
            import fcntl
        except ImportError:
            fcntl = None
        sperre = None
        if fcntl is not None:
            ordner = os.path.dirname(self.pfad)
            if ordner:
                os.makedirs(ordner, exist_ok=True)
            try:
                sperre = open(self.pfad + ".lock", "a")
                fcntl.flock(sperre.fileno(), fcntl.LOCK_EX)
            except OSError as fehler:
                if sperre is not None:
                    sperre.close()
                raise XboxFehler("Die Anmeldedatei %s liess sich nicht sperren (%s) - "
                                 "es wurde nichts geschrieben." % (self.pfad, fehler)) from fehler
        try:
            if os.path.exists(self.pfad) and not os.access(self.pfad, os.R_OK):
                raise XboxFehler("Die Anmeldedatei %s ist nicht lesbar - es wurde "
                                 "nichts geschrieben." % self.pfad)
            frisch = self._zweitstand()
            if frisch is None:
                frisch = self._lesen(self.pfad)
            else:
                self._beiseite()
            aendern(frisch)
            self.daten = frisch
            self._speichern()
        finally:
            if sperre is not None:
                try:
                    fcntl.flock(sperre.fileno(), fcntl.LOCK_UN)
                except OSError:
                    pass
                sperre.close()

    @property
    def dienst(self):
        name = str(self.daten.get("dienst", "live")).strip().lower()
        return DIENSTE.get(name, DIENSTE["live"])

    @property
    def bereich(self):
        return self.dienst["bereich"]

    @property
    def eingerichtet(self):
        return bool(self.daten.get("client_id"))

    @property
    def angemeldet(self):
        return bool(self.daten.get("refresh_token"))

    def app_hinterlegen(self, client_id, client_secret, rueckleitung=None):
        client_id = (client_id or "").strip()
        if not client_id:
            raise XboxFehler("Ohne Anwendungskennung (Client-ID) geht es nicht.")
        geheim = (client_secret or "").strip()
        leitung = (rueckleitung or "").strip() or RUECKLEITUNG_VORGABE

        def aendern(daten):
            daten["client_id"] = client_id
            daten["client_secret"] = geheim
            daten["redirect_uri"] = leitung
        self._aendern(aendern)

    def vergessen(self, nur_wenn=None):
        """Anmeldung loeschen, App-Registrierung behalten.

        nur_wenn (seit 1.3.15, C7): nur verwerfen, wenn in der Datei noch
        DIESES Erneuerungstoken steht - das abgewiesene. Hat der Anwender
        inzwischen einen neuen Code eingeloest, bleibt die frische Anmeldung
        stehen (Befund code 8, Fall 3). Ohne Angabe (Knopf "Anmeldung
        loeschen") wird immer verworfen.
        """
        def aendern(daten):
            if nur_wenn is not None and daten.get("refresh_token") != nur_wenn:
                return
            for schluessel in ("refresh_token", "access_token", "access_bis",
                               "xsts_token", "userhash", "xsts_bis"):
                daten.pop(schluessel, None)
        self._aendern(aendern)

    # ---------------- Schritt 1: OAuth2 ----------------

    def anmeldeadresse(self):
        if not self.eingerichtet:
            raise XboxFehler("Erst die Anwendungskennung hinterlegen.")
        werte = {
            "client_id": self.daten["client_id"],
            "response_type": "code",
            "approval_prompt": "auto",
            "scope": self.bereich,
            "redirect_uri": self.daten.get("redirect_uri", RUECKLEITUNG_VORGABE),
        }
        return self.dienst["anmelden"] + "?" + urllib.parse.urlencode(werte)

    @staticmethod
    def code_aus_adresse(text):
        """Den Code aus der zurueckgeleiteten Adresse holen.

        Bequemlichkeit mit Absicht: die Adresse laesst sich aus der
        Adresszeile kopieren, der Code allein muesste herausgesucht werden.

        Die Fehlerpruefung steht VOR der Abkuerzung "kein code= darin, also
        war es wohl schon der Code". Bis 1.2.11 war es umgekehrt: wer die
        Abbruch-Rueckleitung mit ?error=access_denied einsetzte, bekam nicht
        "Microsoft hat die Anmeldung abgelehnt", sondern die ganze Adresse
        wurde als Code verschickt - und darauf ein nichtssagendes
        invalid_grant.
        """
        text = (text or "").strip()
        if not text:
            raise XboxFehler("Keine Adresse und kein Code angegeben.")
        zerlegt = urllib.parse.urlparse(text)
        felder = urllib.parse.parse_qs(zerlegt.query or zerlegt.fragment or "")
        if "error" in felder:
            beschreibung = felder.get("error_description") or felder["error"]
            raise XboxFehler("Microsoft hat die Anmeldung abgelehnt: %s"
                             % beschreibung[0])
        if "code" in felder:
            return felder["code"][0]
        if "code=" in text:
            raise XboxFehler("In der Adresse steckt kein lesbarer Code.")
        return text  # war offenbar schon der Code selbst

    def code_einloesen(self, code_oder_adresse):
        code = self.code_aus_adresse(code_oder_adresse)
        daten = {
            "client_id": self.daten["client_id"],
            "code": code,
            "grant_type": "authorization_code",
            "redirect_uri": self.daten.get("redirect_uri", RUECKLEITUNG_VORGABE),
            "scope": self.bereich,
        }
        if self.daten.get("client_secret"):
            daten["client_secret"] = self.daten["client_secret"]
        vorher = self.daten.get("refresh_token")
        antwort = _ruf("post", self.dienst["token"], "Anmeldung", data=daten,
                       headers=_kopf(), timeout=self.zeitgrenze)
        self._token_uebernehmen(antwort, vorher)
        return True

    def _erneuern(self):
        if not self.daten.get("refresh_token"):
            raise XboxAnmeldungAbgelaufen("Noch nicht angemeldet.")
        daten = {
            "client_id": self.daten["client_id"],
            "refresh_token": self.daten["refresh_token"],
            "grant_type": "refresh_token",
            "scope": self.bereich,
        }
        if self.daten.get("client_secret"):
            daten["client_secret"] = self.daten["client_secret"]
        vorher = self.daten.get("refresh_token")
        antwort = _ruf("post", self.dienst["token"], "Token erneuern", data=daten,
                       headers=_kopf(), timeout=self.zeitgrenze)
        self._token_uebernehmen(antwort, vorher)

    def _token_uebernehmen(self, antwort, vorher=None):
        if antwort.status_code != 200:
            text = _ohne_token(antwort.text, 400)
            if "invalid_client" in text:
                raise XboxFehler(
                    "Microsoft weist die Anwendung ab (invalid_client). Das "
                    "Geheimnis stimmt nicht. Haeufigste Ursache: aus der Tabelle "
                    "unter 'Zertifikate & Geheimnisse' wurde die Spalte "
                    "'Geheime ID' kopiert statt der Spalte 'Wert'. Zweite "
                    "Ursache: das Geheimnis ist abgelaufen (Spalte 'Gueltig "
                    "bis'). Der Reiter Test, Knopf 'Anmeldedaten pruefen', sagt, "
                    "welche Form das gespeicherte Geheimnis hat. Bleibt es dabei, "
                    "in xbox_auth.json \"dienst\": \"v2\" setzen und die "
                    "Anmeldung wiederholen. Antwort im Original: %s" % text)
            if "invalid_grant" in text:
                # Bis 1.2.11 fiel dieser Fall in den allgemeinen Zweig. Das
                # tote Erneuerungstoken blieb stehen, angemeldet lieferte
                # weiter True, und xbox/angemeldet meldete dauerhaft 1 -
                # waehrend jeder Befehl scheiterte. Jetzt wird es verworfen,
                # damit die Oberflaeche und Loxone die Wahrheit sehen.
                # Nur das abgewiesene Token verwerfen (seit 1.3.15, C7).
                self.vergessen(nur_wenn=vorher)
                raise XboxAnmeldungAbgelaufen(
                    "Microsoft nimmt das Erneuerungstoken nicht mehr an "
                    "(invalid_grant). Das passiert nach einem Passwortwechsel, "
                    "nach dem Entzug der Zustimmung oder nach langer "
                    "Untaetigkeit. Die gespeicherte Anmeldung wurde deshalb "
                    "verworfen - im Reiter Einstellungen die Anmeldeseite "
                    "erneut oeffnen und den Code eintragen. Anwendungskennung "
                    "und Geraeteidentitaet bleiben unveraendert.")
            raise XboxFehler("Microsoft antwortete mit %d: %s"
                             % (antwort.status_code, text))
        inhalt = _json_oder_fehler(antwort, "Antwort von Microsoft")
        if "access_token" not in inhalt:
            raise XboxFehler("In der Antwort fehlt das Zugriffstoken: %s"
                             % _ohne_token(inhalt, 300))
        zugriff = inhalt["access_token"]
        bis = time.time() + int(inhalt.get("expires_in", 3600)) - 120
        erneuerung = inhalt.get("refresh_token")

        def aendern(daten):
            daten["access_token"] = zugriff
            daten["access_bis"] = bis
            if erneuerung:
                daten["refresh_token"] = erneuerung
            # Die XSTS-Kette haengt am Zugriffstoken und wird ungueltig.
            daten.pop("xsts_token", None)
            daten.pop("xsts_bis", None)
        self._aendern(aendern)

    def _zugriffstoken(self):
        if not self.daten.get("access_token") or \
                time.time() >= float(self.daten.get("access_bis", 0)):
            self._erneuern()
        return self.daten["access_token"]

    # ---------------- Schritt 2 und 3: Xbox Live ----------------

    def _xbl_kopf(self):
        if self.daten.get("xsts_token") and \
                time.time() < float(self.daten.get("xsts_bis", 0)):
            return "XBL3.0 x=%s;%s" % (self.daten["userhash"],
                                       self.daten["xsts_token"])
        zugriff = self._zugriffstoken()

        benutzer = _ruf(
            "post", USER_AUTH_URL, "Benutzertoken",
            json={
                "RelyingParty": "http://auth.xboxlive.com",
                "TokenType": "JWT",
                "Properties": {
                    "AuthMethod": "RPS",
                    "SiteName": "user.auth.xboxlive.com",
                    "RpsTicket": "d=" + zugriff,
                },
            },
            headers=_kopf({"x-xbl-contract-version": "1"}),
            timeout=self.zeitgrenze)
        if benutzer.status_code != 200:
            # _fehlertext statt des rohen Rumpfes: sonst wandert im Ernstfall
            # eine halbe HTML-Seite in eine Meldung, die bis nach Loxone geht.
            raise XboxFehler(_fehlertext(benutzer, "Benutzertoken abgelehnt"))
        inhalt = _json_oder_fehler(benutzer, "Benutzertoken")
        if not isinstance(inhalt, dict) or not inhalt.get("Token"):
            raise XboxFehler("In der Antwort des Benutzertokens fehlt das Feld "
                             "Token: %s" % _ohne_token(inhalt, 200))
        benutzertoken = inhalt["Token"]

        xsts = _ruf(
            "post", XSTS_URL, "XSTS-Token",
            json={
                "RelyingParty": "http://xboxlive.com",
                "TokenType": "JWT",
                "Properties": {
                    "UserTokens": [benutzertoken],
                    "SandboxId": "RETAIL",
                },
            },
            headers=_kopf({"x-xbl-contract-version": "1"}),
            timeout=self.zeitgrenze)
        if xsts.status_code != 200:
            raise XboxFehler(_fehlertext(xsts, "XSTS-Token abgelehnt"))
        inhalt = _json_oder_fehler(xsts, "XSTS-Token")
        try:
            token = inhalt["Token"]
            userhash = inhalt["DisplayClaims"]["xui"][0]["uhs"]
        except (TypeError, KeyError, IndexError) as fehler:
            raise XboxFehler(
                "Die XSTS-Antwort hat nicht den erwarteten Aufbau - es fehlt "
                "Token oder DisplayClaims.xui[0].uhs: %s"
                % _ohne_token(inhalt, 200)) from fehler
        # Gueltigkeit steht in der Antwort, wird aber sicherheitshalber
        # auf hoechstens acht Stunden begrenzt.
        bis = time.time() + 8 * 3600

        def aendern(daten):
            daten["xsts_token"] = token
            daten["userhash"] = userhash
            daten["xsts_bis"] = bis
        self._aendern(aendern)
        return "XBL3.0 x=%s;%s" % (userhash, token)

    # ---------------- Schritt 4: Befehle ----------------

    def _kopfzeilen(self):
        return _kopf(KOPF_SG, {"Authorization": self._xbl_kopf()})

    def _sitzung(self):
        """Sitzungskennung - einmal erzeugt und dann behalten.

        Bis 1.2.11 stand hier setdefault(...) ohne anschliessendes Speichern.
        Da jeder hk_cmd-Aufruf ein eigener Prozess ist, schickte praktisch
        jeder Befehl eine neue sessionId; gespeichert wurde sie nur zufaellig.
        """
        vorhanden = str(self.daten.get("session_id", "")).strip()
        if vorhanden:
            return vorhanden
        import uuid
        neu = str(uuid.uuid4())

        def aendern(daten):
            if not str(daten.get("session_id", "")).strip():
                daten["session_id"] = neu
        self._aendern(aendern)
        return str(self.daten.get("session_id") or neu)

    def konsolen(self):
        """Alle mit dem Konto verbundenen Konsolen auflisten."""
        antwort = _ruf(
            "get", XCCS_URL + "/lists/devices", "Konsolenliste",
            params={"queryCurrentDevice": "false", "includeStorageDevices": "false"},
            headers=self._kopfzeilen(), timeout=self.zeitgrenze)
        if antwort.status_code != 200:
            raise XboxFehler(_fehlertext(antwort, "Konsolenliste abgelehnt"))
        inhalt = _json_oder_fehler(antwort, "Konsolenliste")
        ergebnis = []
        for geraet in (inhalt.get("result") or []):
            if not isinstance(geraet, dict):
                continue
            ergebnis.append({
                "id": geraet.get("id", ""),
                "name": geraet.get("name", ""),
                "typ": geraet.get("consoleType", ""),
                "status": geraet.get("powerState", ""),
            })
        return ergebnis

    def status(self, geraete_id):
        """Zustand der Konsole.

        Erst der direkte Weg ueber /consoles/<id>. Weist das Gateway ihn ab -
        beobachtet mit 403 und einer HTML-Seite, waehrend Befehle und
        Konsolenliste einwandfrei durchgingen -, wird der Zustand aus der
        Konsolenliste gelesen. Sie enthaelt powerState fuer jede Konsole,
        liefert also dieselbe Auskunft auf einem anderen Weg.
        """
        try:
            antwort = _ruf(
                "get", "%s/consoles/%s" % (XCCS_URL, urllib.parse.quote(geraete_id)),
                "Statusabfrage",
                headers=self._kopfzeilen(), timeout=self.zeitgrenze)
            if antwort.status_code != 200:
                raise XboxFehler(_fehlertext(antwort, "Statusabfrage abgelehnt"))
            inhalt = _json_oder_fehler(antwort, "Statusabfrage")
            return {
                "status": inhalt.get("powerState", "Unknown"),
                "name": inhalt.get("name", ""),
                "erreichbar": inhalt.get("powerState") not in (None, "", "Unknown"),
                "quelle": "consoles",
            }
        except XboxAnmeldungAbgelaufen:
            # Eine abgelaufene Anmeldung ist kein Fall fuer den Ersatzweg -
            # der scheitert an derselben Stelle. Sonst wuerde aus dem
            # Ersatzweg unbemerkt der Normalfall.
            raise
        except XboxFehler as erster:
            return self._status_aus_liste(geraete_id, erster)

    def _status_aus_liste(self, geraete_id, erster):
        """Ersatzweg: den Zustand aus der Konsolenliste herausziehen."""
        try:
            liste = self.konsolen()
        except XboxFehler:
            raise erster from None
        gesucht = (geraete_id or "").strip().lower()
        for eintrag in liste:
            if (eintrag.get("id") or "").strip().lower() == gesucht:
                zustand = eintrag.get("status") or "Unknown"
                if self.log is not None:
                    self.log.info("Xbox: die direkte Statusabfrage wurde "
                                  "abgewiesen, der Zustand kommt aus der "
                                  "Konsolenliste (Ersatzweg).")
                return {
                    "status": zustand,
                    "name": eintrag.get("name", ""),
                    "erreichbar": zustand not in (None, "", "Unknown"),
                    "quelle": "liste",
                }
        namen = ", ".join(e.get("id", "?") for e in liste) or "keine"
        raise XboxFehler(
            "Die Konsole %s steht nicht in der Liste des Kontos. Vorhanden: %s. "
            "Stimmt die XBOX-Netzwerk-Geraeteidentitaet?" % (geraete_id, namen))

    def roh(self, geraete_id):
        """Die Antwort der Cloud im Original.

        Das Plugin liest davon bisher nur powerState und name. Was sonst
        drinsteht, weiss niemand, der es nicht angesehen hat - und aus einer
        Vermutung ein MQTT-Thema zu machen waere die falsche Reihenfolge.
        Dieser Knopf ist der ehrliche erste Schritt: erst messen, dann
        festlegen, was hinausgeht.

        Gibt beide Wege zurueck, den direkten und die Konsolenliste, damit
        sichtbar ist, welcher gerade traegt.
        """
        aus = {"consoles": None, "consoles_fehler": None,
               "liste": None, "liste_fehler": None}
        try:
            antwort = _ruf(
                "get", "%s/consoles/%s" % (XCCS_URL, urllib.parse.quote(geraete_id)),
                "Statusabfrage", headers=self._kopfzeilen(), timeout=self.zeitgrenze)
            if antwort.status_code != 200:
                aus["consoles_fehler"] = _fehlertext(antwort, "Statusabfrage abgelehnt")
            else:
                aus["consoles"] = _json_oder_fehler(antwort, "Statusabfrage")
        except XboxFehler as fehler:
            aus["consoles_fehler"] = str(fehler)
        try:
            antwort = _ruf(
                "get", XCCS_URL + "/lists/devices", "Konsolenliste",
                params={"queryCurrentDevice": "false",
                        "includeStorageDevices": "false"},
                headers=self._kopfzeilen(), timeout=self.zeitgrenze)
            if antwort.status_code != 200:
                aus["liste_fehler"] = _fehlertext(antwort, "Konsolenliste abgelehnt")
            else:
                aus["liste"] = _json_oder_fehler(antwort, "Konsolenliste")
        except XboxFehler as fehler:
            aus["liste_fehler"] = str(fehler)
        return aus

    def _befehl(self, geraete_id, art, befehl, parameter=None):
        if not geraete_id:
            raise XboxFehler("Keine XBOX-Netzwerk-Geraeteidentitaet eingetragen. "
                             "Sie steht an der Konsole unter Einstellungen, "
                             "System, Konsoleninfo - oder der Reiter Test "
                             "ermittelt sie ueber Konsolen suchen.")
        koerper = {
            "destination": "Xbox",
            "type": art,
            "command": befehl,
            "sessionId": self._sitzung(),
            "sourceId": "com.microsoft.smartglass",
            "parameters": parameter or [{}],
            "linkedXboxId": geraete_id,
        }
        antwort = _ruf("post", XCCS_URL + "/commands",
                       "Befehl %s/%s" % (art, befehl), json=koerper,
                       headers=self._kopfzeilen(), timeout=self.zeitgrenze)
        if antwort.status_code not in (200, 202):
            raise XboxFehler(_fehlertext(
                antwort, "Befehl %s/%s abgelehnt" % (art, befehl)))
        return True

    def wecken(self, geraete_id):
        return self._befehl(geraete_id, "Power", "WakeUp")

    def ausschalten(self, geraete_id):
        return self._befehl(geraete_id, "Power", "TurnOff")


# --------------------------------------------------------------------------
# Selbsttest - ohne Konto, ohne Netz
#
# Bis 1.2.12 gab es fuer die Anmeldekette gar keinen. Der LG-Teil hat einen
# seit dem ersten Release; die Xbox-Seite liess sich ohne echtes
# Microsoft-Konto ueberhaupt nicht pruefen. Geprueft wird hier, was ohne
# Gegenstelle pruefbar IST: die Kopfzeilen, die Einordnung fremder Antworten
# und der Umgang mit der Rueckleitungsadresse.
# --------------------------------------------------------------------------

class _Antwort:
    """Eine Antwort nachstellen, ohne requests zu brauchen."""

    def __init__(self, code, text, json_daten=None):
        self.status_code = code
        self.text = text
        self._json = json_daten

    def json(self):
        if self._json is None:
            raise ValueError("kein JSON")
        return self._json


def selbsttest():
    fehler = 0
    faelle = 0

    def pruefe(name, bedingung, zusatz=""):
        # 'faelle' wird zur LAUFZEIT hochgezaehlt, an der Stelle, an der ein
        # Fall ausgegeben wird - keine Zahl im Quelltext.
        nonlocal fehler, faelle
        faelle += 1
        if bedingung:
            print("ok     %s" % name)
        else:
            print("FEHLER %s %s" % (name, zusatz))
            fehler += 1

    # 1. Kopfzeilen. Vor der Schnittstelle sitzt ein Gateway, das die Vorgabe
    #    von python-requests als User-Agent abweist - und zwar mit einer
    #    HTML-Seite, nicht mit einer Fehlermeldung.
    kopf = _kopf(KOPF_SG, {"Authorization": "XBL3.0 x=1;2"})
    for name in ("User-Agent", "Accept", "Accept-Language", "Accept-Encoding"):
        pruefe("Kopfzeile %s gesetzt" % name, name in kopf)
    pruefe("User-Agent ist nicht die Vorgabe von requests",
           "python-requests" not in kopf["User-Agent"])
    pruefe("Zusatzkopf x-xbl-contract-version durchgereicht",
           kopf.get("x-xbl-contract-version") == "4")
    pruefe("Authorization durchgereicht", kopf.get("Authorization") == "XBL3.0 x=1;2")
    pruefe("_kopf veraendert die Grundlage nicht",
           "Authorization" not in KOPF_BASIS)

    # 2. Einordnung fremder Antworten.
    html = _fehlertext(_Antwort(403, "<html><body>403 Forbidden</body></html>"), "X")
    pruefe("HTML wird als Gateway-Antwort erkannt", "Gateway" in html)
    pruefe("und die Anmeldung ausdruecklich entlastet", "nicht an der Anmeldung" in html)
    json_text = _fehlertext(_Antwort(400, '{"code":123}'), "X")
    pruefe("JSON wird NICHT als Gateway-Antwort erkannt", "Gateway" not in json_text)
    xerr = _fehlertext(_Antwort(401, '{"XErr":2148916233}'), "X")
    pruefe("XErr 2148916233 wird uebersetzt", "Xbox-Profil" in xerr)

    # 3. Rueckleitungsadresse.
    try:
        XboxCloud.code_aus_adresse("http://localhost/auth/callback?code=M.C1_BAY.2.abc")
        p = XboxCloud.code_aus_adresse(
            "http://localhost/auth/callback?code=M.C1_BAY.2.abc") == "M.C1_BAY.2.abc"
    except XboxFehler:
        p = False
    pruefe("Code aus der Adresse geholt", p)
    pruefe("blanker Code bleibt unveraendert",
           XboxCloud.code_aus_adresse("M.C1_BAY.2.abc") == "M.C1_BAY.2.abc")
    for text, was in (("", "leere Eingabe"),
                      ("http://localhost/auth/callback?error=access_denied"
                       "&error_description=Der+Benutzer+hat+abgebrochen",
                       "Abbruch durch den Benutzer")):
        try:
            XboxCloud.code_aus_adresse(text)
            pruefe("abgewiesen: %s" % was, False)
        except XboxFehler:
            pruefe("abgewiesen: %s" % was, True)

    # 4. Unteilbares Schreiben mit Rechten 0600 SCHON BEIM ANLEGEN.
    import tempfile
    with tempfile.TemporaryDirectory() as ordner:
        pfad = os.path.join(ordner, "xbox_auth.json")
        wolke = XboxCloud(pfad)
        wolke.daten = {"client_id": "abc", "refresh_token": "geheim"}
        wolke._speichern()
        pruefe("Anmeldedatei angelegt", os.path.isfile(pfad))
        if os.name == "posix":
            rechte = os.stat(pfad).st_mode & 0o777
            pruefe("Rechte 0600", rechte == 0o600, "(ist %o)" % rechte)
        else:
            print("grau   Rechte 0600 - unter Windows nicht pruefbar")
        pruefe("keine Zwischendatei liegengeblieben",
               os.listdir(ordner) == ["xbox_auth.json"])
        pruefe("Inhalt wieder lesbar",
               XboxCloud(pfad).daten.get("refresh_token") == "geheim")
        # Nicht kodierbare Daten duerfen die gueltige Datei NICHT anfassen.
        kaputt = XboxCloud(pfad)
        kaputt.daten = {"x": object()}
        try:
            kaputt._speichern()
            pruefe("nicht kodierbare Daten abgewiesen", False)
        except XboxFehler:
            pruefe("nicht kodierbare Daten abgewiesen", True)
        pruefe("die gueltige Datei blieb dabei unangetastet",
               XboxCloud(pfad).daten.get("refresh_token") == "geheim")

    # 5. Sitzungskennung: einmal erzeugt, dann behalten.
    with tempfile.TemporaryDirectory() as ordner:
        pfad = os.path.join(ordner, "xbox_auth.json")
        wolke = XboxCloud(pfad)
        eins = wolke._sitzung()
        zwei = wolke._sitzung()
        pruefe("Sitzungskennung bleibt im selben Lauf gleich", eins == zwei)
        pruefe("Sitzungskennung ueberlebt den Prozess",
               XboxCloud(pfad)._sitzung() == eins)

    # Zweitschrift neben dem Ordner des Plugins: zieht mit, traegt nach einem Verlust, vergisst beim Abmelden.
    with tempfile.TemporaryDirectory() as wurzel:
        pfad = os.path.join(wurzel, "plugins", "probe", "xbox_auth.json")
        zweit = os.path.join(wurzel, "plugins", "probe.backup.xbox_auth.json")
        wolke = XboxCloud(pfad)
        wolke.app_hinterlegen("kennung", "wert")
        wolke._aendern(lambda daten: daten.update(refresh_token="geheim"))
        pruefe("Zweitschrift zieht mit", XboxCloud._lesen(zweit) == XboxCloud._lesen(pfad) != {})
        os.unlink(pfad)
        wolke._aendern(lambda daten: daten.update(access_token="neu"))
        pruefe("nach einem Verlust bleibt die Anmeldung vollstaendig",
               XboxCloud._lesen(pfad).get("refresh_token") == "geheim" and XboxCloud._lesen(pfad).get("client_id") == "kennung")
        wolke.vergessen()
        pruefe("Abmelden loescht das Token auch in der Zweitschrift",
               "refresh_token" not in XboxCloud._lesen(zweit) and "refresh_token" not in XboxCloud._lesen(pfad))

    # 6. Token-Werte in zitierten Antworten (Heimkino-a1). Die Werte sind
    #    erfunden; geprueft wird, dass keiner davon in der Meldung steht.
    jwt = "eyJhbGciOiJSUzI1NiJ9.eyJ4c3RzIjoiUHJ1ZWZ3ZXJ0In0.UFJVRUZXRVJU"
    lang = "EwA" + "Q" * 80
    for name, text in (
            ("XSTS als Python-Darstellung", str({"Token": jwt, "DisplayClaims": {}})),
            ("access_token als JSON", '{"access_token":"%s","x":1}' % lang),
            ("refresh_token am Schnitt offen", '{"refresh_token":"M.C5_BAY.%s' % lang),
            ("UserTokens als Liste", "{'UserTokens': ['%s']}" % lang),
            ("Kopfzeile XBL3.0", "Authorization: XBL3.0 x=123;%s" % jwt),
            ("Formularfeld", "client_secret=GEHEIMWERT123&grant_type=x")):
        aus = _ohne_token(text, 200)
        pruefe("geschwaerzt: %s" % name,
               jwt not in aus and lang[:40] not in aus and "GEHEIMWERT123" not in aus
               and "***" in aus, repr(aus))
    pruefe("XErr-Zahl und Fehlerwort bleiben lesbar",
           _ohne_token('{"XErr":2148916233,"error":"invalid_grant"}', 200)
           == '{"XErr":2148916233,"error":"invalid_grant"}')
    pruefe("Antwort ohne Token bleibt gleich", _ohne_token("Bad Request", 300) == "Bad Request")
    nur = _fehlertext(_Antwort(400, '{"Token":"%s","Message":"kaputt"}' % jwt), "X")
    pruefe("_fehlertext schwaerzt", jwt[:20] not in nur and "kaputt" in nur, nur)

    # 7. H11 (1.3.30): code/uhs/session_id im JSON-Zitat, ein Token im Pfad einer //-Adresse; "Code: 400" in
    #    einem Fehlertext bleibt lesbar (eigener Fund F4). Erfundene Werte.
    for name, text, weg in (
            ("code und uhs im JSON", '{"code":"M.C5_ERFUNDEN_ABC","uhs":"1234567890"}',
             ("M.C5_ERFUNDEN_ABC", "1234567890")),
            ("session_id im JSON", "{'session_id': 'ERFUNDEN-abc'}", ("ERFUNDEN-abc",)),
            ("Token im Pfad einer //-Adresse", "//xccs.xboxlive.com/x/" + lang, (lang[:40],))):
        aus = _ohne_token(text, 300)
        pruefe("geschwaerzt: %s" % name, all(w not in aus for w in weg) and "***" in aus, repr(aus))
    pruefe("Code: 400 bleibt lesbar",
           _ohne_token("HTTP-Antwort Code: 400 (Bad Request)", 200) == "HTTP-Antwort Code: 400 (Bad Request)")
    pruefe("Rechnername einer //-Adresse bleibt",
           _ohne_token("//xccs.xboxlive.com/x/" + lang, 300).startswith("//xccs.xboxlive.com/"))

    # Hausform, in beiden Ausgaengen.
    print("\n%d Faelle geprueft, %d Fehlschlaege." % (faelle, fehler))
    if fehler:
        print("%d Abweichung(en)." % fehler)
        return 1
    print("Alle Pruefungen bestanden (ohne Konto, ohne Netz).")
    return 0


if __name__ == "__main__":
    import sys
    if len(sys.argv) > 1 and sys.argv[1] == "--selbsttest":
        sys.exit(selbsttest())
    print("Aufruf: xbox_cloud.py --selbsttest")
    sys.exit(2)
