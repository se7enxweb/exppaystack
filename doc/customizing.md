# Customizing the templates, CSS and JavaScript

## The templates

| Template | Shown by | Variables |
|---|---|---|
| `design:paystack/pay.tpl` | `paystack/pay/<order id>` | `$order` (eZOrder), `$public_key`, `$inline_script`, `$channels` (array), `$email`, `$amount` (integer, subunits), `$currency` (e.g. `KES`), `$reference` |
| `design:paystack/failed.tpl` | `paystack/callback` when not confirmed | `$order_id` (0 if the reference was not readable) |

Both are found through the normal design fallback, so a copy in your site design wins over the extension's
`design/standard`. With a site design called `myshop`:

```
extension/mysite/design/myshop/templates/paystack/pay.tpl
extension/mysite/design/myshop/templates/paystack/failed.tpl
```

(or `design/myshop/templates/paystack/...`). Copy the extension's file as a start, change what you need, and clear
the template override cache when you add a new file:

```bash
php bin/php/ezcache.php --clear-id=template-override
```

Keep in `pay.tpl`:

- the button with `id="exp-paystack-pay"` and its `data-` attributes (`key`, `email`, `amount`, `currency`,
  `reference`, `order`, `channels`, `callback`): `exppaystack.js` reads them;
- the element with `id="exp-paystack-status"` (optional) for the messages;
- the two scripts: `{$inline_script|wash}` first, then `{"javascript/exppaystack.js"|ezdesign}`;
- the `{if $public_key|eq( '' )}` guard.

### Example: a different heading and an order summary

```smarty
{* design/myshop/templates/paystack/pay.tpl *}
<div class="exp-paystack">
    <div class="attribute-header"><h1 class="long">{"Pay for your order"|i18n( "extension/exppaystack" )}</h1></div>

    <div class="shop-basket">
    <ul>
        <li>1. {"Shopping cart"|i18n("design/ezwebin/shop/basket")}</li>
        <li>2. {"Account information"|i18n("design/ezwebin/shop/basket")}</li>
        <li>3. {"Confirm order"|i18n("design/ezwebin/shop/basket")}</li>
        <li class="selected">4. {"Payment"|i18n("design/ezwebin/shop/basket")}</li>
        <li>5. {"Order receipt"|i18n("design/ezwebin/shop/basket")}</li>
    </ul>
    </div>

    <table class="list">
    {foreach $order.product_items as $item}
        <tr><td>{$item.item_count} x {$item.object_name|wash}</td>
            <td class="number">{$item.total_price_inc_vat|l10n( 'number' )}</td></tr>
    {/foreach}
        <tr><th>{"Total"|i18n( "extension/exppaystack" )}</th>
            <th class="number">{$currency|wash} {$order.total_inc_vat|l10n( 'number' )}</th></tr>
    </table>

    {if $public_key|eq( '' )}
        <p class="message-warning">{"Online payment is not set up yet. Please contact us to pay this order."|i18n( "extension/exppaystack" )}</p>
    {else}
    <div class="buttonblock">
        <button type="button" class="defaultbutton" id="exp-paystack-pay"
                data-key="{$public_key|wash}" data-email="{$email|wash}" data-amount="{$amount}"
                data-currency="{$currency|wash}" data-reference="{$reference|wash}" data-order="{$order.id}"
                data-channels="{$channels|implode( ',' )|wash}"
                data-callback={concat( 'paystack/callback?reference=', $reference )|ezurl( 'double', 'full' )}>{"Pay now"|i18n( "extension/exppaystack" )}</button>
        <a class="button" href={"shop/basket"|ezurl}>{"Back to the basket"|i18n( "extension/exppaystack" )}</a>
    </div>
    <p class="exp-paystack-status" id="exp-paystack-status" role="status" aria-live="polite"></p>
    <script src="{$inline_script|wash}"></script>
    <script src={"javascript/exppaystack.js"|ezdesign}></script>
    {/if}
</div>
```

## CSS

The extension ships no stylesheet: the pages use the classes your shop design already styles.

| Class / element | Where | Comes from |
|---|---|---|
| `.exp-paystack` | wrapper of both pages | exppaystack: your hook for page-specific rules |
| `.shop-basket ul li`, `.shop-basket ul li.selected` | the five-step list on the payment page | the kernel shop's step list (`shop/basket`, `shop/userregister`, `shop/confirmorder` use the same markup), so the payment step looks like the steps before it |
| `.attribute-header h1.long` | heading | the standard content heading |
| `.buttonblock`, `.defaultbutton`, `.button` | buttons | the standard form buttons |
| `.message-warning` | "not set up" and "not confirmed" messages | the standard warning box |
| `.exp-paystack-status` | the message line under the button | exppaystack |

If your design never styled `.shop-basket` (it has no shop pages of its own), add for example:

```css
/* in your design's stylesheet, loaded through design.ini [StylesheetSettings] */
.exp-paystack .shop-basket ul { display: flex; flex-wrap: wrap; gap: .5rem 1.5rem; list-style: none; padding: 0; margin: 0 0 1.5rem; }
.exp-paystack .shop-basket li { color: var(--muted, #666); }
.exp-paystack .shop-basket li.selected { color: inherit; font-weight: 700; }
.exp-paystack-status:empty { display: none; }
.exp-paystack-status { margin-top: 1rem; }
```

Prefer your design's own color variables over fixed colors, so a dark theme keeps working.

## JavaScript

`design/standard/javascript/exppaystack.js` is small and has one job: on a click of `#exp-paystack-pay`, call
`PaystackPop.setup({...}).openIframe()` with the button's data, then on success write "Payment received,
confirming..." and go to `data-callback`; on close, write the closed message. To change its messages or behavior,
put your own `javascript/exppaystack.js` in your site design (it wins through the same design fallback), keeping
the contract:

- read the data from the button;
- pass `metadata: { order_id: <data-order> }` and `ref: <data-reference>` unchanged (the server checks both);
- on success, go to `data-callback` (never mark anything paid in the browser).

Paystack's newer inline API (`@paystack/inline-js`, v2) works too if you load it through `InlineScriptURL` and
rewrite the script for it; the server side does not care which popup made the transaction.

## Texts and translations

The page texts are English in the templates; the step list reuses the shop's translated texts
(`design/ezwebin/shop/basket`). To translate, override the templates and wrap the texts in
`|i18n( "extension/exppaystack" )`, then add a translation file in your own extension
(`translations/<locale>/translation.ts`, context `extension/exppaystack`). The breadcrumb title "Payment" already
uses that context.

## Changing what the gateway is called

The name in the workflow event and the gateway selection page is "Paystack (cards, M-Pesa)", set in
`classes/exppaystackgateway.php`. It is not a setting; to show another name to buyers in the gateway choice page,
override `design:workflow/selectgateway.tpl`.
