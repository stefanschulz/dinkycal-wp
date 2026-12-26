# dinkycal-wp
WordPress-Plugin (GPL-3.0-or-later): schlanke Terminverwaltung für schallwende e. V., Konzept von DinkyCal (Joomla).

Spezifikation (verbindlich): `P:\templates\schallwende\wp-plugin-spec\` (00–10). Umsetzungsplan und Abweichungen: `.doc/PLAN.md`.
Referenz-Code (nur lesen): `P:\dev\dinkycal`. Referenz-Design (nur lesen): `P:\templates\schallwende\vorschau`. Struktur-Vorbild: `P:\dev\voteflowmanager`.

## Layout
Das auszuliefernde Plugin liegt in `dinkycal-wp/`; Werkzeug, Tests, Build im Repo-Root; Projektdoku in `.doc/`.

## Regeln
- Keine externen Requests (Ausnahmen nur im Backend: die Update-Prüfung bei www.the-loom.de, `Updater`, ohne Angaben zur Website; und die Karte im Ortsformular – Adresssuche und Kacheln von OpenStreetMap, erst auf Knopfdruck). Keine Buchungen/Serien/Konten. Namen aus Spec 01/02/04 (Beitragstypen, Meta-Keys, Hooks, CSS-Klassen) sind verbindlich.
- Code/Commits Englisch, UI-Quelltext Englisch + de_DE, Doku Deutsch. WordPress-Extra, PHPStan 6, PHPUnit + Playwright. PHP ≥ 8.2, WP ≥ 7.0.
- Sicherheit: Nonce + Capability + Sanitize/Escape überall; `defined('ABSPATH') || exit;` in jeder PHP-Datei.
- Zeit: nur `Time::today()` (WP-Zeitzone); ICS-Zeiten schwebend.
- Arbeitsweise: Meilensteine M0–M9 (Spec 09, `.doc/PLAN.md`), je Meilenstein eine Abnahmecheckliste in `.doc/PROJECT_STATUS.md`. **Direkt auf `main` arbeiten, keine Feature-Branches** (Entscheidung des Auftraggebers, 2026-10-13). Bei Unklarheit zurückfragen (Spec 10, Abschn. 6).

## Changelog und Release Notes

- Jeder Versionsabschnitt in CHANGELOG.md beginnt direkt unter der Versionsüberschrift mit ein bis zwei Sätzen für Anwender, vor der ersten Zwischenüberschrift (### Added usw.).
- Die Sätze sagen, was sich für Anwender ändert. Keine Klassen-, Datei- oder Funktionsnamen, keine Interna, keine Aufzählung, höchstens etwa 250 Zeichen.
- Sie stehen in der Sprache des Changelogs.
- Darunter folgen die Details wie bisher, knapp: eine Zeile je Änderung.
- Diese Sätze erscheinen unverändert als Beitrag auf der Website. Sie dürfen nichts versprechen, was das Release nicht enthält.
