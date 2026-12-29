# Entscheidungen

Ergebnis der Fragerunde vom 29.12.2026 zum [Plan](PLAN.md). Alle zehn Fragen sind
beantwortet, der Plan ist angepasst.

### 1. Einsatzgebiet: öffentliches Produkt

Der Builder wird von Anfang an für fremde Websites gebaut. Langfristig soll er
Elementor und Bricks Builder ablösen.

Folgen für Version 1:

- Einrichtungsassistent, Dokumentation und Hilfe gehören dazu.
- Er muss mit fremden Themes und Plugins laufen, nicht nur mit den eigenen.
- Datenformat und Erweiterungsschnittstelle brauchen feste Zusagen, weil fremde
  Seiten darauf aufbauen.

Folgen aus dem langfristigen Ziel (Vorschlag für die Umsetzung):

- Das Datenformat wird in M2 gegen echte Elementor-Seiten geprüft, damit der
  spätere Import keinen Umbau erzwingt.
- Der Builder läuft neben Elementor oder Bricks Builder auf derselben Website. So
  lässt sich Seite für Seite umstellen, und jede Seite kann zurück.

### 2. Zielgruppe: Agenturen und Freelancer, offen für Entwickler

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

### 3. Bauweise: eigener Editor, eigenes Format

Der Builder bekommt einen eigenen Editor und ein eigenes Datenformat. Beim
Speichern übersetzt er die Seite in HTML und CSS. Das bringt die schlanksten
Seiten und volle Kontrolle über die Bedienung, ist aber am meisten Arbeit.

Nicht gewählt: eine eigene Oberfläche über WordPress-Blöcken, wie Etch sie hat,
und eine reine Erweiterung von Gutenberg.

### 4. Plugin und eigenes Theme

Der Builder ist ein Plugin. Dazu kommt ein eigenes, sehr schlankes Theme, das
empfohlen wird, ähnlich wie Hello Elementor.

Vorschlag für die Umsetzung:

- Das Theme ist nicht Pflicht. Der Builder läuft auch mit anderen Themes.
- Es liefert nur Grundgerüst, einfache Kopf- und Fußzeile und lesbare Standardstile
  für Seiten ohne Builder. Kein JavaScript, kein jQuery.
- Farben, Schriften und Abstände kommen aus denselben CSS-Variablen wie im Builder.
- Alle Theme-Stile liegen in einer Cascade Layer unterhalb der Builder-Stile. Damit
  gewinnt der Builder dort immer, ohne `!important`. Bei fremden Themes setzt er sich
  über eine doppelte Klasse durch, siehe [M0.md](M0.md).
- Der Einrichtungsassistent bietet die Installation an, erzwingt sie aber nicht.
- Theme und Plugin erscheinen gemeinsam mit derselben Versionsnummer (geändert in M1,
  ursprünglich waren getrennte Versionen vorgeschlagen).

Das Theme entsteht in M1 als Gerüst und wird in M6 fertig.

### 5. Umfang von Version 1.0: alles, mit Shop und Import

Version 1.0 umfasst die ganze Website (Seiten, Kopf- und Fußzeile, Vorlagen,
Formulare, Popups), WooCommerce und den Import bestehender Seiten. Sie erscheint
dadurch deutlich später als eine Fassung ohne Shop.

Vorschlag für die Umsetzung:

- Vor 1.0 gibt es öffentliche Vorabversionen, die erste, sobald einzelne Seiten
  laufen. Import und Shop kommen in späteren Vorabversionen dazu.
- Der Import beginnt mit Elementor, danach folgt Bricks Builder.
- Der Shop-Teil ist ein eigenes Modul. Ohne WooCommerce lädt er nichts.
- Warenkorb, Kasse und Kundenkonto sind immer dynamisch und werden nicht beim
  Speichern übersetzt.

### 6. Name: Bricks

Das Produkt heißt Bricks. Technische Kennungen im Code bleiben davon unabhängig
(`goo1-builder`, `gwb_`, `Goo1\Builder`), damit das Plugin neben einem
installierten Bricks Builder läuft.

Das Zeichen liegt als SVG unter [`assets/logo.svg`](../assets/logo.svg).

### 7. Vertrieb: kostenlos, über GitHub

Plugin und Theme sind kostenlos und stehen unter GPL-2.0-or-later. Vertrieb und
Updates laufen vorerst nur über GitHub, nicht über das Verzeichnis von
WordPress.org. Der Auto-Updater gehört fest zum Paket. Bezahlte Extras sind
später als eigenes Plugin möglich.

### 8. Mindestversionen: PHP 8.1 und WordPress 7.1

Laut Statistik von WordPress.org liefen am 29.12.2026 rund 79 % der Seiten mit PHP
8.1 oder neuer und rund 70 % mit WordPress 7.1 oder neuer.

### 9. Sprache der Oberfläche: Englisch und Deutsch

Texte im Code stehen auf Englisch, die deutsche Übersetzung wird mitgeliefert. Der
Editor folgt der Sprache des WordPress-Profils.

### 10. Testumgebung: Entwicklungsserver, danach eine Testseite

Entwicklung und automatische Tests laufen auf einem eigenen Server mit
Test-WordPress. Jede fertige Etappe kommt danach auf eine Testseite, auf der sich
der Editor selbst bedienen lässt.
