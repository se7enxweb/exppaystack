# Configuration

All settings live in `paystack.ini`. The extension ships the defaults in `extension/exppaystack/settings/paystack.ini`;
never edit that file (an update overwrites it). Override in one of:

| File | Scope |
|---|---|
| `settings/override/paystack.ini.append.php` | the whole installation |
| `settings/siteaccess/<siteaccess>/paystack.ini.append.php` | one siteaccess (several shops, several Paystack accounts) |
| an extension of your own: `extension/<yours>/settings/paystack.ini.append.php` | ships the configuration with your site package |

Normal Exponential INI rules apply: a later file wins per key, and an array (`Channels[]`) is replaced when the
override starts with an empty `Channels[]` line. After a change: `php bin/php/ezcache.php --clear-tag=ini` (or
`--clear-all`) and reload PHP-FPM if it caches INI files.

## Settings reference

### `[PaystackSettings]`

| Key | Default | What it does | Example |
|---|---|---|---|
| `PublicKey` | *(empty)* | Your Paystack **public** key, sent to the browser on the payment page. Empty: the page shows "Online payment is not set up yet. Please contact us to pay this order." and no *Pay now* button. | `PublicKey=pk_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx` |
| `SecretKeyFile` | `var/secrets/paystack-secret` | Path of a file holding **only** the secret key (surrounding white space is trimmed). Relative paths start at the installation root (the folder with `index.php`); absolute paths work too. Unreadable or missing file: every verification fails with `no secret key (SecretKeyFile)` in the log, and every webhook answers 400. | `SecretKeyFile=/etc/exponential/shop/paystack-secret` |
| `ApiBaseURL` | `https://api.paystack.co` | Base of Paystack's API; exppaystack calls `<ApiBaseURL>/transaction/verify/<reference>`. Change it only to point a staging copy at a local mock (see [testing.md](testing.md)). A trailing `/` is ignored. | `ApiBaseURL=http://127.0.0.1:8798` |
| `InlineScriptURL` | `https://js.paystack.co/v1/inline.js` | Paystack's inline checkout script, loaded on the payment page. The bundled JavaScript uses the v1 API (`PaystackPop.setup(...).openIframe()`). | *(leave as is)* |
| `Channels[]` | `card`, `mobile_money` | The payment channels offered in the popup, passed to Paystack as `channels`. Paystack's names: `card`, `bank`, `ussd`, `qr`, `mobile_money` (M-Pesa and other mobile money), `bank_transfer`, `eft`, `apple_pay`. An empty list (`Channels[]` alone) lets Paystack offer every channel your account has. Paystack shows only the channels that your account has *and* that fit the currency. | see [currencies-and-channels.md](currencies-and-channels.md) |
| `ReferencePrefix` | `EXP` | Prefix of each transaction reference, `<prefix>-<order id>-<12 hex digits>`. Every character but `A-Z a-z 0-9` is removed; empty after that means `EXP`. Use it to tell several shops apart in one Paystack account. Changing it is safe at any time: references with the old prefix still confirm. | `ReferencePrefix=SHOP2` |
| `Timeout` | `20` | Seconds to wait for Paystack's verify answer. `0` or empty means 20. | `Timeout=30` |

### `[OrderSettings]`

| Key | Default | What it does | Example |
|---|---|---|---|
| `PaymentMadeOrderStatusID` | `5` | The order status (the **status ID**, the number in *Webshop > Order status*, not the database row id) set once Paystack confirmed the payment. `0` leaves the status as the kernel set it (normally *Pending*). | `PaymentMadeOrderStatusID=2` (Processing) |

Exponential 6.x installs these order statuses: 1 Pending, 2 Processing, 3 Delivered, 4 Awaiting payment, 5 Paid,
6 Payment failed, 7 On hold, 8 Backordered, 9 Packed, 10 Shipped. A database that started on an older kernel may
only have 1 to 3; then create a status named *Paid* in *Webshop > Order status* and put its status ID here, or set
`0`.

## A complete override

```ini
<?php /* #?ini charset="utf-8"?

# settings/override/paystack.ini.append.php
# The public key is published in every checkout page, so it may live here. The secret key may not: it is read from
# SecretKeyFile (mode 0600, owned by the web server user, never in git).
[PaystackSettings]
PublicKey=pk_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
SecretKeyFile=var/secrets/paystack-secret
ReferencePrefix=SHOP
Channels[]
Channels[]=card
Channels[]=mobile_money
Timeout=20

[OrderSettings]
PaymentMadeOrderStatusID=5

*/ ?>
```

## Keys and secrets

Paystack gives every account two pairs of keys (*Settings > API Keys & Webhooks*):

| | Test | Live |
|---|---|---|
| Public key | `pk_test_...` | `pk_live_...` |
| Secret key | `sk_test_...` | `sk_live_...` |

The **public key** identifies your account to the popup. It appears in the HTML of every payment page, so it is
not a secret, and an INI override is the right place.

The **secret key** can read your transactions, issue refunds through the API, and sign webhooks. exppaystack
reads it from the file named by `SecretKeyFile` at the moment it needs it, and never writes it to a log, a template
or an answer. Rules for the file:

```bash
install -d -m 0700 -o www-data var/secrets                         # once; use your web server user
printf '%s' 'sk_live_...' > var/secrets/paystack-secret            # printf, so no newline is needed (one is trimmed anyway)
chown www-data var/secrets/paystack-secret
chmod 0600 var/secrets/paystack-secret
```

- Readable by the PHP process that serves the shop (PHP-FPM pool user), and by the user that runs CLI scripts if
  you confirm payments from the command line.
- Outside git: add `var/secrets/` to `.gitignore`. Exponential's `var/` is usually ignored already.
- Not under a path the web server serves as static files. `var/` is refused by the standard Exponential rewrite
  rules; if your server serves `var/` directly, keep the file outside the document root and use an absolute path.
- Not in shell history: write it with an editor, or `read -rs KEY && printf '%s' "$KEY" > ...`.
- On every node of a cluster (see [security.md](security.md)).

### Rotating the secret key

Paystack lets you generate new keys. The old secret stops working at once, so: generate the new key, write it to
the file immediately (the file is read on every request, no cache clear needed), and check
`var/log/expPaystack.log` for `HTTP 401` lines. A webhook signed with the old key during the switch answers 400 and
Paystack retries it later, by then with the new key.

## Test mode and live mode

There is no "mode" switch in exppaystack. The mode is simply which pair of keys you configure:

| You set | Result |
|---|---|
| `pk_test_` + `sk_test_` | Test mode: the popup says "TEST", test cards and test mobile numbers, no real money, test webhooks |
| `pk_live_` + `sk_live_` | Live mode: real charges |
| a test public key with a live secret key (or the other way around) | Broken: the transaction is made in one mode and verified in the other; Paystack answers 404 to the verify call and every payment ends at "Payment not confirmed". Always change both together. |

A common setup is test keys on staging and live keys on production, with the environment choosing the file:

```ini
# settings/override/paystack.ini.append.php (production)
[PaystackSettings]
PublicKey=pk_live_...
SecretKeyFile=var/secrets/paystack-secret
```

```ini
# settings/siteaccess/shop_staging/paystack.ini.append.php (a staging siteaccess)
[PaystackSettings]
PublicKey=pk_test_...
SecretKeyFile=var/secrets/paystack-secret-test
```

Configure the webhook URL in both halves of Paystack's dashboard: *Test Webhook URL* pointing at staging (or at
production, if you test there), *Live Webhook URL* at production.

## Per siteaccess and several shops

Every setting can differ per siteaccess. Two shops with two Paystack accounts in one installation:

```ini
# settings/siteaccess/shop_ke/paystack.ini.append.php
[PaystackSettings]
PublicKey=pk_live_aaaaaaaa...
SecretKeyFile=var/secrets/paystack-secret-ke
ReferencePrefix=KE
```

```ini
# settings/siteaccess/shop_ng/paystack.ini.append.php
[PaystackSettings]
PublicKey=pk_live_bbbbbbbb...
SecretKeyFile=var/secrets/paystack-secret-ng
ReferencePrefix=NG
```

Each Paystack account's webhook URL must then point at a host (or URI) of **its own** siteaccess, because the
webhook view checks the signature, and asks the API, with the secret key of the siteaccess it runs in. See
[security.md](security.md), "Multisite and several Paystack accounts".

## Settings exppaystack reads from other files

| Setting | Used for |
|---|---|
| `shop.ini [CurrencySettings] PreferredCurrency` | the currency when the order's product collection has none (see [currencies-and-channels.md](currencies-and-channels.md)) |
| `shop.ini [OrderViewSettings] OrderLinkView` | where the callback sends the buyer: `orderreceipt` (the signed receipt, works for buyers without an account) or `orderview` (the default; it checks the viewer's access, so a buyer without an account may be refused) |
| `site.ini [RoleSettings] PolicyOmitList[]` | set by the extension for its three views |
