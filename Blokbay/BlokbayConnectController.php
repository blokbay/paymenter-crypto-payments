<?php

namespace Paymenter\Extensions\Gateways\Blokbay;

use App\Models\Gateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * One-click connection to Blokbay for the Paymenter admin ("Connect with Blokbay", "start with just a wallet", status panel).
 *
 * Security: every action needs a logged-in administrator with the permission "admin.gateways.update" (and
 * "admin.gateways.create" when the gateway does not exist yet). The start link carries a token derived from the session CSRF
 * token; the wallet-only form is a POST (Laravel CSRF middleware). The state and the PKCE verifier live in the server-side
 * session of the administrator: the state is deleted before it is checked (one use), it expires after 30 minutes, and only
 * the SHA-256 of the verifier is sent to Blokbay.
 *
 * @author  Blokbay <mail@blokbay.com>
 * @license MIT
 */
class BlokbayConnectController
{
    private const SESSION = 'blokbay_connect';

    /** Administrator allowed to change the gateways, or null. */
    private static function admin(bool $create = false)
    {
        $user = Auth::user();
        if (!$user || !$user->hasPermission('admin.gateways.update') || ($create && !$user->hasPermission('admin.gateways.create'))) {
            return null;
        }

        return $user;
    }

    private static function gateway(): ?Gateway
    {
        return Gateway::where('extension', 'Blokbay')->first();
    }

    private static function setting(?Gateway $gateway, string $key): string
    {
        if (!$gateway) {
            return '';
        }
        $row = $gateway->settings()->where('key', $key)->first();

        return $row && is_string($row->value) ? $row->value : '';
    }

    private static function put(Gateway $gateway, string $key, string $value, bool $encrypted = false): void
    {
        $gateway->settings()->updateOrCreate(
            ['key' => $key, 'settingable_id' => $gateway->id, 'settingable_type' => $gateway->getMorphClass()],
            ['type' => 'string', 'value' => $value, 'encrypted' => $encrypted]
        );
    }

    private static function core(?Gateway $gateway = null): BlokbayConnect
    {
        $gateway = $gateway ?? self::gateway();

        return new BlokbayConnect(self::setting($gateway, 'api_url'), app()->getLocale());
    }

    /** Token of the start link: derived from the session CSRF token, so the real token is never in a URL. */
    private static function startToken(): string
    {
        return hash_hmac('sha256', 'blokbay-connect-start|' . csrf_token(), (string) config('app.key'));
    }

    private static function site(): string
    {
        $parts = parse_url(url('/'));

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private static function params(): array
    {
        return [
            'site' => self::site(),
            'return' => route('extensions.gateways.blokbay.connect.return'),
            'webhook' => route('extensions.gateways.blokbay.webhook'),
            'platform' => 'paymenter',
        ];
    }

    private static function back(string $result)
    {
        session()->flash('blokbay_result', $result);
        $gateway = self::gateway();
        $url = $gateway
            ? \App\Admin\Resources\GatewayResource::getUrl('edit', ['record' => $gateway])
            : \App\Admin\Resources\GatewayResource::getUrl('create');

        return redirect()->to($url);
    }

    /** The gateway of this extension, created when the administrator connects before saving it. */
    private static function ensureGateway($user): ?Gateway
    {
        $gateway = self::gateway();
        if (!$gateway && $user->hasPermission('admin.gateways.create')) {
            $gateway = Gateway::create(['name' => 'Blokbay', 'extension' => 'Blokbay', 'type' => 'gateway', 'enabled' => true]);
        }

        return $gateway;
    }

    private static function saveKeys(Gateway $gateway, array $keys): void
    {
        self::put($gateway, 'secret_key', $keys['secret_key'], true);
        self::put($gateway, 'webhook_secret', $keys['webhook_secret'], true);
        self::put($gateway, 'public_key', $keys['public_key']);
        self::put($gateway, 'account_email', $keys['email']);
        self::put($gateway, 'webhook_seen', '0');
    }

    /** GET start: sends the administrator to Blokbay. */
    public function start(Request $request)
    {
        if (!self::admin() || !hash_equals(self::startToken(), (string) $request->query('t'))) {
            abort(404);
        }
        $state = BlokbayConnect::newState();
        session()->put(self::SESSION, $state);

        return redirect()->away(self::core()->connectUrl(self::params() + ['state' => $state['state'], 'verifier' => $state['verifier']]));
    }

    /** GET return: code and state from Blokbay. */
    public function returned(Request $request)
    {
        $user = self::admin();
        if (!$user) {
            abort(404);
        }
        $saved = session()->pull(self::SESSION);
        $result = BlokbayConnect::checkReturn(is_array($saved) ? $saved : null, (string) $request->query('state'), (string) $request->query('code'), (string) $request->query('error'));
        if ('ok' === $result) {
            $gateway = self::ensureGateway($user);
            $keys = $gateway ? self::core($gateway)->token((string) $request->query('code'), $saved['verifier']) : ['error' => 'failed'];
            if ($gateway && empty($keys['error'])) {
                self::saveKeys($gateway, $keys);
                $result = 'connected';
            } else {
                $result = 'failed';
            }
        }

        return self::back($result);
    }

    /** POST express: wallet and email, new Blokbay account. */
    public function express(Request $request)
    {
        $user = self::admin();
        if (!$user) {
            abort(404);
        }
        $res = self::core()->express(self::params() + ['wallet' => (string) $request->input('blokbay_wallet'), 'email' => (string) $request->input('blokbay_email')]);
        if (!empty($res['error'])) {
            return self::back((string) $res['error']);
        }
        $gateway = self::ensureGateway($user);
        if (!$gateway) {
            return self::back('failed');
        }
        self::saveKeys($gateway, $res);

        return self::back('activated');
    }

    /** Date of the last signed event received (called by the webhook after the signature check). */
    public static function webhookSeen(): void
    {
        $gateway = self::gateway();
        if ($gateway) {
            self::put($gateway, 'webhook_seen', (string) time());
        }
    }

    /** HTML of the "Connect with Blokbay" box and of the status panel, for the gateway settings page. */
    public static function panel(): HtmlString
    {
        if (!self::admin()) {
            return new HtmlString('');
        }
        $gateway = self::gateway();
        $core = self::core($gateway);
        $status = $core->status();
        $secret = self::setting($gateway, 'secret_key');
        $startUrl = route('extensions.gateways.blokbay.connect.start', ['t' => self::startToken()]);
        $html = '';
        if ('' !== $secret && !empty($status['connect'])) {
            $html .= $core->statusPanel($core->account($secret), (int) self::setting($gateway, 'webhook_seen'), (string) (parse_url(url('/'), PHP_URL_HOST) . (parse_url(url('/'), PHP_URL_PORT) ? ':' . parse_url(url('/'), PHP_URL_PORT) : '')), $startUrl);
        }
        $result = (string) session()->pull('blokbay_result', '');
        $box = $core->box('' !== $secret, self::setting($gateway, 'account_email'), $status, $startUrl, [
            'action' => route('extensions.gateways.blokbay.connect.express'),
            'fields' => '<input type="hidden" name="_token" value="' . BlokbayConnect::e(csrf_token()) . '">',
            'email' => (string) (Auth::user()->email ?? ''),
        ], $result);
        // Inside the Filament settings form a nested <form> is not allowed: the wallet-only form becomes a button that posts a new form.
        $box = str_replace(
            ['<form id="blokbay-express-form" method="post" action="', '</form>', '<button type="submit" class="btn btn-default button" id="blokbay-express-button">'],
            ['<div id="blokbay-express-form" data-action="', '</div>', '<button type="button" class="btn btn-default button" id="blokbay-express-button" onclick="' . BlokbayConnect::e(self::submitJs()) . '">'],
            $box
        );

        return new HtmlString($html . $box);
    }

    private static function submitJs(): string
    {
        return "var d=document.getElementById('blokbay-express-form'),f=document.createElement('form');f.method='post';f.action=d.getAttribute('data-action');"
            . "d.querySelectorAll('input').forEach(function(i){var c=document.createElement('input');c.type='hidden';c.name=i.name;c.value=i.value;f.appendChild(c)});"
            . 'document.body.appendChild(f);f.submit();';
    }

    /** Title and note of the manual keys section. */
    public static function advanced(): HtmlString
    {
        $a = self::core()->advanced();

        return new HtmlString('<strong>' . BlokbayConnect::e($a[0]) . '</strong><br>' . BlokbayConnect::e($a[1]));
    }
}
