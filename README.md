# Kontaktkarten

Druckt die Faltkarten der Pfimi – Kirche Waldau: 5 Karten (170 × 53 mm, gefalzt 85 × 53) pro A4-Blatt, 10 mm Rand, 2 mm Schnittfuge, doppelseitig, mit laufender
Nummer, Willkommens-QR-Code und Gutschein (mit Prüf-QR-Code). Die Cafeteria löst die Gutscheine ein.

Die App läuft in zwei Betriebsarten (`mode`):

| | `standalone` (Standard) | `plugin` |
|---|---|---|
| Anmeldung | eigene PINs (`admin`, `cafeteria`), Drucken ohne Anmeldung | Start-Ticket vom Portal easychurch, keine eigene Anmeldung |
| Benutzer | freie Namenseingabe | Name und ID aus dem Portal |
| Rechte | zwei PIN-Zugänge | `view`, `redeem`, `admin` (Kurznamen in `user.permissions`) |
| Daten | eigener Datenordner | eigener Datenordner, kein Zugriff auf die Datenbank des Portals |

Anmeldung, Benutzerliste und Mailversand stecken hinter kleinen Adaptern (`src/Platform/`): `Identity`, `UserDirectory`, `Mailer`, je ein
Standalone- und ein Plugin-Adapter. Die Seiten rufen nur `identity()`, `isAdmin()`, `isStaff()` und `requireRight()` auf.

## Installation eigenständig
Braucht PHP 8.2+ mit `pdo_sqlite`, `gd`, `mbstring`, `curl` und Apache mit `mod_rewrite`.

    composer install --no-dev
    php bin/fonts.php
    php bin/set-pin.php              # PIN für «admin»
    php bin/set-pin.php cafeteria    # PIN für «cafeteria»

## Installation als Plugin in easychurch
Entweder aus GitHub (easychurch nimmt das ZIP des Releases) oder als ZIP von Hand. Das ZIP enthält `vendor` und `fonts`, auf dem Server
braucht es keinen Build-Schritt. Danach in easychurch die Rechte vergeben und die Scopes bestätigen (nur `user:self`).

- **Einstieg:** `start.php?ec_ticket=…&ec_path=…`. Das Ticket ist ein JWT (HS256, 60 Sekunden, einmalig) mit `iss`, `aud` (= Plugin-ID),
  `sub`, `exp`, `jti` und `user` (`id`, `name`, `email`, `level`, `active`, `permissions`), bei übernommener Identität auch `impersonated_by`.
  Die App prüft die Signatur (mit `secret` aus `easychurch.key.php`), Ablauf, `aud` und `iss`, merkt sich die `jti` und löst das Ticket einmal über
  `POST /api/plugin/v1/ticket` beim Portal ein (`Authorization: Bearer <api_key>`). Dann öffnet sie ihre eigene Sitzung
  (`contactcards_session`, Cookie-Pfad der App). `ec_path` darf nur auf eine feste Liste von Seiten der App zeigen.
- **Rechte:** `view` druckt Karten (nur die eigenen Aufträge), `redeem` löst Gutscheine ein, `admin` verwaltet und darf alles.
- **Öffentliche Seiten:** `welcome/NN` und `vouchercheck` (die QR-Codes der Karten) sind ohne Anmeldung unter
  `/easychurch/plugins/contactcards/…` erreichbar, nicht unter `/apps/…`.
- **Feste Adresse:** Die Adresse steht in den QR-Codes und lässt sich nach dem Druck nicht mehr ändern. Darum eine kurze, feste Adresse über
  einen Alias im Webserver einrichten und in der Konfiguration unter «Abweichende Adresse» (`public_url`) eintragen. Ohne Angabe gilt
  `<Portal>/plugins/contactcards`.
- **Hooks** (`plugin.json`): easychurch ruft sie über das Web auf (POST mit JSON). Jedes Skript prüft `X-Easychurch-Signature`
  (`sha256=` + HMAC-SHA256 über `<X-Easychurch-Timestamp>.<roher Inhalt>` mit `secret`, höchstens 5 Minuten alt) und antwortet mit Status 200 und JSON. `install` und `update` legen den Datenordner an und führen die
  Schema-Schritte aus. `uninstall` löscht Daten nur bei `keep_data: false`; gedruckte Gutscheine gelten nur, solange Datenbank und `secret.key` da sind.
  Von Hand auf der Kommandozeile: `php hooks/install.php`, `php hooks/uninstall.php --purge`.

## Einstellungen
Rangfolge: Umgebungsvariable `CONTACTCARDS_<NAME>` → `config.local.php` (Vorlage `config.example.php`, nicht im Git) →
`easychurch.key.php` (vom Portal angelegt: `api_key`, `secret`, `api_url`, `portal_url`, `app_url`) → Konfigurationsmaske des Portals
(`GET /api/plugin/v1/config`, 60 s zwischengespeichert) → Vorgabe.

| Name | Bedeutung |
|---|---|
| `mode` | `standalone` oder `plugin` |
| `base_url` (auch `public_url`) | öffentliche Adresse für die QR-Codes. Ohne Eintrag die Adresse, unter der die App läuft (nie fest im Code). Sie darf sich nach dem Druck nicht mehr ändern |
| `data_dir` | Datenordner mit `contactcards.sqlite`, `cardgeneration.log`, `secret.key`, Fotos. Eigenständig `C:\laragon\contactcards-data`, im Plugin `plugin-data/contactcards` neben dem Ordner `plugins`. **Sichern:** Ohne `secret.key` gilt kein gedruckter Gutschein mehr |
| `api_key`, `portal_url`, `api_url` | Zugang zur Plugin-API v1 (`api_key` steht in `easychurch.key.php`; `api_url` nur setzen, wenn der Server das Portal nicht über die öffentliche Adresse erreicht) |
| `secret`, `ticket_issuer` | Geheimnis für Ticket (HS256) und Hooks sowie erwarteter Aussteller |
| `session_name` | Sitzungsname (Plugin: `contactcards_session`) |

## Datenbank
Versioniertes Schema (`PRAGMA user_version`, `Store::migrate`). Schritte nur anhängen, nie ändern. Beim ersten Öffnen einer älteren Datenbank
laufen die fehlenden Schritte automatisch.

## Release
`plugin.json` enthält die Version. Kommt eine neue Version auf `main`, setzt `.github/workflows/release.yml` den Tag `vX.Y.Z` selbst:
Abhängigkeiten installieren, Tests, `php tools/build-zip.php`, Release mit `dist/contactcards-X.Y.Z.zip` (`plugin.json` im Wurzelordner).
Gibt es den Tag schon, passiert nichts. Von Hand starten geht unter Actions → Release → «Run workflow». Lokal:

    composer install --no-dev --optimize-autoloader
    php bin/fonts.php
    php tests/run.php
    php tools/build-zip.php

In easychurch: Systemadministration → Plugins → «Aus GitHub» → `easychurch-ch/easychurch-contactcards`. Das Repository ist öffentlich, ein Token braucht es nicht.

## Gestaltung der Gemeinde (Logos, Schriftzug)
Die Logos und der Schriftzug «Gemeinschaft mit Menschen» (Schrift Hertine, «Personal Use») sind nicht frei verwendbar und darum weder im
Repository noch im Release-ZIP. Die App sucht sie zuerst im Datenordner unter `brand/`, dann unter `assets/`:

| Datei | Verwendung |
|---|---|
| `brand/logos/blau.svg`, `brand/logos/weiss.svg` | Logo auf Vorder- und Rückseite, Gutschein, Kopf der Willkommensseite (Seitenverhältnis 510 × 215) |
| `brand/photos/voucher-claim.png` | Schriftzug auf dem deutschen Gutschein (1400 × 480 px, durchsichtig), erzeugen mit `php bin/claim.php "<Pfad zur Hertine.otf>"` |

Fehlt eine Datei, lassen Karte, Vorschau und Willkommensseite sie weg. `tools/build-zip.php` nimmt `assets/logos/` und den Schriftzug nie mit.

## Drucken auf einem Drucker im Netz
Unter Verwaltung → Drucker → «Drucker einrichten» (Recht `admin`):

- **IP-Adresse oder Name** eingeben und «Prüfen» (am schnellsten). Die App fragt per IPP unter `/ipp/print`, `/ipp` und `/` nach.
  Eine ganze Adresse wie `ipps://drucker.local/ipp/print` geht auch, ebenso ein Bereich wie `10.10.10.0/24`.
- **«Im Netz suchen»**: Die App fragt alle Geräte im Netz des Servers (je Netzwerkkarte die Nachbarn im /24) an Port 631 an und dann jedes
  antwortende Gerät nach Modell und Standort. Dauert einige Sekunden.
- Mehrere Adressen nacheinander prüfen sammelt die Treffer. Die gewünschten Drucker ankreuzen und «Ausgewählte Drucker freigeben». Sie stehen danach
  beim Auftrag zur Verfügung. Der erste ist der Standard («Als Standard»), bei mehreren gibt es beim Auftrag eine Auswahl. «Freigabe aufheben» nimmt ihn weg.

Je Drucker wählt der Administrator Papier (aus der Liste des Druckers oder als eigener Papiername, genau wie am Drucker), Fach und Doppelseitig. Vorgabe beim Einrichten: **Schweres Hochglanzpapier (gestrichen)**, beidseitig an der
langen Kante. Bietet der Drucker Papierarten über IPP an, nimmt die App die passendste (schwer, glänzend, gestrichen); «Testseite drucken» schickt die Justierseite.

Beim Auftrag erscheint neben «PDF herunterladen» der Knopf «Auf dem Drucker drucken». Die App schickt das PDF direkt per IPP (Port 631, ohne CUPS)
mit Papier, Fach, beidseitig, A4 und immer genau einem Exemplar. Drucken zählt wie Herunterladen (Warnung beim zweiten Mal, Protokoll `PRINT`).
Voraussetzung: Der Server erreicht den Drucker, IPP ist am Drucker eingeschaltet und der Drucker nimmt PDF direkt an.

Ältere Geräte (z. B. Xerox WorkCentre 7556) sprechen nur IPP 1.1 und bieten über IPP keine Papiersorten an. Bei Xerox-Geräten setzt die App darum vor
das PDF einen Xerox-PJL-Kopf mit `OID_ATT_DEFAULT_MEDIUM_TYPE` (Vorgabe `HeavyGlossy` = schweres Hochglanzpapier, gestrichen) und Duplex und schickt
beides als `application/octet-stream` über IPP. Am Drucker muss ein Fach mit dieser Papiersorte belegt sein. Mit dem WorkCentre 7556 getestet (Dez. 2026).
Eigene Papiersorten des Xerox («Benutzerdefiniert 1–7», im PJL-Kopf `Custom1`–`Custom7`) lassen sich am Drucker umbenennen. Unter «Eigene Papiernamen»
trägt man je Drucker denselben Namen ein; er erscheint dann in der Papierliste und beim Auftrag, z. B. «A4, Hochglanz 120G (Custom1)».

Jeder Drucker hat einen **Anzeigenamen** (z. B. «Drucker Sekretariat»), den die Mitarbeiter beim Auftrag sehen.

**Meine Druckaufträge** (`printqueue.php`): Nach «Auf dem Drucker drucken» landet man auf der Warteschlange der eigenen Ausdrucke. Die App fragt
den Drucker per IPP (Get-Jobs) nach dem Zustand (wartet, wird gedruckt, angehalten, gedruckt) und zeigt, wie viele Aufträge davor sind.
Solange etwas wartet, lädt die Seite alle 15 Sekunden neu und zeigt, wer per E-Mail benachrichtigt wurde.

**E-Mail «Druckaufträge warten»**: Geht beim Drucken und danach täglich ab 7 Uhr hinaus, solange noch Aufträge im Drucker liegen. Empfänger im Portal:
alle mit dem Recht `admin` des Plugins (auch über Sonderrechte; Scope `users:read`), dazu weitere Adressen. Eigenständig nur die eingetragenen Adressen
(PHP `mail()`). Betreff und Text sind unter Verwaltung → Drucker editierbar, mit den Platzhaltern `{liste}`, `{anzahl}`, `{warteschlange}`, `{datum}`.
Versand im Portal über `POST /mail` (Scope `mail:send`). Die tägliche Prüfung läuft nach einem Seitenaufruf. Im Portal stösst sie easychurch
zusätzlich täglich um 7:30 an (`tasks` in `plugin.json`, sichtbar unter System → Geplante Aufgaben). Eigenständig oder mit einem easychurch ohne
diesen Tab über die Aufgabenplanung: `php cron.php` (z. B. täglich 7:30, `--jetzt` erzwingt die Prüfung).

Die Einstellung heisst `printers` (Liste). Die frühere Einstellung `printer` (ein Drucker, bis 1.1.x) wird automatisch übernommen.

## QR-Code «Willkommen» und Statistik
Der QR-Code jeder Karte zeigt auf `<Adresse>/welcome?cardnumber=2026-04-0016` (das Design steckt in der Nummer). Die App zählt den Scan und leitet
dann auf die Adresse weiter, die in der Verwaltung bei der Karte unter «Weiterleitung nach dem Scan» steht (zum Beispiel
`https://www.pfimi-sg.ch/welcome-04`). Angehängt werden nur `utm_source=karte&utm_medium=qr&utm_campaign=karte-04`, nie die Kartennummer.
Ist nichts eingetragen, zeigt die App eine einfache Willkommensseite. Die Weiterleitung lässt sich jederzeit ändern, auch für schon gedruckte Karten.
Ältere Adressen `welcome/NN?cardnumber=…` funktionieren weiter. Die Zahlen je Kartentyp (gedruckt, Scans, gescannte Karten, eingelöst) stehen in der Verwaltung.
Die Adresse muss ohne Anmeldung erreichbar sein, also die Plugin-Adresse `…/easychurch/plugins/contactcards`, nicht die Portal-Seite `…/apps/contactcards`.

## Willkommensseiten
Ohne eingestellte Weiterleitung zeigt `welcome` eine eigene Seite zur Karte (Gestaltung nach pfimi-sg.ch, `landing.css`): Foto, Einleitung, drei Punkte,
Schritte für den ersten Besuch mit Zeit, Adresse, Route und Kalenderdatei (`ics.php`), häufige Fragen, Kontakt und Bibelvers.
Texte: `src/landing-defaults.php` (Vorschläge). In der Verwaltung (Statistik-Tabelle → «Bearbeiten», `page.php`) lässt sich jedes Feld ändern.
Die Gemeindeangaben (Zeit, Adresse, Geschenk, Livestream, Ansprechperson, Telefon, E-Mail) gelten für alle Seiten einer Sprache.
**Entwurfsstatus:** Erfundene Vorschläge sind Entwürfe und erscheinen gelb mit dem Hinweis «Die gelb eingefärbten Daten sind Entwurfsdaten für die Vorschau …».
Ein Feld gilt als freigegeben, wenn es in der Verwaltung angehakt ist («Speichern und alles freigeben» setzt alle). Leere Felder erscheinen nicht.
Vorschau für Admins ohne Zählung und ohne Weiterleitung: `welcome/NN?preview=1`.

## Nummern
`Jahr-Design-Laufnummer`, z. B. `2026-01-0001`; Zähler je Jahr und Design. Auf dem Gutschein steht zusätzlich
eine Prüfziffer (Luhn). Gültig bis Ende des Folgejahres.

## Einlösen (Cafeteria)
Eigenständig: zwei Zugänge mit eigenem PIN (6 bis 12 Ziffern), am Server setzen oder ändern:

    php bin/set-pin.php              «admin»: Verwaltung und Einlösen
    php bin/set-pin.php cafeteria    «cafeteria»: nur Einlösen

Danach den Code auf dem Gutschein scannen und «Cafeteria: anmelden» wählen, oder `/login.php` öffnen und die
Nummer von Hand eingeben. Die Anmeldung gilt 4 Stunden. Nach 5 Fehlversuchen pro Gerät (30 insgesamt) ist die Anmeldung
15 Minuten gesperrt. Öffentlich nur mit HTTPS betreiben. Im Plugin öffnet das Cafeteria-Team die App im Portal (Recht `redeem`).

## Verwaltung
Startseite → «Admin-Login» (eigenständig) oder im Portal mit dem Recht `admin`. Dort: vorgeschlagenes Set, Standard-Justierung,
Texte für alle Karten, Texte/Farbe/Foto je Karte, neue Karten und eigene Fotos. Das Layout ist nicht änderbar.
Vorgaben stehen in `src/content.php`, Änderungen in der Datenbank, eigene Fotos in `<Datenordner>/photos`.
Karten werden nicht gelöscht, nur ausgeblendet (gedruckte Gutscheine verweisen darauf).

Gutschein: Foto `assets/photos/voucher.jpg` und Schriftzug `brand/photos/voucher-claim.png` im Datenordner (siehe oben).

## Mehrsprachige Karte
Das Foto der Karte 11 mit den fünf Sprachzeilen ist ein fertiges Bild (`assets/photos/sprachen.jpg`), weil TCPDF Arabisch, Amharisch und
Tamil nicht richtig setzt. Nach einer Änderung in `bin/languages.html` neu erzeugen: in Chrome headless mit `--window-size=1760,800 --screenshot`
aufnehmen und auf 1760 × 644 px zuschneiden. Die Willkommensseite der Karte 11 zeigt dasselbe Foto ohne
Schrift (`assets/photos/sprachen-web.jpg`, verkleinert aus `bin/languages-photo.jpg`), damit der Titel lesbar bleibt.

## Vorschau am Bildschirm
`src/preview.php` baut die Büchlein-Ansicht der Druckseite mit denselben Massen wie `PdfBuilder`. Ändert sich dort das Layout, auch hier anpassen.

## Noch offen
- Die Fotos sind teils KI-Entwürfe und vor dem echten Druck zu ersetzen.
- Wortlaut der Bibelverse und der Übersetzungen auf Karte 11 prüfen.
- `users:read` (Benutzerliste) und `mail:send` sind als Adapter vorbereitet, aber nicht freigeschaltet.

## Lizenz
[PolyForm Noncommercial License 1.0.0](LICENSE), wie easychurch. Erlaubt ist jede nicht-kommerzielle Nutzung, ausdrücklich auch durch Kirchen,
Vereine und andere gemeinnützige Organisationen. Kommerzielle Nutzung braucht eine eigene Lizenz – Anfrage an info@easychurch.ch.
Nicht unter dieser Lizenz: die Logos und der Schriftzug der Gemeinde (nicht im Repository), Montserrat (SIL Open Font License), TCPDF (LGPL).
