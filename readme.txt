=== Cart Tools for WooCommerce ===
Contributors: high-ko123
Tags: woocommerce, add to cart, side cart, cart popup, performance
Stable tag: 2.1.5
Tested up to: 7.2
Requires at least: 6.5
Requires PHP: 7.4
Requires Plugins: woocommerce
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Add products with AJAX, customize the popup and side cart, and optimize WooCommerce performance with lazy loading and product caching.

== Description ==

Let shoppers add products without reloading the page. The popup shows which item and quantity WooCommerce has added. Shoppers can keep browsing, view the cart or go straight to checkout.

= What happens when a shopper clicks Add to cart? =

On supported product forms, the popup opens while WooCommerce processes the request. It confirms the item only after WooCommerce accepts it. Cart Tools then loads optional product recommendations and payment icons together, so the confirmation does not have to wait for them.

With the optional side cart, shoppers can change quantities, remove products and see the updated subtotal. When someone hovers over the cart icon or moves keyboard focus to it, Cart Tools can start fetching the cart before the drawer opens.

= Cart performance and caching =

Cart Tools detects the mini-cart automatically. A store using only the WooCommerce Mini-Cart block can skip the extra HTML for the classic widget. Classic mini-carts and extensions that rely on cart fragments still receive those updates.

Under **Cart Tools > Performance settings**, choose the options that fit your shop. Most are off by default.

* Reuse product data within a request and omit empty variation fields from add-to-cart requests.
* Load cart and recommendation images as needed. Limit the plugin’s cart scripts to recognized product pages and lists, or defer the cart script.
* Skip selected WooCommerce scripts outside shop pages and load the initial popup styles inline.
* With a persistent object cache, preload product data when restoring a cart and use a separate cache group for possible recommendations.
* Optionally set the WordPress Heartbeat interval to 60 seconds on cart and checkout pages, or limit cart sessions to 24 hours.
* Hide the mini-cart on the cart page. A separate option removes WooCommerce’s sale badge, product metadata, related products, list ratings and cart cross-sells together.

= Cart and checkout options =

Let the browser look up payment service domains in advance on product and cart pages. Under **Cart Tools > Checkout**, you can also request DNS lookups and early connections for payment services already used at checkout. You can hide cart cross-sells or the checkout coupon field separately.

On classic checkout pages, you can skip selected recalculations when shoppers edit their name or order notes. You can also hide optional company, phone and order notes fields or remove Contact Form 7 scripts and styles when no form is present. The shipping calculator can be hidden in the classic cart.

Under **Performance settings**, checkout prefetching lets the browser request the checkout page while the shopper is still viewing the cart. This can add a full page request. Test it with your shipping and payment methods before enabling it for customers.

= Match the cart to your shop =

Open **Cart Tools > Designer** to preview the popup, button and side cart with a product from your catalog. Switch between desktop and mobile views as you edit. You can save a custom design for each component separately.

* Change the button label, popup heading and confirmation message.
* Adjust colors, corner radius, button size and the width of the popup or side cart.
* Choose whether the popup closes automatically, closes on an outside click or stays open until the shopper takes action.

= Help shoppers decide what to buy =

* Set stock messages by quantity and show different delivery times for in-stock items and backorders.
* Suggest related products, upsells or cross-sells in the popup. Choose how many to show and exclude specific products.
* Preview payment methods on product pages. In the popup and side cart, show methods WooCommerce offers for the current cart. Availability can change with the shipping address or method.
* Automatically preselect a purchasable variation on supported product pages. Shoppers can still change the selection.
* Offer a short delivery video alongside the delivery time.

= Statistics and external services =

Local reports, Google Analytics 4 and Meta Pixel are off by default, including when you switch from an older version. Enable each option separately. Your cookie banner must also communicate the visitor’s consent through the WP Consent API.

Under **Cart Tools > Performance settings**, basic reports count add-to-cart attempts and successful additions. Detailed reports also count popup clicks and can link a cart to its completed order. Both modes require statistics consent. The reports stay in your shop database.

With statistics consent, the optional A/B test assigns each new cart to the previous or current popup layout. Enable detailed reports to compare how many carts lead to completed orders for each layout.

Under **Cart Tools > Checkout**, you can send add-to-cart, checkout and purchase events to tags you already use. Cart Tools does not install those tags or contact the plugin author.

* Google Analytics uses statistics consent. Depending on the event, the tag receives product details, currency, amounts and a transaction identifier. [Google Analytics terms](https://marketingplatform.google.com/about/analytics/terms/us/) and [Google privacy policy](https://policies.google.com/privacy).
* Meta Pixel uses marketing consent. Depending on the event, the tag receives product details, currency, amounts or a purchase event identifier. [Meta Business Tools terms](https://www.facebook.com/legal/technology_terms) and [Meta privacy policy](https://www.facebook.com/privacy/policy/).

== Installation ==

1. Install and activate WooCommerce.
2. Go to **Plugins > Add Plugin** in WordPress. Search for Cart Tools for WooCommerce or select **Upload Plugin** to install the ZIP. Activate the plugin.
3. Open **Cart Tools > Cart, buttons and stock** to choose how the popup and header cart behave.
4. Add a product to the cart on your storefront. Check the result on a phone and a desktop.

= Moving from the old ZIP =

If your previous copy is in the `custom-ajax-add-to-cart` folder, deactivate it before activating this version. Your saved design, cart settings and historical reports carry over. Clear your page cache so customers receive the updated cart scripts. Review the statistics and analytics settings if you want to collect events again.

Since version 2.1.4, the plugin no longer registers `[custom_stock_status]`, even on upgrades. Replace it with `[caatc_stock_status]` in pages, widgets and page builder templates. The plugin leaves saved content unchanged.

Update any custom code that references `Custom_Ajax_Add_To_Cart` to use `CAATC_Cart_Tools`. The old class alias has been removed.

== Frequently Asked Questions ==

= Which performance settings should I try first? =

Start with automatic mini-cart detection. Change one option at a time. Try a simple product and a variation, then check the cart count, shipping, discounts and checkout on mobile and desktop. Compare several runs under the same conditions.

= Do I need Redis or another persistent object cache? =

No. Cart Tools can reuse product data within a single request. It normally stores lists of possible recommendations in WordPress transients for up to ten minutes and checks whether products are still available before showing them. Preloading product data from a cart session and using a separate object-cache group require a persistent object cache.

= Does the checkout optimization work with WooCommerce blocks? =

The cart cross-sell and checkout coupon options support WooCommerce blocks. The options to skip recalculations for names or order notes, hide optional checkout fields and remove Contact Form 7 assets apply only to the classic checkout.

= What if the mini-cart stops updating? =

Under **Cart Tools > Performance settings**, set **Mini-cart** to **Update the classic mini-cart**. If your theme inserts product buttons dynamically, try turning off the option that limits scripts to recognized product pages and lists. Clear your page cache and test the header cart again.

= Can I keep my theme’s cart and use just the popup? =

Yes. Under **Cart Tools > Cart, buttons and stock**, leave the header cart set to **Use the theme’s cart**. To use the drawer instead, select **Open the side cart**. You can turn the confirmation popup on or off independently.

= Why does my shop open the cart page instead of the popup? =

WooCommerce’s redirect to the cart takes priority. To keep shoppers on the current page, turn off the redirect after adding a product in WooCommerce and enable **Show confirmation after adding to cart** in Cart Tools.

= Which products and pages support adding to the cart without a page reload? =

Cart Tools supports simple products and selected variations on standard WooCommerce product forms, product lists and supported product blocks. Forms with extra fields, such as file uploads, use their usual submission process.

= Why does the live preview look different from my shop? =

Check **Use custom design** for the component you edited and save your changes. If you designed a side cart, make sure the header cart is set to open it. Clear your page cache if the previous design still appears.

= How do I show a stock message in a product template? =

Enable **Show stock status** under **Cart Tools > Cart, buttons and stock**. Place `[caatc_stock_status]` in your template where you want the current product’s stock message to appear.

== Screenshots ==

1. The popup confirms the item and quantity, suggests matching products and offers a direct link to checkout.
2. The Designer previews changes to the popup as you adjust its colors and text.
3. In the mobile side cart, shoppers can change quantities or remove an item before checkout.
4. The product page shows a low-stock message, a custom add-to-cart button and the delivery time.
5. Performance settings for the mini-cart, product caching, image loading and scripts. The selections show one example configuration.
6. Checkout settings for payment connections, cart cross-sells and classic checkout recalculations. The selections show one example configuration.

== Changelog ==

= 2.1.5 =

* Test compatibility with WordPress 7.2 and update the Tested up to header.

= 2.1.4 =

* Register only the prefixed caatc_stock_status shortcode, including on upgrades.
* Remove the generic legacy class alias and obsolete shortcode asset detection.
* Document the shortcode and class-name changes for existing installations.

= 2.1.3 =

* Require an explicit choice for analytics and local reports when upgrading.
* Check cart requests before recording statistics and load plugin styles through WordPress.
* Use the directory slug for translations and keep existing settings and stock shortcodes on upgrade.

= 2.1.2 =

* Improved statistics reports, counter updates and product recommendations.

= 2.1.1 =

* Updated cart request handling, statistics queries, escaping and translations.

= 2.1.0 =

* Added a visual designer for the popup, add-to-cart button and side cart.

== Upgrade Notice ==

= 2.1.4 =

Replace [custom_stock_status] with [caatc_stock_status] in existing content and templates. Update custom code that references Custom_Ajax_Add_To_Cart to use CAATC_Cart_Tools.
