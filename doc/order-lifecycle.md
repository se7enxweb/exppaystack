# Orders, statuses, failures, refunds

## The life of an order

| Moment | Order | Payment object | Order status | Buyer sees |
|---|---|---|---|---|
| checkout confirmed, workflow ran | temporary (no order number) | stored, type `Paystack`, not approved | (none yet) | `paystack/pay/<id>` |
| popup open, paying | temporary | not approved | | Paystack's popup |
| popup closed without paying | temporary | not approved | | "The payment window was closed. You can pay again with the button." |
| Paystack confirmed (callback or webhook) | activated, order number, order e-mail sent | approved, then removed by the kernel | `PaymentMadeOrderStatusID` (*Paid*) | the order receipt |
| not confirmed | temporary | not approved | | "Payment not confirmed" with *Try again* |

Temporary orders are not listed in *Webshop > Orders*; the order appears there when it is paid. A temporary order
that is never paid stays in the database as the kernel leaves any abandoned checkout; exppaystack never deletes
anything.

## Order status mapping

exppaystack sets exactly one status, once: `[OrderSettings] PaymentMadeOrderStatusID` (default 5, *Paid*) right
after the kernel completed the checkout. It does not set *Awaiting payment* or *Payment failed*: an order that is
not paid is still a temporary checkout, not an order. Everything after *Paid* (*Processing*, *Packed*, *Shipped*,
*Delivered*) is yours to set in *Webshop > Orders*, by hand or by your own workflow.

| Paystack transaction status | What exppaystack does |
|---|---|
| `success` (and amount, currency, order, reference match) | approves, completes the order, sets *Paid* |
| `success` but amount or currency or order do not match | refuses; logs `confirm refused: ... amount=0` (or `currency=0`, `order=0`) |
| `failed`, `abandoned`, `reversed`, `ongoing`, `pending`, `queued` | refuses (`paid=0`); the order keeps waiting |
| reference unknown to Paystack (404) | refuses; logs `verifyTransaction failed: ... HTTP 404` |

To map statuses differently, set the ID you want:

```ini
[OrderSettings]
# go straight to "Processing" when paid
PaymentMadeOrderStatusID=2
```

## Idempotency: what happens twice

Every path can run more than once, and none of them does anything twice:

| Repeat | Result |
|---|---|
| the buyer reloads the callback page | Paystack is asked again; the order is complete, so the buyer is redirected to the receipt. Log: `confirm: reference ...: order N was confirmed before` |
| the webhook arrives after the callback (the normal case) | the same: 200, nothing changes, the same log line |
| the webhook arrives before the callback | the webhook completes the order; the callback then finds it complete and redirects |
| both arrive at the same moment | both ask Paystack; right before approving, the payment object is read again, so the second sees the first's approval and stops (`was confirmed meanwhile`). |
| Paystack retries a webhook | same as above |

## Failures and retries

| Situation | What happens | What the buyer does |
|---|---|---|
| card declined, wrong PIN, insufficient funds | Paystack shows it in the popup; nothing reaches exppaystack | tries again in the popup or another card |
| M-Pesa push not confirmed on the phone | Paystack reports failure in the popup | tries again |
| popup closed | message under the button | presses *Pay now* again; if Paystack then reports a duplicate reference, reloads the page, which makes a new one |
| payment succeeded, but the API call from your server failed (timeout, DNS, firewall) | callback shows "Payment not confirmed"; the webhook usually completes the order a few seconds later | waits, or presses *Try again*: if the order is complete by then, `paystack/pay` sends them to the basket; the order e-mail arrives anyway |
| payment succeeded, webhook not configured and the callback failed | the order keeps waiting although Paystack has the money | you confirm it by hand (below) |
| session expired before paying | `paystack/pay` refuses (not their basket any more) | starts again from the basket |

## Confirming a payment by hand

When Paystack shows a successful transaction whose order is still waiting (look for its reference in Paystack's
dashboard, *Transactions*, column *Reference*; the order id is the number in the middle: `EXP-1234-...` is order
1234):

**From a browser.** Open

```
https://www.example.com/paystack/callback?reference=EXP-1234-0123456789ab
```

Anyone may open this address; it only confirms what Paystack confirms. You are redirected to the order (receipt or
order view), and the status history shows your user as the one who set *Paid*.

**From the command line**, for example in a script you run with `php bin/php/ezexec.php`:

```php
<?php
// confirm_paystack_reference.php: php bin/php/ezexec.php confirm_paystack_reference.php
$reference = 'EXP-1234-0123456789ab';
$payment = new expPaystackPayment();
$orderID = $payment->confirm( $reference );
echo $orderID ? "order $orderID confirmed\n" : "not confirmed, see var/log/expPaystack.log\n";
```

The CLI user needs to read the secret key file.

## A second payment for the same order

If a buyer opens the payment page in two tabs and pays in both, Paystack holds two successful transactions for one
order (two references, same `metadata.order_id`). The first completes the order; the second is verified and logged
as `confirm: reference ...: order N was confirmed before`, and changes nothing. Refund the second one in Paystack's
dashboard. To find such cases, look for that log line with a reference you have not seen before for the order, or
for two successful transactions with the same order id in Paystack's dashboard export.

## Refunds

exppaystack does not refund. Refund in Paystack's dashboard (*Transactions*, the transaction, *Refund*) or with
Paystack's refund API, then record it in Exponential:

1. create an order status *Refunded* once (*Webshop > Order status*), and
2. set it on the order in *Webshop > Orders*.

Paystack also sends `refund.processed` webhooks; exppaystack answers them with 200 and does nothing. If you want
the status set automatically, a small module of your own can listen for that event (same signature check as
`modules/paystack/webhook.php`) and call `$order->modifyStatus( <your refunded status id> )`.

## Canceling an order that waits

A waiting order has a parked workflow process. To cancel it, let it be: it is a temporary checkout and is not shown
as an order. If you need it gone from the database, use the kernel's tools for abandoned checkouts; do not delete
the payment object alone, or a late successful payment can no longer be confirmed (`no order waiting`).
