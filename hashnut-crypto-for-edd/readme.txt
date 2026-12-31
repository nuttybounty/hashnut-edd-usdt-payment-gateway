=== HashNut Crypto for Easy Digital Downloads ===
Contributors: hashnut
Tags: crypto, usdt, usdc, stablecoin, easy digital downloads
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept USDT and USDC in Easy Digital Downloads through HashNut, a non-custodial crypto payments service.

== Description ==

Buyers choose "Crypto (USDT / USDC)" at checkout, pay on the HashNut payment page (wallet or QR code), and come back to your receipt page. The order completes — and the download unlocks — when HashNut confirms the payment.

* The order is completed only when HashNut's signed webhook says the payment is complete AND the HashNut order id, the amount and the EDD order number all match what the plugin stored. A late webhook is covered: the plugin also checks HashNut when the buyer returns.
* Partial payments keep the order pending with a note saying how much is still due. Expired payments mark the order abandoned.
* EDD test mode uses your HashNut Sandbox keys (test networks); live mode uses Production.
* Store currency USD, or NGN converted with HashNut's Nigerian market rate. Other currencies hide the payment option.
* Several HashNut plugins on one site share one webhook address: /wp-json/hashnut/v1/webhook.

HashNut never holds your money: buyers pay straight to receiving addresses you control.

== Installation ==

1. Install and activate Easy Digital Downloads 3.x.
2. Upload this plugin in Plugins → Add New → Upload Plugin and activate it.
3. In HashNut (Apps → Easy Digital Downloads → Set up), choose the currencies and networks, the environment, and enter your site address. HashNut creates a secret key for this site and sets the webhook address (https://your-site.example/wp-json/hashnut/v1/webhook).
4. Paste the secret key and the webhook signing secret into Downloads → Settings → Payments → HashNut, and save.

== External services ==

This plugin connects to the services below. Nothing is sent until you enter a HashNut secret key. No names, email addresses, phone numbers or postal addresses are sent.

= HashNut (payments) =

HashNut is the non-custodial payment service this plugin connects your site to (https://hashnut.com). The plugin calls the HashNut API at the "API address" in the settings (default https://api.hashnut.com/lite), with your secret key in the request header.

* When a buyer clicks Purchase with "Crypto (USDT / USDC)": creates a HashNut payment with the EDD order number, the order total in US dollars, the store currency and order total, the exchange rate and its source, your site's domain, and the return and cancel addresses on your site.
* When the buyer comes back to your confirmation page while the order is still pending: reads that payment's status.
* After saving the EDD settings: one read-only request (the latest payment) so the HashNut dashboard shows your site as connected. The request's User-Agent contains the plugin name and version and your site address.
* HashNut sends webhooks to your site (REST route hashnut/v1/webhook, and hashnut-edd/v1/webhook); the plugin checks each one's signature with your webhook signing secret.

HashNut Terms of Use: https://hashnut.com/compliance/terms-of-use/
HashNut Privacy Policy: https://hashnut.com/compliance/privacy-policy/

= HashNut rate service =

Only when your currency is NGN: reads the USDT/NGN rate from {API address}/v1/rates/usdt-ngn when a payment starts (no key, and no site or customer data is sent). Same terms and privacy policy as above.

== Frequently Asked Questions ==

= Does HashNut hold my money? =

No. Payments go straight to receiving addresses you control. HashNut never holds funds or private keys.

= Which coins and networks are supported? =

USDT and USDC on Ethereum, Polygon, BNB Chain, Tron and Solana — the ones you turn on in HashNut.

= How do I test? =

Turn on EDD's Test mode, paste your HashNut Sandbox key and webhook signing secret, and buy something with test tokens (the HashNut page links to faucets).

= How are refunds handled? =

The money went straight to your wallet, so send it back from your wallet, then record the refund in HashNut and mark the EDD order refunded. The plugin does not move funds.

== Changelog ==

= 0.1.1 =
* Checks in with HashNut once after the plugin is activated or updated (when a key is saved), so HashNut's Apps page shows the site as connected.

= 0.1.0 =
* First release.
