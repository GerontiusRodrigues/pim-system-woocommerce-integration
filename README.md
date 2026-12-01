# PIM System — WooCommerce PIM Integration

This project now contains two workspaces:

- `index.php`: local demo catalogue (JSON file), useful for UI testing.
- `integration.php`: live WooCommerce PIM workspace using WooCommerce REST API v3.

## Run with XAMPP

1. Copy the `pim-dashboard` folder into `C:\xampp\htdocs\`.
2. Start Apache in XAMPP. MySQL is not required by the PIM app.
3. Open `http://localhost/pim-dashboard/integration.php`.
4. Enter your WooCommerce store URL, Consumer Key and Consumer Secret.
5. For the current local WordPress store, use `http://localhost/wordpress`.
6. Create the WooCommerce key under **WooCommerce → Settings → Advanced → REST API** with **Read/Write** permission.
7. This connector uses WordPress' query-based REST route (`?rest_route=`), so the `/wp-json/` rewrite rule is not required.

## Integration behaviour

- Products are retrieved live from `GET ?rest_route=/wc/v3/products` (WordPress query-based REST route).
- Product create/update/delete actions use the WooCommerce REST API.
- Categories are matched by name; a new category is created if it does not already exist.
- Product attributes are sent as WooCommerce custom product attributes. Enter them in this format: `Colour: Black, White | Size: S, M, L`.
- The first 50 products are displayed. Use search to filter by product name.
- HTTP local stores use OAuth 1.0a request signing (HMAC-SHA256), including the `rest_route` query parameter in the signature; HTTPS stores use HTTP Basic authentication.

## Credential storage

After a successful connection test, credentials are saved to `config/woocommerce.local.php`. The `config/.htaccess` file denies direct HTTP access to the config folder. Do not share this file or put credentials in frontend JavaScript. This setup is intended for a local hackathon environment; use HTTPS and proper server hardening for a public deployment.

## Notes

- `data/products.json` belongs only to the demo workspace. The live WooCommerce workspace reads and writes the WooCommerce store directly.
- PHP cURL must be enabled.
- WordPress/WooCommerce must be running and the API key must have Read/Write permissions.
