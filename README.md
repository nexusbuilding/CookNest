# CookNest 🍳

**Dein gemütliches Kochbuch für Nextcloud.** Rezepte sammeln, Schritt für Schritt kochen, die Woche planen und automatisch einkaufen – alles auf deinem eigenen Server.

> CookNest wurde mit neuem Frontend, deutscher Oberfläche und einer API für Mobile-Apps neu aufgebaut.

## Funktionen

- 📚 **Rezeptsammlung** mit Zutaten (inkl. Alternativen und Gruppen), Schritten, Timern, Temperaturen, Fotos, Kategorien, Tags und Küchengeräten
- 🔗 **Import** von Rezeptseiten (schema.org), YouTube, öffentlichen Instagram-/Facebook-Beiträgen, Text, PDF/Bildern (OCR) und `recipe.json` aus der Nextcloud-Cookbook-App – immer mit Vorschau vor dem Speichern
- 👩‍🍳 **Kochmodus** im Vollbild: große Schrift, Wischen/Pfeiltasten, mehrere Timer mit Ton und Vibration, Bildschirm bleibt an
- ⚖️ **Portionsrechner** mit Bruchdarstellung (½, ¼ …) und abhakbaren Zutaten
- 🗓️ **Essensplaner** pro Woche mit Drag & Drop und „Einkaufsliste für diese Woche“
- 🛒 **Einkaufslisten** nach Kategorien gruppiert, mit Fortschrittsbalken
- 🤖 **Optionale KI** (Nextcloud Assistent, OpenAI-kompatibel, Anthropic, Gemini) für bessere Importe und Planvorschläge
- ✨ **Kochassistent**: schlägt passende eigene Rezepte vor, erfindet aus deinen Resten ein neues Gericht (als Rezept speicherbar) und sucht auf Wunsch im Internet nach Rezepten (SearXNG oder Brave Search), die du mit einem Klick importierst
- 🌙 Hell/Dunkel-Modus und mobile Ansicht über das Nextcloud-Design
- 📱 **API für iOS/Android** (siehe [docs/API.md](docs/API.md))

## Installation

Voraussetzungen: Nextcloud 31–35, PHP 8.1+.

**Aus einem Release:** `cooknest-<version>.tar.gz` von der Releases-Seite herunterladen, nach `custom_apps/` entpacken und die App unter *Apps* aktivieren.

**Aus dem Quellcode:**

```sh
cd /var/www/html/custom_apps
git clone https://github.com/nexusbuilding/cooknest.git
cd cooknest
make build          # npm ci, npm run build, composer install --no-dev
php ../../occ app:enable cooknest
```

Ein installierbares Paket erzeugt `make release` unter `build/`. Ein Git-Tag `v*` baut es automatisch per GitHub Actions.

## Entwicklung

| Bereich | Technik |
|---|---|
| Backend | PHP 8.1, Nextcloud App Framework, OCS-API unter `/ocs/v2.php/apps/cooknest/api/v1` |
| Frontend | Vue 3, `@nextcloud/vue` 9, Vite (`src/`) |
| Übersetzungen | `l10n/` (Deutsch); neue Texte in `tools/l10n_de.py` ergänzen |

```sh
npm ci && npm run dev     # Frontend im Watch-Modus bauen
make test                 # PHP-Smoke-Tests, PHPUnit, TypeScript-Check
```

## Lizenz

MIT – siehe [LICENSE](LICENSE).
