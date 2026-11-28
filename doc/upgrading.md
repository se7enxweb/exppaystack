# Upgrading

## Updating exppaystack

```bash
composer update se7enxweb/exppaystack
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-all
```

then reload PHP-FPM (or restart your application server). With a manual install, replace the folder's content
with the new release (keep the folder name), then the same commands.

Your settings live in your overrides and the secret in its file, so an update touches neither. If you copied
`pay.tpl`, `failed.tpl` or `exppaystack.js` into your design, compare them with the new release's files after each
update (the [CHANGELOG](CHANGELOG.md) says when they change).

Orders that are waiting for payment during the update are not affected: their state is in the database, and their
references stay valid.

Releases count up in the last position: `0.0.0.1`, `0.0.0.2`, ... `0.0.0.9`, `0.0.0.10`. A Composer constraint
`~0.0.0.1` takes every release up to (not including) `0.0.1.0`. The version is shown in the about page and in
`ezinfo.php` and `extension.xml`.

## From a hand-made Paystack page

Sites often start with a page of their own that opens Paystack's popup and marks the order paid in a template or
a small script. Moving to exppaystack:

1. Install and configure exppaystack ([installation.md](installation.md), [configuration.md](configuration.md)).
   Move the secret key out of wherever it was (a template, a PHP file, an INI file) into the secret file, then
   **roll the key** in Paystack's dashboard if the old place was ever in git or readable by others.
2. Create the checkout workflow and trigger ([shop-workflow.md](shop-workflow.md)).
3. Point the old payment address at the basket, so old links and bookmarks still land somewhere useful. With a URL
   wildcard, use `pay/*` (not `pay*`, which would also catch `paystack/...`).
4. Change the webhook URL in Paystack's dashboard to `/paystack/webhook`.
5. Remove the old page and any code that marked orders as paid without asking Paystack's API.
6. Pay one small live order, then refund it.

Orders paid through the old page before the switch keep whatever status they had.

## From another kernel payment gateway

Tick Paystack instead of (or next to) the other gateway in the workflow event. Orders already waiting for the old
gateway stay with it (their payment object has the old gateway's type, and exppaystack ignores them).
