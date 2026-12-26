![Adsefid SMS and Messenger](.wordpress-org/banner-1544x500.png)

# Adsefid for WordPress

[![CI](https://github.com/adsefid/adsefid-wordpress/actions/workflows/ci.yml/badge.svg)](https://github.com/adsefid/adsefid-wordpress/actions/workflows/ci.yml) · [Contributing](CONTRIBUTING.md) · [Security](.github/SECURITY.md) · [Changelog](CHANGELOG.md)

Connect WordPress to [Adsefid](https://adsefid.com) to send messages by SMS or through messengers.

| Module | What you can do |
|---|---|
| **Core** | Connect your account, choose senders, send individual or bulk messages, browse templates and read replies. Track delivery by webhook or polling and review results in the dashboard and message log. |
| **WooCommerce** | Notify customers and store admins when an order changes status, or send a message from the order screen. Supports HPOS and block checkout. |
| **Login & OTP** | Let users verify their mobile number and sign in with a code. For two-factor authentication, use the built-in option or the Two Factor plugin. |
| **Forms** | Send alerts for Contact Form 7, Gravity Forms and Elementor Pro submissions. |

Write your own messages or choose an approved template. If delivery through a messenger fails, you can retry by SMS. The interface supports English and Persian, including right-to-left layouts and Jalali dates.

Requires WordPress 6.9+ and PHP 8.2+.

## Install and configure

Use the **adsefid.zip** release asset. GitHub's automatic source archives require a local build. Upload the plugin under **Plugins → Add New → Upload Plugin**, activate it and open **Adsefid → Settings**. Enter an [Adsefid](https://adsefid.com) API key, choose a sender and enable the modules you need. Recipients need Iranian mobile numbers, such as `0912XXXXXXX` or `+98912XXXXXXX`.

Before enabling notifications, review the [service and data disclosures](readme.txt), [terms](https://adsefid.com/terms/) and [privacy policy](https://adsefid.com/privacy/). Test with a number you control. Live sends can use account credit.

## Local development

You need Docker (Colima works), Node 24 and Composer 2.

```bash
composer install        # PHP deps; also builds the prefixed SDK in vendor-prefixed/
npm ci
npm run build           # or: npm start (watch)
npm run env:start       # WordPress + WooCommerce + Contact Form 7 + Two Factor on http://localhost:8888
```

**Use a disposable local site.** The smoke suite clears message and OTP tables, changes plugin settings and updates the administrator’s mobile number.

Log in at `/wp-admin` with `admin` / `password`.

Each start installs [Parsi Date](https://wordpress.org/plugins/wp-parsidate/) if missing, activates Persian (`fa_IR`, RTL), and requests available plugin and theme translations. The development site uses Jalali dates, Tehran time (24-hour), and a Saturday week start. WooCommerce uses Iran, whole rials (IRR), kilograms, and centimeters. Startup reapplies these settings and discourages search indexing without resetting the database. PHP errors are logged to `wp-content/debug.log` and hidden from pages.

The development site uses `ADSEFID_FAKE_GATEWAY` to simulate delivery without an API key. Each send succeeds locally, and the next status check marks the message as delivered. To send real messages, remove the constant from `.wp-env.json`, restart the site and enter your API key.

The plugin uses the SDK’s default API address unless you change it in Settings → General. To override that setting for an entire environment, add this line to `wp-config.php` with your service address.

```php
define( 'ADSEFID_API_BASE_URL', 'https://staging.example.com' ); // wp-config.php
```

| Command | Purpose |
|---|---|
| `composer lint` | PHPCS (WordPress standards), PHPStan and Mago |
| `composer test` | PHPUnit unit tests |
| `npm run lint` / `npm run format` / `npm run typecheck` | Biome check, Biome autofix, TypeScript |
| `npm run env:stop` / `env:reset` / `env:destroy` | Stop the dev site, wipe its databases, or delete its containers, volumes and images |
| `npm run smoke` | End-to-end check against the running dev site (fake gateway) |
| `npm run plugin-zip` | Build `dist/adsefid.zip` for release |

## Architecture

```
src/Core/Gateway     Gateway interface; SdkGateway (real) and FakeGateway (dev); PSR-18 client over wp_remote_request
src/Core/Messaging   Message, MessageConfig, Dispatcher (the one way to send), repository, placeholders
src/Core/Delivery    Webhook endpoint, poller, delivery tracker, inbox
src/Core/Rest        REST API used by the admin app
src/Modules          WooCommerce, Otp, Forms: each implements Module and only talks to Dispatcher
assets/src           Admin app: TypeScript, React, @wordpress/components, DataViews
```

The [Adsefid PHP SDK](https://github.com/adsefid/sdk-php) is bundled and namespaced with Strauss (`Adsefid\WP\Vendor\…`), so it cannot clash with other plugins.

## WordPress.org listing

The `.wordpress-org/` directory holds the SVG and PNG icons, standard and high-resolution banners, and English and Persian screenshots. Keep screenshot numbers aligned with the captions in `readme.txt`. Use sample data and mask recipient numbers when refreshing screenshots.

The release workflow publishes these files to the top-level SVN `assets/` directory separately from the installable ZIP. See the [WordPress.org asset guide](https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/) for naming and dimensions.

## Release checklist

1. Confirm the GitHub project is public at the URL in `readme.txt`, enable private vulnerability reporting and verify the external links and WordPress.org contributor account.
2. Match the plugin header, `ADSEFID_VERSION`, stable tag, npm package and lockfile versions. Update both changelogs. Run the [contributor checks](CONTRIBUTING.md).
3. Run `npm run plugin-zip` with Bash, rsync and zip installed. Install `dist/adsefid.zip` on clean sites with the minimum and latest supported WordPress versions. Check activation without WooCommerce, the admin UI in English and Persian, and delivery using the fake gateway. Run [Plugin Check](https://wordpress.org/plugins/plugin-check/) and the [readme validator](https://wordpress.org/plugins/developers/readme-validator/).
4. Pushing a matching tag such as `v0.1.0` publishes a GitHub release. For the first WordPress.org submission, [upload the reviewed ZIP](https://wordpress.org/plugins/developers/add/). After approval, confirm the assigned slug is `adsefid`, set repository secrets `SVN_USERNAME` and `SVN_PASSWORD`, and set the Actions variable `WORDPRESS_ORG_DEPLOY` to `true` for tag deployments. If the tag already exists, publish that initial version through SVN separately.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Licensed under GPL-2.0-or-later.
