# Changelog

Alle Änderungen am Matomo-AddOn für REDAXO. Die Versionen sind absteigend sortiert.

## 2.18.0 – 2026-12-24
- **Info Center 3**: Das Widget wird im Info Center ab 3.0 isoliert dargestellt (Shadow DOM), lädt erst beim Öffnen des Info Centers und nutzt eigene Dateien statt Inline-Stil und -Script (`assets/matomo-info-center.css`, `assets/matomo-info-center.js`). Neue, kompaktere Darstellung: Domain, Besuche, Vergleich zur Vorwoche und Sparkline je Website
- Mit info_center 3 steht das Widget auch auf der Website zur Verfügung (für angemeldete Redakteure mit dem Recht `matomo[overview]`). Mit info_center 2.x bleibt alles wie bisher

## 2.17.2 – 2026-12-14
- Sprachdateien aufgeräumt: alle doppelten Schlüssel in de und en entfernt. Wo sich die Texte unterschieden, bleibt der bisher angezeigte (REDAXO nimmt den letzten Eintrag) – in der Oberfläche ändert sich nichts
- Alle Sprachdateien auf demselben Stand: de, en, es und sv haben dieselben 583 Schlüssel. Ergänzt: „Socket Timeout“ und der cURL-Hinweis auf Englisch, die Dashboard-Texte auf Deutsch
- Spanisch und Schwedisch vollständig übersetzt (bisher nur 16 bzw. 22 Texte, der Rest erschien auf Englisch). Fehler in den alten Texten korrigiert

## 2.17.1 – 2026-12-14
- **KI-Assistenten an Matomo melden**: Neue Option unter Konfiguration. Abrufe von ChatGPT-User, Claude-User, Perplexity-User & Co. führen kein JavaScript aus und fehlten bisher im Tracking. REDAXO meldet sie jetzt serverseitig an Matomos Bericht „KI-Assistenten“ (Core-Plugin BotTracking) mit URL, HTTP-Status, Antwortgröße und Antwortzeit. Neue Methoden `Tracker::isAiAssistant()` und `Tracker::trackAiAssistantRequest()`
- **Fix server-seitiges Tracking**: Auf Servern mit `arg_separator.output = &amp;` kam bei Matomo nur der erste Parameter an (`idsite`), alle server-seitigen Seitenaufrufe und Events gingen verloren. Der Trenner ist jetzt fest `&`
- **Domains-Seite: Hinweis „Datenschutz & Consent“ überarbeitet**: keine Warnung mehr. Ist Consent Manager oder Consent Kit aktiv, zeigt das Feld das Tool und ob Matomo dort registriert ist; sonst empfiehlt es beide Tools. Der veraltete Hinweis, der Tracking-Code müsse manuell in die Templates, entfällt – das AddOn registriert Matomo samt Tracking-Code im Consent-Tool (Seite „Einrichtung“)
- Consent Kit wird auf der Domains-Seite erkannt (bisher nur Consent Manager)
- Doppelte Sprachschlüssel zum Consent-Hinweis und zum Tracking-Code entfernt (Bezeichnung des Code-Felds, „nicht gefunden“, Titel, Site-ID – de und en widersprachen sich)
- Consent-Feld: Ist Matomo im Tool noch nicht registriert, heißt es „lässt sich … einbinden“ statt „wird … eingebunden“. Die Labels registriert/nicht registriert kommen aus der Einrichtung

## 2.17.0 – 2026-12-09
- **Neue Einstellungsseite „Auswertung“** (nur Admins): legt fest, was die Übersicht zeigt – für alle AddOn-Nutzer konfigurierbar, ohne Code
- **Kennzahlen wählbar, auch je Website**: 20 Kennzahlen aus Matomo (Besuche, Seitenaufrufe, Downloads, Suchen, Absprungrate, wiederkehrende Besuche, Anteile nach Herkunft u. a.), als Standard und je Website. „Alle Websites“ führt die Auswahl zusammen. Zusatzdaten werden nur abgefragt, wenn eine gewählte Kennzahl sie braucht
- **Inhalts-Browser**: alle aufgerufenen Inhalte mit Label, Filter je Label, Suche, Sortierung (Aufrufe, Besuche, Verweildauer, Titel), Link zur Seite und zum Bearbeiten. Labels kommen aus URL-Profilen des URL-AddOns (z. B. News, Termine), aus Regeln auf Feldern des Datensatzes (z. B. Kategorie 6 → „Veranstaltungsbericht“, auch bei Feldern mit mehreren Werten), aus Adressmustern und für normale Artikel aus einem eigenen Label. Mehrere Adressen eines Inhalts (alte `?id=`-Adressen, Parameter) werden zusammengefasst
- **Neue Abschnitte**: Website-Suche, Downloads, ausgehende Links (einzeln abschaltbar)
- **PDF-Bericht** (mit dem AddOn pdfout): Kennzahlen mit Vergleich, Verlauf, Inhalte je Label mit Top 10, Herkunft, Geräte, Länder, Suche, Downloads; Titel und Fußzeile einstellbar
- **Neue Zeiträume**: „Letzte 90 Tage“ und „Letzter Monat“ (abgeschlossener Vormonat, für Monatsberichte)

## 2.16.2 – 2026-10-26
- **JavaScript-Proxy übergibt die echte Besucher-IP**: Bisher kam nur `X-Forwarded-For` bei Matomo an, das Matomo ohne eigene Proxy-Konfiguration ignoriert – alle über den Proxy getrackten Besuche hatten die IP des REDAXO-Servers (falsche Standorte, zusammengelegte Besucher). Der Proxy sendet die IP jetzt wie der offizielle Matomo Tracker Proxy als `cip` mit dem Token aus der Einrichtung, auch in Sammelanfragen
- **Lange Tracking-Anfragen** (über 2000 Zeichen, vom Tracker per POST gesendet) gingen über den Proxy verloren, weil der `Content-Type` fehlte
- Parameter, die Matomo nur mit Token annimmt (`cip`, `token_auth`, `cdt`, `cdo`, Ortsangaben), werden aus Besucher-Anfragen entfernt, damit sich über den Proxy keine IP, Zeit oder Herkunft fälschen lässt. Der Proxy-Test aus dem Backend lädt bei abgeschaltetem Proxy nur noch das Script
- README: Anleitung, wie andere Systeme (TYPO3, WordPress …) per Matomo Tracker Proxy über die eigene Domain tracken

## 2.16.1 – 2026-10-26
- **Zugeordnete Websites ohne YRewrite-Domain**: Wer einen Zugang mit fest zugeordneten Websites hat, sah „Keine Domains verfügbar“, wenn die Website keine YRewrite-Domain dieser Installation war (z. B. eine extern betreute Website im selben Matomo). Einzeln zugeordnete Websites erscheinen jetzt in Übersicht, Statistik und Widgets, unabhängig von YRewrite
- **Neue Domain ohne YRewrite**: Eine unter „Domains“ angelegte Website ohne passende YRewrite-Domain fehlte in der Übersicht. Sie wird jetzt automatisch unter „Weitere Websites in der Übersicht“ freigeschaltet
- Website-Filter stürzte ohne Host der YRewrite-Default-Domain ab (z. B. in Konsole und Cronjob)

## 2.16.0 – 2026-09-23
- **Info-Center-Widget neu**: zeigt die Domain-Statistiken der Übersicht kompakt – je Website Besuche der letzten 7 Tage mit Sparkline und Vergleich zur Vorwoche sowie „Öffnen“ mit Auto-Login bzw. Token des aktuellen Benutzers. Lädt die Zahlen nach dem Rendern über die Stats-API (Server-Cache), blockiert das Info-Center also nicht. Das alte Widget (Top 3 Websites, Besucher heute) entfällt

## 2.15.1 – 2026-09-23
- **Top-Seiten mit Artikelnamen**: Pfade werden über YRewrite zu REDAXO-Artikeln aufgelöst, der Artikelname steht vor dem Pfad; „/“ heißt „Startseite“ bzw. zeigt den Startartikel

## 2.15.0 – 2026-09-23
- **Besuche nach Zeit**: neue Karte in der Übersicht mit Säulen nach Tageszeit und Wochentag
- **Eindeutige Besucher**: „Dieser Monat“ und „Dieses Jahr“ nutzen Matomos Kalenderperioden und liefern damit eindeutige Besucher; neuer Zeitraum „Diese Woche“. Für „Letzte 7/30 Tage“ berechnet Matomo keine eindeutigen Besucher, die Kachel erklärt das
- **Fix**: Balken in den Listen waren unsichtbar (Inline-Element ohne Breite)

## 2.14.0 – 2026-09-23
- **Ein Matomo-Konto je Rolle**: In Schritt 5 lässt sich für eine REDAXO-Rolle ein gemeinsames Matomo-Konto anlegen (Rolle, Benutzername, E-Mail, Websites). Alle Mitglieder nutzen es für „Matomo öffnen“, Auto-Login und die Übersicht; persönliche Zugänge haben Vorrang. Die Zugangstabelle zeigt, wer über ein Rollen-Konto abgedeckt ist
- **Übersicht**: Balkenlisten zeigen Anteile an allen Besuchen mit Prozentwert statt relativ zum größten Wert; Herkunft und Geräte mit festen Farben je Kategorie und Anteilsleiste
- **Mehrere REDAXO-Installationen an einem Matomo**: Existiert in Matomo bereits ein Konto mit gleichem Login und gleicher E-Mail (andere Installation), wird kein Duplikat angelegt; die Einrichtung zeigt das an und der Benutzer verknüpft das Konto auf der Übersicht mit seinem Matomo-Passwort („Konto verknüpfen“). README: Hinweise zu Admin-Reset (verwirft Tokens aller Installationen) und „alle Websites“ im geteilten Matomo

## 2.13.0 – 2026-09-23
- **Weitere Websites in der Übersicht**: Unter Konfiguration lassen sich Matomo-Websites freischalten, die nicht zu den YRewrite-Domains dieser Installation gehören (z. B. extern betreute Seiten im selben Matomo). Sie erscheinen in Übersicht, Widgets und Domain-Filter; Website-Rechte je Benutzer gelten weiterhin

## 2.12.0 – 2026-09-23
- **Zugänge je REDAXO-Rolle**: In Schritt 5 lassen sich persönliche Zugänge für alle Benutzer einer Rolle auf einmal anlegen (nur mit gültiger E-Mail, bereits vorhandene werden übersprungen), wahlweise beschränkt auf ausgewählte Websites. Die Zugangstabelle zeigt die Rollen der Benutzer

## 2.11.2 – 2026-09-23
- **Fix**: Fehlt ein Matomo-Benutzer zu einem gespeicherten Zugang (z. B. direkt in Matomo gelöscht), brach der Abgleich beim Laden der Einrichtung mit „Zugang konnte nicht angelegt werden: User … doesn't exist“ ab. Solche Zugänge werden jetzt in der Tabelle markiert und lassen sich neu anlegen oder entfernen

## 2.11.1 – 2026-09-23
- **Fix**: Leserecht auf „alle Websites“ ist in Matomo ein Schnappschuss; später angelegte Websites fehlten dem Benutzer (Fehler „benötigt view-Zugriff für Webseite id = …“ beim Öffnen). Zugänge mit „alle“ werden jetzt abgeglichen: beim Anlegen/Importieren von Domains über das AddOn, beim Aufruf der Einrichtung bei geänderter Website-Liste und per Knopf „Website-Rechte abgleichen“

## 2.11.0 – 2026-09-22

Sammelrelease: fasst alle Neuerungen seit 2.5.0 zusammen (die Zwischenversionen 2.5.0 bis 2.10.2 werden aus dem Installer entfernt). Die Einzelheiten und Korrekturen stehen in den Einträgen darunter.

- **Einrichtung in fünf Schritten** statt zweier sich überschneidender Seiten: Bereitstellen, Verbindung, Websites, Consent-Tool, persönliche Zugänge
- **Ein API-Token**, auf Wunsch direkt aus Matomo-Login und Passwort erzeugt (Passwort wird nicht gespeichert); Superuser-Reset bei verlorenem Passwort (lokale Installation)
- **Persönliche Zugänge**: eigenes Matomo-Konto je REDAXO-Benutzer mit Passwort, Token und Auswahl der sichtbaren Websites; „Mein Matomo-Zugang“ auf der Übersicht zum Anzeigen und Ändern des Passworts
- **Auto-Login** über Matomos logme mit dem eigenen Konto, Aktivierung per Klick
- **Consent-Registrierung** in consent_kit und consent_manager
- **Neue Übersicht**: Kennzahlen mit Vorperiode, Verlauf, Top-Seiten, Herkunft, Geräte, Länder, Domain-Tabelle; Filter nach Domain und Zeitraum; nicht blockierend mit Server-Cache
- **ProfessionalServices** wird bei lokaler Installation automatisch deaktiviert

## 2.10.2
- **Fix**: Der obere Knopf „Matomo öffnen“ zielte ohne Website-Einschränkung fest auf Site-ID 1; existiert die nicht, schlug die Anmeldung fehl. Ohne gewählte Domain öffnet Matomo jetzt die Standard-Website des Benutzers

## 2.10.1
- Der Auto-Login-Block in Einrichtung Schritt 5 erscheint jetzt unabhängig von Verbindung und Superuser-Token, die Aktivierung braucht keine API

## 2.10.0
- **Auto-Login zurück**: „Matomo öffnen“ meldet Redakteure über Matomos logme-Funktion mit ihrem eigenen Konto an (POST, reguläre Session). Einrichtung Schritt 5 aktiviert `login_allow_logme = 1` bei lokaler Installation per Klick (Matomo-Konsole `config:set`, ersatzweise Datei), bei externem Matomo per Bestätigung. Ohne Auto-Login bleibt der Token-Zugang

## 2.9.0
- **Passwort je Zugang gespeichert und änderbar**: Das beim Anlegen erzeugte Matomo-Passwort wird zum Zugang gespeichert; „Mein Matomo-Zugang“ zeigt es auf Klick und ändert es über die Matomo-API mit dem eigenen Token. Funktioniert bei lokalem und externem Matomo, ohne Datenbank- oder CLI-Zugriff. Zugänge aus älteren Versionen ohne Passwort werden beim ersten Ändern mit gleichem Login neu angelegt
- **ProfessionalServices aus**: Bei lokaler Installation wird Matomos Werbe-Plugin „ProfessionalServices“ automatisch deaktiviert
- **E-Mail Pflicht**: Zugänge werden nur für REDAXO-Benutzer mit gültiger E-Mail-Adresse angelegt (Matomo verlangt je Benutzer eine eindeutige Adresse); die Einrichtung markiert Benutzer ohne Adresse, keine erzeugten Ersatzadressen mehr

## 2.8.2
- **Passwort setzen über Matomo selbst**: Admin-Reset und „Mein Matomo-Zugang“ nutzen jetzt bevorzugt `bin/matomo-user-password.php` per PHP-CLI, das Matomo bootstrappt und dessen UsersManager-API mit Matomos eigener Datenbankverbindung verwendet. Der direkte Datenbankzugriff bleibt als Fallback; Fehlermeldungen nennen beide Wege

## 2.8.1
- **Passwort-Reset**: Verbindung zur Matomo-Datenbank probiert bei „localhost“ zusätzlich TCP (127.0.0.1) und umgekehrt; die Fehlermeldung nennt Konfigurationsdatei, Benutzer, Datenbank, Passwortlänge und alle Versuche
- **Konfiguration**: optionale manuelle Zugangsdaten zur Matomo-Datenbank für den Passwort-Reset

## 2.8.0
- **Mein Matomo-Zugang** auf der Übersicht: Redakteure sehen Benutzername und sichtbare Websites, gelangen zur Matomo-Anmeldung und setzen sich bei lokaler Installation selbst ein Matomo-Passwort
- README: Grenze des Token-Zugangs dokumentiert (kein Login, URLs ohne Token landen auf der Anmeldeseite)
- **Fix Admin-Reset**: config.ini.php wird wie von Matomo gelesen (maskierte Anführungszeichen und Backslashes im Passwort, `unix_socket`, `port`); bisher scheiterte die Datenbankverbindung bei Passwörtern mit Sonderzeichen

## 2.7.2
- Auswahl der sichtbaren Websites je Benutzer nutzt den Bootstrap-Selectpicker (Alle auswählen, Zähler, Platzhalter „Alle Websites“) statt eines nativen Multiselects

## 2.7.1
- **Serverlast der Übersicht**: Abschnitte laden nacheinander statt parallel, Antworten werden serverseitig gecacht (10 Minuten, abgeschlossene Zeiträume 6 Stunden), Auto-Refresh alle 15 Minuten nur bei sichtbarem Tab, weniger Matomo-Requests je Abschnitt (kein separater Goals-Aufruf, kleinere Listen)
- Kennzahl „Conversions“ heißt jetzt „Besuche mit Conversion“ (aus VisitsSummary)

## 2.7.0
- **Übersicht neu**: Kennzahlen mit Vergleich zur Vorperiode, Verlaufsdiagramm mit Hover-Tooltip und Tabellenansicht, Top-Seiten, Herkunft (Typen und Websites), Geräte, Länder, Domain-Tabelle; Dark Mode
- **Filter** nach Domain und Zeitraum, Auswahl bleibt gespeichert; „Matomo öffnen“ folgt dem Domain-Filter
- **Nicht blockierend**: Seite rendert sofort, Abschnitte laden parallel per API nach (`matomo_stats`, gebündelte Matomo-Bulk-Requests, Session wird freigegeben)
- **Fix**: YRewrite-Domainfilter vergleicht Hosts ohne Port und `www.` (Domains mit Port wurden ausgeblendet)

## 2.6.2
- **Korrektur zu 2.6.1**: Es gibt kein „consent_manager 6“, consent_manager bleibt wie es ist. Stattdessen wird consent_kit unter dem alten (`KLXM\ConsentKit`) und dem neuen Namespace (`FriendsOfRedaxo\ConsentKit`) unterstützt

## 2.6.1
- consent_kit-Anbindung über eine gemeinsame Repository-Erkennung (siehe 2.6.2)

## 2.6.0
- **Admin-Reset**: Passwort des Matomo-Superusers und API-Token bei lokaler Installation direkt zurücksetzen (Einrichtung, Schritt 2); alte Tokens werden verworfen
- **Sichtbare Websites je Benutzer**: Persönliche Zugänge lassen sich auf ausgewählte Matomo-Websites beschränken; gilt in Matomo (Leserecht je Website) und für Übersicht und Widgets in REDAXO

## 2.5.2
- **Fix Site-Namen**: Der YRewrite-Import nutzte das Seitentitel-Schema der Domain (z. B. `%T / %SN`) als Matomo-Site-Name. Jetzt ist der Host der Site-Name; bereits falsch benannte Sites werden beim Aufruf von Einrichtung oder Domains automatisch umbenannt (mit Hinweis)
- Übersicht zeigt in der Spalte „Domain“ den Host, der Matomo-Name steht darunter

## 2.5.1
- **Fix Multidomain in consent_manager**: Der Dienst „matomo“ trug nur eine Site-ID. Der Tracking-Code wählt die Site-ID jetzt zur Laufzeit anhand des Hostnamens, eine neu angelegte Gruppe „statistics“ wird allen Domains zugeordnet
- **Fix YRewrite-Import**: Domain-Titel mit Platzhaltern (z. B. `%T / %SN`) werden nicht mehr als Matomo-Site-Name übernommen, stattdessen der Host

## 2.5.0
- **Einrichtung in fünf Schritten**: Die Seiten „Matomo-Setup“ und „Konfiguration“ überschnitten sich (URL, Pfad, Token doppelt). Jetzt: eine geführte Einrichtungsseite (Bereitstellen, Verbindung, Websites, Consent-Tool, Zugänge) und eine Konfigurationsseite nur für Tracking-/Datenschutz-Optionen
- **Ein API-Token**: Admin- und User-Token zusammengelegt (der User-Token fiel ohnehin auf den Admin-Token zurück). Token wird auf Wunsch direkt aus Matomo-Login und Passwort erzeugt, Passwort wird nicht gespeichert
- **Persönliche Zugänge statt Auto-Login**: Je REDAXO-Benutzer ein Matomo-Benutzer mit Leserecht plus App-Token; „Matomo öffnen“ nutzt Matomos Token-Zugang. Der `logme`-Auto-Login samt Patch der `config.ini.php` und gespeichertem Matomo-Passwort ist entfernt
- **Consent-Registrierung**: Matomo per Klick in consent_kit (Preset + Domain-Varianten) oder consent_manager (Gruppe „statistics“, alle Sprachen) anlegen
- **Fix**: Die Konfigurationsseite speicherte `ssl_verify`, gelesen wurde `verify_ssl` – die Einstellung war wirkungslos. Jetzt einheitlich `verify_ssl` (Update migriert den Wert)
- **Fix**: `api_timeout` wurde gespeichert, aber die API nutzte fest 10 Sekunden

## 2.4.0
- **Server-Side Page Tracking**: REDAXO sendet bei jedem Frontend-Aufruf einen direkten Request an die Matomo Tracking API – ohne JavaScript, ohne Cookies, ohne Adblocker-Problem
- **Bot-Filter**: Automatische Erkennung und Filterung von 30+ bekannten Crawler- und Bot-User-Agents
- **HTTP-Referer**: Referer-Header wird automatisch an Matomo weitergeleitet
- **YCom-Integration**: Eingeloggte YCom-Benutzer werden als User-ID getrackt (Cross-Device)
- **`MatomoTrack`-Facade**: Neue statische Hilfsklasse `MatomoTrack` für bequemes Tracking aus Modulen, Plugins und rex_api-Funktionen – Events, Downloads, Outbound-Links, Suche, Ziele, Page Views per einzeiligem Aufruf
- **`trackDownload()` / `trackOutboundLink()`**: Neue Methoden direkt im `Tracker`
- **Browser-Event-Tracking** (`matomo-events.js`): Leichtgewichtiges Script, das Downloads, externe Links und Formular-Versendungen automatisch erkennt und über den REDAXO-Server an Matomo meldet – kein Matomo-JS nötig
- **`data-matomo-event`-Attribut**: Beliebige HTML-Elemente können Custom-Events per Data-Attribut auslösen (kein JS nötig)
- **`MatomoEventApi`**: Neuer REDAXO-API-Endpunkt, der Browser-Events als JSON entgegennimmt und serverseitig an Matomo weiterleitet (`POST index.php?rex-api-call=matomo_event`)
- **Zwei neue Einstellungen**: "Server-seitiges Tracking" (mit Site-ID) und "Browser-Event-Tracking aktivieren"

## 2.1
- **YRewrite Integration**: Vollständige Integration mit YRewrite AddOn (nun erforderlich)
- **Automatische Domain-Filterung**: Zeigt nur YRewrite-Domains in der Übersicht (+ Standard-Domain)
- **Smart Domain Import**: Import von YRewrite-Domains in Matomo mit Auswahl-Interface
- **Info-Center Widget**: Kompakte Matomo-Statistiken im REDAXO Info-Center (nur für Benutzer mit `matomo[overview]` Berechtigung)
- **Dashboard Widget**: Erweiterte Matomo-Statistiken im REDAXO Dashboard AddOn (Top 5 Websites, Tabellen-View)
- **Domain-Löschung**: Entfernung von Domains aus Matomo mit Sicherheitsbestätigung
- **Intelligente Duplikatserkennung**: Verhindert Import bereits vorhandener Domains
- **Vollständige Internationalisierung**: Alle Texte professionell übersetzt
- **Verbesserte UX**: Benutzerfreundliche Dialoge und aussagekräftige Statusmeldungen
- **Saubere Architektur**: YRewrite als Dependency für konsistente Multi-Domain-Verwaltung

## 2.0
- **Auto-Login System**: Nahtloser Matomo-Zugang ohne manuelle Anmeldung
- **Top 5 Seiten Feature**: Zeigt meistbesuchte Seiten der aktuellen Woche
- **Externe Matomo Unterstützung**: Vollständige Integration externer Matomo-Installationen
- **Enhanced Overview Page**: Erweiterte Statistiken mit Trend-Anzeige
- **Automatische Konfiguration**: Auto-Login kann automatisch in Matomo konfiguriert werden
- **Verbessertes UI**: Einheitliches Panel-Design und bessere Benutzerführung
- **Namespace Migration**: Vollständige Migration zu FriendsOfRedaxo\Matomo Namespace
- **Dashboard Entfernung**: Fokus auf streamlined Overview-basierte Ansätze
