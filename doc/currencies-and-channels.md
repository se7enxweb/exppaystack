# Currencies, amounts and payment channels

## Amounts are sent in subunits

Paystack counts money in the smallest unit of the currency. exppaystack converts the order total like this
(`expPaystackPayment::amountInSubunits()`):

```php
(int)round( (float)$order->attribute( 'total_inc_vat' ) * 100 )
```

| Order total (incl. VAT and shipping as the kernel computed it) | Sent to Paystack |
|---|---|
| KES 1,500.00 | `150000` |
| KES 2,499.50 | `249950` |
| USD 199.00 | `19900` |
| USD 0.10 | `10` |

Prices with more than two decimals are rounded to the nearest subunit (and binary floating point may round a half
subunit either way), so keep shop prices to two decimals. KES, USD, NGN, GHS and ZAR all have 100 subunits, so the factor 100 is right for them; check Paystack's documentation
before selling in any other currency,
because exppaystack always multiplies by 100. The total is the order's `total_inc_vat`, so VAT, shipping and every order item the kernel
adds are included, exactly as on the order receipt.

Paystack enforces a minimum amount per currency; a smaller total is refused in the popup.

## Which currency is charged

`expPaystackPayment::orderCurrency()`:

1. the currency of the order's product collection (`ezproductcollection.currency_code`), which the kernel sets when
   the basket is made;
2. if that is empty, `shop.ini [CurrencySettings] PreferredCurrency`;
3. upper-cased.

The confirmation compares Paystack's `currency` with the same value, so the currency on the payment page and the
one checked afterwards always agree.

```ini
# settings/override/shop.ini.append.php
[CurrencySettings]
PreferredCurrency=KES
```

## KES and USD

A Kenyan Paystack account charges in KES by default; USD has to be enabled for the account by Paystack. Each order
is charged in its own currency, so one shop can take both:

| Order currency | Charged | M-Pesa offered |
|---|---|---|
| KES | KES | yes (with `mobile_money` in `Channels[]` and M-Pesa enabled on the account) |
| USD | USD, if your account has USD | no: M-Pesa pays in KES only, so Paystack shows the card channel |
| any currency your account does not have | refused by Paystack in the popup ("currency not supported") | |

## Multi-currency shops (multiprice)

With the kernel's multi-currency prices (the *Multi-price* datatype and *Webshop > Currencies*), buyers choose
their currency (`shop/preferredcurrency`) and the basket is priced in it. exppaystack needs nothing extra: the
order's product collection carries the chosen currency and that is what Paystack charges. Make sure every currency
you offer is enabled on the Paystack account; offer the others only with another gateway.

Do **not** convert in exppaystack. The amount Paystack charges must equal the order total, or the confirmation
refuses the payment (`amount=0` in the log).

## M-Pesa and other channels

`Channels[]` lists the channels the popup may show. Paystack intersects it with what your account has and what the
currency allows.

```ini
[PaystackSettings]
# cards and M-Pesa (the default)
Channels[]
Channels[]=card
Channels[]=mobile_money
```

```ini
[PaystackSettings]
# M-Pesa only (KES orders); a USD order then has no channel at all, so do not do this in a USD shop
Channels[]
Channels[]=mobile_money
```

```ini
[PaystackSettings]
# everything the account has: an empty list
Channels[]
```

What M-Pesa looks like for the buyer: in the popup they choose *M-Pesa*, enter their Safaricom number, and confirm
the STK push on the phone with their M-Pesa PIN. The popup waits for the confirmation, then reports success; from
there it is the same as a card payment for exppaystack (the callback and the webhook verify it the same way). If the
buyer does not confirm on the phone in time, Paystack reports a failure in the popup and nothing is confirmed.

Paystack's channel names: `card`, `bank`, `ussd`, `qr`, `mobile_money`, `bank_transfer`, `eft`, `apple_pay`.
Which ones exist depends on your country and account; Paystack's documentation has the current list.

## Showing the amount to the buyer

The payment page prints `{$currency|wash} {$order.total_inc_vat|l10n( 'number' )}`, for example `KES 1,500.00`,
formatted with the siteaccess locale. To show it with the currency's own symbol, override the template
([customizing.md](customizing.md)) and use `l10n( 'currency' )` or your shop's price template.
