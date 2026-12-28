# Testing Bogofy

| Suite | What it runs on | Command | Speed |
|---|---|---|---|
| PHP unit (`tests/Unit`) | Fake WordPress (Brain Monkey) | `composer run-script test` | ~1 s |
| PHP integration (`tests/Integration`) | Real WordPress, WooCommerce and a MySQL database | `composer run-script test:integration` | ~10 s |
| JavaScript (`frontend/__tests__`) | Jest + Testing Library in jsdom | `npm test` | ~2 s |

CI runs all three on every push and pull request. It runs the integration suite twice: once with orders stored as posts, and once with WooCommerce's order tables (HPOS). The JavaScript job fails when there are no tests, so the suite can't quietly go empty.

## JavaScript tests

Tests live in `frontend/__tests__/` as `*.test.js` or `*.test.jsx`, and `@/` imports from `frontend/src/`. Jest's Babel settings are in `jest.config.js`, not in a `babel.config.js`, so the Vite build doesn't change.

`@wordpress/i18n` resolves to the plugin's shim, as it does in the build. `frontend/__tests__/setup.js` gives that shim an untranslated `window.wp.i18n` with a working `sprintf`, so labels come out as an English-speaking shopper would see them.

## What the integration suite covers

- **`Cart/RuleTypesTest`:** every rule type in a real cart, plus tiers, fixed and percentage discounts, max free quantity, exclusions, out-of-stock gifts, dates, inactive rules, and the plugin switched off.
- **`Cart/CouponStackingTest`:** "Stack with coupon codes", tested with percent, fixed-product and fixed-cart coupons.
- **`Cart/PriorityTest`:** stacking, exclusive rules, and which discount wins on a line.
- **`Orders/OrderTrackingTest`:** gift lines in orders, stats when an order is completed, rollback when it leaves completed, and each order counted once.
- **`Orders/UsageLimitsTest`:** total and per-customer limits, and a limit reached during checkout.
- **`Admin/RestApiTest`:** permissions, rule validation, clearing a limit, export/import, Test a cart, and dashboard stats.
- **`Frontend/StorefrontTest`:** cart nudges and the `[bogofy_offers]` shortcode.

These still need a manual check: the rule wizard and other screens, the Cart and Checkout blocks, emails, WPML/Polylang, and upgrading a real site from an older version.

## Run the integration suite locally

You need PHP, Composer, Subversion and a MySQL server you can throw away. Docker is the easiest way to get MySQL:

```bash
docker run -d --name bogofy_test_mysql -e MYSQL_ROOT_PASSWORD=root \
  -e MYSQL_DATABASE=wordpress_test -p 127.0.0.1:33306:3306 mysql:8.0
```

Install WordPress, its test library and WooCommerce. This only needs doing once. They go into `$TMPDIR`, or `/tmp` if it isn't set:

```bash
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1:33306 latest true
bash bin/install-wc-tests.sh            # or a version, e.g. 9.8.5
```

Run the tests:

```bash
composer run-script test:integration                       # orders as posts
BOGOFY_TEST_HPOS=1 composer run-script test:integration    # orders in HPOS tables
```

If `TMPDIR` was set when you installed, set it to the same folder when you run the tests. Each test runs inside a database transaction that is rolled back afterwards, so tests don't affect each other.

## Writing a test

Extend `Bogofy\Tests\Integration\IntegrationTestCase`. Its helpers:

- **Store setup:** `product()`, `category()`, `rule()`, `coupon()`, `settings()`.
- **Cart:** `fill_cart()`, `recalculate()`, `gifts()`, `paid_lines()`, `gift_lines()`, `coupon_discount()`, `cart_total()`.
- **Orders:** `checkout()`, `log_in_customer()`, `new_request()`.

Call `new_request()` between two page loads of the same shopper. Bogofy caches some things for the length of a request, such as a customer's past orders, and a real shopper's next page load starts without them.
