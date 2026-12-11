# AGENTS.md

Guidance for AI agents working on Japanized for WooCommerce, and the rules Codex and Copilot apply when they review pull requests.

- **[CLAUDE.md](CLAUDE.md) is the full project guide**: plugin overview, directory layout, commands, architecture and the complete list of known pitfalls, each with the PR or issue it came from. Read it as well; this file repeats only what a reviewer must check.
- The server-side plugin `plugins/artws-security-hub/` runs on wc.artws.info and never ships with this plugin. See its `README.md` (design) and `DEPLOY.md` (deployment).
- `tests/fixtures/security-feed/` (README and JSON Schemas) is the only definition of the JSON exchanged with wc.artws.info.
- Findings already triaged are in `docs/review-backlog.md` (held or deferred), `docs/review-baseline.md` (accepted) and `docs/reviews/<branch>/` (earlier rounds of the same branch). Do not report them again unless the change makes them worse.

## Commands

```bash
composer lint                      # phpcs (WordPress Coding Standards); tests/ is excluded from the ruleset
composer test-local                # PHPUnit, own MySQL container and WP test library
cd plugins/artws-security-hub && composer lint && composer test-local   # the server plugin
npx wp-scripts build               # JS bundle (`npm run build` is the same; neither touches i18n/)
```

## Code Review Rules

Report defects that change behaviour: security holes, data loss, wrong results, broken compatibility, contract violations, and tests that cannot fail. Leave formatting and lint out (`composer lint` covers them, and CI runs it on pull requests to main unless only docs change).

### Security

- Escape on output and sanitize on input; forms and AJAX need a nonce and a capability check, REST routes a `permission_callback` that really checks. A route that is public on purpose (`'__return_true'`, as every `artws-sec/v1` route is) authenticates inside its callback instead. Safe path: `esc_html()` / `esc_attr()` / `wp_kses_post()`, `sanitize_text_field()`, `absint()`, `wp_unslash()` (never `stripslashes()`).
- A value covered by a signature or a token must come from the part that was verified. `WP_REST_Request::get_param()` lets the query string override the body and the route. Safe path: `get_json_params()` / `get_body_params()` / `get_url_params()`.
- `$wpdb->get_results()` / `get_row()` / `get_var()` return the same value for "no rows" and for a failed query. Where "no rows" lets a request through or answers "not found" / "unauthorized", a read error must not be taken for it. Safe path: check `$wpdb->last_error`, and treat `false === $wpdb->query()` as a failure; fail closed.
- Client input used as an array offset needs `is_string()` / `is_int()`. A format guard that keeps input out of a URL or path ends with `$/D` or `\z`.
- Check `is_wp_error()` before using a `wp_remote_*()` result. A gateway's `process_refund()` returns true only for a confirmed success.
- Data printed into an inline `<script>` is one `wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT )`, never JavaScript concatenated by hand.
- The repository is public: no keys, secrets or credentials in code, tests or fixtures (server secrets come from `wp-config.php` constants).

### WordPress and WooCommerce

- Orders go through the WC order CRUD (`$order->get_meta()`, `update_meta_data()`), never post meta (HPOS).
- `class_exists()` takes the fully-qualified class name; `use` aliases are not resolved.
- Code that runs at `plugins_loaded` checks `did_action( 'woocommerce_blocks_loaded' )` before hooking that action: WooCommerce fires it from its own `plugins_loaded` 10 callback, which has already run when WooCommerce is loaded first (network-activated WooCommerce, PHPUnit). Safe path: `JP4WC::hook_blocks_support()`.
- Block checkout DOM belongs to React: no `appendChild`, `insertAdjacentElement`, `removeChild` or `MutationObserver` moves there. Safe path: CSS `order`.
- 様 (`wc4jp-honorific-suffix`) is added only to an address with a first or last name (`JP4WC_Address_Fields::has_name()`): WooCommerce formats the store address without names (#333).
- Store API routes are matched under both `wc/store` and `wc/store/v1`, case-insensitively. The payment method of a checkout comes from the request or `chosen_payment_method`, never from a session key of our own.
- Every class file is loaded at `plugins_loaded` (a plugin update swaps the directory while requests run). A new class file is added to `tests/Unit/test-jp4wc-load-at-plugins-loaded.php`. A file under `includes/` may be loaded by the previous version's `includes()` during an update, so it checks `function_exists()` before calling a main-file function added in this version. A method added in this version to a class an earlier version may have loaded is called behind `method_exists()`. Removing a feature clears every option, transient and WP-Cron event it ever stored, under every name, from `JP4WC_Install::install()` and `uninstall.php` (every site of a network).
- State written back by a job (cron, settings save) is read from the database under a lock, not from an earlier read. A state that only moves forward may use conditional writes instead (`INSERT IGNORE`, `UPDATE … WHERE option_value = <the value read>`; `JP4WC_Paidy_Card::move()`). Do not keep independent values in one option updated by read-modify-write.
- WP-Cron events are scheduled from an `init` check, not from the activation hook. A user-triggered job uses a hook of its own.
- Never instantiate `WC_Gateway_Paidy` outside WooCommerce's gateway list, and register order side effects once. Paidy IDs use base64url including `-`; the only guard is `WC_Gateway_Paidy::paidy_payment_api_url()`.
- `paidy_do_activation_redirect` is set only on a first install, and `paidy_redirect_to_wizard()` uses it up only on a GET admin page opened by a `manage_woocommerce` user: `admin_init` also runs for admin-ajax, admin-post.php and POSTs. Both names are shared with paidy-wc. An install or update hook counts orders only from `wp_loaded` on, since WooCommerce registers order statuses at init 9 (#350).
- Do not use `mb_*` functions other than `mb_strlen()` / `mb_substr()` / `mb_chr()` / `mb_ord()`, which `wp-includes/compat.php` defines (WordPress does not require mbstring). Safe path: `preg_match( '//u', $s )`.
- `add_query_arg()` does not encode the value it adds (only the query string already in the URL): `add_query_arg( 'rest_route', '/wp/v2/users', $url )` gives `?rest_route=/wp/v2/users`, as `get_rest_url()` does without pretty permalinks.
- New user-facing strings use the text domain `woocommerce-for-japan`. A `.po` is not resynced wholesale in a feature PR. The settings app's JavaScript strings are translated from `i18n/woocommerce-for-japan-ja-<md5>.json`; check that file before reporting a missing JS translation. The file is one line, so its diff is one changed line, not removed strings; a string with a context is keyed by the context and the msgid (#294, #366 G3-1).
- The Recommended box of the settings screen (`Recommendation.js`) shows only what `GET /jp4wc/v1/recommendations` answers, and `JP4WC_Recommendations::select()` applies every condition itself (capability, `ja` user locale, `wc4jp-hide-recommendations`, the waits), so a failed read of the settings on the screen cannot show a box that was turned off (#356 G1-1). Choosing an item reads only this site's data and sends nothing. The Paidy card of the Payment tab (`PaidyCard.js`) works the same way with `GET /jp4wc/v1/paidy-card` (`JP4WC_Paidy_Card::should_show()`); the Recommended box conditions do not apply to it on purpose (#350).
- The WordPress.org screenshots (`.wordpress-org/`) are taken without the Recommended box, so a change only to its items needs no new screenshot or caption (#366 G1-1).
- The Plugins screen row links (`jp4wc_plugin_row_meta()`, `jp4wc_plugin_action_links()`) run without WooCommerce: they call no WooCommerce code and use `JP4WC_Recommendations` only after `class_exists( 'JP4WC_Recommendations', false )`. A link that suggests a paid plugin or service of the author's sites takes its `utm_*` parameters from `JP4WC_Recommendations::url()` or `campaignUrl()` (`campaign-url.js`), with only the item and the place in them; links that suggest nothing carry none (#351).
- The Security tab lines that point to a paid plugin or service (`SecuritySuggestion.js`) show only when the findings answer's `suggestions` allows them (`JP4WC_Recommendations::security_tab()`) and a local check is `fail`. They are fixed text, send nothing, and never appear in the free check panel (`SecurityScan.js`) or in `plugins/artws-security-hub` (#352).
- The Payment and Shipment tab lines (`TabSuggestion.js`) and the postcode PRO notice of the General tab show only what `GET /jp4wc/v1/recommendations/tabs` answers (`JP4WC_Recommendations::settings_tabs()`), read after the settings load and after a save, never from the settings being edited. The tab lines take the Security tab conditions; the server rule for the postcode notice ignores the hide setting and the locale on purpose (#353).
- Prices are formatted by WooCommerce (`wc_price()`, `get_woocommerce_currency_symbol()`), never by hand: the "1,000円" setting (`JP4WC_Yen_Suffix`) changes the yen symbol and position there. While it is on and the store currency is JPY, `get_option( 'woocommerce_currency_pos' )` returns `right` and writes of that option are refused on purpose; code that needs the store's own position uses `JP4WC_Yen_Suffix::stored_position()` (#344).
- The first delivery date is decided in the site's time zone: "now" comes from `current_datetime()` / `wp_timezone()`, never from `strtotime()` of a time of day or of `'+1 day'` (PHP runs in UTC under WordPress). Both copies (block `get_today_by_deadline()`, classic `jp4wc_set_by_delivery_deadline()`) must decide the same way (#371).
- The delivery list leaves out a date whose shipping day (the date less the "Start Date" days, moved back past no-ship weekdays by the weekday alone, holiday or not) falls in the holiday term; dates shipped before the holiday stay. Both copies of `is_shipped_in_holiday()` decide the same way (#381).
- The delivery term (`wc4jp-reception-period`) is read only through `jp4wc_get_delivery_reception_period()`: 7 for a value that is not a number, 0 for the first date only, at most 365. Both checkouts and the settings REST use it; reading the option with `(int)` or a truthiness check brings back #372.
- A conditional `hidden` / `required` of an additional checkout field starts at `cart`, `checkout` or `customer`, with no `type` at the top (WooCommerce 9.9.x evaluates it as the document's `properties`), and is added only from WooCommerce 9.9. The block still posts values of hidden fields, so an order must not keep them (#370).
- A Checkout block order's delivery date and time are edited only in the "Shipping Detail" box. WooCommerce's shipping edit form saved its selects after the box (priority 40 against 0), replacing the box's change, and offered only the options of that request (#368, #369): `remove_fields_from_admin_edit_form()` takes them off its `edit` context, finding them by `id`, not by array key. `JP4WC_Delivery::get_delivery_meta()` decides per order where the values are kept (`_wc_other/jp4wc/delivery-*` when it holds a value or, with both empty, when its keys exist and `wc4jp-delivery-*` holds none; otherwise `wc4jp-delivery-*`). Each value is read `wc4jp-delivery-*` first, as in 3.4.1: where an earlier version left two different records, that copy holds what the store set, by the user's decision. The box saves a block order's values in `_wc_other` and deletes the copy of each delivery input posted. On the order details page and in emails JP4WC prints only what WooCommerce does not (`block_fields`: fields whose value in force is the one in `_wc_other` and that are registered in that request), so each value shows once, except in an order with two different records until its next update (as in 3.4.1).
- `wp_login_failed` is fired by `wp_authenticate()` itself, so XML-RPC and the WooCommerce login forms reach it as well as wp-login.php. The login limiter's address count key comes only from `JP4WC_Login_Limiter::ip_key()` (IPv6 per /64, IPv4-mapped as IPv4).
- WooCommerce bundles Jetpack's connection package, so `class_exists()` on `Automattic\Jetpack\Connection\*` does not mean Jetpack is active. A `.htaccess` rule on wp-login.php or a plugin that only moves the login page does not protect xmlrpc.php.
- A `request` filter that leaves REST requests alone tests `! empty( $query_vars['rest_route'] )`, as `rest_api_loaded()` does; with `isset()`, `?rest_route=` passes as a normal page (#318).
- An error that must not tell whether a user exists (login, lost password, REST Basic authentication) is judged on every code of the `WP_Error` (`get_error_codes()`), not only the first. Core `retrieve_password()` adds `invalidcombo` after `lostpassword_errors` and only when there is no error, so a `lostpassword_errors` callback never sees it (#318).
- A new WP_Error code returned during `JP4WC_Security_Feed::sync()` is listed in `JP4WC_Security_Feed::FAILURE_REASONS`, and a new reason has a sentence in `feedFailureReason()` of `SecuritySettings.js`; an unlisted code shows the failure on the Security tab without a reason (#316).
- The admin notice (`JP4WC_Security_Notice::severity_key()`) and the Security tab (`ratingSeverity()` in `security-labels.js`) group severities the same way. Every vulnerability record shown links to its Wordfence page, and the credits and licenses are shown wherever records are (in the notice, while a row is open).
- `jp4wc_security_check_updates_automatically` and `jp4wc_security_findings_updated` are used by JP4WC Pro: keep their names and arguments. The action fires only when `JP4WC_Security_Feed::rescan()` kept its write (CLAUDE.md, #300).
- `@since` and "since x.y.z" name the first release tag that will contain the change. That is the next version after the last pushed tag, which may be a minor or major step (the security check code says 3.0.0 after 2.9.20). Once a bump PR merges, the readme `Stable tag` already names it.
- The `.components-panel` rules in `Settings.scss` style JP4WC PRO's settings tabs, which wrap their panels in a `<Panel>` through the `jp4wc.settings.tabContent` filter: they are not dead code although this plugin's own tabs have no `<Panel>` (#392).

### Packaging and disclosure

- Anything local-only at the top level is listed in `.distignore` (the release ZIP and the WordPress.org deploy copy the tree with `rsync --exclude-from=.distignore`). `plugins/` never ships.
- The readme `== External Services ==` section must match what the code actually sends, when and where.
- What the free security check sends is built only by `JP4WC_Security_Scan::payload()`, which the consent screen also previews. A key sent from anywhere else, or one missing from the readme External Services list, is a defect.
- A path in `SecurityScan.js` that sets the free check's state from a server answer also sets `bands` to the bands that answer was built with (`show()` / `loadBands()`); one without the other can send bands the preview does not show (#317).
- A new `consent_version` sent by JP4WC must already be in `Artws_Sec_Scan_Request::CONSENT_VERSIONS`, and a version a released JP4WC sends stays there.
- A stored value that tells a staging copy from the production site is a hash of `site_key()`, never the URL: search-replace tools rewrite URLs inside serialized options (#319).
- DELETE /site sends the current `home_url()` as `site_url` in its JSON body (`JP4WC_Security_Scan::delete_request()`), never the URL stored with the token, and artws-security-hub compares it with the site the token was issued to (401 when another). Two exceptions are intended: the client sends no body when `home_url()` is not a contract `site_url` (a 400 would block the local deletion), and the server accepts a request without a body (JP4WC 3.1.x and earlier). A 401 is not reported as a deletion on wc.artws.info (#329).
- The terms of use and the privacy policy on wc.artws.info describe what the client sends, how long it is kept and how it is deleted, and the terms rely on the Security tab's link to them. A PR that changes any of these says in its description that both pages need the same change.

### Tests

- A fix comes with a test that fails without it. Calling a hook callback directly does not prove the hook is registered; Store API behaviour is tested with `jp4wc_tests_dispatch_rest_request()` (`tests/bootstrap.php`), which wraps `rest_get_server()->dispatch()` in `jp4wc_tests_without_known_php85_notices()`, which drops only the PHP 8.5 `SplObjectStorage::contains()` deprecation raised by WooCommerce 11.3.1's `SessionConcurrencyGuard` or by the opis/json-schema bundled with WooCommerce 10.2.2; a test that registers the delivery fields or calls Opis runs them through that function.
- Never `markTestSkipped()` because a plugin class is missing: `require_once` it and assert `class_exists()`.
- A test passes for the wrong reason when WooCommerce catches the warning-turned-exception it expects, or when it sets up state the code no longer reads.
- A test that compares WordPress's escaped output accepts what every WordPress version CI runs prints (7.2: `'` as `&#39;`, `&` in `esc_url()` as `&#38;`, a `<script>`'s text dropped by `wp_kses()`; earlier: `&#039;`, `&#038;`, the text kept) and still fails on the bug it guards (#400).
- In `tests/e2e/`, a POST or DELETE of `/jp4wc/v1/security/scan` is answered by the test; `route.fetch()` / `route.continue()` on it sends real data to wc.artws.info.

### plugins/artws-security-hub (wc.artws.info)

- Fail closed: a rate limit, token or index lookup that cannot be read answers 500 / 503, never "allowed", 404 or 401.
- Registrations are per site token. No request may read, change or use up the rate limit of a registration whose token it did not send, and a token is served only with a `site_url` of the same site.
- A change to the JSON exchanged with the client changes the Schemas and samples in `tests/fixtures/security-feed/` in the same PR, and both test suites pass.
- The edition rewrite (`Artws_Sec_Editions::normalize()`) leaves a record as Wordfence wrote it when its edition is undetermined, a version is not numeric, the rewritten range would hold no build of its edition, or the validator refuses the result. Bounds and fixed versions of a `release_parts` edition are releases (`2.26.16`), not builds (#395).
- The edition of a found copy (`edition` / `edition_label` of the findings items, JP4WC 3.4.2) is display only: matching never reads it and `JP4WC_Security_Notice::fingerprint()` leaves it out. In the feed's `editions`, an edition with neither `label` nor `major` is written as `{}`, which the schema allows: `minProperties: 1` applies to `editions` and to each slug, not to an edition (#403).
- `dbDelta()` never drops or changes an index: a table version that does runs `DROP INDEX` itself and records the version only once the change is seen.
- Code under test uses no explicit transactions (the WordPress test library wraps each test in one); undo with compensating writes.
- A change that needs a step on the server adds it to `DEPLOY.md`.
- A new check ID in `JP4WC_Security_Checks::CHECKS` is added to `Artws_Sec_Report_Builder::CHECKS` and `Artws_Sec_Report_Templates` (ja and en) in the same PR, with a `DEPLOY.md` row that deploys the server before the client tag.
- `hosting/pressable/custom-redirects.php` repeats the feed file names and the default feed directory: a change to `Artws_Sec_Feed_Publisher::FILES` / `MANIFEST` or to that directory changes it in the same PR. It never redirects (the client sends `redirection => 0`) and never sends `Content-Encoding` with a `.json.gz`.
- The Security Hub CSV never carries `revenue_band` / `order_band`, and the registration list shows them only for scans whose `consent_version` is in `Artws_Sec_Admin_Sites::BAND_LISTING_CONSENT_VERSIONS` (terms 4.4.4, 4.5, 6.6).
