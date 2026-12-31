# HashNut Crypto for Easy Digital Downloads

Accept USDT and USDC for Easy Digital Downloads purchases, paid straight into wallets you control.

Buyers pay on the HashNut payment page, and the order updates by itself once HashNut confirms the payment on-chain. HashNut never holds your funds or keys.

## Requirements

- WordPress 6.7 or later and PHP 7.4 or later.
- Easy Digital Downloads 3.x. Tested with 3.7.3 on WordPress 7.2.
- Store currency USD or NGN. NGN is converted at HashNut's Nigerian market rate. Other currencies hide the payment option.
- A HashNut account. The Free plan covers $1,000 a month in payments.

## Install

1. Download `hashnut-crypto-for-edd-0.1.1.zip` from the [latest release](../../releases/latest).
2. In WordPress, go to Plugins > Add New > Upload Plugin, upload the zip and activate it.
3. In HashNut, open Apps > Easy Digital Downloads > Set up. It creates a key and adds the webhook endpoint.
4. In Downloads > Settings > Payments, enable HashNut (USDT / USDC). Paste the key and secret under HashNut and save.
5. Back in HashNut, click Check connection.

EDD's Test mode uses your Sandbox keys, so you can try it with free test tokens first.

## Links

- [See how HashNut works](https://demo.hashnut.com/start)
- [Easy Digital Downloads setup guide](https://business.hashnut.com/docs/online-stores#edd)

## License

GPLv2 or later. See [LICENSE](LICENSE).
