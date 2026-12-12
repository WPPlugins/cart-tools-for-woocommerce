Cart Tools for WooCommerce · 2.1.5

AJAX-Warenkorb mit anpassbarem Popup und seitlichem Warenkorb. Optimiere die Ladezeiten mit Lazy Loading und Produkt-Caching.

== Beschreibung ==

Deine Kunden legen Produkte in den Warenkorb, ohne die Seite neu zu laden. Das Popup zeigt, welchen Artikel WooCommerce in welcher Menge hinzugefügt hat. Deine Kunden können weiterstöbern, den Warenkorb öffnen oder direkt zur Kasse gehen.

= Was passiert beim Klick auf „In den Warenkorb“? =

Bei unterstützten Produktformularen öffnet sich das Popup bereits, während WooCommerce die Anfrage verarbeitet. Erst wenn WooCommerce den Artikel angenommen hat, erscheint die Bestätigung. Anschließend lädt Cart Tools die optionalen Produktempfehlungen und Zahlungssymbole gemeinsam nach. So muss die Bestätigung darauf nicht warten.

Im optionalen seitlichen Warenkorb können deine Kunden Mengen ändern, Artikel entfernen und die neue Zwischensumme sehen. Sobald sie den Mauszeiger über das Warenkorbsymbol bewegen oder es per Tastatur ansteuern, kann Cart Tools den Warenkorb schon vor dem Öffnen abrufen.

= Ladezeiten und Caching im Warenkorb =

Cart Tools erkennt den Mini-Warenkorb automatisch. Nutzt dein Shop ausschließlich den Mini-Warenkorb-Block von WooCommerce, kann die zusätzliche HTML-Ausgabe für das klassische Widget entfallen. Klassische Mini-Warenkörbe und Erweiterungen, die auf Warenkorbfragmente angewiesen sind, erhalten diese Aktualisierungen weiterhin.

Unter Cart Tools → Leistungseinstellungen wählst du die Optionen aus, die zu deinem Shop passen. Die meisten sind standardmäßig deaktiviert.

* Speichere Produktdaten für die Dauer einer Anfrage zwischen. Beim Hinzufügen zum Warenkorb kannst du die Übertragung leerer Variantenfelder überspringen.
* Lade Bilder im Warenkorb und in den Empfehlungen erst bei Bedarf. Beschränke die Warenkorbskripte des Plugins auf erkannte Produktseiten und Produktlisten oder führe das Warenkorbskript verzögert aus.
* Deaktiviere ausgewählte WooCommerce-Skripte außerhalb der Shopseiten und binde die grundlegenden CSS-Regeln für das Popup direkt in die Seite ein.
* Mit einem dauerhaften Objekt-Cache kannst du beim Wiederherstellen des Warenkorbs Produktdaten vorladen und mögliche Empfehlungen in einer eigenen Cache-Gruppe speichern.
* Bei Bedarf kannst du das WordPress-Heartbeat-Intervall im Warenkorb und an der Kasse auf 60 Sekunden setzen oder Warenkorbsitzungen auf 24 Stunden begrenzen.
* Blende den Mini-Warenkorb auf der Warenkorbseite aus. Ein weiterer Schalter entfernt gemeinsam den Angebotshinweis, Produktmetadaten, ähnliche Produkte, Bewertungen in Produktlisten und Cross-Sells im Warenkorb.

= Optionen für Warenkorb und Kasse =

Auf Produktseiten und im Warenkorb kann der Browser die Domainnamen der eingebundenen Zahlungsdienste vorab auflösen. Unter Cart Tools → Kasse kannst du diese DNS-Abfragen auch für die Kasse aktivieren und Verbindungen zu den dort verwendeten Zahlungsdiensten vorbereiten lassen. Cross-Sells im Warenkorb und das Gutscheinfeld an der Kasse lassen sich einzeln ausblenden.

An der klassischen Kasse kannst du bestimmte Neuberechnungen überspringen, wenn Kunden ihren Namen oder die Bestellnotiz ändern. Du kannst die optionalen Felder für Firma, Telefonnummer und Bestellnotizen ausblenden. Wenn kein Formular vorhanden ist, lassen sich Skripte und Stylesheets von Contact Form 7 entfernen. Im klassischen Warenkorb kannst du den Versandkostenrechner ausblenden.

Unter Leistungseinstellungen kannst du die Kassenseite vorladen lassen, während deine Kunden noch den Warenkorb ansehen. Dadurch kann eine zusätzliche vollständige Seitenanfrage entstehen. Teste die Funktion mit deinen Versand- und Zahlungsarten, bevor du sie für Kunden aktivierst.

= Passe den Warenkorb an deinen Shop an =

Unter Cart Tools → Designer siehst du das Popup, den Button und den seitlichen Warenkorb mit einem Produkt aus deinem Sortiment. Wechsle beim Gestalten zwischen Desktop- und Mobilansicht. Für jedes Element kannst du ein eigenes Design speichern.

* Ändere den Text auf dem Button sowie die Überschrift und die Bestätigung im Popup.
* Passe Farben, Eckenradius und Buttongröße an. Lege die Breite des Popups und des seitlichen Warenkorbs fest.
* Bestimme, ob sich das Popup automatisch nach einer bestimmten Zeit oder bei einem Klick außerhalb schließt. Du kannst es auch geöffnet lassen, bis deine Kunden eine Aktion auswählen.

= Hilf deinen Kunden bei der Produktauswahl =

* Lege je nach Lagerbestand unterschiedliche Hinweise fest. Für vorrätige Artikel und Nachbestellungen kannst du eigene Lieferzeiten anzeigen.
* Empfiehl im Popup ähnliche Produkte, höherwertige Alternativen oder passendes Zubehör. Lege die Anzahl der Vorschläge fest und schließe einzelne Produkte aus.
* Zeige auf der Produktseite eine Vorschau der Zahlungsarten. Im Popup und im seitlichen Warenkorb kannst du die Zahlungsarten anzeigen, die WooCommerce für diesen Warenkorb anbietet. Die Auswahl kann sich je nach Lieferadresse oder Versandart ändern.
* Wähle auf unterstützten Produktseiten automatisch eine kaufbare Variante vor. Deine Kunden können die Auswahl jederzeit ändern.
* Ergänze die Lieferzeit um ein kurzes Video zum Versand.

= Statistiken und externe Dienste =

Die interne Statistik, Google Analytics 4 und Meta Pixel sind standardmäßig deaktiviert, auch beim Wechsel von einer älteren Version. Aktiviere die gewünschten Optionen einzeln. Dein Cookie-Banner muss die Einwilligung der Besucher über die WP Consent API übermitteln.

Unter Cart Tools → Leistungseinstellungen erfasst die einfache Statistik, wie oft Kunden versuchen, Artikel in den Warenkorb zu legen, und wie oft das gelingt. Die detaillierte Statistik zählt zusätzlich Klicks im Popup und kann einen Warenkorb der abgeschlossenen Bestellung zuordnen. Beide Varianten erfordern die Einwilligung in die Statistik. Die Berichte bleiben in der Datenbank deines Shops.

Mit Einwilligung in die Statistik ordnet der optionale A/B-Test jeden neuen Warenkorb dem bisherigen oder dem aktuellen Popup-Layout zu. Aktiviere die detaillierten Berichte, um für jedes Layout zu vergleichen, wie viele Warenkörbe zu abgeschlossenen Bestellungen führen.

Unter Cart Tools → Kasse kannst du Ereignisse beim Hinzufügen zum Warenkorb, beim Aufrufen der Kasse und beim Kauf an bereits eingerichtete Tags senden. Cart Tools installiert diese Tags nicht und nimmt keinen Kontakt zum Plugin-Autor auf.

* Google Analytics erfordert die Einwilligung in die Statistik. Je nach Ereignis erhält das Tag Produktdetails, Währung, Beträge und eine Transaktions-ID. [Nutzungsbedingungen für Google Analytics](https://marketingplatform.google.com/about/analytics/terms/us/) und [Datenschutzerklärung von Google](https://policies.google.com/privacy).
* Meta Pixel erfordert die Einwilligung ins Marketing. Je nach Ereignis erhält das Tag Produktdetails, Währung, Beträge oder eine Kennung für den Kauf. [Nutzungsbedingungen für die Meta Business-Tools](https://www.facebook.com/legal/technology_terms) und [Datenschutzrichtlinie von Meta](https://www.facebook.com/privacy/policy/).

== Installation ==

1. Installiere und aktiviere WooCommerce.
2. Öffne in WordPress Plugins → Plugin hinzufügen. Suche nach Cart Tools for WooCommerce oder installiere die ZIP-Datei über Plugin hochladen. Aktiviere das Plugin.
3. Lege unter Cart Tools → Warenkorb, Buttons und Lagerbestand fest, wie sich das Popup und das Warenkorbsymbol in der Kopfzeile verhalten.
4. Lege in deinem Shop einen Artikel in den Warenkorb. Prüfe das Ergebnis auf dem Smartphone und am Desktop.

= Wechsel von der früheren ZIP-Version =

Wenn die bisherige Version im Ordner `custom-ajax-add-to-cart` liegt, deaktiviere sie vor dem Aktivieren dieser Version. Dein Design, die Warenkorbeinstellungen und bisherige Berichte bleiben erhalten. Leere den Seitencache, damit deine Kunden die aktuellen Warenkorbskripte erhalten. Prüfe die Einstellungen für Statistik und Analyse, wenn du wieder Ereignisse erfassen möchtest.

Seit Version 2.1.4 registriert das Plugin den Shortcode `[custom_stock_status]` auch nach einem Update nicht mehr. Ersetze ihn auf Seiten, in Widgets und in Vorlagen deines Page-Builders durch `[caatc_stock_status]`. Das Plugin lässt gespeicherte Inhalte unverändert.

Ersetze in eigenem Code Verweise auf `Custom_Ajax_Add_To_Cart` durch `CAATC_Cart_Tools`. Der alte Klassenalias wurde entfernt.

== Häufige Fragen ==

= Welche Leistungseinstellungen sollte ich zuerst testen? =

Beginne mit der automatischen Erkennung des Mini-Warenkorbs. Ändere jeweils nur eine Option. Lege ein einfaches Produkt und eine Variante in den Warenkorb. Prüfe dann Artikelanzahl, Versand, Rabatte und Kasse auf dem Smartphone und am Desktop. Vergleiche mehrere Durchläufe unter gleichen Bedingungen.

= Brauche ich Redis oder einen anderen dauerhaften Objekt-Cache? =

Nein. Cart Tools kann Produktdaten innerhalb einer Anfrage mehrfach verwenden. Listen möglicher Empfehlungen speichert das Plugin normalerweise bis zu zehn Minuten in WordPress-Transients. Vor der Anzeige prüft es, ob die Produkte noch verfügbar sind. Für das Vorladen von Produktdaten aus einer Warenkorbsitzung und die separate Objekt-Cache-Gruppe brauchst du einen dauerhaften Objekt-Cache.

= Welche Kassenoptionen funktionieren mit WooCommerce-Blöcken? =

Die Optionen für Cross-Sells im Warenkorb und das Gutscheinfeld an der Kasse unterstützen WooCommerce-Blöcke. Nur an der klassischen Kasse kannst du Neuberechnungen beim Ändern von Namen oder Bestellnotizen überspringen, optionale Kassenfelder ausblenden und Dateien von Contact Form 7 entfernen.

= Was kann ich tun, wenn sich der Mini-Warenkorb nicht mehr aktualisiert? =

Wähle unter Cart Tools → Leistungseinstellungen bei Mini-Warenkorb die Option Klassischen Mini-Warenkorb aktualisieren. Fügt dein Theme Produktbuttons dynamisch ein, deaktiviere testweise die Beschränkung der Skripte auf erkannte Produktseiten und Produktlisten. Leere den Seitencache und prüfe den Warenkorb in der Kopfzeile erneut.

= Kann ich das Popup zusammen mit dem Warenkorb meines Themes verwenden? =

Ja. Lass unter Cart Tools → Warenkorb, Buttons und Lagerbestand die Option Warenkorb des Themes verwenden für die Kopfzeile ausgewählt. Für den seitlichen Warenkorb wählst du Seitlichen Warenkorb öffnen. Das Bestätigungs-Popup kannst du unabhängig davon ein- und ausschalten.

= Warum öffnet mein Shop die Warenkorbseite statt des Popups? =

Die Weiterleitung zum Warenkorb in WooCommerce hat Vorrang. Wenn deine Kunden auf der aktuellen Seite bleiben sollen, deaktiviere in WooCommerce die Weiterleitung nach dem Hinzufügen eines Produkts. Aktiviere in Cart Tools die Option Bestätigung nach dem Hinzufügen zum Warenkorb anzeigen.

= Welche Produkte lassen sich ohne Neuladen der Seite in den Warenkorb legen? =

Cart Tools unterstützt einfache Produkte und ausgewählte Varianten in Standardformularen von WooCommerce, in Produktlisten und in unterstützten Produktblöcken. Formulare mit zusätzlichen Feldern, etwa für Dateiuploads, werden wie gewohnt abgesendet.

= Warum sieht mein Shop anders aus als die Live-Vorschau? =

Aktiviere beim bearbeiteten Element Eigenes Design verwenden und speichere deine Änderungen. Hast du den seitlichen Warenkorb gestaltet, prüfe auch, ob er sich über das Warenkorbsymbol in der Kopfzeile öffnen lässt. Leere den Seitencache, falls du noch das bisherige Design siehst.

= Wie zeige ich den Lagerbestand in einer Produktvorlage an? =

Aktiviere unter Cart Tools → Warenkorb, Buttons und Lagerbestand die Option Lagerstatus anzeigen. Füge `[caatc_stock_status]` dort in deine Vorlage ein, wo der Bestandshinweis für das jeweilige Produkt erscheinen soll.

== Bildunterschriften ==

1. Das Popup bestätigt Artikel und Menge, zeigt passende Produkte und führt auf Wunsch direkt zur Kasse.
2. Im Designer siehst du direkt, wie sich Farben und Texte im Popup ändern.
3. Im seitlichen Warenkorb auf dem Smartphone können deine Kunden vor dem Bezahlen die Menge ändern oder Artikel entfernen.
4. Auf der Produktseite siehst du den Hinweis zum knappen Bestand, den angepassten Warenkorb-Button und die Lieferzeit.
5. Leistungseinstellungen für Mini-Warenkorb, Produkt-Cache, Bilder und Skripte. Die Auswahl zeigt eine Beispielkonfiguration.
6. Einstellungen für Verbindungen zu Zahlungsdiensten, Cross-Sells im Warenkorb und Neuberechnungen an der klassischen Kasse. Die Auswahl zeigt eine Beispielkonfiguration.

== Versionsverlauf ==

= 2.1.5 =

* Die Kompatibilität mit WordPress 7.2 wurde getestet und die Angabe „Getestet bis“ aktualisiert.

= 2.1.4 =

* Auch nach einem Update wird nur noch der Shortcode caatc_stock_status mit dem Plugin-Präfix registriert.
* Der alte Klassenalias und die überholte Erkennung von Ressourcen für den früheren Shortcode wurden entfernt.
* Die Änderungen am Shortcode und am Klassennamen für bestehende Installationen sind dokumentiert.

= 2.1.3 =

* Nach dem Update ist für Analysefunktionen und interne Berichte eine ausdrückliche Auswahl erforderlich.
* Das Plugin prüft Warenkorbanfragen vor der statistischen Erfassung und lädt seine Stylesheets über WordPress.
* Übersetzungen verwenden den Slug des Plugin-Verzeichnisses. Bestehende Einstellungen und Lagerstatus-Shortcodes bleiben beim Update erhalten.

= 2.1.2 =

* Die Statistikberichte, die Aktualisierung der Zähler und die Produktempfehlungen wurden verbessert.

= 2.1.1 =

* Die Verarbeitung von Warenkorbanfragen, die Statistikabfragen, die Maskierung von Ausgaben und die Übersetzungen wurden aktualisiert.

= 2.1.0 =

* Ein visueller Designer für das Popup, den Warenkorb-Button und den seitlichen Warenkorb ist hinzugekommen.

== Hinweis zum Update ==

= 2.1.4 =

Ersetze [custom_stock_status] durch [caatc_stock_status] in Inhalten und Vorlagen. Ändere in eigenem Code die Klasse Custom_Ajax_Add_To_Cart in CAATC_Cart_Tools.
