# Kuupsy (shop.kuupsy.com)

Files added to the live `kuupsy-atelier` theme on kuupsy.com so the same theme
can serve the Store Keeper shop subsite. Only these shop files are kept here;
the rest of the theme lives on the server.

- `inc/shop-mode.php`: `kp_is_shop()`, `kp_main_url()`, `kp_shop_url()`; on the shop, the home page is the catalogue, the bottom tab bar, the search sheet, and the "Add to bag" and bespoke booking filters.
- `assets/css/kuupsy-shop.css`: the atelier skin for the storefront, mobile first.
- `assets/js/kuupsy-shop.js`: the search sheet.

Deploy: the server downloads these from this branch and copies them into
`wp-content/themes/kuupsy-atelier/`. `functions.php` requires `inc/shop-mode.php`
first, and `header.php`/`footer.php` use `kp_main_url()` for editorial links.
