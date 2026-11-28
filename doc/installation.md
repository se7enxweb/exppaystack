# Installation

## Requirements

| Need | Why |
|---|---|
| Exponential 6.x (an Exponential kernel with the shop module and the `ezpaymentgateway` workflow event) | exppaystack is a kernel payment gateway; it uses `eZRedirectGateway`, `eZPaymentCallbackChecker`, `eZPaymentObject` and `eZOrder` |
| PHP 7.4, 8.0, 8.1, 8.2, 8.3, 8.4 or 8.5 | the code uses nothing newer than PHP 7.4 (`??`, `random_bytes`, `hash_equals`) |
| PHP `curl` | the verify call to `https://api.paystack.co` |
| PHP `json` | Paystack's answers and webhook bodies |
| Outgoing HTTPS from the web server to `api.paystack.co` (port 443) | each confirmation asks Paystack |
| Incoming HTTPS from Paystack to your shop | the webhook (recommended, not strictly required: the callback alone also completes orders) |
| A Paystack account | test keys work at once; live keys after Paystack activates your business |
| The shop's order statuses | the default "payment made" status is ID 5 (*Paid*), which Exponential 6.x installs; see [configuration.md](configuration.md) for older databases |

The buyer's browser loads `https://js.paystack.co/v1/inline.js` and opens Paystack's checkout frame, so a
Content-Security-Policy on your site must allow both (see [callback-and-webhook.md](callback-and-webhook.md)).

## Install with Composer

From the installation root:

```bash
composer require se7enxweb/exppaystack
```

The package has the type `ezpublish-legacy-extension` and the extension name `exppaystack`, so the legacy installer
puts it in `extension/exppaystack`. To stay on a release line:

```bash
composer require "se7enxweb/exppaystack:~0.0.0.1"    # >=0.0.0.1 <0.0.1.0
```

## Install by hand

```bash
cd /path/to/installation
git clone https://github.com/se7enxweb/exppaystack.git extension/exppaystack
# or: download a release archive and unpack it so that extension/exppaystack/ezinfo.php exists
```

The folder **must** be named `exppaystack`. The kernel finds the gateway by the file name
`extension/<folder>/classes/<folder>gateway.php`; in a folder with another name the gateway never shows up in the
workflow event.

## Activate

In `settings/override/site.ini.append.php`:

```ini
[ExtensionSettings]
ActiveExtensions[]=exppaystack
```

Use `ActiveExtensions[]`, not only `ActiveAccessExtensions[]` in one siteaccess: the administration needs the
extension active to offer the gateway in the workflow event, and the shop siteaccess needs it for the payment
views. If you do activate it per siteaccess, activate it in the admin siteaccess **and** in every shop siteaccess.

Then:

```bash
php bin/php/ezpgenerateautoloads.php -e        # finds expPaystackGateway and expPaystackPayment
php bin/php/ezcache.php --clear-all            # INI, template override and design caches
```

and reload PHP-FPM (or restart your application server) if it caches classes or INI files.

## What activation changes

The extension's own `settings/` files are read as soon as it is active:

| File | Effect |
|---|---|
| `module.ini.append.php` | `ExtensionRepositories[]=exppaystack`, `ModuleList[]=paystack`: the `paystack` module exists |
| `design.ini.append.php` | `DesignExtensions[]=exppaystack`: its `design/standard` templates and JavaScript are found |
| `site.ini.append.php` | `PolicyOmitList[]=paystack/pay`, `paystack/callback`, `paystack/webhook`: the three views need no role policy, so anonymous buyers and Paystack's server reach them. Each view checks what it must itself (see [security.md](security.md)) |
| `paystack.ini` | the settings and their defaults |

## Check that it is loaded

1. *Setup > Extensions* lists `exppaystack` as active; *Setup > System information* (or the about page) shows
   "Exponential Paystack payment gateway" with its version.
2. Open `https://www.example.com/paystack/callback` in a browser. You should see **"Payment not confirmed"** (there
   is no reference). A "module not found" or a 404 page means the module is not registered: check activation and
   clear the INI cache.
3. `curl -i -X POST https://www.example.com/paystack/webhook` answers `400` with the body `refused` (no signature).
   That is correct; it proves the view is reachable.
4. *Setup > Workflows > New workflow > Event / Payment Gateway* offers **Paystack (cards, M-Pesa)**. If it does
   not, the extension is not active in the admin siteaccess, or the folder is not named `exppaystack`.

Next: [configuration.md](configuration.md).

## Removing it

Remove the workflow event (or the trigger) first, so no checkout is sent to a gateway that is gone. Orders that are
waiting for a Paystack payment at that moment stay temporary; see [order-lifecycle.md](order-lifecycle.md). Then
remove `ActiveExtensions[]=exppaystack`, `composer remove se7enxweb/exppaystack` (or delete the folder), regenerate
the autoloads and clear the caches. Keep the secret key file only as long as you need it, then delete it.
