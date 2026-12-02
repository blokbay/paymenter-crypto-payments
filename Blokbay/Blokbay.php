<?php

namespace Paymenter\Extensions\Gateways\Blokbay;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Blokbay Crypto Payment Gateway for Paymenter.
 *
 * The client pays an invoice in USDC, USDT, ETH, BTC or SOL on the Blokbay payment page; the funds go straight to the
 * merchant's own wallet (non-custodial, 1% fixed per payment). A signed payment.paid webhook (HMAC-SHA256) records the
 * payment on the invoice with ExtensionHelper::addPayment, using the Blokbay payment id as transaction id, so a
 * repeated delivery never pays twice. The payment is always read again from the Blokbay API before it is recorded.
 *
 * @author  Blokbay <mail@blokbay.com>
 * @license MIT
 */
#[ExtensionMeta(
    name: 'Blokbay Crypto Payments',
    description: 'Accept USDC, USDT, ETH, BTC and SOL on invoices. Funds go straight to your own wallet, 1% fixed per payment.',
    version: '1.1.0',
    author: 'Blokbay',
    url: 'https://blokbay.com/crypto-payment-gateway',
    icon: 'data:image/png;base64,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'
)]
class Blokbay extends Gateway
{
    public function boot()
    {
        require __DIR__ . '/routes.php';
        app('translator')->addNamespace('blokbay', __DIR__ . '/lang');
    }

    public function getConfig($values = [])
    {
        return [
            // "Connect with Blokbay" box and status panel (built only when the page is drawn, and only for administrators).
            [
                'name' => 'blokbay_connect',
                'type' => 'placeholder',
                'label' => fn () => BlokbayConnectController::panel(),
            ],
            [
                'name' => 'blokbay_advanced',
                'type' => 'placeholder',
                'label' => fn () => BlokbayConnectController::advanced(),
            ],
            [
                'name' => 'secret_key',
                'label' => 'Secret key (sk_live_...)',
                'type' => 'text',
                'description' => 'From your Blokbay dashboard, section "Payments from your site".',
                'encrypted' => true,
                'required' => false,
            ],
            [
                'name' => 'webhook_secret',
                'label' => 'Webhook signing secret (whsec_...)',
                'type' => 'text',
                'description' => 'In the same section set the webhook URL to ' . url('/extensions/gateways/blokbay/webhook') . ' and copy the signing secret here.',
                'encrypted' => true,
                'required' => false,
            ],
            [
                'name' => 'public_key',
                'label' => 'Public key (pk_live_..., optional)',
                'type' => 'text',
                'description' => 'When set, webhooks from another Blokbay account are refused.',
                'required' => false,
            ],
            [
                'name' => 'api_url',
                'label' => 'API address',
                'type' => 'text',
                'description' => 'Leave empty (https://blokbay.com). Only used to test against another server.',
                'required' => false,
            ],
        ];
    }

    /** Shown at checkout only for invoices in a currency accepted by Blokbay. */
    public function canUseGateway($total, $currency, $type, $items = [])
    {
        return BlokbayClient::supported((string) $currency) && (string) $this->config('secret_key') !== '';
    }

    public function client(): BlokbayClient
    {
        return new BlokbayClient((string) $this->config('secret_key'), (string) ($this->config('api_url') ?? ''));
    }

    /** Short tag of this Paymenter installation, so payments of another site on the same Blokbay account are never applied here. */
    public static function siteTag(): string
    {
        return substr(hash('sha256', rtrim(strtolower((string) config('app.url')), '/')), 0, 8);
    }

    public static function reference(int $invoiceId): string
    {
        return 'paymenter:' . self::siteTag() . ':' . $invoiceId;
    }

    public static function invoiceIdFromReference(string $reference): int
    {
        if (preg_match('/^paymenter:([a-f0-9]{8}):([1-9]\d{0,18})$/', $reference, $m) && hash_equals(self::siteTag(), $m[1])) {
            return (int) $m[2];
        }

        return 0;
    }

    /**
     * Creates the Blokbay payment for the remaining amount of the invoice and returns the payment page URL.
     */
    public function pay(Invoice $invoice, $total)
    {
        $currency = strtoupper((string) $invoice->currency_code);
        if (!BlokbayClient::supported($currency)) {
            throw new DisplayException(__('blokbay::blokbay.unsupported', ['currency' => $currency, 'list' => implode(', ', array_keys(BlokbayClient::CURRENCIES))]));
        }
        $amount = BlokbayClient::amount($total, $currency);
        $data = [
            'amount' => $amount,
            'currency' => $currency,
            'reference' => self::reference((int) $invoice->id),
            'description' => mb_substr(__('blokbay::blokbay.invoice', ['number' => $invoice->number ?: '#' . $invoice->id]), 0, 200),
            'url_success' => route('extensions.gateways.blokbay.return', ['invoice' => $invoice->id]),
            'url_cancel' => route('invoices.show', $invoice),
        ];
        $email = (string) ($invoice->user->email ?? '');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $data['customer_email'] = $email;
        }
        // Same key for the same invoice, amount, currency and day: a double click or a reload reuses the payment (valid 24 hours).
        $key = 'pm-' . self::siteTag() . '-' . $invoice->id . '-' . $amount . '-' . $currency . '-' . gmdate('Ymd');
        $res = $this->client()->createPayment($data, $key);
        $url = is_string($res['url'] ?? null) ? $res['url'] : '';
        if (empty($res['id']) || !preg_match('#^https?://#i', $url)) {
            Log::warning('Blokbay: payment not created for invoice ' . $invoice->id, ['error' => $res['error'] ?? null, 'http' => $res['_code'] ?? 0]);
            throw new DisplayException(__('blokbay::blokbay.failed'));
        }

        return $url;
    }

    /** Signed webhook from Blokbay: POST /extensions/gateways/blokbay/webhook */
    public function webhook(Request $request)
    {
        $raw = (string) $request->getContent();
        if (!BlokbayClient::verifySignature($raw, (string) $request->header('Blokbay-Signature'), (string) $this->config('webhook_secret'))) {
            Log::warning('Blokbay: invalid webhook signature', ['event' => $request->header('Blokbay-Event-Id')]);

            return response()->json(['error' => 'invalid_signature'], 401);
        }
        BlokbayConnectController::webhookSeen();
        $event = json_decode($raw, true);
        if (!is_array($event) || !isset($event['type'])) {
            return response()->json(['error' => 'bad_payload'], 400);
        }
        $pk = trim((string) $this->config('public_key'));
        if ($pk !== '' && ($event['account'] ?? null) !== $pk) {
            return response()->json(['error' => 'wrong_account'], 400);
        }
        if ($event['type'] !== 'payment.paid') {
            return response()->json(['ok' => true, 'result' => 'nothing to do']);
        }
        $paymentId = (string) ($event['data']['id'] ?? '');
        if (!BlokbayClient::isPaymentId($paymentId)) {
            return response()->json(['error' => 'payment_id'], 400);
        }
        $payment = $this->client()->getPayment($paymentId);
        if (($payment['id'] ?? null) !== $paymentId || !isset($payment['status'])) {
            // 503: Blokbay delivers the webhook again later.
            return response()->json(['error' => 'payment_not_readable'], 503);
        }

        return response()->json(['ok' => true, 'result' => $this->apply($payment)]);
    }

    /** The client is back from the payment page: GET /extensions/gateways/blokbay/return/{invoice}?blokbay_payment=gp_... */
    public function returned(Request $request, $invoice)
    {
        $model = Invoice::where('id', (int) $invoice)->first();
        if (!$model) {
            return redirect()->route('home');
        }
        $paymentId = (string) $request->query('blokbay_payment', '');
        if (BlokbayClient::isPaymentId($paymentId)) {
            $payment = $this->client()->getPayment($paymentId);
            if (($payment['id'] ?? null) === $paymentId && self::invoiceIdFromReference((string) ($payment['reference'] ?? '')) === (int) $model->id) {
                $this->apply($payment);
            }
        }

        return redirect()->to(route('invoices.show', $model) . '?checkPayment=true');
    }

    /** Records a paid Blokbay payment on its invoice, once. Returns a short result for the response and the log. */
    public function apply(array $payment): string
    {
        $paymentId = (string) $payment['id'];
        $invoiceId = self::invoiceIdFromReference((string) ($payment['reference'] ?? ''));
        if ($invoiceId === 0) {
            return 'ignored: not an invoice of this site';
        }
        if (($payment['status'] ?? '') !== 'paid') {
            return 'pending';
        }
        $invoice = Invoice::find($invoiceId);
        if (!$invoice) {
            return 'ignored: invoice not found';
        }

        return Cache::lock('blokbay:' . $paymentId, 20)->block(10, function () use ($invoice, $payment, $paymentId) {
            $invoice->refresh();
            $recorded = $invoice->transactions()->where('transaction_id', $paymentId)->exists();
            if ($recorded) {
                return 'already recorded';
            }
            if ($invoice->status === 'paid') {
                Log::warning('Blokbay: invoice ' . $invoice->id . ' already paid, payment ' . $paymentId . ' not applied (add it as credit if needed)');

                return 'invoice already paid';
            }
            $currency = strtoupper((string) ($payment['currency'] ?? ''));
            if ($currency !== strtoupper((string) $invoice->currency_code) || !preg_match('/^\d+(\.\d+)?$/', (string) ($payment['amount'] ?? ''))) {
                Log::error('Blokbay: payment ' . $paymentId . ' does not match invoice ' . $invoice->id . ' (currency ' . $currency . ')');

                return 'currency mismatch';
            }
            ExtensionHelper::addPayment($invoice->id, 'Blokbay', (string) $payment['amount'], null, $paymentId);
            Log::info('Blokbay: payment ' . $paymentId . ' recorded on invoice ' . $invoice->id, [
                'amount' => $payment['amount'], 'currency' => $currency, 'coin' => $payment['coin'] ?? null, 'network' => $payment['network'] ?? null, 'tx' => $payment['tx'] ?? null,
            ]);

            return 'paid';
        });
    }
}
