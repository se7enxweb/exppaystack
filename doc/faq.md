# FAQ

**Is this a shop?**
No. It is a payment gateway for the kernel shop. Basket, account form, order confirmation, order e-mails,
receipts, order administration and statuses are the kernel's; exppaystack adds the payment step.

**Which Exponential versions does it work with?**
Exponential 6.x. It uses only long-standing kernel shop classes (`eZRedirectGateway`, `eZPaymentCallbackChecker`,
`eZPaymentObject`, `eZOrder`); the receipt redirect uses `eZOrder::linkURL()` when the kernel has it and falls back
to `shop/orderview/<id>` otherwise.

**Which PHP versions?**
7.4 to 8.5.

**Do I need the webhook?**
Strongly recommended. Without it, an order is completed only when the buyer's browser comes back to the callback.
If the buyer closes the tab right after paying, or their connection drops, the money is at Paystack but the order
waits until you confirm it by hand. With the webhook, Paystack tells your server directly.

**Can a buyer fake a payment?**
No. Neither the browser nor the webhook body is trusted for the result: the server asks Paystack's API with your
secret key and compares status, order, amount, currency and reference. See [security.md](security.md).

**Where does the secret key go?**
In a file (default `var/secrets/paystack-secret`, mode 0600), never in an INI file or git. See
[configuration.md](configuration.md).

**How do I switch from test to live?**
Replace both keys: `PublicKey` in the INI override and the content of the secret file. Set the live webhook URL in
Paystack's dashboard. Nothing else changes.

**Does it support M-Pesa?**
Yes, through Paystack's `mobile_money` channel, for KES payments on an account with M-Pesa enabled. See
[currencies-and-channels.md](currencies-and-channels.md).

**Can I charge in USD and KES in the same shop?**
Yes, if both are enabled on your Paystack account. Each order is charged in its own currency (the basket's,
for example from multi-currency prices).

**Does it convert currencies?**
No. The order's currency and total are charged exactly; conversion would make the verification fail.

**What does the buyer see on the bank statement?**
Whatever Paystack and your account settings define; exppaystack does not send a statement descriptor.

**Can buyers without an account pay?**
Yes. Set `shop.ini [OrderViewSettings] OrderLinkView=orderreceipt` so they land on a receipt they may open.

**What happens if the buyer closes the popup?**
Nothing is charged; a message invites them to press *Pay now* again. The order keeps waiting.

**What if Paystack charged but my site shows "Payment not confirmed"?**
Usually the webhook completes the order seconds later. If not, find the reference in Paystack's dashboard and open
`/paystack/callback?reference=<reference>`. See [order-lifecycle.md](order-lifecycle.md).

**Can it refund?**
No; refund in Paystack's dashboard, then set an order status of your choice. See
[order-lifecycle.md](order-lifecycle.md).

**Does it handle subscriptions, split payments or saved cards?**
No. One payment per order, through the inline checkout.

**Does it work with Paystack's hosted payment page instead of the popup?**
The callback understands Paystack's `trxref`/`reference` return parameters, so a custom template that sends the
buyer to a hosted page (initialized with the same reference, amount, currency and `metadata.order_id`) would be
confirmed the same way. The shipped template uses the popup.

**Can I use two Paystack accounts?**
Yes, per siteaccess. Each account's webhook must point at a host of its own siteaccess. See
[security.md](security.md).

**Does it work in a cluster?**
Yes. Put the secret key file on every node. See [security.md](security.md).

**My firewall blocks the webhook.**
Allow `POST /paystack/webhook` from outside, without browser checks. Rules for request-shield are in
[callback-and-webhook.md](callback-and-webhook.md).

**Where are the logs?**
`var/log/expPaystack.log`. See [troubleshooting.md](troubleshooting.md).

**Can I rename the module URLs (`/paystack/...`)?**
Not without changing the extension; a URL alias or wildcard pointing elsewhere would break the callback. You can
put the whole shop on its own host, though.

**Why does the order status history show "Anonymous" as the one who set *Paid*?**
The webhook confirmed it, and webhooks run as the anonymous user. When the callback is first, the buyer is shown.

**Is the public key a secret?**
No. Paystack designs it to be in the page.

**What does the version number mean?**
Releases count up in the last position (`0.0.0.1`, `0.0.0.2` ... `0.0.0.10`). See [upgrading.md](upgrading.md).
