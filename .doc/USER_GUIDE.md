# DinkyCal WP – Handbuch für die Redaktion

Dieses Handbuch richtet sich an Menschen, die Termine pflegen. Technik steht in [THEME_GUIDE.md](THEME_GUIDE.md) und [DEVELOPER_GUIDE.md](DEVELOPER_GUIDE.md).

## 1. Die wichtigsten Aufgaben

### Einen Termin anlegen
1. Im Menü **Termine → Neu hinzufügen** wählen.
2. Titel eintragen, bei Bedarf eine Beschreibung.
3. Unter **Termindetails** mindestens das **Datum** eintragen und eine **Kategorie** wählen. Uhrzeit, Ort, Mitwirkende, Eintritt und Tickets sind freiwillig.
4. **Veröffentlichen** klicken – der Termin ist sofort online.

Wichtig: Das Veröffentlichungsdatum in der Seitenleiste ist **nicht** das Datum der Veranstaltung. Ein Termin ohne Datum oder ohne Kategorie wird nur als Entwurf gespeichert. Ältere, schon veröffentlichte Termine ohne Kategorie bleiben online; beim Speichern erinnert eine Meldung daran.

Beispiel „Sommerfest": Titel *Sommerfest*, Datum von *18.07.2027*, Beginn *15:00*, Ende *20:00*, Ort *Gasthaus Goeke* (im Feld suchen und auswählen) – veröffentlichen.

### Einen Termin verschieben oder ändern
Termin öffnen, das Datum unter **Termindetails** ändern, **Aktualisieren** klicken. Die Liste ist sofort aktuell.

Soll ein Hinweis für Besucher erscheinen, wähle unter **Hinweis** „Verschoben“, „Programmänderung“ oder „Ausverkauft“ und trage bei Bedarf einen eigenen Text ein.

### Einen Termin absagen
Unter **Hinweis** den Eintrag **Fällt aus** wählen. Der Termin bleibt sichtbar, wird durchgestrichen und mit dem Hinweis „Fällt aus“ gekennzeichnet; im Kalender-Abo erscheint er als abgesagt. (Wer abgesagte Termine nicht in Listen sehen möchte, schaltet das unter **Termine → Einstellungen → Anzeige** ab.)

### Einen Termin kopieren
In der Terminliste mit der Maus über den Termin fahren und **Duplizieren** wählen. Die Kopie ist ein **Entwurf** – Datum anpassen und veröffentlichen. Praktisch für „dasselbe wie letztes Jahr“.

### Eintrittsbetrag für Suchmaschinen
Unter **Eintritt und Tickets** steht neben dem Text „Eintritt“ (den Besucher lesen) das freiwillige Feld **Eintrittsbetrag** (Zahl wie `15` oder `15,50`, `0` = frei). Es erscheint nicht auf der Seite, sondern nur in den strukturierten Daten für Suchmaschinen (Angebot mit Preis in Euro; die Währung ändert der Filter `dinkycal_currency`).

### Ticket- oder Anmelde-Link ergänzen
Unter **Eintritt und Tickets**: bei **Beschriftung des Hauptbuttons** z. B. „Tickets“ oder „Anmeldung“, bei **Link des Hauptbuttons** die Adresse (`https://…`) oder eine E-Mail-Adresse als `mailto:name@example.org`. Auf der Termin-Seite erscheint ein auffälliger Button.

### Tags vergeben (zum Beispiel „Club“)
Neben der Kategorie (genau eine: Konzert, Party, Messe …) kann ein Termin beliebig viele **Tags** tragen: zusätzliche Eigenschaften wie „Club“, „Open Air“ oder „Familie“. Im Editor trägst du sie im Feld **Tags** in der rechten Seitenleiste ein (Tippen, Vorschlag wählen oder Neues mit Enter anlegen). Auf der Website erscheinen die Tags als Pillen (in Listen höchstens drei, auf der Terminseite alle; „Club“ steht vorn). Ein Klick auf eine Pille zeigt alle Termine mit diesem Tag; in der Terminliste kann man außerdem im Feld **Tag** filtern. Tags verwaltest du unter **Termine → Tags**.

Das Tag, das für **Vereinsveranstaltungen** steht, legt die Einstellung **Club-Tag** fest (Standard: „Club“ mit der Adresse `verein`). Es steuert den Filter „Vereinsveranstaltungen“ in der Terminliste der Website, den Veranstalter in den Daten für Suchmaschinen und die Zuordnung beim Export/Import. Die Aufgabe „Markiere das Grillfest als Vereinsveranstaltung“ heißt jetzt: dem Termin das Tag „Club“ geben.

## 2. Orte
Orte werden einmal angelegt (**Termine → Orte**) und bei vielen Terminen wiederverwendet. Im Termin tippst du ein paar Buchstaben in **Ort** und wählst den Treffer. Wird ein Ort nicht gefunden, kannst du ihn direkt im Termin neu anlegen („Als Ort verwenden“). Ein Ort, der noch gebraucht wird, wird beim Löschen nicht stillschweigend entfernt: Du entscheidest, ob Name und Adresse als Freitext in den Terminen bleiben.

Ist ein Ort einmalig, genügt der **Freitext** (Name und Adresse).

### Orte aufräumen
In der Ortsliste zeigt die Spalte **Termine**, wie oft ein Ort verwendet wird. Das Auswahlfeld **Orte prüfen** blendet nur **Orte ohne Termine** oder **Mögliche Dubletten** ein (gleicher Name – Groß-/Kleinschreibung und Länderkürzel wie „(NL)“ zählen nicht – oder gleiche Adresse; Dubletten stehen nebeneinander). Zum Zusammenführen die Orte ankreuzen und **Orte zusammenführen …** wählen. Auf der Bestätigungsseite steht der Ort mit den meisten Terminen vorausgewählt; die Termine der anderen wandern zu ihm, die anderen Orte werden **endgültig gelöscht**. Die Meldung danach nennt Namen und Adressen der gelöschten Orte.

### Mehrere Termine auf einmal ändern
In der Terminliste Termine ankreuzen und unter **Mehrfachaktionen** wählen:
- **Veröffentlichen**, **Auf Entwurf setzen**, **Club-Tag hinzufügen** / **Club-Tag entfernen** wirken sofort.
- **Kategorie setzen …**, **Ort setzen …**, **Ort entfernen …**, **In eine Tour aufnehmen …**, **Aus der Tour entfernen …** führen zuerst auf eine Bestätigungsseite. Dort steht, **wie viele Termine** geändert werden; erst „Termine ändern“ führt die Änderung aus. Beim Entfernen eines Ortes bleiben Name und Adresse als Freitext im Termin.

### Touren
Eine **Tour** ist dasselbe Programm an mehreren Terminen, etwa in verschiedenen Städten. Im Termin unter **Tour** wählst du „Neue Tour mit diesem Termin beginnen“ oder eine vorhandene Tour; darunter siehst du die anderen Termine der Tour. Auf der Detailseite erscheint „Weitere Termine dieser Tour“ (nur kommende, nicht abgesagte). In der Terminliste filtert **Tour** nach einer Tour. Mehrere Termine auf einmal in eine Tour: Mehrfachaktion „In eine Tour aufnehmen …“. **Duplizieren** übernimmt die Tour – praktisch für den nächsten Tourtermin.

## 3. Termine auf der Website zeigen
- **Terminliste:** automatisch unter `/termine/` (Adresse in den Einstellungen änderbar). Ein Menüeintrag dorthin gehört unter **Design → Menüs** → *Benutzerdefinierte Links* mit der Adresse der Terminliste (das Plugin verändert keine Menüs).
- **Block „Termine“** in jede Seite einfügen (Optionen in der Seitenleiste: Anzahl, Kategorie, Liste oder Karten …).
- **Block „Nächster Termin“** (z. B. Startseite): zeigt den nächsten nicht abgesagten Termin; gibt es keinen, bleibt die Stelle leer.
- **Block „Einzelner Termin“**: ein ausgesuchter Termin als Karte.
- **Nach Tag filtern:** Besucher wählen in der Terminliste das Feld **Tag** oder klicken auf eine Pille (Adresse `/termine/tag/open-air/`). Für eigene Seiten: Block-Einstellung „Tag (Adresse)“ oder Shortcode `[dinkycal_events tag="open-air"]` (auch bei „Nächster Termin“); `club="1"` ist die Kurzform für das Club-Tag.
- **Shortcodes** für Seiten ohne Block-Editor: `[dinkycal_events limit="6" category="konzerte"]`, `[dinkycal_next_event label="Nächstes Konzert"]`, `[dinkycal_event id="12"]`.
- **Kalender-Abo:** `/termine/feed.ics` – diese Adresse kann in Outlook, Apple Kalender oder Google Kalender abonniert werden.
- **Nachrichten-Feed (RSS/Atom):** `/termine/feed/` bzw. `/termine/feed/atom/` – kommende Termine, früheste zuerst, mit dem Datum im Titel („17.10. – Awakenings All-Dayer“).
- **Karte:** Die Terminseite verlinkt den Ort auf OpenStreetMap. Hat der Ort ein gespeichertes **Kartenbild**, wird es mit „© OpenStreetMap“ darüber angezeigt; es liegt auf der eigenen Website. Unter *Einstellungen → Karte* lässt sich „Nur Link“ oder gar keine Karte wählen.

## 4. Einstellungen
**Termine → Einstellungen** (nur Administratoren): Termine pro Seite, Gruppierung nach Monat, Suchfeld, Adresse der Liste und des Feeds (nach dem Speichern sofort gültig; gibt es schon eine Seite mit dieser Adresse, erscheint eine Warnung), Kartenlink, **Club-Tag**, **Alte Adressen weiterleiten** (leitet `/news/Termine.html`, `/news/Termine2024.html` und `/atom/Termine.xml` der alten Website auf die neuen Seiten um), Erscheinungsbild („Schallwende“ gibt der Terminliste das Aussehen der Vereinswebsite) und das Löschen der Daten beim Deinstallieren.

## 5. Sichern und Umziehen: Import / Export
**Termine → Import / Export** (nur Administratoren).
- **Export:** JSON (ohne Bilder), ZIP (mit Beitragsbildern) oder iCalendar. Das Format ist das von DinkyCal für Joomla.
- **Import:** Datei hochladen, **Analyse** ansehen (es wird nichts geschrieben), dann **Jetzt importieren**. Der Import ergänzt nur und überschreibt nie; dieselbe Datei zweimal zu importieren legt nichts doppelt an. Den Bericht gibt es als CSV.
- Dateien im Serverordner werden angezeigt und können dort gelöscht werden.

**Alte Termine des Vereins (2016–2025)** liegen noch als HTML-Seiten auf der alten Website. Das einmalige Hilfsprogramm `bin/convert-legacy-events.py` macht daraus eine Austauschdatei:

```bash
curl -O https://schallwen.de/news/Termine.html -O https://schallwen.de/news/Termine2024.html
python bin/convert-legacy-events.py alte-termine.json Termine.html Termine2024.html --report pruefen.csv
```

Danach `pruefen.csv` lesen, die Datei bei Bedarf prüfen und unter *Import / Export* importieren (erst „Analyse“). Orte mit Adresse werden als Orte angelegt, die übrigen als Freitext; „fällt aus!“ wird zum Hinweis „Fällt aus“, das Vereinslogo vor dem Titel zur Vereinsveranstaltung. Dieselbe Veranstaltung auf mehreren Seiten wird nur einmal übernommen, bereits vorhandene Termine bleiben unberührt.

Auf der Kommandozeile (WP-CLI): `wp dinkycal export datei.json`, `wp dinkycal import datei.zip --dry-run`, `wp dinkycal check-venues`.

## 6. Datenschutz
**Kartenbild anlegen:** Am Ort unter *Ortsdetails* die Adresse eintragen, **Adresse suchen** klicken (oder **In der Karte wählen**), den Marker bei Bedarf per Klick in die Karte versetzen, den Ausschnitt einstellen und **Als Kartenbild übernehmen**. Danach den Ort speichern. Nur diese Knöpfe nehmen Kontakt zu OpenStreetMap auf.

Kommt ein Ort aus einem Import, bringt er Position und Kartenbild mit; der Link zeigt dann genau auf diese Stelle. Wird die Adresse des Orts geändert, verfallen beide.

Das Plugin lädt nichts von fremden Servern (keine Schriften, Karten, Statistik) und setzt keine Cookies. Der Kartenlink öffnet OpenStreetMap erst auf Klick. Unter **Einstellungen → Datenschutz** schlägt WordPress einen Textbaustein für die Datenschutzerklärung vor („Terminkalender“). Namen von Mitwirkenden sind redaktionelle Inhalte – bei Privatpersonen bitte Einwilligung bzw. berechtigtes Interesse klären.

## 7. Wenn etwas nicht klappt
| Beobachtung | Ursache / Lösung |
|---|---|
| „Bitte gib ein Datum ein“ – Termin ist ein Entwurf | Datum unter *Termindetails* eintragen, dann veröffentlichen |
| „Bitte wähle eine Kategorie“ – Termin ist ein Entwurf | Unter *Termindetails* → *Einordnung* eine Kategorie wählen, dann veröffentlichen |
| Termin fehlt in der Liste | Datum in der Vergangenheit (dann unter *Archiv*), Entwurf oder Papierkorb |
| Ort doppelt vorhanden | Beim Anlegen erscheint eine Warnung; unter *Orte* prüfen |
| `/termine/` zeigt „Seite nicht gefunden“ | Einstellungen speichern oder *Einstellungen → Permalinks → Speichern* |
| Import bricht ab | Bericht (CSV) lesen; Dateien über dem Upload-Limit stattdessen per FTP in den Transferordner legen |

## 8. Testdrehbuch (Abnahme)
Eine Person ohne Vorkenntnisse löst ohne Hilfe, in unter 15 Minuten, mindestens 5 von 6 Aufgaben:
1. „Lege den Termin ‚Sommerfest‘ am 18. Juli 2027, 15–20 Uhr im ‚Gasthaus Goeke‘ an und veröffentliche ihn.“
2. „Verschiebe ihn auf den 25. Juli.“
3. „Der Termin am 14. November fällt aus – kennzeichne das.“
4. „Lege eine Kopie des EM-Breakfasts für das nächste Jahr an.“
5. „Füge zum Phobos-Festival einen Ticket-Link hinzu.“
6. „Markiere das Grillfest als Vereinsveranstaltung.“

Die Aufgaben 1–6 sind als automatisierte Tests im echten Block-Editor abgebildet (`tests/e2e/editor-tasks.spec.ts`); der Test mit einer realen Person steht noch aus (siehe `PROJECT_STATUS.md`).
