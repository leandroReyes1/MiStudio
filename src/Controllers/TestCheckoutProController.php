<?php

declare(strict_types=1);

namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Ruta temporal y 100% aislada para certificar Checkout Pro (API de Preferences)
 * con las credenciales de la app `pruebaMiStudio` (MP_CHECKOUT_PRO_*).
 *
 * NO utiliza OnboardingService ni afecta OAuth ni cobros de estudios.
 * Para eliminarla tras la certificación: borrar este archivo, sus 2 rutas en routes.php
 * y '/test-checkout-pro' en MockTenantMiddleware::PLATFORM_PREFIXES.
 */
final class TestCheckoutProController extends Controller
{
    private const DEFAULT_INTEGRATOR_ID = 'dev_24c65fb163bf11ea96500242ac130004';

    private const KNOWN_PAYMENT_TYPES = [
        'ticket', 'atm', 'bank_transfer', 'credit_card', 'debit_card',
        'prepaid_card', 'digital_currency', 'digital_wallet', 'voucher_card', 'crypto_transfer',
    ];

    /** GET /test-checkout-pro (vista inicial y retorno success/failure/pending) */
    public function index(Request $request, Response $response): Response
    {
        $q = $request->getQueryParams();
        $result = isset($q['result']) ? strtolower(trim((string) $q['result'])) : null;
        $paymentId = trim((string) ($q['payment_id'] ?? $q['collection_id'] ?? ''));
        $status = trim((string) ($q['status'] ?? $q['collection_status'] ?? ''));
        $preferenceId = trim((string) ($q['preference_id'] ?? ''));
        $externalRef = trim((string) ($q['external_reference'] ?? ''));
        $merchantOrderId = trim((string) ($q['merchant_order_id'] ?? ''));

        if ($paymentId !== '') {
            error_log(sprintf(
                '[CheckoutPro Cert Return] result=%s status=%s payment_id=%s preference_id=%s external_reference=%s',
                (string) $result,
                $status,
                $paymentId,
                $preferenceId,
                $externalRef,
            ));
        }

        $html = $this->renderPage($request, [
            'result'            => $result,
            'payment_id'        => $paymentId,
            'status'            => $status,
            'preference_id'     => $preferenceId,
            'external_ref'      => $externalRef,
            'merchant_order_id' => $merchantOrderId,
            'query'             => $q,
            'error'             => null,
        ]);

        $response->getBody()->write($html);

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    /** POST /test-checkout-pro/create — Crea preferencia en MP y redirige a init_point */
    public function create(Request $request, Response $response): Response
    {
        $accessToken = $this->env('MP_CHECKOUT_PRO_ACCESS_TOKEN');
        if ($accessToken === '') {
            $html = $this->renderPage($request, [
                'error' => 'Falta configurar MP_CHECKOUT_PRO_ACCESS_TOKEN en el archivo .env del servidor.',
            ]);
            $response->getBody()->write($html);

            return $response->withStatus(500)->withHeader('Content-Type', 'text/html; charset=utf-8');
        }

        $body = $this->input($request);
        $rawAmount = isset($body['amount']) && is_numeric($body['amount']) ? (float) $body['amount'] : 10.00;
        $amount = max(1.00, round($rawAmount, 2));
        $payerEmail = trim((string) ($body['payer_email'] ?? ''));

        $integratorId = trim((string) ($body['integrator_id'] ?? ''))
            ?: ($this->env('MP_CHECKOUT_PRO_INTEGRATOR_ID') ?: self::DEFAULT_INTEGRATOR_ID);
        $rawInstallments = isset($body['installments']) && is_numeric($body['installments'])
            ? (int) $body['installments']
            : (int) ($this->env('MP_CHECKOUT_PRO_MAX_INSTALLMENTS') ?: 6);
        $maxInstallments = max(1, min(24, $rawInstallments));

        $rawExcludedMethods = array_key_exists('excluded_payment_methods', $body)
            ? trim((string) $body['excluded_payment_methods'])
            : ($this->env('MP_CHECKOUT_PRO_EXCLUDED_METHOD') ?: 'amex');
        $rawExcludedTypes = array_key_exists('excluded_payment_types', $body)
            ? trim((string) $body['excluded_payment_types'])
            : $this->env('MP_CHECKOUT_PRO_EXCLUDED_TYPE');

        $excludedMethods = [];
        $excludedTypes = [];
        foreach (explode(',', $rawExcludedMethods) as $m) {
            $id = strtolower(trim($m));
            if ($id === '' || preg_match('/^[a-z0-9_-]+$/', $id) !== 1) {
                continue;
            }
            if (in_array($id, self::KNOWN_PAYMENT_TYPES, true)) {
                $excludedTypes[$id] = ['id' => $id];
            } else {
                $excludedMethods[$id] = ['id' => $id];
            }
        }
        foreach (explode(',', $rawExcludedTypes) as $t) {
            $id = strtolower(trim($t));
            if ($id !== '' && preg_match('/^[a-z0-9_-]+$/', $id) === 1) {
                $excludedTypes[$id] = ['id' => $id];
            }
        }

        $origin = $this->requestOrigin($request);
        $basePath = rtrim($this->env('APP_BASE_PATH'), '/');
        $returnBase = $origin . $basePath . '/test-checkout-pro';
        $pictureUrl = $origin . $basePath . '/assets/brand/MiStudio-1-dorado-sobre-negro.png';
        $webhookUrl = $this->env('MP_WEBHOOK_URL');
        if ($webhookUrl === '' && str_starts_with($origin, 'https://')) {
            $webhookUrl = $origin . $basePath . '/api/mp/webhooks';
        }

        $externalRef = 'cert-pro-' . date('YmdHis') . '-' . random_int(100, 999);
        $paymentMethods = ['installments' => $maxInstallments];
        if ($excludedMethods !== []) {
            $paymentMethods['excluded_payment_methods'] = array_values($excludedMethods);
        }
        if ($excludedTypes !== []) {
            $paymentMethods['excluded_payment_types'] = array_values($excludedTypes);
        }

        $payload = [
            'items' => [[
                'id'          => 'cert-checkout-pro-01',
                'title'       => 'Prueba Certificación Checkout Pro · MiStudio',
                'description' => 'Pago de prueba para certificación de Checkout Pro (pruebaMiStudio)',
                'picture_url' => $pictureUrl,
                'category_id' => 'services',
                'quantity'    => 1,
                'currency_id' => 'MXN',
                'unit_price'  => $amount,
            ]],
            'payment_methods'      => $paymentMethods,
            'back_urls'            => [
                'success' => $returnBase . '?result=success',
                'failure' => $returnBase . '?result=failure',
                'pending' => $returnBase . '?result=pending',
            ],
            'auto_return'          => 'approved',
            'external_reference'   => $externalRef,
            'statement_descriptor' => 'MISTUDIO',
        ];
        if ($payerEmail !== '' && filter_var($payerEmail, FILTER_VALIDATE_EMAIL) !== false) {
            $payload['payer'] = ['email' => strtolower($payerEmail)];
        }
        if ($webhookUrl !== '' && str_starts_with($webhookUrl, 'https://')) {
            $payload['notification_url'] = $webhookUrl;
        }

        $ch = curl_init('https://api.mercadopago.com/checkout/preferences');
        if ($ch === false) {
            $html = $this->renderPage($request, ['error' => 'No se pudo inicializar cURL hacia Mercado Pago.']);
            $response->getBody()->write($html);

            return $response->withStatus(502)->withHeader('Content-Type', 'text/html; charset=utf-8');
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . $accessToken,
        ];
        if ($integratorId !== '' && !str_starts_with($integratorId, '[')) {
            $headers[] = 'x-integrator-id: ' . $integratorId;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            $html = $this->renderPage($request, ['error' => 'Error de red con Mercado Pago: ' . $curlErr]);
            $response->getBody()->write($html);

            return $response->withStatus(502)->withHeader('Content-Type', 'text/html; charset=utf-8');
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded) || $httpCode >= 400 || empty($decoded['init_point'])) {
            error_log(sprintf('[CheckoutPro Cert Error] HTTP %d => %s', $httpCode, (string) $raw));
            $msg = is_array($decoded)
                ? (string) ($decoded['message'] ?? $decoded['error'] ?? ('HTTP ' . $httpCode))
                : ('HTTP ' . $httpCode);
            $html = $this->renderPage($request, [
                'error' => 'Mercado Pago rechazó la creación de la preferencia: ' . $msg . ' (' . substr((string) $raw, 0, 300) . ')',
            ]);
            $response->getBody()->write($html);

            return $response->withStatus(422)->withHeader('Content-Type', 'text/html; charset=utf-8');
        }

        $prefId = (string) ($decoded['id'] ?? '');
        $initPoint = (string) $decoded['init_point'];
        error_log(sprintf('[CheckoutPro Cert Preference] id=%s ref=%s amount=%.2f init_point=%s', $prefId, $externalRef, $amount, $initPoint));

        return $response->withStatus(302)->withHeader('Location', $initPoint);
    }

    /** @param array<string, mixed> $state */
    private function renderPage(Request $request, array $state): string
    {
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $basePath = rtrim($this->env('APP_BASE_PATH'), '/');
        $pubKey = $this->env('MP_CHECKOUT_PRO_PUBLIC_KEY');
        $hasToken = $this->env('MP_CHECKOUT_PRO_ACCESS_TOKEN') !== '';
        $result = (string) ($state['result'] ?? '');
        $paymentId = (string) ($state['payment_id'] ?? '');
        $status = (string) ($state['status'] ?? '');
        $prefId = (string) ($state['preference_id'] ?? '');
        $externalRef = (string) ($state['external_ref'] ?? '');
        $merchantOrderId = (string) ($state['merchant_order_id'] ?? '');
        $error = $state['error'] ?? null;
        $hasReturn = $result !== '' || $paymentId !== '' || $status !== '';

        $statusBanner = '';
        if ($hasReturn) {
            $isOk = $result === 'success' || $status === 'approved';
            $isPending = $result === 'pending' || $status === 'in_process' || $status === 'pending';
            $bg = $isOk ? '#ECFDF5;border-color:#A7F3D0;color:#065F46' : ($isPending ? '#FFFBEB;border-color:#FDE68A;color:#92400E' : '#FFF1F2;border-color:#FECDD3;color:#9F1239');
            $heading = $isOk ? '¡Pago recibido (Checkout Pro)!' : ($isPending ? 'Pago en proceso / pendiente' : 'Pago no completado o rechazado');

            $pidBlock = $paymentId !== ''
                ? '<div style="margin-top:14px;padding:14px;border-radius:14px;background:#FFFFFF;border:1px dashed #10B981;">'
                  . '<div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#64748B;">payment_id (para portal de certificación)</div>'
                  . '<div style="margin-top:6px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">'
                  . '<code id="cert-payment-id" style="font-size:22px;font-weight:800;color:#047857;word-break:break-all;">' . $e($paymentId) . '</code>'
                  . '<button type="button" onclick="copyPid()" id="copy-btn" style="cursor:pointer;border:0;border-radius:10px;background:#121214;color:#FAF8F5;padding:9px 16px;font-size:12px;font-weight:700;">Copiar payment_id</button>'
                  . '</div></div>'
                : '<p style="margin-top:10px;font-size:13px;">No se recibió parámetro <code>payment_id</code> en la URL de retorno.</p>';

            $metaRows = [];
            if ($status !== '') {
                $metaRows[] = '<span><strong>status:</strong> ' . $e($status) . '</span>';
            }
            if ($prefId !== '') {
                $metaRows[] = '<span><strong>preference_id:</strong> ' . $e($prefId) . '</span>';
            }
            if ($externalRef !== '') {
                $metaRows[] = '<span><strong>external_reference:</strong> ' . $e($externalRef) . '</span>';
            }
            if ($merchantOrderId !== '') {
                $metaRows[] = '<span><strong>merchant_order_id:</strong> ' . $e($merchantOrderId) . '</span>';
            }
            $metaHtml = $metaRows !== []
                ? '<div style="margin-top:12px;display:flex;flex-wrap:wrap;gap:10px;font-size:12px;opacity:.9;">' . implode(' · ', $metaRows) . '</div>'
                : '';

            $statusBanner = '<div style="margin-bottom:20px;padding:18px;border-radius:18px;border:1px solid;background:' . $bg . ';">'
                . '<div style="font-size:18px;font-weight:800;">' . $e($heading) . '</div>'
                . $pidBlock
                . $metaHtml
                . '</div>';
        }

        $errorBanner = is_string($error) && $error !== ''
            ? '<div style="margin-bottom:18px;padding:14px;border-radius:14px;background:#FFF1F2;border:1px solid #FECDD3;color:#9F1239;font-size:13px;font-weight:600;">' . $e($error) . '</div>'
            : '';

        $pkPreview = $pubKey !== '' ? substr($pubKey, 0, 22) . '…' : 'No configurada';
        $tokenStatus = $hasToken ? '<span style="color:#047857;font-weight:700;">Configurado ✓</span>' : '<span style="color:#BE123C;font-weight:700;">Falta en .env ✗</span>';
        $defaultIntegrator = $this->env('MP_CHECKOUT_PRO_INTEGRATOR_ID') ?: self::DEFAULT_INTEGRATOR_ID;
        $defaultInstallments = (int) ($this->env('MP_CHECKOUT_PRO_MAX_INSTALLMENTS') ?: 6);
        $defaultExcluded = $this->env('MP_CHECKOUT_PRO_EXCLUDED_METHOD') ?: 'amex';
        $defaultExcludedType = $this->env('MP_CHECKOUT_PRO_EXCLUDED_TYPE');

        return '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<title>Certificación Checkout Pro · MiStudio</title></head>'
            . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;background:#FAF8F5;color:#1E1E1E;font-family:Inter,system-ui,-apple-system,sans-serif;">'
            . '<div style="width:100%;max-width:560px;background:#FFFFFF;border:1px solid #E5E7EB;border-radius:24px;padding:28px;box-shadow:0 20px 45px -20px rgba(0,0,0,.15);">'
            . '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;border-bottom:1px solid #F1F5F9;padding-bottom:16px;margin-bottom:18px;">'
            . '<div><span style="display:inline-block;padding:3px 10px;border-radius:999px;background:#F3ECE1;color:#8C6F47;font-size:11px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;">Ruta temporal aislada</span>'
            . '<h1 style="margin:8px 0 0;font-size:22px;font-weight:800;">Certificación Checkout Pro</h1></div>'
            . '<a href="' . $e($basePath . '/test-checkout-pro') . '" style="font-size:12px;font-weight:700;color:#8C6F47;text-decoration:none;">Reiniciar</a></div>'
            . $statusBanner
            . $errorBanner
            . '<div style="padding:14px;border-radius:14px;background:#F8FAFC;border:1px solid #E2E8F0;font-size:12px;color:#475569;margin-bottom:18px;line-height:1.6;">'
            . '<div><strong>App:</strong> pruebaMiStudio (aislada de suscripciones y estudios)</div>'
            . '<div><strong>Public Key:</strong> <code>' . $e($pkPreview) . '</code></div>'
            . '<div><strong>Access Token:</strong> ' . $tokenStatus . '</div>'
            . '<div><strong>picture_url:</strong> <code>/assets/brand/MiStudio-1-dorado-sobre-negro.png</code></div>'
            . '</div>'
            . '<form method="POST" action="' . $e($basePath . '/test-checkout-pro/create') . '" style="display:grid;gap:14px;">'
            . '<div><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">x-integrator-id (de tu evaluación Mercado Pago)</label>'
            . '<input type="text" name="integrator_id" value="' . $e($defaultIntegrator) . '" placeholder="dev_24c65fb163bf11ea96500242ac130004" style="width:100%;box-sizing:border-box;padding:11px 14px;border-radius:12px;border:1px solid #CBD5E1;font-size:13px;font-family:monospace;"></div>'
            . '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">'
            . '<div><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">excluded_payment_methods (marcas)</label>'
            . '<input type="text" name="excluded_payment_methods" value="' . $e($defaultExcluded) . '" placeholder="ej. amex, visa, master" style="width:100%;box-sizing:border-box;padding:11px 14px;border-radius:12px;border:1px solid #CBD5E1;font-size:14px;"></div>'
            . '<div><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">excluded_payment_types (tipos)</label>'
            . '<input type="text" name="excluded_payment_types" value="' . $e($defaultExcludedType) . '" placeholder="ej. atm, ticket" style="width:100%;box-sizing:border-box;padding:11px 14px;border-radius:12px;border:1px solid #CBD5E1;font-size:14px;"></div>'
            . '</div>'
            . '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">'
            . '<div><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">Máx. cuotas</label>'
            . '<input type="number" name="installments" min="1" max="24" value="' . $defaultInstallments . '" required style="width:100%;box-sizing:border-box;padding:11px 12px;border-radius:12px;border:1px solid #CBD5E1;font-size:14px;font-weight:700;"></div>'
            . '<div><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">Monto (MXN)</label>'
            . '<input type="number" name="amount" step="0.01" min="1" value="10.00" required style="width:100%;box-sizing:border-box;padding:11px 12px;border-radius:12px;border:1px solid #CBD5E1;font-size:14px;font-weight:700;"></div>'
            . '<div><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">Correo (opc.)</label>'
            . '<input type="email" name="payer_email" placeholder="cliente@mail.com" style="width:100%;box-sizing:border-box;padding:11px 12px;border-radius:12px;border:1px solid #CBD5E1;font-size:13px;"></div>'
            . '</div>'
            . '<button type="submit" style="cursor:pointer;width:100%;border:0;border-radius:14px;background:#C5A880;color:#121214;padding:14px 18px;font-size:15px;font-weight:800;box-shadow:0 10px 24px -10px rgba(197,168,128,.75);">Ir a Checkout Pro (Mercado Pago) →</button>'
            . '</form>'
            . '<p style="margin:16px 0 0;font-size:11px;color:#94A3B8;text-align:center;">Envía x-integrator-id, picture_url, installments, excluded_payment_methods y notification_url al crear la preferencia.</p>'
            . '</div>'
            . '<script>function copyPid(){var el=document.getElementById("cert-payment-id");if(!el)return;navigator.clipboard.writeText(el.textContent.trim()).then(function(){var b=document.getElementById("copy-btn");if(b){b.textContent="¡Copiado ✓!";setTimeout(function(){b.textContent="Copiar payment_id";},2000);}});}</script>'
            . '</body></html>';
    }

    private function env(string $key): string
    {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return is_string($val) ? trim($val) : '';
    }

    private function requestOrigin(Request $request): string
    {
        $proto = strtolower(trim($request->getHeaderLine('X-Forwarded-Proto')));
        if ($proto !== 'http' && $proto !== 'https') {
            $proto = strtolower($request->getUri()->getScheme()) ?: 'https';
        }
        $host = trim($request->getHeaderLine('X-Forwarded-Host'));
        if ($host === '') {
            $host = trim($request->getUri()->getHost());
            $port = $request->getUri()->getPort();
            if ($port !== null && !in_array($port, [80, 443], true)) {
                $host .= ':' . $port;
            }
        }
        if ($host === '') {
            return rtrim($this->env('APP_URL') ?: 'https://mistudio.style', '/');
        }

        return $proto . '://' . $host;
    }
}
