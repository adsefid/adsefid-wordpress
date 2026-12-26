=== Adsefid: SMS & Messenger ===
Contributors: adsefid
Tags: sms, woocommerce, otp, login, persian
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send login codes, WooCommerce order updates and form alerts by SMS or through messengers. Track delivery in WordPress.

== Description ==

Connect WordPress to your [Adsefid](https://adsefid.com) account to send messages and read replies.

* Notify customers and store admins when an order changes status, or send a message from the WooCommerce order screen.
* Let users verify their mobile number in their profile and sign in with a code. You can also require a code after the password.
* Send alerts when someone submits a Contact Form 7, Gravity Forms or Elementor Pro form.
* Send the same message to multiple recipients and read replies in the inbox.
* Write your own messages or use approved templates. If delivery through a messenger fails, you can retry by SMS.
* Check the message log for individual deliveries. The dashboard shows how many messages you sent, how many arrived, why others failed, how much you spent and how much credit remains.

Recipient numbers must be Iranian mobile numbers. Both 09 and +989 formats are supported.

The interface supports English and Persian, including right-to-left layouts and Jalali dates.

= External service =

You need an Adsefid account and API key. The plugin sends nothing to Adsefid until you enter your key.

To deliver messages, the plugin sends message text, recipient mobile numbers and template parameters to https://api.adsefid.com by default. If you configure a different API address, that endpoint receives the API key and message data. Use only a trusted endpoint. It retrieves delivery reports, incoming messages, your account balance and your sending lines, profiles and templates. If you enable webhooks, Adsefid sends delivery updates directly to your site.

* Service: [adsefid.com](https://adsefid.com)
* [Terms of service](https://adsefid.com/terms)
* [Privacy policy](https://adsefid.com/privacy)

= Local data =

WordPress stores the API key in plugin settings, mobile verification details in user metadata, and outgoing messages and replies in local tables. Daily cleanup removes message records older than the retention period (90 days by default) and expired login codes. Uninstall keeps data by default. Enable deletion in settings before uninstalling to remove plugin data.

= Source code =

The readable source for the compiled files in `build/` lives in `assets/src` in the [public repository](https://github.com/adsefid/adsefid-wordpress). To rebuild locally, run `npm ci && npm run build`.

== Installation ==

1. Install Adsefid from the plugin directory or upload adsefid.zip, then activate it.
2. Open Adsefid → Settings and enter your API key.
3. Choose a default sender and turn on the modules you need.

== Screenshots ==

1. Track daily message volume, delivery rates, failed deliveries and remaining credit on the dashboard.
2. Compose a message for multiple recipients and choose a sending line.
3. Notify WooCommerce customers when an order starts processing. Insert the customer’s first name and order number.
4. Enable mobile login and map the verification code to an approved message template.

== Frequently Asked Questions ==

= Does it work without WooCommerce? =

Yes. You only need WooCommerce for order messages.

= Why use templates for login codes? =

Mobile operators often block codes sent as free text. For more reliable delivery, choose a template with a `code` parameter and set it to `{code}`.

= Can I test without sending real messages? =

Yes. Set `ADSEFID_FAKE_GATEWAY` to `true` in your development environment. The plugin simulates delivery without contacting Adsefid.

== Changelog ==

= 0.1.0 =
* First release.
