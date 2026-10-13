# DinkyCal WP – Handbuch für die Redaktion

Dieses Handbuch richtet sich an Menschen, die Termine pflegen. Technik steht in [THEME_GUIDE.md](THEME_GUIDE.md) und [DEVELOPER_GUIDE.md](DEVELOPER_GUIDE.md).

## 1. Die wichtigsten Aufgaben

### Einen Termin anlegen
1. Im Menü **Termine → Neu hinzufügen** wählen.
2. Titel eintragen, bei Bedarf eine Beschreibung.
3. Unter **Termindetails** mindestens das **Datum** eintragen. Uhrzeit, Ort, Mitwirkende, Eintritt und Tickets sind freiwillig.
4. **Veröffentlichen** klicken – der Termin ist sofort online.

Wichtig: Das Veröffentlichungsdatum in der Seitenleiste ist **nicht** das Datum der Veranstaltung. Ein Termin ohne Datum wird nur als Entwurf gespeichert.

Beispiel „Sommerfest": Titel *Sommerfest*, Datum von *18.07.2027*, Beginn *15:00*, Ende *20:00*, Ort *Gasthaus Goeke* (im Feld suchen und auswählen) – veröffentlichen.

### Einen Termin verschieben oder ändern
Termin öffnen, das Datum unter **Termindetails** ändern, **Aktualisieren** klicken. Die Liste ist sofort aktuell.

Soll ein Hinweis für Besucher erscheinen, wähle unter **Hinweis** „Verschoben“, „Programmänderung“ oder „Ausverkauft“ und trage bei Bedarf einen eigenen Text ein.

### Einen Termin absagen
Unter **Hinweis** den Eintrag **Fällt aus** wählen. Der Termin bleibt sichtbar, wird durchgestrichen und mit dem Hinweis „Fällt aus“ gekennzeichnet; im Kalender-Abo erscheint er als abgesagt. (Wer abgesagte Termine nicht in Listen sehen möchte, schaltet das unter **Termine → Einstellungen → Anzeige** ab.)

### Einen Termin kopieren
In der Terminliste mit der Maus über den Termin fahren und **Duplizieren** wählen. Die Kopie ist ein **Entwurf** – Datum anpassen und veröffentlichen. Praktisch für „dasselbe wie letztes Jahr“.

### Ticket- oder Anmelde-Link ergänzen
Unter **Eintritt und Tickets**: bei **Beschriftung des Hauptbuttons** z. B. „Tickets“ oder „Anmeldung“, bei **Link des Hauptbuttons** die Adresse (`https://…`) oder eine E-Mail-Adresse als `mailto:name@example.org`. Auf der Termin-Seite erscheint ein auffälliger Button.

### Vereinsveranstaltung markieren
Unter **Einordnung** das Häkchen **Vereinsveranstaltung** setzen. In Liste und Detailseite erscheint die Pille „Verein“; der Filter „Vereinsveranstaltungen“ findet den Termin.

## 2. Orte
Orte werden einmal angelegt (**Termine → Orte**) und bei vielen Terminen wiederverwendet. Im Termin tippst du ein paar Buchstaben in **Ort** und wählst den Treffer. Wird ein Ort nicht gefunden, kannst du ihn direkt im Termin neu anlegen („Als Ort verwenden“). Ein Ort, der noch gebraucht wird, wird beim Löschen nicht stillschweigend entfernt: Du entscheidest, ob Name und Adresse als Freitext in den Terminen bleiben.

Ist ein Ort einmalig, genügt der **Freitext** (Name und Adresse).

## 3. Termine auf der Website zeigen
- **Terminliste:** automatisch unter `/termine/` (Adresse in den Einstellungen änderbar). Ein Menüeintrag dorthin gehört unter **Design → Menüs** → *Benutzerdefinierte Links* mit der Adresse der Terminliste (das Plugin verändert keine Menüs).
- **Block „Termine“** in jede Seite einfügen (Optionen in der Seitenleiste: Anzahl, Kategorie, Liste oder Karten …).
- **Block „Nächster Termin“** (z. B. Startseite): zeigt den nächsten nicht abgesagten Termin; gibt es keinen, bleibt die Stelle leer.
- **Block „Einzelner Termin“**: ein ausgesuchter Termin als Karte.
- **Shortcodes** für Seiten ohne Block-Editor: `[dinkycal_events limit="6" category="konzerte"]`, `[dinkycal_next_event label="Nächstes Konzert"]`, `[dinkycal_event id="12"]`.
- **Kalender-Abo:** `/termine/feed.ics` – diese Adresse kann in Outlook, Apple Kalender oder Google Kalender abonniert werden.

## 4. Einstellungen
**Termine → Einstellungen** (nur Administratoren): Termine pro Seite, Gruppierung nach Monat, Suchfeld, Adresse der Liste und des Feeds (nach dem Speichern sofort gültig; gibt es schon eine Seite mit dieser Adresse, erscheint eine Warnung), Kartenlink, Beschriftung „Verein“, Erscheinungsbild („Schallwende“ gibt der Terminliste das Aussehen der Vereinswebsite) und das Löschen der Daten beim Deinstallieren.

## 5. Sichern und Umziehen: Import / Export
**Termine → Import / Export** (nur Administratoren).
- **Export:** JSON (ohne Bilder), ZIP (mit Beitragsbildern) oder iCalendar. Das Format ist das von DinkyCal für Joomla.
- **Import:** Datei hochladen, **Analyse** ansehen (es wird nichts geschrieben), dann **Jetzt importieren**. Der Import ergänzt nur und überschreibt nie; dieselbe Datei zweimal zu importieren legt nichts doppelt an. Den Bericht gibt es als CSV.
- Dateien im Serverordner werden angezeigt und können dort gelöscht werden.

Auf der Kommandozeile (WP-CLI): `wp dinkycal export datei.json`, `wp dinkycal import datei.zip --dry-run`, `wp dinkycal check-venues`.

## 6. Datenschutz
Das Plugin lädt nichts von fremden Servern (keine Schriften, Karten, Statistik) und setzt keine Cookies. Der Kartenlink öffnet OpenStreetMap erst auf Klick. Unter **Einstellungen → Datenschutz** schlägt WordPress einen Textbaustein für die Datenschutzerklärung vor („Terminkalender“). Namen von Mitwirkenden sind redaktionelle Inhalte – bei Privatpersonen bitte Einwilligung bzw. berechtigtes Interesse klären.

## 7. Wenn etwas nicht klappt
| Beobachtung | Ursache / Lösung |
|---|---|
| „Bitte gib ein Datum ein“ – Termin ist ein Entwurf | Datum unter *Termindetails* eintragen, dann veröffentlichen |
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
