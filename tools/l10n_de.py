import json, sys
T = {
"A – Z":"A – Z","AI assistance":"KI-Unterstützung","API key":"API-Schlüssel","API key (saved – leave empty to keep)":"API-Schlüssel (gespeichert – leer lassen, um ihn zu behalten)",
"Add":"Hinzufügen","Add ingredient":"Zutat hinzufügen","Add ingredients":"Zutaten übernehmen","Add item, e.g. “2 l milk”":"Artikel hinzufügen, z. B. „2 l Milch“",
"Add meal":"Mahlzeit hinzufügen","Add step":"Schritt hinzufügen","Add to favorites":"Zu Favoriten hinzufügen","Add to meal plan":"Zum Essensplan hinzufügen",
"Add to plan":"Einplanen","Add to shopping list":"Auf die Einkaufsliste","Added to the meal plan":"Zum Essensplan hinzugefügt","Added to “{name}”":"Zu „{name}“ hinzugefügt",
"All done!":"Fertig!","All lists":"Alle Listen","All recipes":"Alle Rezepte","Average time":"Ø Zubereitungszeit","Back":"Zurück","Basics":"Grunddaten",
"Breakfast":"Frühstück","Bring in a recipe":"Rezept importieren","Calories":"Kalorien","Calories per serving":"Kalorien pro Portion","Cancel":"Abbrechen",
"Categories":"Kategorien","Choose a recipe":"Rezept auswählen","Choose …":"Auswählen …","Cook":"Kochen","Cook (min)":"Kochzeit (Min.)","Cook mode":"Kochmodus",
"CookNest navigation":"CookNest-Navigation","Cookbook":"Kochbuch","Cooked":"Gekocht","Create":"Erstellen","Create one here or add a recipe from its page.":"Lege hier eine an oder füge ein Rezept über seine Seite hinzu.",
"Create your first recipe or import one from a website.":"Lege dein erstes Rezept an oder importiere eines von einer Website.","Cuisine":"Küche","Day":"Tag",
"Delete":"Löschen","Delete list":"Liste löschen","Delete this shopping list?":"Diese Einkaufsliste löschen?","Delete “{title}” permanently?":"„{title}“ endgültig löschen?",
"Difficulty":"Schwierigkeit","Dinner":"Abendessen","Done!":"Fertig!","Drag meals to move them between days.":"Ziehe Mahlzeiten, um sie zwischen Tagen zu verschieben.",
"Drop a file here or click to choose":"Datei hierher ziehen oder klicken","Easy":"Einfach","Very easy":"Sehr einfach","Expert":"Profi","Edit":"Bearbeiten","Edit recipe":"Rezept bearbeiten",
"Endpoint URL":"Endpunkt-URL","Endpoint URL (optional)":"Endpunkt-URL (optional)","Enjoy your meal!":"Guten Appetit!","Enjoy your meal.":"Guten Appetit!",
"Equipment":"Küchengeräte","Everything here is optional. CookNest works without AI or OCR.":"Alles hier ist optional. CookNest funktioniert auch ohne KI oder Texterkennung.",
"Export as JSON-LD":"Als JSON-LD exportieren","Export as Markdown":"Als Markdown exportieren","External service":"Externer Dienst","Favorites":"Favoriten",
"Fewer servings":"Weniger Portionen","File":"Datei","Finish":"Fertig","Folder for photos in your Files":"Ordner für Fotos in deinen Dateien",
"From a website, YouTube, Instagram, Facebook, plain text or a file. Nothing is saved before you review it.":"Von einer Website, YouTube, Instagram, Facebook, aus Text oder einer Datei. Gespeichert wird erst nach deiner Prüfung.",
"General":"Allgemein","Good afternoon":"Guten Tag","Good evening":"Guten Abend","Good morning":"Guten Morgen","Hard":"Schwer","Hide checked items":"Erledigte ausblenden",
"Imperial (oz, cups)":"Imperial (oz, cups)","Import":"Importieren","Import recipe":"Rezept importieren","Imported draft – check everything, then save.":"Importierter Entwurf – bitte alles prüfen und dann speichern.",
"Improve result with AI (if configured)":"Ergebnis mit KI verbessern (falls eingerichtet)","Ingredient":"Zutat","Ingredients":"Zutaten",
"Ingredients for {servings} servings will be added.":"Die Zutaten für {servings} Portionen werden hinzugefügt.","Languages (e.g. deu+eng)":"Sprachen (z. B. deu+eng)",
"Leave cook mode":"Kochmodus verlassen","Link":"Link","Link to the recipe":"Link zum Rezept","Local (tesseract / pdftotext)":"Lokal (tesseract / pdftotext)",
"Looks similar to:":"Ähnelt:","Lunch":"Mittagessen","Mark as cooked":"Als gekocht markieren","Mark recipes with the heart to find them here.":"Markiere Rezepte mit dem Herz, um sie hier zu finden.",
"Marked as cooked":"Als gekocht markiert","Meal":"Mahlzeit","Meal planner":"Essensplaner","Measurement system":"Maßsystem","Medium":"Mittel","Metric (g, ml)":"Metrisch (g, ml)",
"Mobile apps & API":"Mobile Apps & API","Model":"Modell","More actions":"Weitere Aktionen","More servings":"Mehr Portionen","Most cooked":"Am häufigsten gekocht","Move up":"Nach oben",
"Native apps connect via the CookNest API. Create an app password under Personal settings → Security and use it together with this address:":"Native Apps verbinden sich über die CookNest-API. Erstelle unter Persönliche Einstellungen → Sicherheit ein App-Passwort und nutze es mit dieser Adresse:",
"New list":"Neue Liste","New list name":"Name der neuen Liste","New recipe":"Neues Rezept","Newest":"Neueste","Next":"Weiter","Next week":"Nächste Woche",
"Nextcloud Assistant":"Nextcloud Assistent","No recipes found":"Keine Rezepte gefunden","No shopping lists yet":"Noch keine Einkaufslisten","Note":"Notiz","Notes":"Notizen",
"Notes & source":"Notizen & Quelle","Notes, tips, variations":"Notizen, Tipps, Varianten","Nothing planned yet.":"Noch nichts geplant.","Off":"Aus",
"One ingredient per line, e.g. “200 g flour”":"Eine Zutat pro Zeile, z. B. „200 g Mehl“","Open meal planner":"Essensplaner öffnen","Open recipe":"Rezept öffnen",
"Organisation":"Einordnung","Other":"Sonstiges","Fruit & vegetables":"Obst & Gemüse","Dairy & eggs":"Milchprodukte & Eier","Meat & fish":"Fleisch & Fisch","Bread & bakery":"Brot & Backwaren","Baking":"Backzutaten","Spices & oils":"Gewürze & Öle","Pantry":"Vorrat","Drinks":"Getränke","Frozen":"Tiefkühl","Other OpenAI-compatible":"Anderer OpenAI-kompatibler Dienst","Overview":"Übersicht",
"PDF, image (OCR), JSON, Markdown, HTML or text – including recipe.json files from the Nextcloud Cookbook app":"PDF, Bild (OCR), JSON, Markdown, HTML oder Text – auch recipe.json-Dateien aus der Nextcloud-Cookbook-App",
"Password":"Passwort","Paste as text":"Als Text einfügen","Paste the recipe text":"Rezepttext einfügen","Pause":"Pause","Personal settings":"Persönliche Einstellungen",
"Plan":"Einplanen","Plan & shop":"Planen & einkaufen","Planned for today":"Heute geplant","Prep":"Vorbereitung","Prep (min)":"Vorbereitung (Min.)","Preparation":"Zubereitung",
"Preview":"Vorschau","Previous week":"Vorherige Woche","Print":"Drucken","Provider":"Anbieter","Qty":"Menge","Quickest":"Am schnellsten","Reading recipe …":"Rezept wird gelesen …",
"Reads recipes from photos and scanned PDFs. Local mode needs tesseract and pdftotext on the server.":"Liest Rezepte aus Fotos und gescannten PDFs. Der lokale Modus braucht tesseract und pdftotext auf dem Server.",
"Recently updated":"Zuletzt bearbeitet","Recipe deleted":"Rezept gelöscht","Recipe saved":"Rezept gespeichert","Recipes":"Rezepte","Remove":"Entfernen",
"Remove from favorites":"Aus Favoriten entfernen","Remove timer":"Timer entfernen","Rest":"Ruhezeit","Rest (min)":"Ruhezeit (Min.)","Resume":"Fortsetzen",
"Review in editor":"Im Editor prüfen","Save":"Speichern","Save recipe":"Rezept speichern","Search by title, ingredient or tag":"Nach Titel, Zutat oder Tag suchen",
"Search recipes …":"Rezepte suchen …","Servings":"Portionen","Set timer":"Timer stellen","Settings":"Einstellungen","Settings saved":"Einstellungen gespeichert",
"Shopping list":"Einkaufsliste","Shopping list created":"Einkaufsliste erstellt","Shopping list for this week":"Einkaufsliste für diese Woche","Shopping lists":"Einkaufslisten",
"Short description":"Kurzbeschreibung","Show all":"Alle anzeigen","Show checked items":"Erledigte anzeigen","Snack":"Snack","Sort":"Sortierung","Source":"Quelle",
"Source URL":"Quell-URL","Source name":"Name der Quelle","Start cooking":"Jetzt kochen","Start timer ({time})":"Timer starten ({time})","Step {n}":"Schritt {n}",
"Step {n} of {total}":"Schritt {n} von {total}","Subtitle":"Untertitel","Surprise me":"Überrasch mich","Tags":"Tags","Temp. (°C)":"Temp. (°C)","Text":"Text",
"Text recognition (OCR)":"Texterkennung (OCR)","The recipe could not be loaded":"Das Rezept konnte nicht geladen werden","This recipe is protected":"Dieses Rezept ist geschützt",
"This week":"Diese Woche","Time":"Zeit","Time & servings":"Zeit & Portionen","Timer (min)":"Timer (Min.)","Timer in minutes":"Timer in Minuten","Times cooked":"Mal gekocht",
"Title":"Titel","Total":"Gesamt","Try another search or create a new recipe.":"Versuche eine andere Suche oder lege ein neues Rezept an.","Unit":"Einheit",
"Untitled recipe":"Rezept ohne Titel","Upload photo":"Foto hochladen",
"Used to improve imports and to suggest meal plans. Recipe data is only sent to the provider you choose.":"Wird genutzt, um Importe zu verbessern und Essenspläne vorzuschlagen. Rezeptdaten gehen nur an den Anbieter, den du wählst.",
"Week of {date}":"Woche ab {date}","Weekly shopping":"Wocheneinkauf","What would you like to cook today?":"Was möchtest du heute kochen?",
"Works with most recipe websites (schema.org), YouTube videos and public Instagram or Facebook posts.":"Funktioniert mit den meisten Rezeptseiten (schema.org), YouTube-Videos und öffentlichen Instagram- oder Facebook-Beiträgen.",
"Wrong password":"Falsches Passwort","Your cookbook is still empty":"Dein Kochbuch ist noch leer","e.g. Oven, Blender":"z. B. Backofen, Mixer",
"e.g. Pasta, Dessert":"z. B. Pasta, Dessert","e.g. vegetarian, quick":"z. B. vegetarisch, schnell","optional":"optional","or":"oder","pdftotext command":"pdftotext-Befehl",
"tesseract command":"tesseract-Befehl","{checked} of {total} done":"{checked} von {total} erledigt","{h} h":"{h} Std.","{h} h {m} min":"{h} Std. {m} Min.",
"{label}: timer finished":"{label}: Timer abgelaufen","{m} min":"{m} Min.","… or image URL":"… oder Bild-URL","≤ 1 h":"≤ 1 Std.","≤ 15 min":"≤ 15 Min.","≤ 30 min":"≤ 30 Min.",
# PHP
"CookNest":"CookNest","Recipe import completed: %s":"Rezeptimport abgeschlossen: %s","Recipe import failed":"Rezeptimport fehlgeschlagen","Recipe":"Rezept","Total time":"Gesamtzeit","View all":"Alle anzeigen",
}
P = {
"_%n recipe_::_%n recipes_":["%n Rezept","%n Rezepte"],
"_%n serving_::_%n servings_":["%n Portion","%n Portionen"],
"_%n ingredient_::_%n ingredients_":["%n Zutat","%n Zutaten"],
"_%n step_::_%n steps_":["%n Schritt","%n Schritte"],
}
strings = [l.rstrip('\n') for l in open(sys.argv[1], encoding='utf-8')]
missing = [s for s in strings if s not in T]
if missing: print('MISSING', missing); sys.exit(1)
trans = {**T, **P}
plural = "nplurals=2; plural=(n != 1);"
out = sys.argv[2]
for lang in ['de', 'de_DE']:
    json.dump({"translations": trans, "pluralForm": plural}, open(f"{out}/{lang}.json", 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    open(f"{out}/{lang}.js", 'w', encoding='utf-8').write('OC.L10N.register(\n    "cooknest",\n    ' + json.dumps(trans, ensure_ascii=False, indent=1) + ',\n"' + plural + '");\n')
print('ok', len(trans))
