=== Bogofy – Buy One Get One for WooCommerce ===
Contributors: manzurahammed
Tags: woocommerce, bogo, buy one get one, free gift, discount
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.3.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Boost sales with automatic Buy One Get One (BOGO) offers for WooCommerce — free gifts or % discounts added to the cart. No coupons, no code.

== Description ==

**Bogofy is the easiest way to run Buy One Get One (BOGO) promotions in WooCommerce.** Create free-gift and percentage-discount offers that reward shoppers automatically at the cart — no coupon codes, no custom code, and no monthly fees.

Whether you want a classic "Buy 2, Get 1 Free", a "Buy this, Get that free" cross-sell, a category-wide giveaway, or a "Buy X, Get X at 50% off" deal, Bogofy applies the offer the moment a customer's cart qualifies. It works with modern WooCommerce (HPOS and the Cart/Checkout Blocks), ships with a clean React-based admin, and never tracks your store or your customers.

Bogofy is built to **increase average order value**, move slow-selling stock, and run seasonal sales — all from one simple screen.

= Flexible BOGO rule types =

Cover every popular promotion with four rule types:

* **Buy X, Get X Free** — buy N of a product and get M of the same product free (the cheapest qualifying items become free).
* **Buy X, Get Y Free** — buy a trigger product and get a *different* gift product at no cost.
* **Buy from Category, Get Free** — buy anything from a chosen category and receive a free gift product.
* **Buy X, Get X Discounted** — instead of fully free, discount the extra items by a percentage you choose.

= Target specific products, categories, or your whole store =

Decide exactly what triggers each deal:

* Apply to **specific products** you hand-pick.
* Apply to **specific categories** to run catalog-wide offers.
* Apply to **all products** for a store-wide promotion.

= Schedule promotions and control priority =

Run time-limited sales and keep overlapping offers under control:

* **Start and end dates** — schedule Black Friday, holiday, or flash sales in advance and let them expire automatically.
* **Rule priority** — when more than one rule matches a cart, the lower priority number wins, so you always know which deal applies.
* **Max free items per order** — cap how many free items a single order can receive to protect your margins.

= Automatic free gifts and storefront messaging =

Bogofy makes every offer obvious and effortless for shoppers:

* Free (or discounted) items are **added to the cart automatically** when it qualifies — no coupon codes required.
* Show **BOGO offer messages on product pages** so customers see the deal before they buy.
* Show **"BOGO Deal" badges** on shop and category pages to drive clicks.
* Customize the **free-item label** shown in the cart and the **cart notice** displayed when a deal is applied.
* Write your own **per-rule message** with placeholders like {buy_qty}, {free_qty}, {free_product}, and {discount}.

= Coupon stacking control =

Choose whether BOGO discounts can **stack with coupon codes** — enable it for generous promotions, or disable it to protect your margins.

= Works with modern WooCommerce =

* **HPOS ready** — fully compatible with High-Performance Order Storage.
* **Blocks ready** — works with the WooCommerce Cart and Checkout Blocks.
* Supports **simple and variable products** as both trigger and gift items.

= A modern, no-code admin panel =

Bogofy replaces clunky settings screens with a fast, guided experience:

* A step-by-step **rule creation wizard** with a live cart preview.
* A clean, React-based dashboard to create, edit, schedule, and toggle rules.
* Instant search and status filters to manage all your rules at a glance.

= Lightweight, private, and translation-ready =

* **No tracking** — Bogofy never collects or sends any data about your store or customers.
* **Clean, standards-compliant code** that follows the WordPress Coding Standards.
* **Translation-ready** and built for performance.

= Perfect for =

* Stores that want to **increase average order value** with irresistible free-gift offers.
* Shops running **seasonal, holiday, or flash sales**.
* Merchants who need to **clear slow-moving inventory** by bundling it as a free gift.
* Anyone who wants **BOGO deals without coupon codes** — or a developer.

= Why choose Bogofy? =

* **Free and full-featured** — every rule type and option is included, with no metered credits or upsell nags.
* **Set it and forget it** — schedule deals once and let them run and expire on their own.
* **Modern and reliable** — HPOS + Blocks compatible, privacy-friendly, and built on clean code.
* **Simple by design** — launch your first BOGO offer in minutes from a single screen.

Start rewarding your customers and growing your sales today with **Bogofy — Buy One Get One for WooCommerce**.

== Installation ==

1. Upload the `bogofy` folder to the `/wp-content/plugins/` directory, or install it from the Plugins screen in WordPress.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Make sure WooCommerce is installed and active.
4. Go to 'Buy One Get One' in the WordPress admin menu and create your first BOGO rule.

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =

Yes. WooCommerce must be installed and active for the plugin to work.

= Does this plugin work with variable products? =

Yes. Both simple and variable products are supported as trigger and gift products.

= Do customers need a coupon code? =

No. When the cart qualifies, the free item is added and priced at zero automatically.

= How do I turn everything off temporarily? =

Use the "Enable plugin" toggle on the Settings screen to switch all BOGO functionality off without deleting your rules.

= Are there developer hooks? =

Yes. Since 2.2.0 Bogofy provides these hooks:

* `bogofy_rule_is_eligible` (filter) — `( bool $eligible, Rule $rule, WC_Cart $cart )`. Return `false` to veto a rule for the cart (its gifts are removed and it discounts nothing) or `true` to force it.
* `bogofy_free_quantity` (filter) — `( int $qty, Rule $rule, array $eligible_items )`. Change how many free units a rule grants. Applied after the rule's maximum; negative values become 0.
* `bogofy_gift_added` (action) — `( string $cart_item_key, int $product_id, int $quantity, Rule $rule )`. Fires when Bogofy adds a new gift line. `$product_id` is the variation ID for a variation.
* `bogofy_gift_removed` (action) — `( string $cart_item_key, int $rule_id )`. Fires when Bogofy removes a gift line.

When Bogofy only changes the quantity of a gift line already in the cart, neither action fires.

Since 2.3.0:

* `bogofy_rule_saved` (action) — `( int $rule_id, Rule $rule )`. Fires after a rule is created or updated.
* `bogofy_rule_deleted` (action) — `( int $rule_id )`. Fires after a rule is deleted.
* `bogofy_schedule_email_recipients` (filter) — `( string|string[] $to )`. Who gets the email when scheduled rules start or end. Defaults to the site admin email.

Example: only apply rule 12 to logged-in customers.

`add_filter( 'bogofy_rule_is_eligible', function ( $eligible, $rule ) { return 12 === (int) $rule->id ? $eligible && is_user_logged_in() : $eligible; }, 10, 2 );`

= How do I list current offers on a page? =

Add the "Bogofy Offers" block, or the `[bogofy_offers]` shortcode. `[bogofy_offers limit="3" products="no"]` shows at most three offers, without their product names.

== Screenshots ==

1. Dashboard overview showing active rules and stats.
2. Rules listing with status toggles.
3. Create rule wizard.
4. Preview Rules.
5. Settings screen for labels and display options.

== Changelog ==

= 2.3.1 =
* Fixed: an exclusive offer taking over now gets the gift even when a lower-priority offer's gift held the last unit in stock.
* Fixed: an exclusive discount offer whose items a higher-priority offer already discounts no longer switches off other offers.
* Fixed: switching the dashboard chart to a shorter range while hovering it no longer breaks the dashboard.
* Fixed: "Export all" with more than 1,000 rules now says so and asks you to export in batches, instead of leaving rules out of the file.

= 2.3.0 =
* New: "Spend X, get a gift" rules give a free gift once the cart subtotal reaches an amount.
* New: mix & match rules. Buy any N from a set of products and the cheapest is free or discounted.
* New: quantity tiers in one rule, such as buy 2 get 1, buy 4 get 3. The highest tier reached applies.
* New: a fixed-amount discount, such as 5.00 off each item, for discounted rules.
* New: usage limits per rule, in total and per customer. A rule stops applying once it is used up.
* New: exclusive rules. When an exclusive rule applies, lower-priority rules don't.
* New: cart nudges towards a rule's minimum subtotal or item count, such as "Spend 10.00 more to get 1 free!".
* New: "Test a cart" in the admin shows which rules apply to a sample cart and what it would cost, using the real rule engine.
* New: import and export rules as JSON. Imported rules start inactive.
* New: a "Bogofy Offers" block and a `[bogofy_offers]` shortcode list the offers running now.
* New: an optional countdown on the product page for offers that end soon. Turn it on in Settings.
* New: a Calendar screen shows when scheduled rules start and end, with optional emails when they do.
* New: the dashboard charts orders and revenue by day over 7, 30 or 90 days, with the top rules.
* New: order emails, My Account orders and the admin order screen show which items were Bogofy gifts.
* New: rule messages can be translated with WPML or Polylang.
* Improved: the dashboard and the rules list's Live filter only count rules that apply right now, not ones past their end date or usage limit.
* Fixed: the Cart block gift picker is hidden when gift details are turned off in Settings.
* Fixed: switching a gift between variations that share stock works when one unit is left.
* Fixed: cart nudges no longer promise more free items than the store can supply.
* Fixed: with "Stack with coupon codes" turned off, coupons no longer discount the products in a BOGO offer (the gift and the items that earned it). Other products in the cart still get the coupon.
* Developer: new hooks `bogofy_rule_saved`, `bogofy_rule_deleted` and `bogofy_schedule_email_recipients`. See the FAQ.
* Developer: `EligibilityCheckerInterface` gains `get_qualifying_items()` and `get_minimum_unlock()`. `FreeItemManagerInterface` gains `supplyable()`. Third-party implementations must add them.
* Database: rules gain `exclusive`, `usage_limit`, `usage_limit_per_customer` and `tiers` columns, and a new `bogo_rule_stats` table keeps daily stats. Both are added automatically on update. Existing rules work as before, and daily stats start from the update.

= 2.2.0 =
* New: customers choose their free gift when a rule offers more than one. The first gift is added by default, and the choice is shown in the classic cart, the Cart block and the order.
* New: cart nudges such as "Add 1 more item to get 1 free!" in the classic cart and the Cart block. Turn them off in Settings.
* New: cart conditions on rules: a minimum subtotal, a minimum number of items, and excluded products, categories or sale items.
* New: a Duplicate action on the rules list. The copy starts inactive, with its order and revenue counts reset.
* Developer: new hooks `bogofy_rule_is_eligible`, `bogofy_free_quantity`, `bogofy_gift_added` and `bogofy_gift_removed`. See the FAQ.
* Developer: `EligibilityCheckerInterface` gains `meets_cart_minimums()`, `is_product_excluded()` and `get_next_unlock()`, and `is_product_eligible()` gains an optional `$product` parameter. `DiscountApplierInterface` gains `switch_gift()`. `FreeItemManagerInterface` gains `can_supply()`, and `add_free_item()` gains an optional `$replacing` parameter. Third-party implementations must add them.
* Database: rules gain a `conditions` column, added automatically on update. Existing rules have no conditions and work as before.

= 2.1.3 =
* Fixed: a gift can no longer block checkout when a Buy X, Get X rule uses an "Any" variation. The free copy now keeps the options the customer chose.
* Fixed: a gift that can't be added to the cart no longer shows an error that stops checkout.
* Fixed: gifts now allow for stock held by other customers' pending orders, so held stock can't block checkout.
* Fixed: order stats are no longer credited to a rule when Bogofy was turned off before checkout.
* Fixed: the gift note in the cart now names the product the customer bought, not the first product in the rule.
* Developer: `FreeItemManagerInterface::add_free_item()` gains an optional `$variation` parameter.
* Developer: 2.1.2 removed `FreeItemManagerInterface::cleanup_orphaned_items()` and `CartHandler::on_cart_item_removed()`.

= 2.1.2 =
* Added: compatibility with WordPress 7.1, WooCommerce 11.2 and PHP 8.5.
* Fixed: products in the cart now always use their current price. A price change no longer leaves a customer paying the old price.
* Fixed: free gifts are removed from the cart when Bogofy is turned off in Settings, instead of being charged at full price.
* Fixed: Buy X, Get X now gives a free copy of the product the customer bought, and honors a free quantity larger than the quantity bought.
* Fixed: a gift that sold out, or that can't be supplied in full, no longer blocks checkout.
* Fixed: removing one rule's gift could also drop another rule's gift from the cart.
* Fixed: cart totals now recalculate when the classic cart's Update cart button is used.
* Fixed: order stats are only credited to a rule that actually applied to the order.
* Fixed: saving Settings without changes no longer shows an error.
* Improved: gift quantities are locked in the Cart block, matching the classic cart.
* Improved: stricter validation when saving rules, with clearer errors.
* Improved: one less database query on every page load.

= 2.1.1 =
* Added: WooCommerce 11.1+ compatibility.

= 2.1.0 =
* New: **storefront offer messaging** — a BOGO notice on product pages and a "Buy 1 Get 1 Free" strip on shop and category product cards.
* New: **Cart & Checkout Blocks gift styling** — the free gift line shows a FREE badge and the item it is linked to, plus a "You saved" total in the order summary.
* New: **Settings toggle** to show or hide the cart gift styling (otherwise the default cart design is used).
* New: **dashboard metrics** now show real "Bogofy orders" and "Discount given" totals, tracked per completed order.
* New: **per-rule Orders and Revenue** on the rules list (replacing the Priority column), with friendly "Active since / Starts" dates and a **Scheduled** status.
* Improved: rule wizard — step-back navigation and clickable steps; Save/Discard now appear only when there are unsaved changes.
* Improved: admin notices no longer overlap the WordPress toolbar.
* Fixed: **Buy X, Get X Discounted** now applies the configured percentage instead of a full 100% discount.
* Fixed: free gifts are removed from the cart when a rule is deactivated, deleted, expires, or all rules are removed.
* Fixed: overlapping discount rules no longer overwrite each other — the highest-priority rule wins per line.
* Fixed: BOGO discounts now respect an existing sale price and no longer recompute on recalculation, keeping cart pricing and "You saved" accurate.

= 2.0.0 =
* New rule type: **Buy from Category, Get Free** — trigger a gift from any product in a chosen category.
* New rule type: **Buy X, Get X Discounted** — give the extra items a percentage discount instead of fully free.
* New: **category targeting** — apply offers to specific product categories, not just individual products.
* New: **scheduling** — set optional start and end dates so promotions go live and expire automatically.
* New: **rule priority** — control which offer wins when more than one rule matches a cart.
* New: **max free items per order** to protect margins.
* New: **per-rule display messages** with placeholders ({buy_qty}, {free_qty}, {free_product}, {discount}).
* New: **coupon stacking control** — allow or prevent BOGO discounts from stacking with coupon codes.
* Improved: redesigned rule-creation wizard with an Options step and live cart preview.
* Improved: faster rules screen — searching and switching status tabs no longer reloads the whole page.
* Fixed: search icon alignment inside the rules search field.

= 1.0.0 =
* Initial release.
* Buy X Get X Free and Buy X Get Y Free rule types.
* Apply to specific products or all products.
* Automatic free items added to the cart.
* Product page messages, shop badges, and customizable cart labels.
* React-based admin panel.
* HPOS and Cart/Checkout Blocks compatibility.

== Upgrade Notice ==

= 2.3.1 =
Fixes a lost gift when an exclusive offer takes over, an exclusive discount offer wrongly switching off other offers, a dashboard chart crash, and "Export all" leaving out rules past 1,000.

= 2.3.0 =
Adds Spend X get a gift, mix & match, quantity tiers, fixed discounts, usage limits, exclusive rules, a cart tester, rule import and export, an offers block, countdowns, a schedule calendar and daily performance charts.

= 2.2.0 =
Adds a free-gift chooser, "add N more" cart nudges, minimum-spend and exclusion conditions on rules, and a Duplicate action for rules.

= 2.1.3 =
Fixes cases where a free gift could block checkout. Recommended for all stores.

= 2.1.1 =
Adds compatibility with WooCommerce 11.1+.

= 2.1.0 =
Adds storefront offer messaging and Cart & Checkout Blocks gift styling, dashboard usage metrics, and important cart-pricing fixes (discount percentage, sale-price handling, and stale-gift cleanup).

= 2.0.0 =
Major update: category targeting, percentage-discount and cross-category rule types, scheduling, priority, coupon-stacking control, and a redesigned rule wizard.

= 1.0.0 =
Initial release of Buy One Get One.
