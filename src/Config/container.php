<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\PageController;
use App\Controllers\SuperAdminController;
use App\Middleware\ClientAuthMiddleware;
use App\Middlewares\CsrfOriginMiddleware;
use App\Middlewares\MockTenantMiddleware;
use App\Middlewares\OwnerAuthMiddleware;
use App\Middlewares\SecurityHeadersMiddleware;
use App\Middlewares\SuperAdminAuthMiddleware;
use App\Repositories\AppointmentRepository;
use App\Repositories\ClientRepository;
use App\Repositories\GalleryRepository;
use App\Repositories\GlobalUserRepository;
use App\Repositories\LoyaltyRepository;
use App\Repositories\MembershipRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\OnboardingRepository;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\PushSubscriptionRepository;
use App\Repositories\StaffRepository;
use App\Repositories\StaffScheduleRepository;
use App\Repositories\SubscriptionPlanRepository;
use App\Repositories\TenantRepository;
use App\Services\AppointmentService;
use App\Services\ClientAuthService;
use App\Services\ClientGoogleAuthService;
use App\Services\ExternalAuthClient;
use App\Services\IdAuthClient;
use App\Services\LoyaltyService;
use App\Services\MailerService;
use App\Services\MercadoPagoClient;
use App\Services\MercadoPagoService;
use App\Services\NotificationService;
use App\Services\OnboardingService;
use App\Services\StaffService;
use App\Services\SuperAdminService;
use App\Services\TenantMediaService;
use App\Services\TenantSettingsService;
use App\Services\TurnstileVerifier;
use App\Services\WebPushService;
use App\Support\BookingPolicy;
use App\Support\Crypto;
use App\Support\Transaction;
use App\Support\View;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Slim\Psr7\Factory\ResponseFactory;

use function DI\autowire;

/**
 * Definiciones de PHP-DI.
 *
 * Todo lo que no aparece aquí (Controllers, Services, Repositories) se
 * resuelve por autowiring a partir de los type-hints del constructor.
 */
return [
    // Factories para que PHP-DI compilado en producción lea .env en vivo y nunca guarde secretos en var/cache/di.
    'settings'  => static fn (): array => require __DIR__ . '/settings.php',
    'db.config' => static fn (): array => require __DIR__ . '/database.php',

    // Conexión única por request (lazy: solo se abre cuando alguien la pide).
    PDO::class => static function (ContainerInterface $c): PDO {
        $db = $c->get('db.config');

        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s;charset=%s',
            $db['driver'],
            $db['host'],
            $db['port'],
            $db['database'],
            $db['charset'],
        );

        $pdo = new PDO($dsn, $db['username'], $db['password'], $db['options']);
        $pdo->exec(sprintf(
            "SET NAMES %s COLLATE %s, time_zone = %s",
            $db['charset'],
            $db['collation'],
            $pdo->quote($db['timezone']),
        ));

        return $pdo;
    },

    ResponseFactoryInterface::class => autowire(ResponseFactory::class),

    View::class => static fn (ContainerInterface $c): View => new View($c->get('settings')['views']['path']),

    Crypto::class => static fn (ContainerInterface $c): Crypto => new Crypto(
        (string) ($c->get('settings')['crypto']['key'] ?? ''),
    ),

    ExternalAuthClient::class => static fn (ContainerInterface $c): ExternalAuthClient => new ExternalAuthClient(
        '',
        (string) ($c->get('settings')['auth_api']['service_key'] ?? ''),
    ),

    IdAuthClient::class => static fn (ContainerInterface $c): IdAuthClient => new IdAuthClient(
        (string) ($c->get('settings')['auth_api']['url'] ?? ''),
        (string) ($c->get('settings')['auth_api']['client_id'] ?? ''),
        (string) ($c->get('settings')['auth_api']['client_secret'] ?? ''),
        (string) ($c->get('settings')['auth_api']['service_key'] ?? ''),
        (string) ($c->get('settings')['auth_api']['jwks_url'] ?? ''),
        (string) ($c->get('settings')['auth_api']['jwks_cache'] ?? ''),
    ),

    AuthController::class => static fn (ContainerInterface $c): AuthController => new AuthController(
        $c->get(IdAuthClient::class),
        $c->get(TenantRepository::class),
        $c->get(StaffRepository::class),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        ($c->get('settings')['app']['env'] ?? 'production') === 'production',
        (string) ($c->get('settings')['app']['url'] ?? ''),
        (bool) ($c->get('settings')['tenant']['use_subdomains'] ?? false),
        (string) ($c->get('settings')['mail']['from_address'] ?? 'contacto@mistudio.style'),
    ),

    OwnerAuthMiddleware::class => static fn (ContainerInterface $c): OwnerAuthMiddleware => new OwnerAuthMiddleware(
        $c->get(IdAuthClient::class),
        $c->get(TenantRepository::class),
        $c->get(StaffRepository::class),
        $c->get(ResponseFactoryInterface::class),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        ($c->get('settings')['app']['env'] ?? 'production') === 'production',
        (string) ($c->get('settings')['app']['url'] ?? ''),
        (bool) ($c->get('settings')['tenant']['use_subdomains'] ?? false),
        (string) ($c->get('settings')['mail']['from_address'] ?? 'contacto@mistudio.style'),
    ),

    SecurityHeadersMiddleware::class => static fn (ContainerInterface $c): SecurityHeadersMiddleware => new SecurityHeadersMiddleware(
        $c->get(ResponseFactoryInterface::class),
        ($c->get('settings')['app']['env'] ?? 'production') === 'production',
    ),

    SuperAdminAuthMiddleware::class => static fn (ContainerInterface $c): SuperAdminAuthMiddleware => new SuperAdminAuthMiddleware(
        $c->get(IdAuthClient::class),
        $c->get(ResponseFactoryInterface::class),
        $c->get('settings')['superadmin']['emails'] ?? [],
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        ($c->get('settings')['app']['env'] ?? 'production') === 'production',
    ),

    SuperAdminService::class => static fn (ContainerInterface $c): SuperAdminService => new SuperAdminService(
        $c->get(TenantRepository::class),
        $c->get(PaymentRepository::class),
        $c->get(SubscriptionPlanRepository::class),
        $c->get(OnboardingService::class),
        $c->get(MercadoPagoService::class),
        $c->get(MercadoPagoClient::class),
        (string) ($c->get('settings')['app']['url'] ?? ''),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        (bool) ($c->get('settings')['tenant']['use_subdomains'] ?? false),
    ),

    SuperAdminController::class => static fn (ContainerInterface $c): SuperAdminController => new SuperAdminController(
        $c->get(SuperAdminService::class),
        $c->get(IdAuthClient::class),
        $c->get('settings')['superadmin']['emails'] ?? [],
        ($c->get('settings')['app']['env'] ?? 'production') === 'production',
    ),

    CsrfOriginMiddleware::class => static fn (ContainerInterface $c): CsrfOriginMiddleware => new CsrfOriginMiddleware(
        $c->get(ResponseFactoryInterface::class),
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
    ),

    StaffService::class => static fn (ContainerInterface $c): StaffService => new StaffService(
        $c->get(StaffRepository::class),
        $c->get(StaffScheduleRepository::class),
        $c->get(TenantRepository::class),
        $c->get(IdAuthClient::class),
        $c->get(Transaction::class),
        $c->get(BookingPolicy::class),
        (string) ($c->get('settings')['app']['url'] ?? ''),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
        ($c->get('settings')['app']['env'] ?? 'production') !== 'production',
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        (bool) ($c->get('settings')['tenant']['use_subdomains'] ?? false),
    ),

    MercadoPagoClient::class => static fn (ContainerInterface $c): MercadoPagoClient => new MercadoPagoClient(
        $c->get('settings')['mp'],
        ($c->get('settings')['app']['env'] ?? 'production') === 'production',
    ),

    TurnstileVerifier::class => static fn (ContainerInterface $c): TurnstileVerifier => new TurnstileVerifier(
        (string) ($c->get('settings')['turnstile']['site_key'] ?? ''),
        (string) ($c->get('settings')['turnstile']['secret_key'] ?? ''),
    ),

    MailerService::class => static fn (ContainerInterface $c): MailerService => new MailerService(
        (string) ($c->get('settings')['mail']['from_address'] ?? 'contacto@mistudio.style'),
        (string) ($c->get('settings')['mail']['from_name'] ?? 'MiStudio'),
        (string) ($c->get('settings')['mail']['log_path'] ?? (BASE_PATH . '/var/mail')),
        ($c->get('settings')['app']['env'] ?? 'production') !== 'production',
        (string) ($c->get('settings')['mail']['host'] ?? ''),
        (int) ($c->get('settings')['mail']['port'] ?? 465),
        (string) ($c->get('settings')['mail']['encryption'] ?? 'ssl'),
        (string) ($c->get('settings')['mail']['username'] ?? ''),
        (string) ($c->get('settings')['mail']['password'] ?? ''),
    ),

    OnboardingService::class => static fn (ContainerInterface $c): OnboardingService => new OnboardingService(
        $c->get(OnboardingRepository::class),
        $c->get(SubscriptionPlanRepository::class),
        $c->get(TenantRepository::class),
        $c->get(PaymentRepository::class),
        $c->get(IdAuthClient::class),
        $c->get(MercadoPagoClient::class),
        $c->get(MailerService::class),
        $c->get(Transaction::class),
        $c->get(BookingPolicy::class),
        (string) ($c->get('settings')['app']['url'] ?? ''),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
        ($c->get('settings')['app']['env'] ?? 'production') !== 'production',
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        (bool) ($c->get('settings')['tenant']['use_subdomains'] ?? false),
        $c->get(TurnstileVerifier::class),
    ),

    MercadoPagoService::class => static fn (ContainerInterface $c): MercadoPagoService => new MercadoPagoService(
        $c->get(MercadoPagoClient::class),
        $c->get(TenantRepository::class),
        $c->get(AppointmentRepository::class),
        $c->get(OrderRepository::class),
        $c->get(PaymentRepository::class),
        $c->get(SubscriptionPlanRepository::class),
        $c->get(OnboardingService::class),
        $c->get(IdAuthClient::class),
        $c->get(NotificationService::class),
        $c->get(Crypto::class),
        (string) ($c->get('settings')['jwt']['secret'] ?? ''),
        (string) ($c->get('settings')['app']['url'] ?? ''),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
        ($c->get('settings')['app']['env'] ?? 'production') !== 'production',
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        (bool) ($c->get('settings')['tenant']['use_subdomains'] ?? false),
    ),

    TenantMediaService::class => static fn (ContainerInterface $c): TenantMediaService => new TenantMediaService(
        $c->get(TenantRepository::class),
        $c->get(TenantSettingsService::class),
        $c->get(GalleryRepository::class),
        $c->get(StaffRepository::class),
        $c->get('settings')['paths']['public'],
        $c->get('settings')['app']['base_path'],
    ),

    LoyaltyService::class => static fn (ContainerInterface $c): LoyaltyService => new LoyaltyService(
        $c->get(LoyaltyRepository::class),
        $c->get(\App\Repositories\ServiceRepository::class),
        $c->get(AppointmentRepository::class),
        (string) ($c->get('settings')['paths']['public'] ?? ''),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
    ),

    PageController::class => static fn (ContainerInterface $c): PageController => new PageController(
        $c->get(View::class),
        $c->get('settings'),
        $c->get(TenantRepository::class),
    ),

    ClientGoogleAuthService::class => static fn (ContainerInterface $c): ClientGoogleAuthService => new ClientGoogleAuthService(
        $c->get(ClientRepository::class),
        $c->get(GlobalUserRepository::class),
        $c->get(AppointmentRepository::class),
        $c->get(TenantRepository::class),
        $c->get(BookingPolicy::class),
        (string) ($c->get('settings')['client_auth']['google_client_id'] ?? ''),
        (string) ($c->get('settings')['client_auth']['google_client_secret'] ?? ''),
        (string) ($c->get('settings')['client_auth']['google_redirect_uri'] ?? ''),
        (string) ($c->get('settings')['client_auth']['jwt_secret'] ?? ''),
        (int) ($c->get('settings')['client_auth']['session_ttl_days'] ?? 30),
        (string) ($c->get('settings')['client_auth']['jwks_cache'] ?? ''),
        (string) ($c->get('settings')['client_auth']['handoff_cache_dir'] ?? ''),
        (string) ($c->get('settings')['app']['url'] ?? ''),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        (bool) ($c->get('settings')['tenant']['use_subdomains'] ?? false),
        (string) ($c->get('settings')['jwt']['secret'] ?? ''),
    ),

    ClientAuthMiddleware::class => static fn (ContainerInterface $c): ClientAuthMiddleware => new ClientAuthMiddleware(
        $c->get(ClientGoogleAuthService::class),
        $c->get(ResponseFactoryInterface::class),
    ),

    ClientAuthService::class => static fn (ContainerInterface $c): ClientAuthService => new ClientAuthService(
        $c->get(ClientRepository::class),
        $c->get(GlobalUserRepository::class),
        $c->get(AppointmentRepository::class),
        $c->get(AppointmentService::class),
        $c->get(ExternalAuthClient::class),
        $c->get(MailerService::class),
        $c->get(BookingPolicy::class),
        (string) ($c->get('settings')['jwt']['secret'] ?? ''),
        (string) ($c->get('settings')['client_auth']['google_client_id'] ?? ''),
        (string) ($c->get('settings')['app']['base_path'] ?? ''),
        ($c->get('settings')['app']['env'] ?? 'production') !== 'production',
        (string) ($c->get('settings')['app']['url'] ?? ''),
        (string) ($c->get('settings')['tenant']['base_domain'] ?? ''),
        (bool) ($c->get('settings')['tenant']['use_subdomains'] ?? false),
        $c->get(ClientGoogleAuthService::class),
    ),

    WebPushService::class => static fn (ContainerInterface $c): WebPushService => new WebPushService(
        $c->get(PushSubscriptionRepository::class),
        $c->get(StaffRepository::class),
        $c->get(ClientRepository::class),
        (string) ($c->get('settings')['vapid']['public_key'] ?? ''),
        (string) ($c->get('settings')['vapid']['private_key'] ?? ''),
        (string) ($c->get('settings')['vapid']['subject'] ?? 'mailto:contacto@mistudio.style'),
    ),

    NotificationService::class => static fn (ContainerInterface $c): NotificationService => new NotificationService(
        $c->get(NotificationRepository::class),
        $c->get(AppointmentRepository::class),
        (string) ($c->get('settings')['jwt']['secret'] ?? ''),
        $c->get(WebPushService::class),
    ),

    BookingPolicy::class => static function (ContainerInterface $c): BookingPolicy {
        $settings = $c->get('settings');

        return new BookingPolicy(
            slotInterval: $settings['booking']['slot_interval'],
            minNoticeMinutes: $settings['booking']['min_notice_minutes'],
            maxDaysAhead: $settings['booking']['max_days_ahead'],
            countryCode: $settings['booking']['country_code'],
            currency: $settings['app']['currency'],
            timezone: $settings['app']['timezone'],
        );
    },

    // Al conectar la API real de autenticación, solo se reemplaza esta entrada
    // por un JwtTenantMiddleware que publique los mismos atributos en el Request.
    MockTenantMiddleware::class => static fn (ContainerInterface $c): MockTenantMiddleware => new MockTenantMiddleware(
        $c->get(TenantRepository::class),
        $c->get(ResponseFactoryInterface::class),
        $c->get('settings')['tenant'] + [
            'control_subdomain' => $c->get('settings')['superadmin']['subdomain'] ?? 'control',
        ],
    ),
];
