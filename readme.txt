=== Japanized for WooCommerce  ===
Contributors: artisan-workshop-1, ssec4dev, shohei.tanaka
Donate link: https://www.paypal.com/cgi-bin/webscr?cmd=_xclick&business=info@artws.info&item_name=Donation+for+Artisan&currency_code=JPY
Tags: woocommerce, ecommerce, e-commerce, Japanese
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 3.5.0
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Essential Japanese localization toolkit for WooCommerce - adds address formats, payment methods, delivery scheduling, and legal compliance.

== Description ==

Japanized for WooCommerce is the essential toolkit for running a WooCommerce store in Japan. This plugin bridges the gap between WooCommerce's global features and Japan's unique e-commerce requirements.

**Why You Need This Plugin**

Running an online store in Japan requires specific features that standard WooCommerce doesn't provide out of the box:
* Japanese address formats with proper field ordering (postal code, prefecture, city, address lines)
* Name reading fields (Yomigana/Furigana) for accurate customer identification
* Delivery date and time selection that customers expect
* Popular Japanese payment methods like bank transfer and COD
* Legal compliance with Japan's Specified Commercial Transaction Act (特定商取引法)

**Who Should Use This**

This plugin is designed for:
* Japanese e-commerce businesses using WooCommerce
* International stores shipping to Japanese customers
* Anyone who needs Japanese address handling and payment methods
* Stores requiring delivery date/time selection functionality

**Seamless Integration**

Works smoothly with WooCommerce core features and popular extensions. Fully compatible with the new WooCommerce Blocks checkout experience. All features are optional - enable only what you need for your store.

= Key Features =

**Address & Name Management**
* Name reading (Yomigana/Furigana) input fields for billing and shipping addresses
* Honorific title (様/sama) automatically added after customer names
* Japanese-style address format with proper field ordering
* Auto-fill address from postal code using Yahoo! API integration
* Company name field support

**Price Display**
* Amounts in Japanese yen shown as "1,000円" instead of "¥1,000" (off by default), in the store, the Cart and Checkout blocks, emails and the admin
* WooCommerce's currency position setting is kept as it is, so turning this off brings it back

**Shipping & Delivery**
* Delivery date and time selection at checkout
* Delivery time slot management
* Holiday and non-delivery day settings
* Weekend and specific date exclusions
* Only free shipping offered when an order qualifies for it (the other shipping rates are hidden)

**Payment Methods**
* Bank Transfer (Japanese banks)
* Japan Post Bank Transfer
* Cash on Delivery (COD) with fee calculation
* COD subscription support
* Pay at Store (over-the-counter payment)
* Paidy (Buy Now, Pay Later) - Official Japanese payment gateway

**Legal & Compliance**
* Specified Commercial Transaction Act (特定商取引法) page creator
* Shortcode support for legal information display
* Customizable legal notice templates

**Security Check**
* Checks the installed plugins, themes and WordPress against known vulnerabilities once a day (data from Wordfence Intelligence, delivered by wc.artws.info)
* 18 checks in all, including HTTPS on the checkout and My Account pages, two-factor authentication, file editing in the admin, and backups or logs left in public directories
* A score for each of the four requirements of Japan's Credit Card Security Guidelines (クレジットカード・セキュリティガイドライン), with the items that need action and how to fix them; it shows what needs attention and does not guarantee compliance
* "Re-check now" on the Security tab; on by default and can be turned off there
* Login attempt limiter (off by default): counts failed logins per IP address and per user name on the WordPress and WooCommerce login forms, and stays out of the way when a security plugin, Jetpack or the server already protects the login page
* More hardening options (off by default): hide the user list of the REST API from visitors who are not logged in; keep user names from those visitors (author pages, ?author= links included, answer "not found", author links lead to the home page, and the users sitemap, comment classes and oEmbed leave the names out) and answer failed logins on the WordPress and WooCommerce forms, lost password requests and wrong REST API application passwords the same whether the user exists or not (a display name that is the same as the user name still shows it); forbid file editing in the admin screens (DISALLOW_FILE_EDIT); and turn XML-RPC off except for the methods you allow (Jetpack keeps working)
* Free security check by wc.artws.info (optional, only after you agree on the Security tab): sends the list of plugins and themes and the results of the checks, shows a report with the items that need action and how to fix them, and its data can be deleted from the same tab
* A record of the XML-RPC calls of the last 30 days, kept on the site, that shows which methods are used, by which client and whether they log in, so that you can tell integrations from password guessing before turning XML-RPC off

**Additional Features**
* Email template optimization for Japanese format
* Address validation for Japanese postal codes
* Affiliate integration (A8.net, felmat)
* WooCommerce Blocks compatibility

**Recommendations**
* The top of the settings screen shows one suggestion at a time for a paid plugin or service of the plugin's author, linking to wc4jp-pro.work (Artisan Workshop LLC) or shinobiashi.ai (Shinobiashi Inc.)
* It shows only to store managers whose admin is in Japanese, from 7 days after the first install, is chosen from data on the site only (which plugins are active, the WordPress and WooCommerce versions, whether the theme is a block theme and whether there are recent orders) and sends nothing; a closed suggestion does not come back
* The plugin's row on the Plugins screen also links to JP4WC PRO ("PRO version") while it is not active, for store managers whose admin is in Japanese, from the first day; this link cannot be closed
* One line can point to a paid option beside a related setting, for store managers whose admin is in Japanese, from the first day: the tiered COD fees of JP4WC PRO on the Payment tab while cash on delivery is enabled, and its Yamato Transport B2 Cloud export and tracking numbers on the Shipment tab while the delivery date or time is on; on the Security tab, after a check run on the site needs action (never from the report of the free check), its scheduled updates beside the automatic updates check and a maintenance service of Artisan Workshop LLC at the bottom. JP4WC PRO lines show only while it is not active, and showing a line sends nothing
* "Hide recommendations" in the General tab turns off the suggestion, the "PRO version" link and these lines
* Links to these sites that suggest something carry campaign parameters (`utm_source`, `utm_medium`, `utm_campaign`, `utm_content`) that name only the place of the link and the item, never the site, the store or the user
* The card on the Payment tab that suggests applying for Paidy shows while Paidy is not enabled, the store sells in yen, has not applied and does not take Paidy through Paygent, in every admin language and without the 7-day wait, and "Hide recommendations" does not turn it off: "Later" hides it until an update at least 180 days later, which shows it once more only when the store has a paid order in the last 30 days, and "Don't show again" hides it for good

Note: Paidy Checkout is also available as a standalone payment plugin.

[youtube https://www.youtube.com/watch?v=mPYlDDuGzis]

= Japanized for WooCommerce PRO (paid add-on) =

Every feature of this plugin is free and needs no license key. For stores that want to save more time on daily shipping and payment work, the author of this plugin also sells [Japanized for WooCommerce PRO](https://wc4jp-pro.work/product/jp4wc-pro/), a separate add-on (GPLv3) that runs on top of this plugin and adds:

* COD fees in tiers by order amount, including a progressive method like the rate tables of carriers
* Delivery company and tracking number on orders, with a tracking link on the order page and in emails (Yamato Transport, Sagawa Express and Japan Post)
* Yamato Transport B2 Cloud: export orders to the B2 format and import tracking numbers in bulk
* Postal code auto-fill (with your Google Maps Geocoding API key) and noshi (熨斗) selection in the Checkout block
* Conversion tracking for ChatGPT Ads
* Scheduled updates of the plugins and themes you choose, kept off Japanese national holidays and your closed days, with notifications by email, Slack, Discord or Chatwork
* Your own coming soon page

PRO is sold on wc4jp-pro.work, not on WordPress.org, and questions about it go there; the WordPress.org support forum is for this free plugin.

= External Services =

This plugin connects to the following third-party services:

* **Yahoo! Japan Web API** (yahoo.co.jp) — used by the postal-code auto-fill feature to look up a Japanese address from a postal code entered at checkout. The postal code is sent to Yahoo! Japan's address lookup API whenever a customer uses this feature; it uses a merchant-configured Application ID (WooCommerce → JP4WC Settings → General Settings → Yahoo APP ID) if one is set, and a bundled shared ID otherwise, so it is active whenever the postal-code auto-fill feature itself is used, not only once an ID is configured. See Yahoo! Japan's own site for their terms of service and privacy policy.
* **Paidy payment API** (api.paidy.com) — used by the Paidy (Buy Now, Pay Later) payment gateway to process and verify payments. Only active when the Paidy gateway is enabled. See Paidy's own site for their terms of service and privacy policy.
* **Artisan Workshop Paidy onboarding intermediary** (paidy.artws.info) — used only while applying for a Paidy merchant account through this plugin's setup wizard (available even before the gateway is enabled, since onboarding is how it becomes eligible to be enabled). Submitting the application form sends the store's site name and URL, the merchant's contact details (email, phone), the representative's name and date of birth, the submitted screening survey answers, and a site-specific verification hash, to this Artisan Workshop-operated intermediary, which relays the application to Paidy; the site no longer receives the issued API credentials from it. One more case sends the same data without the form being submitted again: up to version 3.4.2 an application submitted on a store that had never saved the Paidy gateway settings was shown as under review but never sent. When such an application has no application ID and no site hash (so it was never sent), is complete and names this site's host name, and the store has no Paidy API keys and does not use Paidy through Paygent, the plugin sends the saved application once through WP-Cron after a store manager opens the admin, and shows the result in an admin notice. This happens only on a site whose WordPress environment type is production, which is also the type of a site that does not set WP_ENVIRONMENT_TYPE. Any other application without an ID (for example one with a site hash, which may already have been sent) is never sent automatically; on a production site where the store has no Paidy API keys and does not use Paidy through Paygent, an admin notice asks the store manager to check the application and send it again.
* **Artisan Workshop vulnerability feed** (wc.artws.info) — used by the security check (WooCommerce → JP4WC Settings → Security), which is on by default, including on sites updated from an earlier version. Shortly after the plugin is installed or updated, and then once a day, WP-Cron downloads the list of known vulnerabilities in WordPress plugins, themes and core from `https://wc.artws.info/feed/v1/` (data from Wordfence Intelligence) and compares it with the installed software on the site itself; "Re-check now" on the Security tab also downloads it at once when no list is stored yet. The requests are plain downloads: they carry only a User-Agent header with the versions of this plugin, WordPress, WooCommerce and PHP, and like any request they reveal the server's IP address. These downloads do not send the site URL, the list of installed plugins and themes or the results of the check (only the free security check below sends them, after consent); the other checks on the Security tab run on the site and send requests only to the site's own address. Turning the security check off on the Security tab stops the requests and deletes the downloaded data and the results. Terms of use: https://wc.artws.info/security-assessment-term/ Privacy policy: https://wc.artws.info/privacy-policy/
* **Artisan Workshop free security check** (wc.artws.info, operated by 職人工房 合同会社) — optional, and nothing is sent until it is used. Only when a store manager agrees to the terms of use and the privacy policy on the Security tab and clicks "Agree and run the check" (later "Run the check again"), the plugin sends `POST https://wc.artws.info/wp-json/artws-sec/v1/scan` with: `schema_version`, `site_url` (the site address), `wp_ver`, `wc_ver`, `php_ver` and `jp4wc_ver` (the versions of WordPress, WooCommerce, PHP and this plugin), `locale`, `software` (the `type`, `slug`, `version` and `active` state of every installed plugin and theme), `local_findings` (the `check_id` and `status` of each check on the Security tab, never the settings behind them), `consent_version` and, only when a separate box is ticked (off by default, offered only to stores in Japanese yen), `revenue_band` and `order_band` (the revenue and the number of paid orders of the last 12 months as band codes, never the amounts). The consent screen shows every value before it is sent. The administrator's e-mail address, customer data, order amounts, API keys, the contents of wp-config.php and server paths are not sent. The response is a report shown on the Security tab and, on the first check, a site identification token issued by wc.artws.info, which the plugin keeps without showing it and sends with later checks and with the deletion. wc.artws.info keeps the data for 180 days. It uses the data to make the report, to improve the service, for security information on wc.artws.info (aggregated so that no site can be identified) and, through staff of 職人工房 合同会社 looking at each registration, to answer inquiries, investigate problems, confirm deletion requests and review the priority of measures for the size of the store. The bands are used only to show that priority in the report, to improve the service, for the aggregated security information and for the staff check. The data and the reports are never used for sales or advertising. "Delete check data" on the Security tab removes the consent, the token and the report from the site and, when the site holds a token issued for its current address, sends `DELETE https://wc.artws.info/wp-json/artws-sec/v1/site` with it and the current site address (`site_url`) when that address is a valid http or https URL, so that wc.artws.info can refuse a token that was copied to another site, such as a staging copy; deleting the plugin from the Plugins screen does the same. Nothing is sent by WP-Cron. Terms of use: https://wc.artws.info/security-assessment-term/ Privacy policy: https://wc.artws.info/privacy-policy/

== Installation ==

= Minimum Requirements =

* WordPress 6.7 or greater
* WooCommerce 8.0 or greater
* PHP version 8.3 or greater
* MySQL version 5.6 or greater
* WP Memory limit of 64 MB or greater (128 MB or higher is preferred)

= Automatic installation =

Automatic installation is the easiest option as WordPress handles the file transfers itself and you don’t need to leave your web browser. To do an automatic install of Japanized For WooCommerce, log in to your WordPress dashboard, navigate to the Plugins menu and click Add New.

In the search field type “Japanized For WooCommerce” and click Search Plugins. Once you’ve found our eCommerce plugin you can view details about it such as the the point release, rating and description. Most importantly of course, you can install it by simply clicking “Install Now”.

= Manual installation =
The manual installation method involves downloading and uploading our plugin to your webserver via your favorite FTP application.

== Screenshots ==

1. General Settings - Configure name reading (Yomigana) fields, honorific titles, Classic Checkout options, showing yen amounts as "1,000円", the address fields to hide for virtual products, and hiding recommendations.
2. Shipment Settings - Set up delivery date designation, delivery time zones, holidays, and shipping notification options.
3. Payment Settings - Enable and configure Japanese payment methods including bank transfer, postal transfer, pay at store, and extra charge settings.
4. Law Settings - Configure Specified Commercial Transaction Law (特定商取引法) information including shop name, company details, owner information, and legal notices, and copy the `[jp4wc_law]` shortcode that shows it on a page.
5. Affiliate Settings - Set up affiliate tracking for the Japanese affiliate networks A8.net and felmat.
6. Checkout Block - WooCommerce Blocks checkout page displaying Japanese address format, name reading fields, and delivery date/time selection.
7. Classic Checkout - Traditional WooCommerce checkout page with Japanese localization features including address fields and delivery options.
8. Security - Check installed plugins, themes and WordPress against known vulnerabilities, see a score for each of the four requirements of the Credit Card Security Guidelines with the items that need action and how to fix them, turn on the login attempt limiter and the hardening options, and see what uses XML-RPC.

== Frequently Asked Questions ==

= Do I need this plugin to use WooCommerce in Japan? =

While WooCommerce can work in Japan without this plugin, Japanized for WooCommerce provides essential features that Japanese customers expect, such as delivery date selection, name reading fields (Yomigana), and local payment methods. It significantly improves the user experience for Japanese e-commerce.

= Does this plugin work with WooCommerce Blocks? =

Yes! Version 2.8.0 and later fully supports the new WooCommerce Blocks checkout experience, including delivery date selection and custom address fields.

= How do I enable the postal code auto-fill feature? =

Turn on **Automatic zip code entry** in WooCommerce → JP4WC Settings → General Settings → Address Display Setting (under "Classic Checkout only"), then enter in **Yahoo APP ID** a free Application ID from the Yahoo! Developer Network. Left empty, it uses a shared ID bundled with the plugin, which is meant only for a short test. It works on the classic checkout and the address forms of My Account, not in the Checkout block.

= Which payment methods are included? =

The plugin includes: Bank Transfer (Japanese banks), Japan Post Bank Transfer, Cash on Delivery (COD) with fee calculation, Pay at Store, and Paidy (Buy Now, Pay Later). Paidy is also available as a standalone plugin.

= Can I use only specific features and disable others? =

Yes, absolutely! All features are modular and can be enabled or disabled individually from the plugin settings. You only need to activate the features your store requires.

= Is the plugin compatible with multilingual sites? =

When WPML is active, everything this plugin adds to WooCommerce's address forms and formatted addresses is used only while WPML's current language is Japanese (the plugin reads WPML's `ICL_LANGUAGE_CODE` constant): the name reading fields, the Shipping Phone field, the Company Name setting, the honorific (様) and the Japanese address format, on the classic checkout, in My Account and in order addresses. The other features, including the name reading fields of the Checkout block, the delivery date and time and the payment methods, work the same in every language. No other language setting is checked: without WPML, these features do not depend on the site language.

= How do I show prices as "1,000円" instead of "¥1,000"? =

Turn on **Show yen amounts as "1,000円"** in WooCommerce → JP4WC Settings → General Settings → Price Display Setting. It changes amounts in Japanese yen wherever WooCommerce shows them: the shop, the Cart and Checkout blocks, emails and the admin. While it is on, the currency position on WooCommerce's General settings is not used for yen, and it cannot be changed there while the store currency is Japanese yen; turning the setting off brings back the position saved there. Developers can change the symbol with the `jp4wc_yen_suffix_symbol` filter.

= How do I set up delivery date and time selection? =

Go to WooCommerce → JP4WC Settings → Shipment Settings. In Delivery date designation and Delivery Time designation you can turn on each field, set the delivery time zones, set holidays, exclude the days of the week you don't ship, and choose the date format saved on orders from the classic checkout.

= How do I show the Specified Commercial Transaction Act (特定商取引法) information on a page? =

Enter the items in WooCommerce → JP4WC Settings → Commercial Law, then put the shortcode `[jp4wc_law]` in a page; in the block editor, add it in a Shortcode block. The top of the tab shows the shortcode with a button that copies it. The page shows the items entered as a table and leaves out the items left empty; when no item is entered, visitors see nothing. Users who can manage WooCommerce also see the required items left empty above the table. A line break entered in a field breaks the line in the table, and links (`a`), line breaks (`br`) and bold text (`strong`, `b`) can be written in HTML.

= Does this plugin modify WooCommerce core files? =

No, the plugin uses WordPress and WooCommerce hooks and filters. It doesn't modify any core files, making it safe to use and easy to update.

= Where can I get support? =

For support, please visit the [plugin support forum](https://wordpress.org/support/plugin/woocommerce-for-japan/) on WordPress.org or check the [official documentation](https://wc.artws.info/).

= Is this plugin free? =

Yes, Japanized for WooCommerce is completely free and open source under the GPLv3 license, and none of its features is locked behind a license key or a paid upgrade. Japanized for WooCommerce PRO is a separate paid add-on by the same author for stores that want more (see "Japanized for WooCommerce PRO (paid add-on)" in the Description).

== Changelog ==

= 3.5.0 - 2027-01-15 =
* **Fixed** - The `[jp4wc_law]` shortcode no longer replaces the whole table with a notice when a required item is empty; visitors saw that notice, which was meant for the store. Visitors now see the items entered, and nothing when no item is entered. Users who can manage WooCommerce also see the required items left empty above the table, with a link to the Commercial Law tab. An item of spaces alone, ideographic spaces included, counts as empty (#375)
* **Added** - The Commercial Law tab of the settings screen lists the required items left empty while they are edited, and the "Telephone" field explains that mail-order sellers are asked by law to show a telephone number (#375, #376)
* **Fixed** - Line breaks entered in the multi-line fields of the Commercial Law tab ("Location", and "Selling price" through "Special conditions") now break the line in the `[jp4wc_law]` table too; they were shown as spaces. A line that already ends with `<br>` still breaks once (#374)
* **Fixed** - The `[jp4wc_law]` table has borders, striped rows and a wider label column on every theme; block themes showed it without them, with the labels wrapped in a narrow column. On screens up to 600px wide, each label sits above its value. The table's class is now `jp4wc-law-table` instead of the core Table block's `wp-block-table is-style-stripes`, so CSS written for those classes no longer applies to it; start custom rules from `.jp4wc-law` (#373)
* **Added** - The multi-line fields of the Commercial Law tab ("Location", and "Selling price" through "Special conditions") now explain what to write, with an example; "Selling price" and "Product purchase method" give an example only (#379)
* **Added** - The Commercial Law tab explains how to show its items on a page with the `[jp4wc_law]` shortcode, with a button to copy it, says which HTML the fields take (links, line breaks and bold text), and links to the Consumer Affairs Agency guide to mail order (#377)
* **Changed** - The settings screen shows the result of a save at the bottom of the screen, near the "Save Settings" button, instead of for 3 seconds at the top of the page; a failed save stays until it is closed (#378)
* **Fixed** - The bundled Japanese translation of the save message ends with 「。」 instead of a period (#378)
* **Added** - The Shipment tab warns when "Delivery time zone" is on but customers have no time zone to choose: none is set up and "Morning" is off, or every row is empty (#380)
* **Changed** - The start and end times of "Delivery time zone management" are now time fields. Saving the settings changes times typed in full-width digits to half-width and writes 9:00 as 09:00, and the Shipment tab warns about a row customers would see wrong (a time not in 24-hour form, only one time, or a start not before the end) without stopping the save (#382)
* **Fixed** - The settings screen saved the delivery time zone rows without sanitizing them (#382)
* **Fixed** - Time zone rows edited on the Shipment tab were not saved when the settings were then saved from another tab (#382)
* **Changed** - "Date format" now says that it is the format of the delivery date saved with classic checkout orders, and shows a saved format other than its four choices, such as Y/m/d, instead of the first choice (#382)
* **Changed** - Paidy review results and API keys are not received automatically for now; enter the keys from Paidy on the Paidy settings screen (#420)
* **Fixed** - After this plugin was first installed, with Paidy off and an order in the last 5 days, the next `wp plugin` or `wp theme` command of WP-CLI 3.0 ended without running and without an error, and the Paidy setup wizard then never opened. WP-CLI commands now leave the wizard to the first admin page a store manager opens (#417)

= 3.4.3 - 2026-12-14 =
* **Fixed** - Applying for Paidy from the "Easy setup for Paidy payment" screen now sends the application on a store that has never saved the Paidy payment settings. Since 2.8.3 such a store was shown "Status: Under review" while nothing reached Paidy. The screen now shows "Under review" with the application ID only after the application was accepted, and keeps the filled-in form with an error message when it could not be sent (#404)
* **Added** - A store whose Paidy application shows "Under review" without an application ID is helped after this update. An application that was never sent, is complete and names this site is sent once in the background after a store manager opens the admin, and an admin notice shows the result. Any other such application gets an admin notice with a button to check the application and send it again. This happens only on a production site that has no Paidy API keys and does not use Paidy through Paygent (#404)
* **Fixed** - Saving the Paidy application no longer logs a "doing it wrong" notice about the representative's date of birth when debugging is on; the saved value does not change (#404)
* **Fixed** - The "Easy setup for Paidy payment" screen no longer requests the Paidy payment settings from the server over and over while it is open (two to three times a second, since 2.7.0); it reads them once. After the review was approved, the screen no longer shows "Oops, something went wrong" when the application status loads before the payment settings (#405)
* **Changed** - Tested up to WordPress 7.2

= 3.4.2 - 2026-12-11 =
* **Fixed** - Saving a Checkout block order on the admin order screen no longer changes its delivery date or time when they were left alone. A date that is no longer among the dates offered at checkout, or a time zone that was removed or renamed in the settings, was replaced by the first one in the list (#368)
* **Changed** - On the admin order screen, the delivery date and time of a Checkout block order are now edited only in the "Shipping Detail" box. The shipping address form (opened with the pencil icon) no longer has them, since saving that form undid a change made in the box; the shipping section still shows them (#369)
* **Fixed** - Saving a Checkout block order on the admin order screen no longer keeps a second copy of its delivery date and time, which made e-mails and the order details page show them twice and could differ from the first after an edit. Each order now keeps one record, shown once. Where an order already has two different values, the one shown in the "Shipping Detail" box is used and the next update keeps only it; until then, its e-mails still show both. The "Delivery" column of the orders list now also shows the delivery date and time of Checkout block orders, which it left empty (#369)
* **Fixed** - The fields of the settings screen no longer take their width from the length of their help text, which gave fields of the same kind different widths ("Delivery Term" was several times wider than "Start Date" above it) and wrapped some labels, such as "Date format". Number fields are now up to 160px wide, short texts and selects up to 400px, and text areas take the whole row. The tabs added by JP4WC PRO look as before (#392)
* **Added** - The security notice in the admin and the Security tab now show which edition of a plugin is installed when its WordPress.org version and the version sold by its author share one plugin slug, as with UpdraftPlus: after the name and version, "Edition: UpdraftPlus (WordPress.org)" for 1.x or "Edition: UpdraftPlus (updraftplus.com / Premium)" for 2.x. The edition is decided by the first number of the installed version, from the list that comes with the vulnerability data of wc.artws.info. Which vulnerabilities are reported does not change, and a notice that was closed does not come back for this. The `jp4wc_security_software_editions` filter can change the list (#403)

= 3.4.1 - 2026-12-07 =
* **Fixed** - The first delivery date offered at checkout is now decided in the site's time zone. Between midnight and 9:00 in Japan, a time past the "Delivery deadline" was compared with the previous day in UTC, so the list started from today instead of the next day. This applies to both the Checkout block and the classic checkout; an empty "Delivery deadline" now counts from the next day at any hour, as it already did during the day (#371)
* **Fixed** - On the classic checkout, a store that had never changed "Start Date" got today as the first delivery date all day, whatever the "Delivery deadline", the holiday term and the no-delivery weekdays. An empty "Start Date" now counts as 0, as in the Checkout block, so those settings apply (#371)
* **Fixed** - The Checkout block no longer shows the delivery date and time to a cart that needs no shipping, such as one of downloads only (with WooCommerce 9.9 or later), so the order goes through while "Preferred delivery date required" or "Delivery time zone required" is on. WooCommerce also treats every cart as needing no shipping when shipping is turned off for the store or no shipping method is set up, so the fields do not show there either. A date or time chosen while the cart still needed shipping is not saved with the order (#370)
* **Fixed** - An order without shipping is no longer marked as failed after payment, with an e-mail to the shop, for having no delivery date or time while they are required. This happened to classic checkout orders of virtual products only, and to Checkout block orders of downloads paid later on the order payment page (#370)
* **Fixed** - The "Holiday term" now works for a holiday set ahead of time: the delivery dates offered at checkout leave out every date that would have to ship during the holiday. Before, it only moved the first date while today was inside the holiday. A date ships the "Start Date" days before it, moved back past any no-delivery weekdays; dates shipped before the holiday that arrive during it stay, and the first date counts from the first day that is neither in the holiday nor a no-delivery weekday. This applies to both the Checkout block and the classic checkout (#381)
* **Fixed** - A holiday term with only one date, a start date after the end date, or a date that cannot be read is now ignored at both checkouts (the classic checkout read an empty start date as a holiday up to the end date), and setting all seven no-delivery weekdays no longer makes pages time out while the delivery dates are calculated (#381)
* **Added** - The Shipment Settings tab explains how the no-delivery weekdays and the holiday term decide the delivery dates offered (#381)
* **Fixed** - The "Delivery Term" of the delivery date settings now means the same on the settings screen and at both checkouts. A term never changed showed 14 on the settings screen, but the Checkout block offered the first date and the 7 days after it, and the classic checkout offered no delivery dates at all. All three now use 7, and the settings screen shows the term in use and saves 7 for an empty field (#372)
* **Changed** - A "Delivery Term" of 0 now offers only the first date at both checkouts; the Checkout block used to treat 0 as 7. The term is kept between 0 and 365 days and a value that is not a number counts as 7, where such a value, or a very large one, used to make the delivery date calculation run until PHP ran out of memory. The help text of the field explains this (#372)

= 3.4.0 - 2026-12-04 =
* **Added** - On the Security tab, a one-line pointer to a paid option of the plugin author beside checks that need action: after the "How to fix" text of the automatic updates check, the scheduled updates of JP4WC PRO (while JP4WC PRO is not active), and at the bottom of the tab, the maintenance service "Security for WooCommerce" (while any check fails). The lines are fixed text chosen from the check results on the site only, send nothing and are not part of the free security check. They show only to users who manage WooCommerce and use the admin in Japanese, and "Hide recommendations" on the General tab turns them off (#352)
* **Added** - On the Payment and Shipment tabs, a one-line pointer to a related feature of JP4WC PRO when the store uses the matching feature: its tiered COD fees after the COD fee settings while cash on delivery is enabled, and its Yamato Transport B2 Cloud export and tracking numbers after the delivery time settings while the delivery date or time is on. The lines are chosen from the settings of the site only and send nothing. They show only to users who manage WooCommerce and use the admin in Japanese while JP4WC PRO is not active, and "Hide recommendations" on the General tab turns them off (#353)
* **Added** - The "Recommended" box above the tabs of the settings screen can also suggest Token Expiry Notifier (for a store with WooCommerce Subscriptions that does not use it), Japanized Documents for PDF Invoices & Packing Slips (for a store on PDF Invoices & Packing Slips 6.x, WordPress 7.0 or later and WooCommerce 10.0 or later that does not use it) and a consultation on building and maintaining the store (for a store with recent orders). As before, it shows one suggestion at a time, chosen from data on the site only, and sends nothing (#354)
* **Changed** - The JP4WC PRO notice under the postcode setting of the General tab is no longer shown while JP4WC PRO is active (#353)

= 3.3.0 - 2026-12-02 =
* **Added** - An option on the General tab to show amounts in Japanese yen as "1,000円" instead of "¥1,000" (off by default). It applies wherever WooCommerce shows prices: the shop, the Cart and Checkout blocks, e-mails and the admin. While it is on and the store currency is Japanese yen, WooCommerce's "Currency position" is not used for yen and cannot be changed; turning it off brings back the saved position. The symbol can be changed with the `jp4wc_yen_suffix_symbol` filter (#344)
* **Added** - A "Recommended" box above the tabs of the settings screen that suggests one paid plugin or service of the plugin author that fits the store (JP4WC PRO, or omotegae for a store with a classic theme and recent orders). It is chosen from data on the site only and sends nothing. It shows only to users who manage WooCommerce and use the admin in Japanese, not during the first 7 days after the first install and not for 30 days after it is closed; a closed suggestion does not come back, and "Hide recommendations" on the General tab turns it off. The paid consultation link at the bottom of the settings screen was removed (#349)
* **Added** - "Settings", "Documentation" and "Support" links in the plugin's row on the Plugins screen, and a "PRO version" link for users who manage WooCommerce and use the admin in Japanese while JP4WC PRO is not active ("Hide recommendations" turns it off) (#351)
* **Changed** - The Paidy application wizard now opens automatically only once, after the first install, instead of after every update, and only on an admin page opened by a user who manages WooCommerce. Stores that do not use Paidy see an "Apply for Paidy" card at the top of the Payment tab instead, which can be put off ("Later"; it comes back once after 180 days when the store has recent orders) or dismissed for good. The Paidy notice on every admin page was removed (#350)
* **Removed** - The promotional notice shown on every admin page and the ended PayPal notice. The plugin no longer fetches notice content from wc.artws.info; it connects there only for the vulnerability feed and the free security check described under External Services (#348)

= 3.2.1 - 2026-11-29 =
* **Changed** - The security check's admin notice is now short and shows how severe the findings are at a glance: one line with the number of known vulnerabilities, a badge for each severity and a button to the Security tab, then one closed row each for WordPress, plugins and themes with the highest severity, the number of affected items and how many have no fix yet. Opening a row lists the affected versions and links to each vulnerability record. When a Critical vulnerability is found, the notice says "Act now" and the row with it is highlighted. A notice closed before the update stays closed until the findings change (#340)

= 3.2.0 - 2026-11-28 =
* **Fixed** - On a staging site made from a copy of the production database with a search-replace tool (`wp search-replace`, WP Migrate, Duplicator or a host's staging tool), "Delete check data" on the Security tab and deleting the plugin deleted the production site's free security check data on wc.artws.info, because the copy took over the production site's token. The deletion request now sends the current site address with the token, and wc.artws.info refuses a token that was issued to another site; the copy then deletes only the data kept on it and says so. A production site moved to a new address with a search-replace tool also deletes only the data kept on it, and its registration for the old address is deleted after the 180-day retention (#329)

= 3.1.1 - 2026-11-17 =
* **Fixed** - With the honorific "様" turned on, an address in Japan without a name no longer gets "様" on a line of its own. WooCommerce formats the store address that way, so "様" ended the footer of every WooCommerce e-mail when the footer text has `{store_address}` (the default since WooCommerce 9.9), and it also followed the store address of the e-mail editor's Store Address tag and the default store address of the point of sale, and came before the address of local pickup locations saved with Checkout block orders. Addresses with a name, including a last name only, keep "様" (#333)

= 3.1.0 - 2026-11-16 =
* **Added** - A hardening option on the Security tab, "Hide user names from visitors" (off by default), so that visitors cannot collect the user names to try passwords against. For visitors who are not logged in, author pages (`?author=` links, `/author/<name>/` and their feeds) answer "not found" instead of redirecting to an address with the user name, author links lead to the home page, and the users sitemap, the `comment-author-<name>` class of comments and reviews and the author in oEmbed data leave user names out. For everyone, a failed login on the WordPress login page and the WooCommerce My account and checkout forms, a lost password request on the WordPress and WooCommerce forms, and a REST API request with a wrong application password get the same answer whether the user exists or not. Logged-in users see the site as before; theme author pages are not shown to visitors while the option is on, and a display name that is the same as the user name still shows it (#318)
* **Added** - An 18th check of the security check, "User names found from author IDs" (Admin access control, low): it requests the `?author=` link of an administrator on the site's own address and fails when the answer redirects to an address that contains that administrator's user name. The free security check by wc.artws.info reports it as well (#318)
* **Changed** - Tested up to WordPress 7.1 and WooCommerce 11.3.0
* **Fixed** - On a multisite where WooCommerce is network-activated and Japanized for WooCommerce is activated per site, the Checkout block now shows this plugin's payment methods (Postal transfer, bank payment in Japan, Pay At Store and Cash on Delivery for Subscriptions) and the delivery date and time and yomigana fields. WooCommerce was loaded first there, and the plugin missed the moment to register them, so they were missing without any error; the classic checkout was not affected (#320)
* **Fixed** - Deleting Japanized for WooCommerce together with the standalone Paidy for WooCommerce plugin in one go (a bulk delete without JavaScript, or `wp plugin uninstall` with both) stopped with a fatal error ("Cannot redeclare wc_paidy_delete_plugin()"), and the clean-up of the plugin deleted second did not run, including this plugin's request to delete the free security check data on wc.artws.info (#321)
* **Fixed** - The consent to the free security check now counts only on the site address it was given on. A staging site made from a copy of the production database took over the production site's consent, so "Run the check again" sent the staging site's information without asking; the copy now shows "Get the free check" and asks for consent, and the choice for the revenue and order bands is not carried over. This also holds when a search-replace tool changed the URLs in the copy, for copies made after the production site is updated to this version. A consent given before this update keeps counting on the address its check was registered for; a site whose check never reached wc.artws.info agrees again (#319)
* **Fixed** - On a site that holds no registration of the free security check for its current address, such as a staging site, "Delete check data" said it would delete the data on wc.artws.info although it sends nothing there; the confirmation and the notice now say that only the data kept on the site is deleted (#319)

= 3.0.2 - 2026-11-05 =
* **Added** - Two hooks for the scheduled updates of Japanized for WooCommerce Pro and similar plugins: the filter `jp4wc_security_check_updates_automatically` lets a plugin that updates other plugins on its own schedule have them counted as updated automatically by the security check, and the action `jp4wc_security_findings_updated` fires with the results each time the security check saves them (#300)
* **Changed** - The free security check by wc.artws.info asks for consent again under its revised terms of use and privacy policy (revised on 2026-10-29, in force from 2026-11-05): staff of 職人工房 合同会社 may look at the information sent and the reports of each registration to answer inquiries, investigate problems, confirm deletion requests and review the priority of measures for the size of the store, and they are never used for sales or advertising. Stores that agreed to the earlier text see a notice on the Security tab and agree again from "Get the free check"; they keep their registration, and the revenue and order bands are sent again only when the box is ticked again. A Security tab opened before the update asks for a reload instead of recording a consent to a text it did not show (#311)
* **Fixed** - Bundled Japanese translation: 19 strings had no translation (among them the settings of Cash on Delivery for Subscriptions and some Paidy error messages), and six strings of the COD fee settings on the settings screen showed in English on every Japanese site, because WordPress uses the bundled translation of the settings screen instead of the language pack's and it lacked them. Translation files that no page loads are no longer shipped (#308)
* **Fixed** - The security check no longer reports two items as passed while they are still open. The user list of the REST API is also checked at `?rest_route=/wp/v2/users`, which WordPress answers whatever the permalinks, so a site that blocks only `/wp-json/wp/v2/users` now fails the check, and the item is shown as unconfirmed when only one of the two addresses can be checked; an `X-WP-Total` header sent twice no longer causes a PHP warning. The check for backups and database dumps in public directories also finds UpdraftPlus database backups (`-db.gz`), `.sql` and `.tar` files compressed with bzip2, xz or zstd, `.tbz2`, `.txz` and All-in-One WP Migration's `.wpress`, while public files such as `sitemap.xml.gz` are still left alone (#315)
* **Fixed** - The free security check could send the revenue and order bands when the information shown before sending said they were not sent: when the checks above finished again while a check without the bands was running, the box for the bands could turn itself on while the list of the information sent still said "Not sent", and "Run the check again" then sent the bands. The box now always matches the information shown (#317)
* **Fixed** - The Security tab no longer says the vulnerability data has not been downloaded yet while downloading it fails. It shows when the last download failed and why (this server could not connect to wc.artws.info, wc.artws.info returned an error, the data was damaged, the PHP zlib extension is missing, or the data could not be saved in the uploads directory), and whether the vulnerability data downloaded earlier is still used meanwhile. A server without the zlib extension no longer downloads the vulnerability data every day only to fail, and the notice shown when no vulnerability data could be downloaded for three days names the "Security check" setting on the Security tab (#316)
* **Security** - The login attempt limiter counts an IPv6 address together with the rest of its /64 network, so a client cannot get past the per-address limit by taking a new address for every attempt; an IPv4 address, including one that reaches the site as an IPv4-mapped IPv6 address, is still counted on its own. The new filter `jp4wc_login_limit_ipv6_prefix` changes the network length (32 to 128). Failures already counted for IPv6 addresses start over with this update (#314)

= 3.0.1 - 2026-10-31 =
* **Added** - The report of the free security check starts with a comparison with the checks on the Security tab: what only the free check found, what only the checks on the tab found and which checks on the tab could not be confirmed, or that the result is the same. The comparison is not included when the report is saved as a PDF (#305)
* **Changed** - The free security check opens from a "Get the free check" button: the information to be sent and the consent appear only when it is clicked, and nothing is sent until a store manager agrees and clicks "Agree and run the check". Once the site has agreed, the box for the revenue and order bands stays next to "Run the check again", and the information sent opens from a link (#305)

= 3.0.0 - 2026-10-30 =
* **Added** - A security check for the site, on a new Security tab (WooCommerce → JP4WC Settings → Security). Once a day it downloads a list of known vulnerabilities from wc.artws.info (data from Wordfence Intelligence) and checks the installed plugins, themes and WordPress against it; only the versions of this plugin, WordPress, WooCommerce and PHP are sent, in the User-Agent header. Users who can manage WooCommerce see an admin notice when an installed version is affected, and dismissing it hides it until the findings change. The check is on by default, including on sites updated from an earlier version; turning it off on the Security tab stops the downloads and deletes the downloaded data and the results (#257)
* **Added** - The security check also runs the other 16 of its 17 checks on the site's own setup, such as HTTPS on the checkout and My account pages, two-factor authentication, a user named "admin", file editing in the admin, and backups, database dumps or logs left in public directories, and scores each of the four requirements of Japan's Credit Card Security Guidelines (クレジットカード・セキュリティガイドライン) out of 100; the checks that request the site's own pages send those requests only to the site's own address, and a check that cannot tell is shown as unconfirmed instead of being counted as a failure (#258)
* **Added** - The Security tab shows the total score (the lowest of the four requirements) and a card for each requirement, the items that need action with the fixed version and how to fix each one, a list of all checks, and "Re-check now", which runs the check again in the background (WP-Cron) and shows the results when it finishes; it shows what needs attention and does not guarantee compliance with the guidelines (#259)
* **Added** - The Security tab links to the terms of use of wc.artws.info, which apply to the vulnerability data (#286)
* **Added** - A login attempt limiter on the Security tab (off by default): failed logins are counted per IP address and per user name on the WordPress login page, the WooCommerce My account and checkout login forms and XML-RPC, and once the limit is reached further attempts for that address or name are refused for a while, even with the right password (default 10 per address, 5 per name, 15 minutes; all adjustable). It stays out of the way when a known security plugin, Jetpack's brute force protection (with Jetpack connected) or the server already protects the login page, and `define( 'JP4WC_LOGIN_LIMIT_DISABLE', true )` in wp-config.php turns it off from outside (#289)
* **Added** - Two hardening options on the Security tab (off by default) for the items the security check finds open: hide the user list of the REST API (`/wp-json/wp/v2/users`) from visitors who are not logged in, and forbid file editing in the admin screens (`DISALLOW_FILE_EDIT`, unless wp-config.php already defines it) (#291)
* **Added** - XML-RPC on the Security tab: a record of the XML-RPC calls of the last 30 days, kept on the site whatever the setting (which methods were called, how often, by which client and whether their logins worked), and an option (off by default) that refuses every XML-RPC method except the ones you allow, so that no password can be tried and no pingback sent through XML-RPC. Requests handled by Jetpack's connection are left alone, so Jetpack keeps working (#293)
* **Added** - A free security check by wc.artws.info on the Security tab, optional: nothing is sent until a store manager agrees to the terms of use and the privacy policy and clicks the button. It sends the site address, the versions of WordPress, WooCommerce, PHP and this plugin, the language, the installed plugins and themes, and the results of the checks on the tab (and, only when a separate box is ticked, which is offered only to stores in Japanese yen, the revenue and order bands of the last 12 months, never the amounts), and shows the report that comes back: the installed software checked against the latest vulnerability data, a score for each requirement and what to do first. The consent screen shows every value before it is sent; "Delete check data" deletes the data on wc.artws.info and on the site, and deleting the plugin sends the same request (#260)

= Earlier versions =

[View complete changelog](https://wc.artws.info/doc/detail-woocommerce-for-japan/wc4jp-change-log/)

== Upgrade Notice ==

= 3.3.0 =
3.3.0 removes the promotional notice on every admin page and no longer fetches its content from wc.artws.info. The settings screen shows one recommendation chosen from data on the site instead, which you can turn off on the General tab.

= 3.0.2 =
3.0.2 follows the revised terms of use and privacy policy of the free security check, in force from 2026-11-05. If you used the free check, read them and agree again on the Security tab to run it again. The daily vulnerability check keeps running as before.

= 3.0.0 =
3.0.0 adds a security check on a new Security tab, on by default: once a day it downloads a list of known vulnerabilities from wc.artws.info, sending only the versions of this plugin, WordPress, WooCommerce and PHP. You can turn it off on that tab. Make a full site backup before updating.

= 2.9 =
2.9 is a minor update, but delete PayPal Payment Gateway. Make a full site backup, update your theme and extensions.
There is no change in the database saved by this plugin.

= 2.8 =
2.8 is a minor update, but change the setting page to block. Make a full site backup, update your theme and extensions.
There is no change in the database saved by this plugin.

= 2.1 =
2.1 is a minor update, but add Paidy payment method. Make a full site backup, update your theme and extensions.
There is no change in the database saved by this plugin.

= 2.0 =
2.0 is a major update. Make a full site backup, update your theme and extensions.
There is no change in the database saved by this plugin.
