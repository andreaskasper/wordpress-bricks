# Entscheidungen

Ergebnis der Fragerunde zum [Plan](PLAN.md). Wo beide voneinander abweichen,
gilt diese Datei. Nach der letzten Frage wird der Plan angepasst.

## Entschieden

### 1. Einsatzgebiet: öffentliches Produkt (29.12.2026)

Der Builder wird von Anfang an für fremde Websites gebaut. Langfristig soll er
Elementor und Bricks ablösen.

Folgen für Version 1:

- Einrichtungsassistent, Dokumentation und Hilfe gehören dazu.
- Er muss mit fremden Themes und Plugins laufen, nicht nur mit den eigenen.
- Datenformat und Erweiterungsschnittstelle brauchen feste Zusagen, weil fremde
  Seiten darauf aufbauen.
- Der Name muss vor der ersten Veröffentlichung geprüft sein.

Folgen aus dem langfristigen Ziel (Vorschlag für die Umsetzung):

- Das Datenformat wird in M2 gegen echte Elementor-Seiten geprüft, damit der
  spätere Import keinen Umbau erzwingt.
- Der Builder läuft neben Elementor oder Bricks auf derselben Website. So lässt sich
  Seite für Seite umstellen, und jede Seite kann zurück.
- Der Import gehört zu Version 1.0, siehe Entscheidung 5.

### 2. Zielgruppe: Agenturen und Freelancer, offen für Entwickler (29.12.2026)

Der Editor richtet sich zuerst an Agenturen und Freelancer. Ihre Kunden bekommen
eine einfache Ansicht, in der sie nur Texte und Bilder ändern. Entwickler können
eigene Elemente und eigene Klassen beisteuern, ähnlich wie eigene Widgets bei
Elementor.

Vorschlag für eigene Elemente:

- Ein Element ist eine PHP-Klasse in einem Plugin oder Child-Theme. Sie beschreibt
  Name, Einstellungen, Ausgabe und die Dateien, die das Element braucht.
- Die Bedienfelder im Editor entstehen aus dieser Beschreibung. Für ein normales
  Element ist kein eigenes JavaScript nötig.
- Die mitgelieferten Elemente nutzen dieselbe Schnittstelle. So fällt sofort auf,
  wenn ihr etwas fehlt.
- Ein Element legt fest, ob es statisch ist und beim Speichern übersetzt wird,
  oder dynamisch und bei jedem Aufruf neu entsteht.
- CSS und JavaScript eines Elements laden nur auf Seiten, die es verwenden.
- Der Code kommt immer aus Dateien. Im Editor lässt sich kein PHP eingeben.
- Wird das Plugin mit dem Element abgeschaltet, bleibt die Seite benutzbar und die
  Daten des Elements bleiben erhalten.

Eigene CSS-Klassen lassen sich an jedem Element eintragen und im Editor gestalten.

Die Schnittstelle entsteht in M2 zusammen mit den ersten Elementen und wird mit
Version 1.0 dokumentiert und zugesagt.

### 3. Bauweise: eigener Editor, eigenes Format (29.12.2026)

Weg A aus dem Plan. Der Builder bekommt einen eigenen Editor und ein eigenes
Datenformat. Beim Speichern übersetzt er die Seite in HTML und CSS.

Nicht gewählt: eine eigene Oberfläche über WordPress-Blöcken und eine reine
Erweiterung von Gutenberg.

### 4. Plugin und eigenes Theme (29.12.2026)

Der Builder ist ein Plugin. Dazu kommt ein eigenes, sehr schlankes Theme, das
empfohlen wird, ähnlich wie Hello Elementor.

Vorschlag für die Umsetzung:

- Das Theme ist nicht Pflicht. Der Builder läuft auch mit anderen Themes.
- Es liefert nur Grundgerüst, einfache Kopf- und Fußzeile und lesbare Standardstile
  für Seiten ohne Builder. Kein JavaScript, kein jQuery.
- Farben, Schriften und Abstände kommen aus denselben CSS-Variablen wie im Builder.
- Alle Theme-Stile liegen in einer Cascade Layer unterhalb der Builder-Stile. Damit
  gewinnt der Builder dort immer, ohne `!important`. Bei fremden Themes bleibt
  das die offene Frage für M0.
- Der Einrichtungsassistent bietet die Installation an, erzwingt sie aber nicht.
- Theme und Plugin bekommen eigene Versionen und eigene Update-Kanäle.

Das Theme entsteht in M1 als Gerüst und wird in M6 fertig.

### 5. Umfang von Version 1.0: alles, mit Shop und Import (29.12.2026)

Version 1.0 umfasst die ganze Website (Seiten, Kopf- und Fußzeile, Vorlagen,
Formulare, Popups), WooCommerce und den Import bestehender Seiten. Sie erscheint
dadurch deutlich später als eine Fassung ohne Shop.

Vorschlag für die Umsetzung:

- Vor 1.0 gibt es öffentliche Vorabversionen, die erste, sobald einzelne Seiten
  laufen. Shop und Import kommen in späteren Vorabversionen dazu.
- Der Import beginnt mit Elementor, danach folgt Bricks.
- Der Shop-Teil ist ein eigenes Modul. Ohne WooCommerce lädt er nichts.
- Warenkorb, Kasse und Kundenkonto sind immer dynamisch und werden nicht beim
  Speichern übersetzt.

## Neu zu klären

### Vertrieb und Auto-Updater

Das Verzeichnis auf WordPress.org verbietet Plugins, die Updates von anderen
Servern laden. Der eigene Auto-Updater darf in einer dort angebotenen Fassung
also nicht enthalten sein. Gesperrte Funktionen, die erst nach Bezahlung
aufgehen, sind dort ebenfalls nicht erlaubt; ein getrenntes Zusatz-Plugin wäre
der übliche Weg.

Empfehlung: zwei Pakete aus demselben Code. Das GitHub-Paket enthält den
Auto-Updater, das WordPress.org-Paket nicht.

Quelle: [Detailed Plugin Guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/), Punkte 5 und 8.

## Noch offen

6 Name und Slug, 7 Lizenz und Vertrieb, 8 Mindestversionen,
9 Sprache der Oberfläche, 10 Testumgebung.
