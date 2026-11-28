# exppaystack documentation

These guides describe exppaystack as the code in this repository does it. Where a behavior comes from the
Exponential kernel (the shop, the workflow engine, the order receipt), the guide says so.

## Reading order

1. [installation.md](installation.md): get the extension loaded.
2. [configuration.md](configuration.md): keys, the secret file, every setting.
3. [shop-workflow.md](shop-workflow.md): connect it to the shop's checkout.
4. [testing.md](testing.md): pay a test order end to end.
5. [callback-and-webhook.md](callback-and-webhook.md): make sure Paystack can reach you.
6. Go live: swap the keys (configuration.md, "Test mode and live mode").

Then, as needed: [currencies-and-channels.md](currencies-and-channels.md),
[order-lifecycle.md](order-lifecycle.md), [troubleshooting.md](troubleshooting.md), [security.md](security.md),
[customizing.md](customizing.md), [faq.md](faq.md), [upgrading.md](upgrading.md), [CHANGELOG.md](CHANGELOG.md).

## The moving parts in five minutes

**The gateway.** `classes/exppaystackgateway.php` defines `expPaystackGateway`, a subclass of the kernel's
`eZRedirectGateway`, and registers it under the type `exppaystack` with the name "Paystack (cards, M-Pesa)". The
kernel's *Payment Gateway* workflow event (`ezpaymentgateway`) loads it by itself: for every active extension it
includes `extension/<name>/classes/<name>gateway.php` if that file exists. That is why the folder must be called
`exppaystack`; there is nothing to list in `paymentgateways.ini`.

**The checkout.** When the buyer confirms the order, the kernel runs the `shop/checkout` operation. Its
`pre_checkout` trigger starts your workflow, the workflow runs the Payment Gateway event, and the event hands over
to `expPaystackGateway`. The gateway stores a kernel payment object (`ezpaymentobject`, type string `Paystack`,
not approved) for the order and redirects the buyer to `paystack/pay/<order id>`. The checkout operation is now
parked until someone continues it.

**The payment page.** `paystack/pay/<order id>` shows the total and a *Pay now* button carrying the public key,
the buyer's e-mail, the amount in subunits, the currency, a new reference (`<prefix>-<order id>-<12 hex>`) and the
channels. The button opens Paystack's inline popup (`inline.js`). Only the order's own buyer gets the page, and only
while the order waits for a Paystack payment.

**The confirmation.** When the popup reports success, the browser goes to `paystack/callback?reference=...`.
Independently, Paystack posts a signed `charge.success` event to `paystack/webhook`. Both call
`expPaystackPayment::confirm()`, which asks Paystack's API (`GET /transaction/verify/<reference>`) and accepts the
payment only if Paystack says `success` for this reference, with this order id in the metadata, this amount and this
currency. Then it approves the payment object and continues the parked workflow. The kernel finishes the checkout
(activates the order, sends the order e-mail, runs `post_checkout`) and exppaystack sets the order status
(`Paid`, ID 5, by default).

**The return.** The callback sends the buyer to the order's link: the receipt (`shop/orderreceipt/<token>`) or
the order view, as `shop.ini [OrderViewSettings] OrderLinkView` says. If Paystack does not confirm, the buyer sees
"Payment not confirmed" with *Try again* and *Back to the basket*.

## Glossary

| Term | Meaning here |
|---|---|
| Public key | `pk_test_...` / `pk_live_...`. Identifies your Paystack account in the browser. Not secret. |
| Secret key | `sk_test_...` / `sk_live_...`. Calls Paystack's API and signs webhooks. Secret, kept in a file. |
| Reference | The transaction reference exppaystack makes for each checkout page: `EXP-1234-9f3a0c1b2d4e`. |
| Subunits | The smallest unit of a currency, which Paystack counts in: cents for KES and USD (KES 1,500.00 = `150000`). |
| Payment object | The kernel's `ezpaymentobject` row that ties an order to the waiting workflow process. |
| Callback | The buyer's browser coming back: `paystack/callback`. |
| Webhook | Paystack's server calling yours: `paystack/webhook`. |
