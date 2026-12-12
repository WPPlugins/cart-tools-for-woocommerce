Cart Tools für WooCommerce 2.1.5

Mit Cart Tools legen Kunden einen Artikel in den Warenkorb und können auf der Produktseite bleiben. Das Popup zeigt ihnen, welchen Artikel sie gerade hinzugefügt haben. Von dort kommen sie zum Warenkorb, zur Kasse oder zurück zum Einkauf. Leitet dein Shop nach dem Hinzufügen direkt zum Warenkorb weiter, gilt diese Einstellung auch mit Cart Tools.

Einrichtung

Aktiviere WooCommerce. Lade die ZIP unter Plugins → Plugin hinzufügen hoch und aktiviere Cart Tools. Die Einstellungen findest du im WordPress-Menü unter „Warenkorb-Werkzeuge“. Auch Shop-Manager können sie bearbeiten.

Was du einstellen kannst

Im Designer passt du Farben, Größen und Texte für Kaufbutton, Popup und seitlichen Warenkorb an. Die Vorschau zeigt, wie deine Änderungen auf dem Smartphone und am Desktop aussehen. Über „Warenkorb, Buttons und Lager“ schaltest du das Popup und den seitlichen Warenkorb einzeln ein. Im seitlichen Warenkorb können Kunden die Menge ändern und Artikel entfernen.

Für Lagerware und Nachbestellungen kannst du unterschiedliche Lieferzeiten hinterlegen. Bei den Bestandsmeldungen bestimmst du, ab welcher Stückzahl welcher Text erscheint. Zahlungsarten auf der Produktseite und Produktempfehlungen im Popup lassen sich separat einschalten.

Wechsel von einer früheren ZIP

Wenn die bisherige Version im Ordner custom-ajax-add-to-cart installiert ist, deaktiviere sie vor dem Aktivieren der neuen Version. Deine gespeicherten Texte, die Gestaltung und vorhandene Statistikdaten werden übernommen. Leere danach den Seitencache, damit auch zwischengespeicherte Produktseiten die aktuellen Warenkorbskripte verwenden.

Lagerstatus-Shortcode ab Version 2.1.4

Aktiviere die Lagerstatus-Anzeige in den Plugin-Einstellungen. Mit [caatc_stock_status] kannst du die Bestandsmeldung des aktuellen Produkts in einer Produktvorlage ausgeben.

Falls du bisher [custom_stock_status] in Seiten, Widgets oder Vorlagen deines Page-Builders verwendest, ersetze ihn durch [caatc_stock_status]. Der alte, allgemeine Shortcode wird auch bei Updates nicht mehr registriert. Gespeicherte Inhalte werden nicht automatisch verändert.

Eigene Code-Anpassungen, die auf die frühere Klasse Custom_Ajax_Add_To_Cart zugreifen, müssen stattdessen CAATC_Cart_Tools verwenden. Der alte Klassenalias entfällt.

Statistik und Einwilligung

Die interne Statistik, Google Analytics 4 und Meta Pixel sind beim Wechsel ausgeschaltet. Unter „Performance-Einstellungen“ kannst du die lokale Statistik wieder einschalten. Die einfache Auswertung zählt, wie oft Kunden versucht haben, einen Artikel in den Warenkorb zu legen, und wie oft das geklappt hat. Die ausführliche Auswertung erfasst zusätzlich Klicks im Popup und ordnet dem Warenkorb seine abgeschlossene Bestellung zu. Die Daten bleiben in deinem Shop.

Unter „Checkout“ kannst du Ereignisse an bereits eingerichtete Tags von Google Analytics oder Meta Pixel weitergeben. Dein Cookie-Banner muss die Auswahl der Besucher über die WP Consent API übermitteln. Für die interne Statistik und Google Analytics ist die Zustimmung zur Statistik nötig, für Meta die Zustimmung zum Marketing.
