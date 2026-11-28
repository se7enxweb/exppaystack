# Logging and troubleshooting

## Where to look

| Log | Written by | Path |
|---|---|---|
| `expPaystack.log` (payments) | the gateway and `expPaystackPayment`: confirmations, refusals, API failures, workflow cleanup | `var/log/expPaystack.log`, relative to the installation root, always |
| `expPaystack.log` (payment page refusals) | `paystack/pay` | the debug log folder: `var/log/` or, with `site.ini [FileSettings] UseGlobalLogDir=disabled`, `var/<site>/log/` |
| `eZPaymentGatewayType.log` | the kernel's Payment Gateway event | `var/log/` |
| `error.log`, `warning.log` | PHP and kernel errors | the debug log folder |
| Paystack dashboard | every transaction, its status, reference, metadata and the webhook deliveries with their answers | *Transactions*, *Settings > API Keys & Webhooks* |

The log never contains the secret key, the public key, card data or the buyer's e-mail. It contains references
(which carry order ids) and, for payment page refusals, the user's object id.

## Log lines

| Line | Meaning |
|---|---|
| `confirm: reference R: order N paid` | confirmed, order completed, status set |
| `confirm: reference R: order N was confirmed before` | a reload, the webhook after the callback, or a second payment of the same order (see [order-lifecycle.md](order-lifecycle.md)) |
| `confirm: reference R: order N was confirmed meanwhile` | the callback and the webhook ran at the same time; the other one completed it |
| `confirm failed: reference R: not a reference of this gateway` | the callback or webhook got something that is not `<prefix>-<id>-<12 hex>` (a payment from another system on the same Paystack account, or junk) |
| `confirm failed: reference R: no order waiting` | the order has no payment object (another gateway, removed, or never reached the gateway) and is not complete |
| `confirm refused: reference R: paid=1 order=1 amount=0 currency=1 reference=1` | Paystack's answer did not match; the `0` tells what: `paid` (not `success`), `order` (metadata order id), `amount`, `currency`, `reference` |
| `verifyTransaction failed: no secret key (SecretKeyFile)` | the file is missing, empty or unreadable for this PHP user |
| `verifyTransaction failed: reference R: HTTP 401` | the secret key is wrong (or from the other mode) |
| `verifyTransaction failed: reference R: HTTP 404` | Paystack does not know the reference (not paid yet, made-up, or made with the other mode's keys) |
| `verifyTransaction failed: reference R: HTTP 0` | no answer: DNS, firewall, TLS, timeout (`Timeout`) |
| `paystack/pay/N refused: own=0 awaiting=1 user=U` | someone else's order, or an anonymous buyer whose session lost the basket |
| `paystack/pay/N refused: own=1 awaiting=0 user=U` | the order no longer waits: already paid, or not a Paystack order |
| `cleanup` | the kernel removed the payment object at the end of the workflow (normal) |

## Symptom, cause, fix

| Symptom | Likely cause | Fix |
|---|---|---|
| The gateway is not in the Payment Gateway event's list | extension not active in the admin siteaccess, or folder not named `exppaystack`, or autoloads stale | activate with `ActiveExtensions[]`, rename the folder, `php bin/php/ezpgenerateautoloads.php -e`, clear caches |
| Checkout completes without asking for payment | no trigger on shop / checkout / before, or it points at another workflow | *Setup > Triggers* ([shop-workflow.md](shop-workflow.md)) |
| Checkout shows a list of gateways | the event has several gateways or *Any* ticked | tick only Paystack |
| `paystack/pay/...` shows "Online payment is not set up yet" | `PublicKey` empty in this siteaccess | set it, clear the INI cache |
| `paystack/pay/...` sends the buyer to the basket | not their order, session lost, or the order is already paid / not waiting | see the `refused:` line in the debug log folder's `expPaystack.log` |
| *Pay now* does nothing, or "The payment window could not be loaded" | `inline.js` blocked: CSP, an ad blocker, no internet on the client, `InlineScriptURL` wrong | allow `https://js.paystack.co` and `https://checkout.paystack.com` ([callback-and-webhook.md](callback-and-webhook.md)); check the browser console |
| Popup says the currency is not supported | the order currency is not enabled on the Paystack account | ask Paystack to enable it, or price the shop in a supported currency |
| Popup shows no M-Pesa | currency is not KES, `mobile_money` not in `Channels[]`, or M-Pesa not enabled on the account | see [currencies-and-channels.md](currencies-and-channels.md) |
| Popup: "Invalid key" | public key wrong, or from the other mode | copy it again from the dashboard, same mode as the secret |
| Popup: duplicate transaction reference | the same page was used for a second attempt | reload the page (a new reference each time) |
| Paid, but "Payment not confirmed" | `verifyTransaction failed` in the log: secret missing / wrong mode (401/404) or no connection (HTTP 0) | fix the key or the connection; then confirm by hand ([order-lifecycle.md](order-lifecycle.md)) |
| Paid, "Payment not confirmed", log says `amount=0` | the order total changed after the page was shown, or prices with more than two decimals | look at the order total vs. Paystack's amount; refund and let the buyer pay again |
| Paid, "Payment not confirmed", log says `no order waiting` | the payment object was removed, or the order went through another gateway | check *Webshop > Orders*; confirm or refund by hand |
| After paying the buyer sees "Access denied" | `OrderLinkView=orderview` and the buyer has no account | `OrderLinkView=orderreceipt` in `shop.ini` |
| After paying the buyer lands on `http://` | the proxy does not tell Exponential the request was HTTPS | configure the trusted proxy / `X-Forwarded-Proto` |
| `paystack/...` pages land somewhere else entirely | a URL wildcard like `pay*` catches them | change it to `pay/*` |
| Webhook deliveries fail in Paystack's dashboard with 400 | signature check failed: wrong secret file for this host, the body was changed by a proxy, or the secret is the other mode's | use the same mode's secret on the host the webhook URL points at; do not let a proxy rewrite the body |
| Webhook deliveries fail with 403, 405 or 429 | a firewall (request-shield, ModSecurity, Cloudflare) blocks the POST | allow it ([callback-and-webhook.md](callback-and-webhook.md)) |
| Webhook deliveries fail with 404 | wrong URL (siteaccess missing in a URI-matched setup), or the module is not active in that siteaccess | use the exact URL that answers `400 refused` to a plain `curl -X POST` |
| Webhook 200, order still waiting | the webhook's confirmation refused it: see `expPaystack.log` | as for the callback |
| Order *Paid* but no order e-mail | the kernel's order e-mail settings (`shop.ini`, mail transport) | the e-mail is the kernel's, sent in `send-order-email` |
| Order status stays *Pending* | `PaymentMadeOrderStatusID=0`, or the ID does not exist | set an existing status ID |

## Checking the connection to Paystack from the server

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://api.paystack.co/
# any HTTP code means DNS, routing and TLS work; 000 means they do not

# with the key, without printing it: 200 for a real reference, 404 for an unknown one, 401 for a wrong key
curl -sS -o /dev/null -w '%{http_code}\n' \
     -H "Authorization: Bearer $(cat var/secrets/paystack-secret)" \
     https://api.paystack.co/transaction/verify/EXP-1-000000000000
```

Run it as the PHP-FPM user (`sudo -u <user> ...`) to also prove the file permissions.

## Turning on more detail

The kernel's own payment logs (`var/log/eZPaymentGatewayType.log`) show the workflow event's decisions. For a
confirmation run by hand, the CLI snippet in [order-lifecycle.md](order-lifecycle.md) prints the result directly.
