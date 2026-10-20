# Entwicklungsumgebung (Docker)

WordPress 7 (PHP 8.4, Apache) + MySQL 8, Plugin-Ordner `dinkycal-wp/` live eingebunden, Repo read-only unter `/repo` (für die Integrationstests). Voraussetzung: das gemeinsame Docker-Netz `dev-proxy` existiert (`docker network create dev-proxy`, falls nicht).

## Start

```bash
docker compose -f .docker/docker-compose.yml up -d
```

Erreichbar unter <http://dinkycal-wp.localhost/> (Traefik) bzw. <http://localhost:8093/>.

## Einmalige Installation

```bash
docker compose -f .docker/docker-compose.yml run --rm wpcli wp core install --url=http://dinkycal-wp.localhost --title="DinkyCal WP Dev" --admin_user=admin --admin_password=Admin1234!secure --admin_email=dev@dinkycal-wp.localhost --skip-email
docker compose -f .docker/docker-compose.yml run --rm wpcli wp plugin activate dinkycal-wp
docker compose -f .docker/docker-compose.yml run --rm wpcli wp language core install de_DE
```

Für die öffentliche Terminliste (`/termine/`) und die E2E-Tests braucht die Instanz sprechende Adressen:

```bash
docker compose -f .docker/docker-compose.yml run --rm wpcli wp rewrite structure '/%postname%/' --hard
```

Damit die Terminseite in der Website-Navigation der Dev-Instanz erreichbar ist (wiederholbar, ändert nichts doppelt):

```bash
MSYS_NO_PATHCONV=1 docker compose -f .docker/docker-compose.yml run --rm wpcli wp eval-file /repo/.docker/add-events-nav-link.php
```

Auf einer echten Website legt man den Eintrag einmal selbst an: Block-Theme → Website-Editor → Navigation → Link hinzufügen → Adresse der Terminseite (`/termine/`); klassisches Theme → Design → Menüs → Eigener Link. Das Plugin ändert Menüs nicht von selbst.

Das Admin-Passwort ist ein reines Dev-Stack-Passwort (nicht geheim, nur lokal). Die WordPress-Version steuert das Image-Tag (`wordpress:php8.4-apache` = aktuelles Release).

## Integrationstests

Einmalig (Testbibliothek + Test-Datenbank, siehe `bin/install-wp-tests.sh`):

```bash
docker compose -f .docker/docker-compose.yml exec -T db mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS wordpress_test; GRANT ALL PRIVILEGES ON wordpress_test.* TO 'wordpress'@'%'; FLUSH PRIVILEGES;"
MSYS_NO_PATHCONV=1 docker compose -f .docker/docker-compose.yml exec -T wordpress bash /repo/bin/install-wp-tests.sh wordpress_test wordpress wordpress dinkycal-wp-db
```

Dann jederzeit:

```bash
composer install            # auf dem Host (legt /vendor an, im Container read-only sichtbar)
.docker/test.sh
```

Die Testbibliothek liegt im beschreibbaren Container-Layer (`/wp-tests-lib`) und muss nach dem Neuanlegen des Containers erneut installiert werden.

## Zurücksetzen

```bash
docker compose -f .docker/docker-compose.yml down -v
```

## Achtung: Plugin deinstallieren

Der Plugin-Ordner ist live aus dem Repo eingebunden. `wp plugin uninstall dinkycal-wp` **löscht die Plugin-Dateien** – also den Quellordner `dinkycal-wp/` im Repo. Zum Testen von `uninstall.php` immer `--skip-delete` verwenden:

```bash
docker compose -f .docker/docker-compose.yml run --rm wpcli wp plugin deactivate dinkycal-wp
docker compose -f .docker/docker-compose.yml run --rm wpcli wp plugin uninstall dinkycal-wp --skip-delete
```

## Demo-Inhalte

`seed-demo.php` legt Beispieltermine (inkl. abgesagt, ausverkauft, verschoben, mehrtägig, Archiv, Entwurf, mit Bild) und die Seiten `/demo-startseite/`, `/demo-bloecke/`, `/demo-shortcodes/`, `/demo-leer/` an (alle Blöcke und Shortcodes in üblichen Varianten). Wiederholbar; ersetzt nur Inhalte mit „Demo“ im Titel:

```bash
docker compose -f .docker/docker-compose.yml run --rm -T wpcli wp eval-file /repo/.docker/seed-demo.php
```

Vor den E2E-Tests entfernen (sie erwarten eine leere Datenbank): alle `dinkycal_event`/`dinkycal_venue`-Beiträge inkl. Papierkorb löschen.

Das Handbuch (`.doc/USER_GUIDE.md`) ist per Bind-Mount als `docs/redaktion.md` im Plugin sichtbar; dabei legt Docker auf dem Host eine leere Platzhalter-Datei `dinkycal-wp/docs/redaktion.md` an (ignoriert in `.gitignore`, vom Release-Build übersprungen). Nach dem Neuanlegen des WordPress-Containers die Testbibliothek neu installieren (siehe oben).
