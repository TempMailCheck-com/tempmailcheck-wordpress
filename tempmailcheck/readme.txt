=== TempMailCheck ===
Contributors: ganofins
Tags: disposable email, temporary email, spam registration, woocommerce, email validation
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Block disposable, temporary and undeliverable email addresses on registration, WooCommerce checkout, comments, Contact Form 7 and WPForms.

== Description ==

Fake signups often come from throwaway inboxes on temp-mail sites. TempMailCheck checks each address with the [TempMailCheck API](https://tempmailcheck.com) when a form is submitted, and refuses disposable, undeliverable and invalid ones with a clear message, before the account, order, comment or message is created.

= Where it checks =

* WordPress registration form (wp-login.php), and new user signups on multisite
* WooCommerce account registration: the My Account form, and accounts created at checkout
* WooCommerce checkout, both the classic checkout and the Checkout block, including guest orders
* Comment form and WooCommerce product reviews, for visitors who are not logged in
* Contact Form 7 email fields
* WPForms Email fields

Integrations whose plugin is not active are shown greyed out on the settings page.

= What it blocks =

You choose:

* Disposable addresses (on by default)
* Undeliverable addresses, whose domain has no mail server (on by default)
* Invalid addresses (on by default)
* Privacy relays such as Apple Hide My Email, Firefox Relay and DuckDuckGo (off by default: they reach a real person's inbox)
* On TempMailCheck Pro and Premium plans: random-looking addresses such as xkqzvbtrw@..., and every other risky address (likely typos, domains under 30 days old, role accounts like info@) (off by default)

= Built not to get in the way =

* **Fails open.** If TempMailCheck does not answer within 3 seconds, cannot be reached, rejects the key, or your plan's limit is reached, the address is accepted. A problem on our side never blocks a real visitor.
* **Cached.** Each answer is kept for 10 minutes, so a form submitted twice uses one check.
* **Admins are never checked**, so you can always create and edit users.
* **Allowlist.** Domains you list, and their subdomains, are always accepted without calling the API.
* **Your message.** Write your own error text. A `{reason}` placeholder inserts the explanation from the API, for example "mailinator.com is a disposable (temporary) email provider."
* **Counters.** The settings page shows how many addresses were refused, how many were let through because the API could not answer, and the last API problem, so you notice a wrong key or a used-up plan.
* **Light.** Nothing is loaded on the front end of your site, and there is no tracking.

= What you need =

A TempMailCheck API key. The free plan includes 100 checks a day and 1,000 a month; paid plans start at $3 a month. See [pricing](https://tempmailcheck.com/pricing).

= Developers =

* `tempmailcheck_should_block` (bool $block, array $result, string $email, string $context): change the decision.
* `tempmailcheck_block_message` (string $message, array $result): change the message (plain text).
* `tempmailcheck_skip_current_user` (bool $skip): skip the check for other users too.

Source code: [github.com/TempMailCheck-com/tempmailcheck-wordpress](https://github.com/TempMailCheck-com/tempmailcheck-wordpress)

== External services ==

This plugin relies on the TempMailCheck API, a third-party service run by TempMailCheck (https://tempmailcheck.com), to find out whether an email address is disposable, undeliverable or invalid. It needs a TempMailCheck API key, and sends nothing until you add one.

What is sent, and when:

* When someone submits a form you enabled under Settings > TempMailCheck, the email address they entered is sent to `https://api.tempmailcheck.com/v1/check` with your API key. Nothing else from the form (name, password, message, order details) is sent. Addresses at allowlisted domains, and forms submitted by administrators, are not sent.
* When you click "Test connection", your API key is sent to `https://api.tempmailcheck.com/v1/account` to read your plan and remaining checks.

Requests go from your web server, not from the visitor's browser. TempMailCheck keeps a log of the addresses you check for 90 days, which you can see in your TempMailCheck dashboard. Consider mentioning the check in your site's privacy policy; the plugin adds suggested text under Settings > Privacy.

* Terms of service: https://tempmailcheck.com/terms
* Privacy policy: https://tempmailcheck.com/privacy

== Installation ==

1. In your WordPress admin, go to Plugins > Add New, search for "TempMailCheck", then install and activate it. Or upload the `tempmailcheck` folder to `/wp-content/plugins/` and activate it on the Plugins screen.
2. Get a free API key: sign in at [tempmailcheck.com](https://tempmailcheck.com/dashboard/login) with your email address. The key is on your dashboard.
3. Go to Settings > TempMailCheck, paste the key and click "Test connection".
4. Choose what to block and which forms to check, then click "Save Changes".

To keep the key out of the database, add it to `wp-config.php` instead, above the line "That's all, stop editing!":

`define( 'TEMPMAILCHECK_API_KEY', 'your_api_key' );`

== Frequently Asked Questions ==

= What data is sent to TempMailCheck? =

Only the email address typed into a form you enabled, plus your API key. No names, passwords, messages or order details. Addresses at allowlisted domains and submissions by administrators are not sent at all. TempMailCheck keeps a log of checked addresses for 90 days, visible in your dashboard. Full details are in the External services section, the [privacy policy](https://tempmailcheck.com/privacy) and the [terms of service](https://tempmailcheck.com/terms).

= Will an outage or an exhausted quota block my visitors? =

No. On a timeout (3 seconds), network error, rejected key (HTTP 401), reached limit (402), rate limit (429) or server error (5xx), the address is accepted. The settings page counts these and shows the last error.

= Does it work with the WooCommerce Checkout block? =

Yes, on WooCommerce 9.9 or later. The Checkout block places orders through the Store API, which does not run the classic `woocommerce_after_checkout_validation` hook, so the plugin uses `woocommerce_checkout_validate_order_before_payment` there. On older WooCommerce versions, only the classic checkout is checked.

= Should I check the checkout? =

It is off by default. A disposable address on a paid order still pays you; at checkout the risk is mostly coupon and free-trial abuse. Many stores only check at registration, which also covers accounts created during checkout.

= Why are privacy relays allowed by default? =

Services like Apple Hide My Email forward to a real, long-lived inbox. People use them to avoid spam, not to make throwaway accounts. Turn on "Privacy relays" if you need the real address.

= Do the Pro options do anything on the Free plan? =

No. On the Free plan the API only flags privacy relays as risky; random-looking addresses, typos, new domains and role accounts are Pro and Premium checks.

= Can I translate the error message? =

The plugin's own text can be translated on translate.wordpress.org. The `{reason}` text comes from the API in English. On a site in another language, write your own message without `{reason}`.

= Does it slow down my forms? =

Only by one HTTPS request when a new address is submitted, usually a few tens of milliseconds. The request gives up after 3 seconds, and answers are cached for 10 minutes.

= Does the plugin store email addresses? =

No. A cached answer is stored for 10 minutes under a hash of the address, and the counters hold numbers only.

= What happens when I delete the plugin? =

Its settings, counters and cached answers are removed from the database. If you use a persistent object cache (Redis, Memcached), cached answers there expire within 10 minutes.

== Screenshots ==

1. Settings > TempMailCheck: the API key with its connection test, what to block, where to check, and the blocked-signups counter.
2. A disposable address refused on the WordPress registration form, with the reason from the API.
3. The WooCommerce Checkout block refusing a disposable billing email.

== Changelog ==

= 1.0.0 =
* First release: checks on WordPress registration, WooCommerce registration and checkout (classic and Checkout block), comments, Contact Form 7 and WPForms.

== Upgrade Notice ==

= 1.0.0 =
First release.
