# Anleitung

[English](GUIDE.md)

Für alle, die mit Bricks Websites bauen. Eigene Elemente und das Datenformat stehen in
[FORMAT.md](FORMAT.md) (Englisch).

## Installieren

1. Lade `goo1-bricks.zip` von der [Seite mit den Versionen](https://github.com/andreaskasper/wordpress-bricks/releases).
2. In WordPress: Plugins → Plugin hinzufügen → Plugin hochladen. Danach aktivieren.

Bricks braucht WordPress 7.1 und PHP 8.1. Updates erscheinen wie bei jedem anderen Plugin unter
Dashboard → Aktualisierungen. Solange es nur Vorabversionen gibt, stelle unter Einstellungen → Bricks
die Updates auf „Auch Vorabversionen“ um.

Das Plugin ändert an deiner Website zunächst nichts. Es funktioniert mit jedem Theme. Am wenigsten lädt
**Bricks Base**, das Theme zu diesem Builder (`goo1-base.zip` auf derselben Seite).

## Eine neue Website einrichten

Unter **Bricks → Einrichtung** wählst du Farben und Schriften und kreuzt an, was angelegt werden soll:

- Kopfzeile und Fußzeile, Vorlagen für Beiträge, Suche und „Seite nicht gefunden“, mit WooCommerce auch Produktseite und Shop
- die Seiten Startseite, Über uns, Kontakt (mit Formular) und Impressum
- auf Wunsch das Theme Bricks Base

Vorhandene Seiten, Menüs und Abschnitte werden nicht überschrieben. Mit „Seiten veröffentlichen …“ gehen
die Seiten online, kommen in ein Menü (falls es noch keines gibt), und die Startseite wird zur Startseite der
Website. Ohne dieses Häkchen bleiben die Seiten Entwürfe. Das Impressum bleibt immer ein Entwurf, weil deine
Angaben fehlen. Farben, Schriften und die angekreuzten Bereiche gelten in jedem Fall sofort.

## Eine Seite bearbeiten

**Bricks → Neue Seite** legt eine an. Bei vorhandenen Seiten steht oben im WordPress-Editor der Knopf
**Mit Bricks bearbeiten**.

- **Links** sind die Elemente, nach Gruppen sortiert. Klicke eines an oder ziehe es auf die Seite. Am rechten Rand des Panels ziehst du es breiter oder blendest es aus.
- **In der Mitte** ist die echte Seite. Texte änderst du mit einem Doppelklick.
- **Auf der Seite** erscheinen Griffe, wenn du mit der Maus darüberfährst: Am Abschnitt fügst du mit „+“ etwas darüber ein, ziehst ihn oder entfernst ihn. Der Stift öffnet die Einstellungen eines Elements. Ein „+“ in einem leeren Container oder am Ende der Seite fragt, was dort hinein soll.
- Ist ein Element ausgewählt, zeigt die linke Seite seine Einstellungen in drei Reitern: Inhalt, Stil, Erweitert. Das kleine Gerät neben einer Einstellung wechselt zwischen Desktop, Tablet und Handy. Die Weltkugel übernimmt eine Farbe, Schrift oder Größe der Website.
- **Rechts** lässt sich die Struktur einblenden, der Baum aller Elemente. Damit erreichst du auch verdeckte Elemente.

Oben in der Mitte steht der Titel der Seite. Ein Klick darauf ändert ihn und führt zu den zuletzt bearbeiteten
und zu neuen Seiten. Daneben schaltest du zwischen Desktop, Tablet und Handy um. Was du bei Tablet einstellst, gilt bis 1024 Pixel
Breite, was du bei Handy einstellst, bis 767 Pixel. Alles andere kommt vom Desktop.

Nicht gespeicherte Änderungen merkt sich der Editor und bietet sie beim nächsten Öffnen an. Ältere
Stände findest du in den Revisionen von WordPress.

| Tasten | |
|---|---|
| Strg/⌘ + S | Speichern |
| Strg/⌘ + Z | Rückgängig, mit Umschalt wiederholen |
| Strg/⌘ + C, X, V | Element kopieren, ausschneiden, einfügen, auch auf einer anderen Seite |
| Strg/⌘ + D | Duplizieren |
| Alt + Pfeil hoch, runter | Element verschieben |
| Entf | Entfernen |

## Farben, Schriften und Klassen

**Design der Website** oben im Editor enthält Farben, Schriften, Größen und Klassen. Eine Änderung dort wirkt
nach dem Speichern auf allen Seiten.

Eine Klasse ist eine Gestaltung mit Namen. Gib sie einem Element, dann sehen alle Elemente mit dieser
Klasse gleich aus. Weitere Schriften installierst du unter Design → Schriften, sie kommen von deinem eigenen Server.

## Kopfzeile, Fußzeile und Vorlagen

Unter **Einstellungen → Bricks → Bereiche der Website** ordnest du jedem Bereich einen Abschnitt zu oder
legst mit „Erstellen“ einen an. „Aus dem Theme“ schaltet zurück.

In Vorlagen setzt du dynamische Werte ein, etwa den Titel oder das Bild des Beitrags. Eigene Felder
bietet der Editor erst an, wenn ihr Name in den Einstellungen steht. So landen keine internen Felder
versehentlich auf der Website.

Auf der Website selbst führt **Mit Bricks bearbeiten** in der Leiste oben zur Seite, zu ihrer Kopf- und
Fußzeile und zum Design. „Dateien erneuern“ schreibt alle Seiten und Stylesheets aus den gespeicherten Daten neu,
falls nach einem Umzug oder Update etwas nicht stimmt.

Einen Teil einer Seite kannst du als Abschnitt speichern und auf vielen Seiten verwenden. Änderst du ihn,
ändert er sich überall.

## Formulare

Das Element „Formular“ schickt eine E-Mail an die Adresse der Website oder an die eingetragene Adresse.
Prüfe mit einer Testnachricht, ob deine Website E-Mails verschicken kann. Kommt nichts an, hilft meist ein
SMTP-Plugin.

Jede Nachricht steht außerdem unter **Bricks → Formular-Eingänge**, auch wenn die E-Mail nicht ankam. Dort kannst
du sie durchsuchen, nach Seite filtern, als CSV exportieren und löschen. Lesen dürfen sie Administratoren und die
Rollen, die du unter Einstellungen → Bricks auswählst.

Eingänge sind personenbezogene Daten. Unter Einstellungen → Bricks legst du fest, nach wie vielen Tagen sie gelöscht
werden, ab Werk bleiben sie bis zum Löschen. Die WordPress-Werkzeuge zum Exportieren und Löschen personenbezogener
Daten finden sie über die E-Mail-Adresse. Soll ein Formular nur E-Mails schicken, schalte bei ihm „Eingänge in
WordPress speichern“ aus.

## Animationen und Slideshows

**Einblend-Animation:** Wähle ein Element und öffne **Erweitert → Einblend-Animation**. Es erscheint dann, sobald man
zu ihm scrollt. Ohne Angabe dauert das 0,6 Sekunden.

**Hintergrund-Slideshow:** Ziehe das Element „Hintergrund-Slideshow“ in einen Container und wähle die Bilder. Es füllt
den Container hinter seinem Inhalt. Die Farbschicht darüber hält Texte lesbar.

Wer im Betriebssystem weniger Bewegung eingestellt hat, sieht die Seite ohne Animation und nur das erste Bild.

## Für Kunden

Nur Administratoren haben den vollständigen Editor. Alle anderen ändern auf Seiten, die sie bearbeiten
dürfen, Texte, Links und Bilder. Das Layout können sie nicht beschädigen. Weitere Rollen schaltest du unter
Einstellungen → Bricks frei.

## Mit Claude bearbeiten

Claude und andere Programme können Seiten lesen und ändern. Bricks meldet dafür sieben Funktionen
(Abilities) bei WordPress an: Seiten auflisten, lesen, anlegen und ändern, die Elemente beschreiben sowie
das Design lesen und ändern. Claude braucht dazu eine Verbindung zu deiner Website, zum Beispiel über das
Plugin goo1 Claude Bridge oder den MCP-Adapter von WordPress.

- Claude hat dieselben Rechte wie der Benutzer, mit dem es angemeldet ist, und nie mehr.
- Neue Seiten sind zuerst Entwürfe. Änderungen an einer veröffentlichten Seite sind sofort sichtbar.
  Zurück geht es über die Revisionen von WordPress.
- Hat jemand die Seite gerade im Editor offen, wird sie nicht geändert.

Sag zum Beispiel: „Lies die Startseite und kürze die Überschriften.“

## Von Elementor oder Bricks Builder wechseln

Mache vorher eine Sicherung und lass das alte Plugin oder Theme eingeschaltet.

1. Öffne **Bricks → Import aus Elementor** oder **Import aus Bricks Builder**. Der Menüpunkt erscheint, wenn es
   solche Seiten gibt.
2. Importiere eine Seite. Es entsteht eine Kopie, das Original bleibt unverändert. Farben, Schriften und
   Klassen kommen mit der ersten Seite mit.
3. Lies die Hinweise zur Seite. Dort steht, was fehlt oder anders aussieht, zum Beispiel Scroll-Effekte, eigener
   Code oder Funktionen fremder Erweiterungen.
4. Vergleiche die Kopie mit dem Original und bessere sie im Editor nach.
5. Mit **Diese Version verwenden** tritt sie an die Stelle des Originals, unter derselben Adresse. Mit
   „Zurück zu …“ holst du das Original wieder.
6. Vorlagen für Kopfzeile, Fußzeile und Ähnliches werden Abschnitte. Ordne sie unter Einstellungen → Bricks zu.

Schalte den alten Builder erst ab, wenn alle Seiten umgestellt und geprüft sind.

Der Import aus Bricks Builder ist nach dessen Datenformat gebaut und mit nachgestellten Seiten getestet, noch
nicht mit einer echten Installation. Prüfe das Ergebnis besonders gründlich.

## Shop

Mit WooCommerce gibt es zusätzliche Elemente für Produktlisten, Preis, Produktbilder, Warenkorb und mehr. Vorlagen
für Produktseite und Shop legst du wie Kopfzeile und Fußzeile an. Bestellung und Bezahlung laufen weiter
über WooCommerce.

**Filter:** Setze in die Vorlage für den Shop für jeden Filter ein Element „Produktfilter“ und wähle, wonach es filtert:
Kategorie, Preis, Eigenschaft, Bewertung, Verfügbarkeit und Angebote. „Gewählte Filter“ zeigt, was gerade aktiv ist, zum
Einzeln-Entfernen. Die Filter wirken auf Produktlisten, bei denen „Welche Produkte“ auf „Aus dem Archiv“ steht. Auf dem
Handy passen sie gut in ein Popup, sonst stehen sie über den Produkten.

## Plugin entfernen

Deine Seiten bleiben als normale WordPress-Inhalte erhalten, mit Texten, Bildern und Aufbau. Gestaltung, Formulare
und alles, was sich bei jedem Aufruf ändert, brauchen das Plugin.

Formular-Eingänge werden beim Löschen des Plugins mitgelöscht. Exportiere sie vorher, wenn du sie noch brauchst.
