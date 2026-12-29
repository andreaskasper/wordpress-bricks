# Plan: schneller Website-Builder für WordPress

Stand: 29.12.2026. Entwurf zur Abstimmung, noch kein Code.

## Kurzfassung

Ja, das ist machbar, wenn Version 1 sich auf die Elemente beschränkt, die auf
deinen Seiten wirklich vorkommen. Auf vier deiner Elementor-Seiten machen 13
Elementtypen rund 89 % aller eingesetzten Widgets aus. Ein Nachbau des
gesamten Funktionsumfangs von Elementor Pro ist kein sinnvolles Ziel.

Der Unterschied zu Elementor und Bricks: Die Seite wird beim Speichern einmal
in fertiges HTML und CSS übersetzt. Beim Aufruf muss WordPress nichts mehr
zusammenbauen.

## Ausgangslage

### Was Elementor-Seiten heute übertragen

Sechs Startseiten aus dem eigenen Bestand, gemessen am 29.12.2026 von einem
Server in Frankfurt, je ein Abruf. Größen sind komprimiert und umfassen alles, was die Seite per `<link>`
und `<script src>` einbindet, also auch Theme und andere Plugins.

| Seite | Erste Antwort | HTML-Elemente | CSS | JavaScript |
|---|---|---|---|---|
| Seite A | 0,61 s | 617 | 21 Dateien, 116 KB | 24 Dateien, 369 KB |
| Seite B | 0,75 s | 604 | 33 Dateien, 154 KB | 22 Dateien, 345 KB |
| Seite C | 1,03 s | 2.086 | 45 Dateien, 103 KB | 38 Dateien, 339 KB |
| Seite D | 1,37 s | 425 | 24 Dateien, 86 KB | 14 Dateien, 224 KB |
| Seite E | 1,09 s | 610 | 36 Dateien, 110 KB | 26 Dateien, 298 KB |
| Seite F | 0,91 s | 299 | 15 Dateien, 114 KB | 11 Dateien, 347 KB |

Startseite F enthält selbst keinen Elementor-Inhalt, Elementor ist dort nur aktiv. Trotzdem liegen CSS und JavaScript auf dem Niveau der anderen Seiten.

Die Antwortzeit wird der Builder allein nur teilweise verbessern. Eine
frühere Analyse einer großen Seite zeigte, dass sie vor allem beim Laden von
WordPress und den Plugins entsteht.

### Welche Elemente du wirklich nutzt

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

Die ersten sieben decken rund 84 % ab. Selten eingesetzt, aber für eine
komplette Website nötig: Menü, Suche, Social Icons, Galerie/Karussell, Akkordeon
und Beitragslisten. Popup-Vorlagen liegen auf 15 von 44 abgefragten
Seiten; ob sie alle noch eingesetzt werden, ist nicht geprüft.

WooCommerce- und The-Events-Calendar-Vorlagen kommen ebenfalls vor. Sie bleiben
in Version 1 draußen.

### Technischer Stand der Seiten

Fast alle Seiten laufen mit PHP 8.3 oder neuer, alle mit WordPress 7.1 oder 7.2.
Elementor ist auf 44 von 46 abgefragten Seiten aktiv, Elementor Pro auf 43.

## Drei Wege

**A. Eigener Editor, beim Speichern übersetzt (Empfehlung).**
Eigenes Datenformat, eigene Oberfläche, Ausgabe als fertiges HTML. Bringt die
schlanksten Seiten und volle Kontrolle über die Bedienung. Dafür ist es am
meisten Arbeit, weil der Editor komplett von uns kommt.

**B. Eigene Oberfläche über den WordPress-Blöcken.**
So arbeitet Etch. Inhalte bleiben normale Blöcke und lassen sich im
Standard-Editor öffnen. Dafür hängen wir am Datenmodell und Tempo von
WordPress; die Ausgabe der Core-Blöcke bestimmen wir nicht selbst.

**C. Den Block-Editor nur erweitern.**
Am wenigsten Arbeit, und WordPress 7.2 bringt Einstellungen je Bildschirmgröße
mit, die auch Plugins nutzen dürfen. Das Bediengefühl bleibt aber Gutenberg und
damit nicht das, was du beschrieben hast.

## Architektur für Weg A

### Speichern und Ausliefern

1. Die Seite liegt als JSON-Baum in einem versteckten Beitragstyp, als Kind der
   eigentlichen Seite. Revisionen und Export kommen damit von WordPress.
2. Beim Speichern entstehen HTML in `post_content` und eine CSS-Datei je Seite,
   deren Name aus dem Inhalt berechnet wird. Caches können sie dauerhaft halten.
3. Beim Aufruf liefert WordPress nur das fertige HTML aus. Dynamische Teile wie
   Beitragslisten oder Formulare stehen als Block-Platzhalter darin und werden
   einzeln ausgewertet.

Der JSON-Baum liegt bewusst nicht in den Post-Metadaten der Seite: WordPress lädt
dort bei jedem Aufruf alle Einträge mit, auch wenn niemand sie braucht.

Wird das Plugin abgeschaltet, bleiben Texte, Bilder und Struktur stehen. Das
Aussehen aus der CSS-Datei geht dabei verloren, Formulare und Listen auch.

### Editor

- Die Arbeitsfläche ist ein iframe mit der echten Seite samt Theme.
- Statische Elemente rendert der Browser sofort. Ein Serveraufruf pro Änderung
  wäre zu langsam: Auf einer großen Seite brauchte schon eine einfache REST-Anfrage
  nach der Optimierung noch rund 0,3 s.
- Damit Editor und Website nicht auseinanderlaufen, gibt es je Element nur eine
  Beschreibung, die TypeScript und PHP beide auswerten. Gemeinsame Testfälle
  vergleichen die Ausgabe Zeichen für Zeichen.
- TypeScript mit Preact, gebaut mit esbuild. Geladen wird das nur im Editor.

### Gestaltung

- Globale Farben, Schriften und Abstände als CSS-Variablen.
- Wiederverwendbare Klassen, damit gleiche Karten nicht zwanzigmal gestaltet werden.
- Drei Bildschirmgrößen in Version 1, dazu fließende Schriftgrößen.
- Builder-CSS in einer eigenen Cascade Layer. Offen ist, wie sich das mit
  Themes ohne Layer verträgt, weil deren Regeln dann immer gewinnen. Das klärt M0.
- Schriften lokal vom eigenen Server, nicht von Google.

### Sicherheit

Bricks hatte 2024 eine Lücke, über die Fremde ohne Anmeldung Code ausführen
konnten (CVE-2024-25600): PHP aus dem Editor landete in `eval()`, und der
Zugriff war nur durch ein öffentlich sichtbares Nonce geschützt. Daraus folgt:

- Kein PHP im Editor und nirgends `eval()`.
- Jeder REST-Zugriff prüft Benutzerrechte für genau diese Seite, nicht nur ein Nonce.
- Eingaben werden gegen das Schema des Elements geprüft, HTML und SVG gefiltert.
- Freies HTML und JavaScript nur für Benutzer mit `unfiltered_html`.

### Leistungsgrenzen

Was der Builder selbst zur Seite beitragen darf. Der Build soll abbrechen, wenn
eine Testseite darüber liegt. Die Werte sind Ziele, noch nichts davon ist gemessen.

| | Grenze |
|---|---|
| JavaScript, statische Seite | 0 KB |
| JavaScript mit Menü, Popup und Formular | 10 KB gzip |
| CSS je Seite | 15 KB gzip |
| Zusätzliche Datenbankabfragen, statische Seite | 0 |
| Zusätzliche Hüll-Elemente je Inhaltselement | 0 |

## Auto-Updater

Vorlage ist PrivacyPilot: Plugin Update Checker im ZIP, ein GitHub-Workflow baut
das Release, die Seiten fragen eine JSON-Datei im Repo ab. Das übernehmen wir
mit vier Änderungen:

1. **Reihenfolge.** Der bisherige Workflow veröffentlicht die neue Version in der
   JSON, bevor das ZIP hochgeladen ist. Schlägt der Upload fehl, bieten alle
   Seiten ein Update an, das es nicht gibt. Neu: erst Release, dann Download
   prüfen, dann JSON.
2. **Version 6.0** des Update Checkers (Tag vom 06.11.2026) statt 5.7. Vor der
   Übernahme auf einer Seite mit goo1-omni und goo1-mcp testen, die beide 4.x mitbringen.
3. **Fester Commit** statt nur Versions-Tag für die fremde Bibliothek, weil Tags
   nachträglich verschoben werden können.
4. **Signatur.** Das ZIP wird mit Ed25519 signiert und vor der Installation
   geprüft. PrivacyPilot macht das bereits für seine Textbibliothek.

Ordnername und Slug müssen vor der ersten Installation feststehen. Eine spätere
Umbenennung legt beim Update ein zweites Plugin-Verzeichnis an.

## Etappen

Jede Etappe endet mit etwas, das du ausprobieren kannst.

- [ ] **M0 Machbarkeit.** Wegwerf-Prototyp: eine Überschrift und ein Container,
      im iframe bearbeitet, gespeichert, als HTML ausgeliefert. Klärt Speicherort,
      Cascade Layer und Rendern in zwei Sprachen.
- [ ] **M1 Gerüst.** Plugin, Auto-Updater, Release-Workflow, Tests, Testseite in Docker.
- [ ] **M2 Übersetzer.** Datenformat mit Versionsnummer, HTML- und CSS-Ausgabe, Leistungsgrenzen im Build.
- [ ] **M3 Editor.** Arbeitsfläche, Drag-and-drop, Strukturansicht, Rückgängig, Autosave, Kopieren und Einfügen.
- [ ] **M4 Grundelemente.** Container, Raster und die 13 Elemente aus der Tabelle, Formular noch ohne Versand.
- [ ] **M5 Gestaltung.** Globale Stile, Klassen, Bildschirmgrößen, wiederverwendbare Abschnitte.
- [ ] **M6 Ganze Website.** Kopf- und Fußzeile, Menü, Vorlagen für Beiträge und Archive, dynamische Felder, Beitragslisten.
- [ ] **M7 Interaktion.** Formularversand mit Spamschutz, Popup, Akkordeon, Karussell.
- [ ] **M8 Elementor-Import.** Übernimmt bekannte Elemente und listet auf, was von Hand nachgebaut werden muss.
- [ ] **M9 Claude-Anbindung.** Seiten über goo1-mcp lesen und ändern, mit demselben Schema wie der Editor.

Version 1.0 wäre nach M7 erreicht. Wird die Ablösung bestehender Seiten das
Hauptziel, rückt M8 direkt hinter M5.

Nicht in Version 1: WooCommerce-Vorlagen, Event-Kalender-Vorlagen, Marktplatz für
Erweiterungen, gleichzeitiges Bearbeiten durch mehrere Personen, KI im Editor.

## Offene Entscheidungen

Ich frage sie einzeln ab, in dieser Reihenfolge. Meine Empfehlung steht dabei.

1. **Erstes Einsatzgebiet:** neue eigene Seiten, Ablösung bestehender
   Elementor-Seiten oder öffentliches Produkt? Empfehlung: neue eigene Seiten.
2. **Wer bearbeitet:** nur du, oder auch Kunden ohne Technikkenntnisse?
   Empfehlung: beide, mit einer einfachen Ansicht, die nur Texte und Bilder ändern lässt.
3. **Bauweise:** Weg A, B oder C? Empfehlung: A.
4. **Plugin oder Theme:** Empfehlung: Plugin, das mit jedem Theme läuft, dazu ein
   sehr kleines Begleit-Theme.
5. **Umfang von Version 1:** Empfehlung: M0 bis M7 wie oben.
6. **Name und Slug:** „Bricks“ ist der Name des Konkurrenzprodukts, und
   „WordPress“ ist als Marke geschützt. Empfehlung: eigener Name mit Präfix `goo1-`.
7. **Lizenz und Vertrieb:** Empfehlung: GPL-2.0-or-later, kostenlos über GitHub.
8. **Mindestversionen:** Empfehlung: PHP 8.1 und WordPress 7.1. Das schließt
   derzeit eine deiner Seiten aus.
9. **Sprache der Oberfläche:** Empfehlung: Englisch mit deutscher Übersetzung.
10. **Testumgebung:** Empfehlung: eigene WordPress-Instanz in Docker auf dem
    Entwicklungsserver, danach die vorhandene Testseite.

## Risiken

- **Der Editor ist der größte Brocken.** Rückgängig, Drag-and-drop und
  Texteingabe im iframe kosten erfahrungsgemäß mehr als die Ausgabe. Deshalb M0 zuerst.
- **Zwei Renderer** können auseinanderlaufen. Die gemeinsamen Testfälle sind Pflicht.
- **Fremde Plugins** laden ihr CSS und JavaScript weiterhin. Der Builder macht
  eine Seite mit 45 Plugins nicht schnell.
- **Datenformat.** Sobald echte Seiten darauf laufen, braucht jede Änderung eine
  Migration. Deshalb Versionsnummer ab dem ersten Tag.

## Quellen

- Zählung und Messung: eigene Abfragen am 29.12.2026.
- [Patchstack zur Bricks-Lücke](https://patchstack.com/articles/critical-rce-patched-in-bricks-builder-theme/)
- [WPBeginner: Neues in WordPress 7.2](https://www.wpbeginner.com/news/whats-new-in-wordpress-7-2-features-screenshots/)
- [WPMusk: Etch im Test](https://wpmusk.com/review/etch-review/)
- [WordPress Foundation: Trademark Policy](https://wordpressfoundation.org/trademark-policy/)
