# Plan: Bricks, ein schneller Website-Builder für WordPress

Stand: 29.12.2026. Was entschieden ist und warum, steht in
[ENTSCHEIDUNGEN.md](ENTSCHEIDUNGEN.md).

## Kurzfassung

Bricks ist ein kostenloser visueller Website-Builder für Agenturen und
Freelancer, mit einem eigenen, empfohlenen Theme. Langfristig soll er Elementor
und Bricks Builder ablösen.

Der Unterschied zu beiden: Die Seite wird beim Speichern einmal in fertiges HTML
und CSS übersetzt. Beim Aufruf muss WordPress nichts mehr zusammenbauen.

Version 1.0 umfasst die ganze Website, WooCommerce und den Import bestehender
Seiten. Das ist viel. Deshalb gibt es vorher Vorabversionen, die erste, sobald
sich einzelne Seiten bauen lassen.

## Ausgangslage

### Was Elementor-Seiten heute übertragen

Sechs Startseiten, gemessen am 29.12.2026 von einem Server in Frankfurt, je ein
Abruf. Größen sind komprimiert und umfassen alles, was die Seite per `<link>` und
`<script src>` einbindet, also auch Theme und andere Plugins.

| Seite | Erste Antwort | HTML-Elemente | CSS | JavaScript |
|---|---|---|---|---|
| Seite A | 0,61 s | 617 | 21 Dateien, 116 KB | 24 Dateien, 369 KB |
| Seite B | 0,75 s | 604 | 33 Dateien, 154 KB | 22 Dateien, 345 KB |
| Seite C | 1,03 s | 2.086 | 45 Dateien, 103 KB | 38 Dateien, 339 KB |
| Seite D | 1,37 s | 425 | 24 Dateien, 86 KB | 14 Dateien, 224 KB |
| Seite E | 1,09 s | 610 | 36 Dateien, 110 KB | 26 Dateien, 298 KB |
| Seite F | 0,91 s | 299 | 15 Dateien, 114 KB | 11 Dateien, 347 KB |

Startseite F enthält selbst keinen Elementor-Inhalt, Elementor ist dort nur
aktiv. Trotzdem liegen CSS und JavaScript auf dem Niveau der anderen Seiten.

Die Antwortzeit wird der Builder allein nur teilweise verbessern. Eine frühere
Analyse einer großen Seite zeigte, dass sie vor allem beim Laden von WordPress
und den Plugins entsteht.

### Welche Elemente wirklich genutzt werden

Gezählt in den veröffentlichten Elementor-Daten von vier dieser Seiten (B bis E),
zusammen rund 4.100 Widgets:

| Element | Anzahl |
|---|---|
| Überschrift | 1.026 |
| Text | 971 |
| Bild | 520 |
| Trennlinie | 336 |
| Abstand | 242 |
| Button | 200 |
| Video | 166 |
| Icon-Liste | 60 |
| Shortcode | 36 |
| HTML | 35 |
| Bild-Box | 34 |
| Formular | 24 |
| Icon-Box | 16 |

Die ersten sieben decken rund 84 % ab, alle 13 rund 89 %. Selten eingesetzt, aber
für eine komplette Website nötig: Menü, Suche, Social Icons, Galerie/Karussell,
Akkordeon und Beitragslisten. Popup-Vorlagen liegen auf 15 von 44 abgefragten
Seiten, WooCommerce ist auf 14 von 46 aktiv.

## Architektur

### Speichern und Ausliefern

1. Die Seite liegt als JSON-Baum in einem versteckten Beitragstyp, als Kind der
   eigentlichen Seite. Revisionen und Export kommen damit von WordPress.
2. Beim Speichern entstehen HTML in `post_content` und eine CSS-Datei je Seite,
   deren Name aus dem Inhalt berechnet wird. Caches können sie dauerhaft halten.
3. Beim Aufruf liefert WordPress nur das fertige HTML aus. Dynamische Teile wie
   Beitragslisten, Formulare oder der Warenkorb stehen als Block-Platzhalter darin
   und werden einzeln ausgewertet.

Der JSON-Baum liegt bewusst nicht in den Post-Metadaten der Seite: WordPress lädt
dort bei jedem Aufruf alle Einträge mit, auch wenn niemand sie braucht.

Wird das Plugin abgeschaltet, bleiben Texte, Bilder und Struktur stehen. Das
Aussehen aus der CSS-Datei geht dabei verloren, Formulare und Listen auch.

### Kennungen im Code

Der Produktname steht nur in der Oberfläche. Ordner, Präfixe, Beitragstypen,
REST-Routen und CSS-Klassen bekommen neutrale Kennungen: `goo1-builder`, `gwb_`
und `Goo1\Builder`. So läuft das Plugin neben einem installierten Bricks Builder,
ohne dass sich beide in die Quere kommen.

### Editor

- Die Arbeitsfläche ist ein iframe mit der echten Seite samt Theme.
- Statische Elemente rendert der Browser sofort. Ein Serveraufruf pro Änderung
  wäre zu langsam: Auf einer großen Seite brauchte schon eine einfache
  REST-Anfrage nach der Optimierung noch rund 0,3 s.
- Damit Editor und Website nicht auseinanderlaufen, gibt es je Element nur eine
  Beschreibung, die TypeScript und PHP beide auswerten. Gemeinsame Testfälle
  vergleichen die Ausgabe Zeichen für Zeichen.
- TypeScript mit Preact, gebaut mit esbuild. Geladen wird das nur im Editor.
- Kunden bekommen eine einfache Ansicht, in der sie nur Texte und Bilder ändern.

### Eigene Elemente für Entwickler

Ein Element ist eine JSON-Beschreibung in einem Plugin oder Child-Theme, dazu eine
Zeile PHP zum Anmelden ([Format](FORMAT.md)). Eine PHP-Klasse wie ursprünglich
geplant könnte der Editor nicht im Browser rendern. Die Bedienfelder entstehen aus
der Beschreibung, CSS und JavaScript laden nur auf Seiten, die das Element verwenden.
Die mitgelieferten Elemente nutzen dieselbe Schnittstelle. Elemente, die PHP beim
Aufruf brauchen, etwa Beitragslisten und Formulare, kommen ab M6 als dynamische Blöcke dazu.

### Gestaltung

- Globale Farben, Schriften und Abstände als CSS-Variablen.
- Wiederverwendbare Klassen, damit gleiche Karten nicht zwanzigmal gestaltet werden.
- Drei Bildschirmgrößen in Version 1, dazu fließende Schriftgrößen.
- Builder-CSS mit doppelter Klasse statt Cascade Layer, damit es sich auch gegen
  fremde Themes durchsetzt. Messung in [M0.md](M0.md).
- Schriften lokal vom eigenen Server, nicht von Google.

### Shop

- Eigenes Modul, das ohne WooCommerce nichts lädt.
- Vorlagen für Produktseite und Produktlisten werden wie Seiten übersetzt; Preis,
  Bestand und Varianten bleiben dynamisch.
- Warenkorb, Kasse und Kundenkonto kommen weiter von WooCommerce. Der Builder
  gestaltet sie, baut ihre Abläufe aber nicht nach.

### Import

- Liest Elementor-Seiten und legt eine Kopie im eigenen Format an. Das Original
  bleibt unverändert, jede Seite kann zurück.
- Listet auf, welche Elemente von Hand nachgebaut werden müssen.
- Derselbe Weg gilt für Bricks Builder.

### Sicherheit

Bricks Builder hatte 2024 eine Lücke, über die Fremde ohne Anmeldung Code
ausführen konnten (CVE-2024-25600): PHP aus dem Editor landete in `eval()`, und
der Zugriff war nur durch ein öffentlich sichtbares Nonce geschützt. Daraus folgt:

- Kein PHP im Editor und nirgends `eval()`.
- Jeder REST-Zugriff prüft Benutzerrechte für genau diese Seite, nicht nur ein Nonce.
- Eingaben werden gegen das Schema des Elements geprüft, HTML und SVG gefiltert.
- Freies HTML und JavaScript nur für Benutzer mit `unfiltered_html`.
- Importierte Daten gelten als fremd und laufen durch dieselben Prüfungen.

### Leistungsgrenzen

Was der Builder selbst zur Seite beitragen darf. Der Build soll abbrechen, wenn
eine Testseite darüber liegt. Gemessen in M2 mit 363 Elementen: 0 KB JavaScript, 5 KB
CSS, keine zusätzliche Abfrage, keine Hüll-Elemente. Die Prüfung läuft in jedem Test mit.
Auf der Produktseite kommt nur das Skript der Bildergalerie dazu (Grenze 1 KB, gemessen 0,8 KB).
Die Shop-Seite braucht mit 4 und mit 18 Produkten gleich viele Datenbankabfragen (49, mit der Vorlage von
WooCommerce 52). Dateien und Abfragen von WooCommerce selbst zählen nicht mit.

| | Grenze |
|---|---|
| JavaScript, statische Seite | 0 KB |
| JavaScript mit Menü, Popup und Formular | 10 KB gzip |
| CSS je Seite | 15 KB gzip |
| Zusätzliche Datenbankabfragen, statische Seite | 0 |
| Zusätzliche Hüll-Elemente je Inhaltselement | 0 |

## Vertrieb und Auto-Updater

Plugin und Theme erscheinen kostenlos unter GPL-2.0-or-later, vorerst nur über
GitHub. Beide aktualisieren sich über die normale Update-Ansicht von WordPress.

Der Updater nutzt den Mechanismus, den WordPress dafür selbst mitbringt
(`Update URI` im Plugin- und Theme-Kopf). Der ursprüngliche Plan sah die Bibliothek
Plugin Update Checker vor, wie bei PrivacyPilot. Ohne sie gibt es keinen fremden
Code im ZIP und keinen Konflikt mit Plugins, die eine andere Version davon mitbringen.

- **Eine Version, ein Release.** Plugin und Theme erscheinen immer gemeinsam mit
  derselben Versionsnummer. Den Updater für beide enthält das Plugin. Wer nur das
  Theme nutzt, bekommt keine Updates angeboten.
- **Reihenfolge.** Der Workflow lädt alle Dateien in einen Release-Entwurf und
  veröffentlicht ihn erst danach. Eine Version wird nie angeboten, bevor ihr ZIP da ist.
- **Signatur.** Jedes ZIP ist mit Ed25519 signiert. Das Plugin prüft Signatur und
  Prüfsumme vor der Installation. Solange im Plugin kein öffentlicher Schlüssel
  steht, bietet es keine Updates an.
- **Zwei Kanäle.** Normale Seiten sehen nur stabile Versionen. Vorabversionen
  schaltet man unter Einstellungen → Bricks ein.

Ein Release entsteht, sobald auf `main` eine Versionsnummer steht, zu der es noch
keines gibt. Dafür braucht das Repo das Secret `GWB_SIGNING_KEY`:

    php tools/keygen.php | gh secret set GWB_SIGNING_KEY --repo andreaskasper/wordpress-bricks

Der Befehl zeigt danach den öffentlichen Schlüssel an. Er gehört in
`Updater::KEYS`. Der geheime Teil steht nur im Secret.

## Etappen

Jede Etappe endet mit etwas, das sich ausprobieren lässt.

- [x] **M0 Machbarkeit.** ([Ergebnis](M0.md)) Wegwerf-Prototyp: eine Überschrift und ein Container,
      im iframe bearbeitet, gespeichert, als HTML ausgeliefert. Klärt Speicherort,
      Cascade Layer und Rendern in zwei Sprachen.
- [x] **M1 Gerüst.** Plugin und Theme, Auto-Updater, Release-Workflow, Tests, Testumgebung.
- [x] **M2 Übersetzer.** ([Format](FORMAT.md)) Datenformat mit Versionsnummer, Element-Schnittstelle, HTML-
      und CSS-Ausgabe, Leistungsgrenzen im Build. Das Format wird gegen echte
      Elementor-Seiten geprüft.
- [x] **M3 Editor.** Arbeitsfläche, Drag-and-drop, Strukturansicht, Rückgängig, Autosave, Kopieren und Einfügen.
- [x] **M4 Grundelemente.** Container, Raster und die Elemente aus der Tabelle, dazu Icon und Social Icons.
      Das Formular kommt ganz in M7: Ohne Versand wäre es auf einer Website nur eine Falle.
- [x] **M5 Gestaltung.** Farben, Schriften, Größen und Klassen für die ganze Website,
      wiederverwendbare Abschnitte, einfache Ansicht für Kunden. Schriften kommen aus der
      Schriftbibliothek von WordPress und damit vom eigenen Server.
- [x] **M6 Ganze Website.** Kopf- und Fußzeile, Menü, Vorlagen für Beiträge und
      Archive, dynamische Felder, Beitragslisten. Vorlagen sind wiederverwendbare Abschnitte,
      die unter Einstellungen → Bricks einem Bereich zugeordnet werden. Sie laufen auch in fremden Themes.
- [x] **M7 Interaktion.** Formular mit Versand und Spamschutz, Popup, Akkordeon, Karussell.
      Eingänge werden nur per E-Mail verschickt, nicht gespeichert. Akkordeon ganz ohne JavaScript,
      die anderen laden ihr Skript nur auf Seiten, die sie benutzen.
- [x] **M8 Elementor-Import.** Eigene Seite unter Bricks → Import aus Elementor. Jede Seite
      wird als Kopie importiert, mit einem Bericht über alles, was nicht übernommen werden konnte.
      Erst "Diese Version verwenden" ändert die Website, und der Weg zurück bleibt offen.
      Farben, Schriften, Abschnitte und Popups kommen mit. Einblend-Animationen und
      Hintergrund-Slideshows werden nicht übernommen und im Bericht genannt.
- [x] **M9 Shop.** Produktseite, Produktlisten, Gestaltung von Warenkorb, Kasse und Konto.
      Filter für Kategorie, Preis, Eigenschaften, Bewertung und Verfügbarkeit kamen mit alpha.12 dazu.
- [x] **M10 Bricks-Import, Einrichtungsassistent, Dokumentation.** Der Import folgt dem Datenformat von
      Bricks Builder und ist mit nachgestellten Seiten getestet, noch nicht mit einer echten Installation.
      Einrichtung unter Bricks → Einrichtung, [Anleitung](ANLEITUNG.md) auf Deutsch und Englisch.
- [ ] **Version 1.0.** Rückmeldungen aus den Vorabversionen einarbeiten, dann stabil veröffentlichen.
- [x] **M11 Claude-Anbindung.** Seiten, Abschnitte und Design lesen und ändern, mit demselben Schema wie der Editor.
      Umgesetzt als Abilities von WordPress. Damit geht es über goo1-mcp und jeden anderen MCP-Zugang.

Nicht in Version 1.0: Event-Kalender-Vorlagen, Marktplatz für Erweiterungen,
gleichzeitiges Bearbeiten durch mehrere Personen, KI im Editor.

## Risiken

- **Der Umfang von 1.0.** Shop und Import sind jeweils große Brocken. Die
  Vorabversionen sorgen dafür, dass trotzdem früh Rückmeldungen kommen.
- **Der Editor.** Rückgängig, Drag-and-drop und Texteingabe im iframe kosten
  erfahrungsgemäß mehr als die Ausgabe. Deshalb M0 zuerst.
- **Zwei Renderer** können auseinanderlaufen. Die gemeinsamen Testfälle sind Pflicht.
- **Fremde Plugins** laden ihr CSS und JavaScript weiterhin. Der Builder macht
  eine Seite mit 45 Plugins nicht schnell.
- **Datenformat.** Sobald echte Seiten darauf laufen, braucht jede Änderung eine
  Migration. Deshalb Versionsnummer ab dem ersten Tag.

## Quellen

- Zählung und Messung: eigene Abfragen am 29.12.2026.
- [Patchstack zur Lücke in Bricks Builder](https://patchstack.com/articles/critical-rce-patched-in-bricks-builder-theme/)
- [WPBeginner: Neues in WordPress 7.2](https://www.wpbeginner.com/news/whats-new-in-wordpress-7-2-features-screenshots/)
- [WPMusk: Etch im Test](https://wpmusk.com/review/etch-review/)
