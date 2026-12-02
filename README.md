# Blokbay – Decentralized Crypto Payment Gateway for Paymenter (USDT, USDC)

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

**Page, setup guide and FAQ:** [https://blokbay.com/crypto-payment-gateway/paymenter](https://blokbay.com/crypto-payment-gateway/paymenter) · **Download:** [latest release](https://github.com/blokbay/paymenter-crypto-payments/releases/latest)

**Blokbay Crypto Payment Gateway for Paymenter** is a gateway extension that lets hosting, game server, VPS and VPN providers running [Paymenter](https://paymenter.org) accept crypto payments on invoices. Clients pay in USDT, USDC, Bitcoin (BTC), Ethereum (ETH) or Solana (SOL) from their own wallet, and the money lands directly in your wallet: Blokbay never holds it. The fee is a fixed 1% per payment, and you open the account with an email and a wallet, with no documents to upload.

![Blokbay](assets/blokbay-icon-256.png)

## Why use it

- **Immediate settlement in your wallet.** A smart contract splits each payment at the moment the client pays: you receive 99%, with no payout to wait for.
- **Non-custodial.** Funds never pass through a Blokbay account.
- **No documents to open an account.** An email and the wallet that receives the money are enough. You remain responsible for your own obligations towards your clients.
- **1% fixed per payment.** No monthly fee.
- **Invoices in your currency.** USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED; the client pays the equivalent in crypto at the current rate.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

## Facts

| | |
|---|---|
| Extension type | Paymenter gateway (`Paymenter\Extensions\Gateways\Blokbay`, redirect to the Blokbay payment page) |
| Tested on | Paymenter 1.5.9 (Laravel 12, PHP 8.3, MariaDB), December 2026 |
| Coins | USDT, USDC, ETH, BTC, SOL |
| Invoice currencies | USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD, AED (the method is hidden for other currencies) |
| Fee | 1% per payment, taken by the contract; you receive 99% |
| Custody | None |
| Payment confirmation | Signed webhook (HMAC-SHA256), payment read again from the Blokbay API, `ExtensionHelper::addPayment` with the Blokbay payment id as transaction id |
| Client languages | English, Italian, French, German, Spanish, Portuguese, Russian, Chinese, Japanese, Hindi, Korean, Turkish, Indonesian, Arabic, Vietnamese, Polish |
| License | MIT |
| Version | 1.0.0 |

## Installation

1. Download `blokbay-paymenter-<version>.zip`.
2. Extract it into `extensions/Gateways/` of your Paymenter installation, so that the file `extensions/Gateways/Blokbay/Blokbay.php` exists.
3. In the admin area open **Extensions > Gateways > New gateway**, give it a name (for example "Crypto"), choose **Blokbay** and fill in the settings below.
4. After the first save, open the gateway again and press **Save changes** once: Paymenter stores the secret key and the signing secret encrypted from that save on.

## One-click connection (1.1.0)

Open the Blokbay gateway in the admin area and press **Connect with Blokbay**: sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and you come back with the keys and the payment notifications already set up. No wallet yet? Enter a wallet address and an email under **Or start with just a wallet**: Blokbay creates the account for you (never for an email that already has one). A **Status** panel shows whether the keys work, whether a wallet is set, whether payment notifications reach this site and the last payment. Only administrators who may edit gateways can use these buttons; the keys are saved encrypted like the other settings. The manual fields below remain for developers.

## Configuration

In your Blokbay dashboard, section **Payments from your site**:

1. Copy the **secret key** (`sk_live_...`).
2. Set the **webhook URL** to `https://<your Paymenter address>/extensions/gateways/blokbay/webhook` (the exact address is shown under the field in Paymenter).
3. Copy the **webhook signing secret** (`whsec_...`).
4. Optional: the **public key** (`pk_live_...`); webhooks from any other Blokbay account are then refused.

Leave **API address** empty.

## How it works

1. On an unpaid invoice the client picks **Crypto (Blokbay)** and presses **Pay Now**. The extension creates the payment with `POST /api/v1/payments` (remaining amount and currency of the invoice, reference `paymenter:<site>:<invoice id>`, `Idempotency-Key`) and Paymenter redirects the client to the Blokbay payment page.
2. The client pays from their wallet. Blokbay sends a signed `payment.paid` webhook to `/extensions/gateways/blokbay/webhook`. The extension checks the `Blokbay-Signature` header, reads the payment again with `GET /api/v1/payments/<id>`, checks reference and currency and records the payment with `ExtensionHelper::addPayment` (transaction id = Blokbay payment id, so a repeated delivery never adds a second payment).
3. The client comes back to `/extensions/gateways/blokbay/return/<invoice>?blokbay_payment=<id>`: the same check runs and the client lands on the invoice, which Paymenter shows as paid.

Wrong signatures answer 401 and an unreachable API answers 503, so Blokbay delivers the webhook again later.

## Frequently asked questions

**How do I accept USDT and USDC in Paymenter?**
Install this extension, create a Blokbay gateway with your keys, and set the webhook URL in your Blokbay dashboard. Clients then see the crypto option on every invoice in an accepted currency.

**Does Blokbay keep my funds?**
No. The client's payment goes through the Blokbay contract, which keeps 1% and sends 99% to your wallet in the same transaction.

**Do I need to send documents to open a Blokbay account?**
You open the account with an email and your wallet, without uploading documents.

**Why is the crypto option missing on some invoices?**
The invoice is in a currency Blokbay does not accept. Use one of the ten currencies listed above.

**Can clients save the method for automatic renewals?**
No, payments are one-time: each invoice is paid from the client's wallet.

## Limits

- One-time payments only (no billing agreements, no automatic charge, no refunds from Paymenter).
- If an invoice was already paid in another way when a Blokbay payment arrives, the payment is not applied again; the Laravel log tells you to add it as credit.

## Development

The extension was installed on a local Paymenter 1.5.9 and tested end to end against a local copy of the Blokbay API: gateway created from the admin panel, invoice paid from the client area, webhook, return, repeated and forged webhooks, EUR and JPY invoices, unsupported currency.

## Links

- Paymenter module page: https://blokbay.com/crypto-payment-gateway/paymenter
- Blokbay crypto payment gateway: https://blokbay.com/crypto-payment-gateway
- API reference: https://blokbay.com/docs/api
- Support: mail@blokbay.com

## License

MIT. See [LICENSE](LICENSE).
