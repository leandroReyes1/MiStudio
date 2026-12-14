<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ClientRepository;
use App\Repositories\PushSubscriptionRepository;
use App\Repositories\StaffRepository;

/**
 * Envío nativo de Web Push (RFC 8291 aes128gcm + RFC 8292 VAPID ES256)
 * en PHP 8.3 puro usando ext-openssl y ext-curl (sin dependencias externas).
 *
 * Compatible con Chrome, Edge, Android WebAPK, Firefox y Safari iOS 16.4+.
 */
final class WebPushService
{
    public function __construct(
        private readonly PushSubscriptionRepository $subs,
        private readonly StaffRepository $staff,
        private readonly ClientRepository $clients,
        private readonly string $publicKey,
        private readonly string $privateKey,
        private readonly string $subject = 'mailto:contacto@mistudio.style',
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->publicKey !== '' && $this->privateKey !== '';
    }

    public function publicKey(): string
    {
        return $this->publicKey;
    }

    /**
     * Envía Web Push al dueño (Admin) y al Staff correspondiente del tenant.
     *
     * @param array<string, mixed> $payload
     */
    public function sendToAdmins(
        int $tenantId,
        array $payload,
        ?int $assignedStaffId = null,
        bool $requireClientsPermission = false,
        string $urgency = 'normal',
        int $ttl = 86400,
    ): int {
        if (!$this->isConfigured()) {
            return 0;
        }

        try {
            $allowedStaffIds = [];
            if ($assignedStaffId !== null && $assignedStaffId > 0) {
                $allowedStaffIds[] = $assignedStaffId;
            }
            if ($requireClientsPermission) {
                foreach ($this->staff->all($tenantId) as $member) {
                    if (empty($member['auth_user_id'])) {
                        continue;
                    }
                    $perms = is_array($member['permissions'] ?? null) ? $member['permissions'] : [];
                    if (in_array('clients', $perms, true) || in_array('messages', $perms, true)) {
                        $allowedStaffIds[] = (int) $member['id'];
                    }
                }
            }

            $targets = $this->subs->listForAdminsAndStaff($tenantId, $allowedStaffIds);

            return $this->deliverBatch($targets, $payload, $urgency, $ttl);
        } catch (\Throwable $e) {
            error_log('[WebPushService::sendToAdmins] ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * Envía Web Push a un cliente (y sus fichas duplicadas por correo/teléfono en el mismo tenant).
     *
     * @param array<string, mixed> $payload
     */
    public function sendToClient(
        int $tenantId,
        int $clientId,
        array $payload,
        string $urgency = 'normal',
        int $ttl = 86400,
    ): int {
        if (!$this->isConfigured() || $clientId <= 0) {
            return 0;
        }

        try {
            $client = $this->clients->find($tenantId, $clientId);
            $ids = $client !== null ? $this->clients->relatedIds($tenantId, $client) : [$clientId];
            $targets = $this->subs->listForClients($tenantId, $ids);

            return $this->deliverBatch($targets, $payload, $urgency, $ttl);
        } catch (\Throwable $e) {
            error_log('[WebPushService::sendToClient] ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * @param list<array<string, mixed>> $targets
     * @param array<string, mixed>       $payload
     */
    private function deliverBatch(array $targets, array $payload, string $urgency, int $ttl = 86400): int
    {
        if ($targets === []) {
            return 0;
        }

        $json = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $sent = 0;

        foreach ($targets as $sub) {
            try {
                $status = $this->sendSingle(
                    (string) $sub['endpoint'],
                    (string) $sub['p256dh'],
                    (string) $sub['auth'],
                    $json,
                    $urgency,
                    $ttl,
                );
                if ($status >= 200 && $status < 300) {
                    $sent++;
                } elseif ($status === 404 || $status === 410) {
                    $this->subs->deleteById((int) $sub['id']);
                }
            } catch (\Throwable $e) {
                error_log('[WebPushService::sendSingle] ' . $e->getMessage());
            }
        }

        return $sent;
    }

    /** Cifra el payload (RFC 8291 aes128gcm) y lo envía con firma VAPID (RFC 8292). */
    private function sendSingle(string $endpoint, string $p256dhB64, string $authB64, string $payloadJson, string $urgency, int $ttl = 86400): int
    {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return 0;
        }
        $audience = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        $jwt = $this->createVapidJwt($audience);
        $encrypted = $this->encryptPayload($payloadJson, $p256dhB64, $authB64);

        $safeTtl = max(15, min(2419200, $ttl));
        $headers = [
            'Authorization: vapid t=' . $jwt . ', k=' . $this->publicKey,
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'TTL: ' . $safeTtl,
            'Urgency: ' . (in_array($urgency, ['very-low', 'low', 'normal', 'high'], true) ? $urgency : 'normal'),
            'Content-Length: ' . strlen($encrypted),
        ];

        $ch = curl_init($endpoint);
        if ($ch === false) {
            return 0;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $encrypted,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $code;
    }

    /** Genera JWT ES256 (RFC 8292) firmado con la llave privada VAPID P-256. */
    private function createVapidJwt(string $audience): string
    {
        $header = self::b64u((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::b64u((string) json_encode([
            'aud' => $audience,
            'exp' => time() + 12 * 3600,
            'sub' => $this->subject !== '' ? $this->subject : 'mailto:contacto@mistudio.style',
        ], JSON_UNESCAPED_SLASHES));

        $signingInput = $header . '.' . $claims;
        $privRaw = self::b64uDecode($this->privateKey);
        $pubRaw = self::b64uDecode($this->publicKey);
        $pem = self::ecPrivateKeyToPem($privRaw, $pubRaw);

        $derSig = '';
        if (!openssl_sign($signingInput, $derSig, $pem, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('No se pudo firmar el token VAPID con OpenSSL.');
        }

        $rawSig = self::derSignatureToP1363($derSig, 32);

        return $signingInput . '.' . self::b64u($rawSig);
    }

    /** Cifrado RFC 8291 (aes128gcm) compatible con todos los navegadores modernos. */
    private function encryptPayload(string $payload, string $userPublicKeyB64, string $userAuthB64): string
    {
        $uaPublic = self::b64uDecode($userPublicKeyB64);
        $authSecret = self::b64uDecode($userAuthB64);

        if (strlen($uaPublic) !== 65 || ord($uaPublic[0]) !== 4) {
            throw new \RuntimeException('Llave p256dh inválida.');
        }

        $ecCfg = [
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];
        $opensslCnf = self::findOpensslConfig();
        if ($opensslCnf !== null) {
            $ecCfg['config'] = $opensslCnf;
        }
        $localKey = openssl_pkey_new($ecCfg);
        if ($localKey === false) {
            throw new \RuntimeException('No se pudo generar llave efímera EC.');
        }

        $details = openssl_pkey_get_details($localKey);
        $x = str_pad((string) ($details['ec']['x'] ?? ''), 32, "\x00", STR_PAD_LEFT);
        $y = str_pad((string) ($details['ec']['y'] ?? ''), 32, "\x00", STR_PAD_LEFT);
        $asPublic = "\x04" . $x . $y;

        $uaPem = self::ecPublicKeyToPem($uaPublic);
        $sharedSecret = openssl_pkey_derive($uaPem, $localKey, 32);
        if ($sharedSecret === false) {
            throw new \RuntimeException('No se pudo derivar secreto ECDH.');
        }
        $sharedSecret = str_pad($sharedSecret, 32, "\x00", STR_PAD_LEFT);

        $salt = random_bytes(16);
        $keyInfo = "WebPush: info\x00" . $uaPublic . $asPublic;
        $ikm = hash_hkdf('sha256', $sharedSecret, 32, $keyInfo, $authSecret);

        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $plaintext = $payload . "\x02";
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ciphertext === false) {
            throw new \RuntimeException('Error al cifrar notificación AES-128-GCM.');
        }

        return $salt . pack('N', 4096) . chr(65) . $asPublic . $ciphertext . $tag;
    }

    /** Construye PEM X.509 SubjectPublicKeyInfo a partir de una llave pública P-256 sin comprimir (65 bytes). */
    private static function ecPublicKeyToPem(string $raw65): string
    {
        $prefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
        $der = $prefix . $raw65;

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** Construye PEM SEC1 EC PRIVATE KEY a partir de d (32 bytes) y pub (65 bytes) en prime256v1. */
    private static function ecPrivateKeyToPem(string $dRaw, string $pubRaw): string
    {
        $d = str_pad($dRaw, 32, "\x00", STR_PAD_LEFT);
        $pub = strlen($pubRaw) === 65 ? $pubRaw : '';

        // SEQUENCE { INTEGER 1, OCTET STRING d(32), [0] OID prime256v1, [1] BIT STRING pub(65) }
        $seq = "\x02\x01\x01"
            . "\x04\x20" . $d
            . hex2bin('a00a06082a8648ce3d030107');
        if ($pub !== '') {
            $seq .= "\xa1\x44\x03\x42\x00" . $pub;
        }
        $der = "\x30" . self::asn1Len(strlen($seq)) . $seq;

        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    /** Convierte firma ECDSA en DER (ASN.1 SEQUENCE de 2 INTEGERs) a formato fijo IEEE P1363 (r || s). */
    private static function derSignatureToP1363(string $der, int $partLen): string
    {
        $pos = 0;
        if (ord($der[$pos++]) !== 0x30) {
            throw new \RuntimeException('Firma DER inválida.');
        }
        $lenByte = ord($der[$pos++]);
        if (($lenByte & 0x80) !== 0) {
            $pos += ($lenByte & 0x7f);
        }

        $readInt = static function (string $buf, int &$offset) use ($partLen): string {
            if (ord($buf[$offset++]) !== 0x02) {
                throw new \RuntimeException('Entero ASN.1 esperado.');
            }
            $len = ord($buf[$offset++]);
            $val = substr($buf, $offset, $len);
            $offset += $len;
            $val = ltrim($val, "\x00");

            return str_pad($val, $partLen, "\x00", STR_PAD_LEFT);
        };

        $r = $readInt($der, $pos);
        $s = $readInt($der, $pos);

        return $r . $s;
    }

    private static function asn1Len(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }

        return chr(0x81) . chr($length);
    }

    public static function findOpensslConfig(): ?string
    {
        $candidates = array_filter([
            getenv('OPENSSL_CONF') ?: null,
            dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
            dirname(PHP_BINARY) . '/openssl.cnf',
            '/etc/ssl/openssl.cnf',
            '/usr/lib/ssl/openssl.cnf',
        ]);
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $b64u): string
    {
        $pad = strlen($b64u) % 4;
        if ($pad > 0) {
            $b64u .= str_repeat('=', 4 - $pad);
        }

        return (string) base64_decode(strtr($b64u, '-_', '+/'), true);
    }
}
