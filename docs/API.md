# CookNest API (v1)

All JSON endpoints are OCS routes, shared by the web UI and native iOS/Android apps.

```
Base URL:  https://<your-nextcloud>/ocs/v2.php/apps/cooknest/api/v1
Headers:   OCS-APIRequest: true
           Accept: application/json
Auth:      Basic auth with username + app password (Personal settings → Security),
           or Nextcloud Login Flow v2 to obtain an app password from inside the app.
```

Responses are wrapped in the usual OCS envelope: `{"ocs": {"meta": {...}, "data": {...}}}`.
Errors carry `data.error` (message) and, for validation errors, `data.errors` (field → message).

## Recipes

| Method | Path | Notes |
|---|---|---|
| GET | `/recipes` | Filters: `search`, `categories`, `tags`, `maxTime`, `favorite`, `sort` (`updated_at`, `created_at`, `title`, `total_time`, `cook_count`), `direction`, `limit` |
| GET | `/recipes/{id}` | Full recipe incl. ingredients, steps, tags, categories, tools, media |
| POST | `/recipes` | Body `{ "recipe": { … } }` |
| PUT | `/recipes/{id}` | Body `{ "recipe": { … } }` |
| DELETE | `/recipes/{id}` | |
| POST | `/recipes/delete` | Body `{ "recipeIds": [..] }` |
| POST | `/recipes/{id}/favorite` | Body `{ "favorite": true }` |
| POST | `/recipes/{id}/cooked` | Increments the cook counter |
| POST | `/recipes/{id}/media` | Multipart `file`, optional `kind` (`image`, `attachment`) |
| DELETE | `/recipes/{id}/media/{mediaId}` | |
| GET | `/recipes/{id}/versions` | Revision history |
| POST | `/recipes/{id}/restore/{revision}` | |

Binary content is served by regular routes (same authentication):

- `GET /apps/cooknest/media/{id}` – image or attachment (`imagePath: "media:{id}"` refers to it)
- `GET /apps/cooknest/recipes/{id}/export/{json|markdown|html}`

## Import

| Method | Path | Notes |
|---|---|---|
| POST | `/import/preview` | `{ "kind": "url"\|"text"\|"html"\|"markdown"\|"json", "payload": { "url" \| "text": … }, "useAi": false }` → `{ recipe, warnings, duplicates }` |
| POST | `/import/file` | Multipart `file`, `language`, `useAi` |
| POST | `/import/queue` | Background import, result via notification |
| GET | `/import/jobs` / `/import/jobs/{id}` | |

## Planner, shopping, misc

| Method | Path | Notes |
|---|---|---|
| GET | `/planner?from=YYYY-MM-DD&to=YYYY-MM-DD` | |
| POST | `/planner` | `{ "meal": { recipeId, date, slot (breakfast\|lunch\|dinner\|snack), servings } }` |
| PUT/DELETE | `/planner/{id}` | |
| GET | `/shopping` / `/shopping/{id}` | |
| POST | `/shopping` | `{ name, recipes: [{ recipeId, servings }] }` |
| POST | `/shopping/{id}/recipes` | Add more recipes |
| POST | `/shopping/{id}/items` | `{ "item": { name, quantity, unit, category } }` |
| PUT | `/shopping/{listId}/items/{itemId}` | `{ "item": { checked: true } }` |
| DELETE | `/shopping/{id}` | |
| GET | `/taxonomy` | Categories, tags, tools, ingredients, … |
| GET | `/stats` | Dashboard numbers |
| GET/PUT | `/settings` | Per-user settings |
| POST | `/settings/test-ai` | Sends a short real request to the configured AI → `{ test: { provider, model, seconds, answer } }` or a readable `error` |
| POST | `/settings/test-web-search` | Checks SearXNG/Brave → `{ test: { provider, seconds, results, recipes, example } }` |
| GET | `/assistant/chats[?recipeId=]` | Saved conversations, newest first |
| GET/PUT/DELETE | `/assistant/chats/{id}` | Chat with `messages`; PUT `{ title }` renames |
| POST | `/assistant/chats/{id}/messages/{messageId}/saved` | `{ recipeId }` remembers a saved created dish |
| GET | `/assistant/capabilities` | `{ capabilities: { webSearch } }` |
| POST | `/assistant/chat` | `{ question, chatId?, history?: [{role,text}], recipeId?, language?, web?: bool, create?: bool }` (with `chatId` the stored conversation is continued; without, a new chat is created and its `chatId` returned) → `{ response: { answer, recommendations, webRecommendations, webSearched, webError, generatedRecipe } }`. `generatedRecipe` is a full recipe object (plus `missing`) that can be posted to `/recipes`. |
