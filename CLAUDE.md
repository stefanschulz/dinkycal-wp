# dinkycal-wp
WordPress-Plugin (GPL-3.0-or-later): schlanke Terminverwaltung für schallwende e. V., Konzept von DinkyCal (Joomla).

Spezifikation (verbindlich): `P:\templates\schallwende\wp-plugin-spec\` (00–10). Umsetzungsplan und Abweichungen: `.doc/PLAN.md`.
Referenz-Code (nur lesen): `P:\dev\dinkycal`. Referenz-Design (nur lesen): `P:\templates\schallwende\vorschau`. Struktur-Vorbild: `P:\dev\voteflowmanager`.

## Layout
Das auszuliefernde Plugin liegt in `dinkycal-wp/`; Werkzeug, Tests, Build im Repo-Root; Projektdoku in `.doc/`.

## Regeln
- Keine externen Requests. Keine Buchungen/Serien/Konten. Namen aus Spec 01/02/04 (Beitragstypen, Meta-Keys, Hooks, CSS-Klassen) sind verbindlich.
- Code/Commits Englisch, UI-Quelltext Englisch + de_DE, Doku Deutsch. WordPress-Extra, PHPStan 6, PHPUnit + Playwright. PHP ≥ 8.2, WP ≥ 7.0.
- Sicherheit: Nonce + Capability + Sanitize/Escape überall; `defined('ABSPATH') || exit;` in jeder PHP-Datei.
- Zeit: nur `Time::today()` (WP-Zeitzone); ICS-Zeiten schwebend.
- Arbeitsweise: Meilensteine M0–M9 (Spec 09, `.doc/PLAN.md`), je Meilenstein eine Abnahmecheckliste in `.doc/PROJECT_STATUS.md`. **Direkt auf `main` arbeiten, keine Feature-Branches** (Entscheidung des Auftraggebers, 2026-10-13). Bei Unklarheit zurückfragen (Spec 10, Abschn. 6).
