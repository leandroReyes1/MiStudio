<?php

declare(strict_types=1);

use App\Controllers\Admin\AlertsController;
use App\Controllers\Admin\AppointmentController;
use App\Controllers\Admin\CallController as AdminCallController;
use App\Controllers\Admin\ChatController as AdminChatController;
use App\Controllers\Admin\ClientController;
use App\Controllers\Admin\GalleryController;
use App\Controllers\Admin\LoyaltyController;
use App\Controllers\Admin\MembershipController;
use App\Controllers\Admin\OrderController as AdminOrderController;
use App\Controllers\Admin\ProductController;
use App\Controllers\Admin\PromotionController;
use App\Controllers\Admin\ReviewController as AdminReviewController;
use App\Controllers\Admin\ServiceController;
use App\Controllers\Admin\SettingsController;
use App\Controllers\Admin\StaffController;
use App\Controllers\AuthController;
use App\Controllers\MercadoPagoController;
use App\Controllers\OnboardingController;
use App\Controllers\PageController;
use App\Controllers\PushController;
use App\Controllers\SuperAdminController;
use App\Controllers\Portal\BookingController;
use App\Controllers\Portal\ClientAuthController;
use App\Controllers\Portal\ClientGoogleAuthController;
use App\Controllers\Portal\LoyaltyMembershipController;
use App\Controllers\Portal\OrderController as PortalOrderController;
use App\Controllers\Portal\PortalController;
use App\Controllers\Portal\ReviewController as PortalReviewController;
use App\Middleware\ClientAuthMiddleware;
use App\Middlewares\OwnerAuthMiddleware;
use App\Middlewares\RateLimitMiddleware;
use App\Middlewares\RoleMiddleware;
use App\Middlewares\StaffPermissionMiddleware;
use App\Middlewares\SuperAdminAuthMiddleware;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/*
 * Nota: los closures de rutas/grupos NO pueden ser `static` porque Slim
 * los vincula al contenedor ($this).
 */
return static function (App $app): void {
    // ---------------------------------------------------------------------
    // Vistas (HTML + Tailwind + Alpine.js) que consumen la API
    // ---------------------------------------------------------------------
    $app->get('/', [PageController::class, 'portal']);
    $app->get('/admin[/]', [PageController::class, 'admin'])->add(OwnerAuthMiddleware::class);
    $app->get('/admin/login[/]', [PageController::class, 'login']);
    $app->get('/admin/change-password[/]', [PageController::class, 'changePassword'])->add(OwnerAuthMiddleware::class);
    $app->get('/s/{slug:[a-z0-9][a-z0-9-]*}[/]', [PageController::class, 'portal']);
    $app->get('/s/{slug:[a-z0-9][a-z0-9-]*}/admin[/]', [PageController::class, 'admin'])->add(OwnerAuthMiddleware::class);
    $app->get('/s/{slug:[a-z0-9][a-z0-9-]*}/admin/login[/]', [PageController::class, 'login']);
    $app->get('/s/{slug:[a-z0-9][a-z0-9-]*}/admin/change-password[/]', [PageController::class, 'changePassword'])->add(OwnerAuthMiddleware::class);
    $app->get('/s/{slug:[a-z0-9][a-z0-9-]*}/login[/]', [PageController::class, 'login']);
    $app->get('/mistudio[/]', [PageController::class, 'onboarding']);
    $app->get('/registro[/]', [PageController::class, 'onboarding']);
    $app->get('/suscripcion[/]', [PageController::class, 'onboarding']);
    $app->get('/dossier[/]', [PageController::class, 'dossier']);
    $app->get('/manual[/]', [PageController::class, 'adminManual']);
    $app->get('/manual/admin[/]', [PageController::class, 'adminManual']);
    $app->get('/control[/]', [PageController::class, 'superadmin']);
    $app->get('/login[/]', [PageController::class, 'login']);
    $app->get('/change-password[/]', [PageController::class, 'changePassword'])->add(OwnerAuthMiddleware::class);
    $app->get('/forgot-password[/]', [PageController::class, 'forgotPassword']);
    $app->get('/reset-password[/]', [PageController::class, 'resetPassword']);
    $app->get('/manifest.webmanifest', [PageController::class, 'manifest']);
    $app->get('/manifest.json', [PageController::class, 'manifest']);
    $app->get('/admin/manifest.webmanifest', [PageController::class, 'adminManifest']);
    $app->get('/admin/manifest.json', [PageController::class, 'adminManifest']);
    $app->get('/s/{slug:[a-z0-9][a-z0-9-]*}/admin/manifest.webmanifest', [PageController::class, 'adminManifest']);
    $app->get('/apple-touch-icon.png', [PageController::class, 'appleTouchIcon']);
    $app->get('/pwa-icon-{size:180|192|512}.png', [PageController::class, 'pwaIcon']);
    $app->get('/pwa-icon/{size:180|192|512}.png', [PageController::class, 'pwaIcon']);
    $app->get('/robots.txt', [PageController::class, 'robotsTxt']);
    $app->get('/sitemap.xml', [PageController::class, 'sitemapXml']);
    $app->get('/api/app-version', [PageController::class, 'appVersion']);
    $app->get('/api/push/vapid-public-key', [PushController::class, 'vapidPublicKey']);
    $app->post('/api/push/subscribe', [PushController::class, 'subscribe']);
    $app->post('/api/push/unsubscribe', [PushController::class, 'unsubscribe']);

    // ---------------------------------------------------------------------
    // Proxy de Autenticación de Dueños y Staff -> ID (https://id.leanjr.tech)
    // Expuesto en /auth/* y /api/auth/* para compatibilidad completa.
    // ---------------------------------------------------------------------
    $registerAuthRoutes = function (RouteCollectorProxy $group): void {
        $group->post('/login', [AuthController::class, 'login']);
        $group->post('/refresh', [AuthController::class, 'refresh']);
        $group->post('/logout', [AuthController::class, 'logout']);
        $group->post('/logout-all', [AuthController::class, 'logoutAll']);
        $group->get('/me', [AuthController::class, 'me']);
        $group->post('/change-password', [AuthController::class, 'changePassword']);
        $group->post('/request-email-change', [AuthController::class, 'requestEmailChange']);
        $group->post('/confirm-email-change', [AuthController::class, 'confirmEmailChange']);
        $group->patch('/recovery-email', [AuthController::class, 'updateRecoveryEmail']);
        $group->post('/forgot-password', [AuthController::class, 'forgotPassword']);
        $group->post('/reset-password', [AuthController::class, 'resetPassword']);
    };
    $app->group('/auth', $registerAuthRoutes);
    $app->group('/api/auth', $registerAuthRoutes);

    // ---------------------------------------------------------------------
    // Plataforma B2B: Onboarding, Suscripciones, OAuth Callback y Webhooks MP
    // ---------------------------------------------------------------------
    $app->group('/api/onboarding', function (RouteCollectorProxy $group): void {
        $group->get('/config', [OnboardingController::class, 'config']);
        $group->post('/register', [OnboardingController::class, 'register'])
            ->add(new RateLimitMiddleware('onb_register', 3, 3600, 'Has superado el límite de registros permitidos por hora. Intenta de nuevo más tarde.'));
        $group->post('/renew/start', [OnboardingController::class, 'startRenewal'])
            ->add(new RateLimitMiddleware('onb_renew', 6, 3600, 'Demasiados intentos de renovación. Intenta más tarde.'));
        $group->post('/{id:[0-9]+}/verify-otp', [OnboardingController::class, 'verifyOtp'])
            ->add(new RateLimitMiddleware('onb_verify_otp', 10, 3600, 'Demasiados intentos de verificación de código. Intenta más tarde.'));
        $group->post('/{id:[0-9]+}/resend-otp', [OnboardingController::class, 'resendOtp'])
            ->add(new RateLimitMiddleware('onb_resend_otp', 3, 3600, 'Límite de reenvíos de código alcanzado (máx. 3 por hora).'));
        $group->patch('/{id:[0-9]+}/plan', [OnboardingController::class, 'selectPlan']);
        $group->post('/{id:[0-9]+}/pay/subscription', [OnboardingController::class, 'paySubscription']);
        $group->post('/{id:[0-9]+}/pay/preapproval-checkout', [OnboardingController::class, 'createPreapprovalCheckout']);
        $group->post('/{id:[0-9]+}/pay/preapproval-sync', [OnboardingController::class, 'syncPreapprovalCheckout']);
        $group->post('/{id:[0-9]+}/start-trial', [OnboardingController::class, 'startTrial'])
            ->add(new RateLimitMiddleware('onb_start_trial', 2, 86400, 'Has alcanzado el límite de activaciones de prueba gratuita desde tu conexión.'));
        $group->post('/{id:[0-9]+}/pay/spei', [OnboardingController::class, 'paySpei']);
        $group->get('/{id:[0-9]+}/status', [OnboardingController::class, 'status']);
    });

    $app->post('/api/platform/courtesy-provision', [OnboardingController::class, 'provisionCourtesy']);
    $app->patch('/api/platform/tenants/{id:[0-9]+}/subscription-status', [OnboardingController::class, 'updateSubscriptionStatus']);
    $app->get('/api/mp/oauth/callback', [MercadoPagoController::class, 'oauthCallback']);
    $app->post('/api/mp/sync-plans', [MercadoPagoController::class, 'syncPlans']);
    $app->post('/api/mp/webhooks', [MercadoPagoController::class, 'webhook']);

    // Panel privado MiStudio Control (https://control.mistudio.style) — cookies aisladas + ID + SUPERADMIN_EMAILS
    $app->post('/api/superadmin/login', [SuperAdminController::class, 'login']);
    $app->post('/api/superadmin/logout', [SuperAdminController::class, 'logout']);
    $app->group('/api/superadmin', function (RouteCollectorProxy $group): void {
        $group->get('/me', [SuperAdminController::class, 'me']);
        $group->get('/overview', [SuperAdminController::class, 'overview']);
        $group->get('/subscribers/{id:[0-9]+}', [SuperAdminController::class, 'subscriberDetail']);
        $group->post('/subscribers', [SuperAdminController::class, 'createSubscriber']);
        $group->patch('/subscribers/{id:[0-9]+}', [SuperAdminController::class, 'updateSubscription']);
        $group->delete('/subscribers/{id:[0-9]+}', [SuperAdminController::class, 'deleteSubscriber']);
        $group->post('/subscribers/{id:[0-9]+}/record-payment', [SuperAdminController::class, 'recordExternalPayment']);
        $group->post('/subscribers/{id:[0-9]+}/resend-credentials', [SuperAdminController::class, 'resendCredentials']);
        $group->post('/plans/sync', [SuperAdminController::class, 'syncPlans']);
    })->add(SuperAdminAuthMiddleware::class);

    // Diagnóstico: confirma que el tenant se resolvió correctamente.
    $app->get('/api/health', function (Request $request, Response $response): Response {
        $tenant = $request->getAttribute('tenant');

        $response->getBody()->write((string) json_encode([
            'status'    => 'ok',
            'tenant_id' => $request->getAttribute('tenant_id'),
            'tenant'    => ['slug' => $tenant['slug'], 'name' => $tenant['name']],
            'user_role' => $request->getAttribute('user_role'),
            'auth'      => $request->getAttribute('auth_source'),
            'time'      => date(DATE_ATOM),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    });

    // ---------------------------------------------------------------------
    // Autenticación de clientes finales con Google OAuth 2.0 centralizado
    // (canal aislado del portal público; cookie exclusiva `mistudio_client_session` — nunca toca ID ni sesiones Admin/Staff).
    // ---------------------------------------------------------------------
    $app->group('/api/client-auth', function (RouteCollectorProxy $group): void {
        $group->get('/google/start', [ClientGoogleAuthController::class, 'start']);
        $group->get('/google/callback', [ClientGoogleAuthController::class, 'callback']);
        $group->get('/google/finish', [ClientGoogleAuthController::class, 'finish']);
        $group->post('/google', [ClientGoogleAuthController::class, 'google']);
        $group->get('/me', [ClientGoogleAuthController::class, 'me']);
        $group->post('/phone', [ClientGoogleAuthController::class, 'savePhone'])
            ->add(ClientAuthMiddleware::class);
        $group->post('/logout', [ClientGoogleAuthController::class, 'logout']);
    });

    // ---------------------------------------------------------------------
    // Módulo A · Portal público de reservas
    // ---------------------------------------------------------------------
    $app->group('/api/public', function (RouteCollectorProxy $group): void {
        $group->get('/config', [PortalController::class, 'config']);
        $group->get('/services', [PortalController::class, 'services']);
        $group->get('/staff', [PortalController::class, 'staff']);
        $group->get('/availability', [PortalController::class, 'availability']);
        $group->get('/gallery', [PortalController::class, 'gallery']);
        $group->get('/products', [PortalController::class, 'products']);
        $group->get('/promotions', [PortalController::class, 'promotions']);
        $group->get('/reviews', [PortalReviewController::class, 'index']);
        $group->post('/reviews', [PortalReviewController::class, 'store']);
        $group->get('/loyalty-cards', [LoyaltyMembershipController::class, 'loyaltyCards']);
        $group->get('/memberships', [LoyaltyMembershipController::class, 'memberships']);
        $group->post('/memberships/{id:[0-9]+}/purchase', [LoyaltyMembershipController::class, 'purchaseMembership']);
        $group->post('/client-memberships/{id:[0-9]+}/pay', [LoyaltyMembershipController::class, 'payMembership']);
        $group->post('/client-memberships/{id:[0-9]+}/book', [LoyaltyMembershipController::class, 'bookMembershipSessions']);
        $group->post('/appointments', [BookingController::class, 'store']);
        $group->post('/appointments/{id:[0-9]+}/pay', [MercadoPagoController::class, 'payAppointment']);
        $group->post('/orders', [PortalOrderController::class, 'store']);
        $group->post('/orders/{id:[0-9]+}/pay', [MercadoPagoController::class, 'payOrder']);
        $group->post('/orders/{id:[0-9]+}/preference', [MercadoPagoController::class, 'createOrderPreference']);
        $group->get('/orders/{id:[0-9]+}/status', [MercadoPagoController::class, 'orderStatus']);

        // Cuentas opcionales de clientes (Invitado / Sesión), Perfil, Mis citas y Mis compras
        $group->get('/me', [ClientAuthController::class, 'me']);
        $group->put('/me', [ClientAuthController::class, 'updateProfile']);
        $group->post('/me/avatar', [ClientAuthController::class, 'uploadAvatar']);
        $group->delete('/me/avatar', [ClientAuthController::class, 'deleteAvatar']);
        $group->get('/me/studios', [ClientAuthController::class, 'studios']);
        $group->post('/auth/register', [ClientAuthController::class, 'register']);
        $group->post('/auth/login', [ClientAuthController::class, 'login']);
        $group->post('/auth/forgot-password', [ClientAuthController::class, 'forgotPassword']);
        $group->post('/auth/reset-password', [ClientAuthController::class, 'resetPassword']);
        $group->post('/auth/google', [ClientAuthController::class, 'google']);
        $group->post('/auth/logout', [ClientAuthController::class, 'logout']);
        $group->get('/me/appointments', [ClientAuthController::class, 'appointments']);
        $group->patch('/me/appointments/{id:[0-9]+}/cancel', [ClientAuthController::class, 'cancelAppointment']);
        $group->patch('/me/appointments/{id:[0-9]+}/reschedule', [ClientAuthController::class, 'rescheduleAppointment']);
        $group->get('/me/orders', [ClientAuthController::class, 'orders']);
        $group->patch('/me/orders/{id:[0-9]+}/cancel', [ClientAuthController::class, 'cancelOrder']);
        $group->get('/me/addresses', [ClientAuthController::class, 'addresses']);
        $group->post('/me/addresses', [ClientAuthController::class, 'storeAddress']);
        $group->patch('/me/addresses/{id:[0-9]+}/default', [ClientAuthController::class, 'setDefaultAddress']);
        $group->delete('/me/addresses/{id:[0-9]+}', [ClientAuthController::class, 'deleteAddress']);
        $group->get('/me/chat', [ClientAuthController::class, 'chat']);
        $group->post('/me/chat', [ClientAuthController::class, 'sendChat']);
        $group->get('/me/calls/poll', [ClientAuthController::class, 'pollCall']);
        $group->post('/me/calls', [ClientAuthController::class, 'startCall']);
        $group->post('/me/calls/{id:[0-9]+}/answer', [ClientAuthController::class, 'answerCall']);
        $group->post('/me/calls/{id:[0-9]+}/ice', [ClientAuthController::class, 'addCallIce']);
        $group->post('/me/calls/{id:[0-9]+}/end', [ClientAuthController::class, 'endCall']);

        // Notificaciones en tiempo real (confirmación + recordatorios 2h y 30m)
        $group->post('/notifications/poll', [ClientAuthController::class, 'pollNotifications']);
        $group->post('/notifications/read', [ClientAuthController::class, 'readNotifications']);
    });

    // ---------------------------------------------------------------------
    // Módulo B · Panel administrativo y operativo (permisos granulares por cuenta Staff)
    //   - Catálogos base de solo lectura (`admin` y cualquier `staff` activo): settings, services, staff.
    //   - Módulos asignables a `staff` por el `admin`: agenda, clients, orders, services, products, promotions, gallery, closure.
    //   - Exclusivo `admin` (403 a `staff`): Configuración general, Mercado Pago OAuth y gestión de Equipo / Cuentas Staff.
    // ---------------------------------------------------------------------
    $adminOnlyRoles = ['admin', 'owner', 'studio_owner', 'superadmin'];
    $staffAndAdminRoles = ['admin', 'staff', 'owner', 'studio_owner', 'superadmin'];

    $app->group('/api/admin', function (RouteCollectorProxy $group) use ($adminOnlyRoles, $staffAndAdminRoles): void {
        // Lecturas base necesarias para arrancar el panel de cualquier staff activo
        $group->group('', function (RouteCollectorProxy $base): void {
            $base->get('/settings', [SettingsController::class, 'show']);
            $base->get('/services', [ServiceController::class, 'index']);
            $base->get('/services/{id:[0-9]+}', [ServiceController::class, 'show']);
            $base->get('/service-categories', [ServiceController::class, 'categories']);
            $base->get('/staff', [StaffController::class, 'index']);
            $base->get('/staff/{id:[0-9]+}', [StaffController::class, 'show']);
            $base->get('/alerts/poll', [AlertsController::class, 'poll']);
        })->add(new RoleMiddleware($staffAndAdminRoles));

        // Módulo: Agenda y citas (permiso 'agenda')
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->get('/appointments', [AppointmentController::class, 'index']);
            $m->get('/agenda/month-availability', [AppointmentController::class, 'monthAvailability']);
            $m->post('/appointments', [AppointmentController::class, 'store']);
            $m->get('/appointments/{id:[0-9]+}', [AppointmentController::class, 'show']);
            $m->patch('/appointments/{id:[0-9]+}/status', [AppointmentController::class, 'updateStatus']);
        })->add(new StaffPermissionMiddleware('agenda'));

        // Módulo: Clientes (permiso 'clients'; lectura de directorio también permitida para 'messages')
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->get('/clients', [ClientController::class, 'index']);
            $m->get('/clients/{id:[0-9]+}', [ClientController::class, 'show']);
        })->add(new StaffPermissionMiddleware(['clients', 'messages']));

        $group->put('/clients/{id:[0-9]+}', [ClientController::class, 'update'])
            ->add(new StaffPermissionMiddleware('clients'));

        // Módulo: Mensajes (Bandeja de Chats) y Llamadas de Voz (permiso 'messages' o 'clients')
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->get('/chats/inbox', [AdminChatController::class, 'inbox']);
            $m->get('/chat/unread', [AdminChatController::class, 'unread']);
            $m->get('/clients/{id:[0-9]+}/chat', [AdminChatController::class, 'index']);
            $m->post('/clients/{id:[0-9]+}/chat', [AdminChatController::class, 'store']);
            $m->get('/calls/poll', [AdminCallController::class, 'poll']);
            $m->post('/clients/{id:[0-9]+}/calls', [AdminCallController::class, 'store']);
            $m->post('/calls/{id:[0-9]+}/answer', [AdminCallController::class, 'answer']);
            $m->post('/calls/{id:[0-9]+}/ice', [AdminCallController::class, 'ice']);
            $m->post('/calls/{id:[0-9]+}/end', [AdminCallController::class, 'end']);
        })->add(new StaffPermissionMiddleware(['messages', 'clients']));

        // Módulo: Pedidos / Caja (permiso 'orders')
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->get('/orders', [AdminOrderController::class, 'index']);
            $m->patch('/orders/{id:[0-9]+}/status', [AdminOrderController::class, 'updateStatus']);
        })->add(new StaffPermissionMiddleware('orders'));

        // Módulo: Gestión de servicios (permiso 'services')
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->post('/services', [ServiceController::class, 'store']);
            $m->put('/services/{id:[0-9]+}', [ServiceController::class, 'update']);
            $m->delete('/services/{id:[0-9]+}', [ServiceController::class, 'destroy']);
            $m->post('/service-categories', [ServiceController::class, 'storeCategory']);
            $m->delete('/service-categories/{id:[0-9]+}', [ServiceController::class, 'destroyCategory']);
        })->add(new StaffPermissionMiddleware('services'));

        // Módulo: Productos (permiso 'products')
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->get('/products', [ProductController::class, 'index']);
            $m->post('/products', [ProductController::class, 'store']);
            $m->put('/products/{id:[0-9]+}', [ProductController::class, 'update']);
            $m->delete('/products/{id:[0-9]+}', [ProductController::class, 'destroy']);
            $m->post('/products/{id:[0-9]+}/image', [ProductController::class, 'uploadImage']);
            $m->delete('/products/{id:[0-9]+}/image', [ProductController::class, 'deleteImage']);
        })->add(new StaffPermissionMiddleware('products'));

        // Módulo: Promociones (permiso 'promotions') -> Anuncios + Tarjetas de Lealtad + Membresías
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->get('/promotions', [PromotionController::class, 'index']);
            $m->post('/promotions', [PromotionController::class, 'storeLink']);
            $m->post('/promotions/upload', [PromotionController::class, 'upload']);
            $m->put('/promotions/{id:[0-9]+}', [PromotionController::class, 'update']);
            $m->delete('/promotions/{id:[0-9]+}', [PromotionController::class, 'destroy']);

            $m->get('/loyalty-cards', [LoyaltyController::class, 'index']);
            $m->post('/loyalty-cards', [LoyaltyController::class, 'store']);
            $m->put('/loyalty-cards/{id:[0-9]+}', [LoyaltyController::class, 'update']);
            $m->delete('/loyalty-cards/{id:[0-9]+}', [LoyaltyController::class, 'destroy']);
            $m->post('/loyalty-cards/icon', [LoyaltyController::class, 'uploadIcon']);
            $m->post('/loyalty/scan', [LoyaltyController::class, 'inspectQr']);
            $m->post('/loyalty/stamp', [LoyaltyController::class, 'stampQr']);
            $m->post('/loyalty/redeem', [LoyaltyController::class, 'redeemQr']);

            $m->get('/memberships', [MembershipController::class, 'index']);
            $m->post('/memberships', [MembershipController::class, 'store']);
            $m->put('/memberships/{id:[0-9]+}', [MembershipController::class, 'update']);
            $m->delete('/memberships/{id:[0-9]+}', [MembershipController::class, 'destroy']);
        })->add(new StaffPermissionMiddleware('promotions'));

        // Módulo: Galería de trabajos (permiso 'gallery')
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->get('/gallery', [GalleryController::class, 'index']);
            $m->post('/gallery', [GalleryController::class, 'store']);
            $m->delete('/gallery/{id:[0-9]+}', [GalleryController::class, 'destroy']);
            $m->put('/gallery/reorder', [GalleryController::class, 'reorder']);
        })->add(new StaffPermissionMiddleware('gallery'));

        // Módulo: Cierre temporal (permiso 'closure')
        $group->put('/settings/closure', [SettingsController::class, 'updateClosure'])
            ->add(new StaffPermissionMiddleware('closure'));

        // Módulo: Comentarios y calificación con estrellas (permiso 'reviews')
        $group->group('', function (RouteCollectorProxy $m): void {
            $m->get('/reviews', [AdminReviewController::class, 'index']);
            $m->post('/reviews/{id:[0-9]+}/reply', [AdminReviewController::class, 'reply']);
            $m->patch('/reviews/{id:[0-9]+}/visibility', [AdminReviewController::class, 'visibility']);
        })->add(new StaffPermissionMiddleware('reviews'));

        // Web Push autenticado para Admin y Staff (hereda OwnerAuthMiddleware)
        $group->post('/push/subscribe', [PushController::class, 'subscribe']);

        // Exclusivo de `admin` (Configuración general, Mercado Pago OAuth y gestión de Equipo / Cuentas Staff)
        $group->group('', function (RouteCollectorProxy $adm): void {
            $adm->put('/settings', [SettingsController::class, 'update']);
            $adm->post('/welcome/seen', [SettingsController::class, 'markWelcomeSeen']);
            $adm->post('/subscription/cancel', [SettingsController::class, 'cancelSubscription']);
            $adm->get('/mp/oauth/url', [MercadoPagoController::class, 'oauthUrl']);
            $adm->post('/mp/oauth/manual-dev', [MercadoPagoController::class, 'connectManualDev']);
            $adm->post('/mp/oauth/disconnect-request', [SettingsController::class, 'requestMpDisconnect']);
            $adm->post('/mp/oauth/disconnect-confirm', [SettingsController::class, 'confirmMpDisconnect']);
            $adm->delete('/mp/oauth', [MercadoPagoController::class, 'disconnect']);
            $adm->get('/payment-methods', [SettingsController::class, 'listPaymentMethods']);
            $adm->post('/payment-methods', [SettingsController::class, 'addPaymentMethod']);
            $adm->patch('/payment-methods/{id:[0-9]+}/primary', [SettingsController::class, 'setPrimaryPaymentMethod']);
            $adm->delete('/payment-methods/{id:[0-9]+}', [SettingsController::class, 'deletePaymentMethod']);
            $adm->put('/settings/schedules', [SettingsController::class, 'updateSchedules']);
            $adm->post('/settings/{kind:logo}', [SettingsController::class, 'uploadImage']);
            $adm->delete('/settings/{kind:logo}', [SettingsController::class, 'deleteImage']);

            $adm->post('/staff', [StaffController::class, 'store']);
            $adm->post('/staff/accounts', [StaffController::class, 'createAccount']);
            $adm->put('/staff/{id:[0-9]+}', [StaffController::class, 'update']);
            $adm->delete('/staff/{id:[0-9]+}', [StaffController::class, 'destroy']);
            $adm->put('/staff/{id:[0-9]+}/schedules', [StaffController::class, 'updateSchedules']);
            $adm->post('/staff/{id:[0-9]+}/avatar', [StaffController::class, 'uploadAvatar']);
            $adm->delete('/staff/{id:[0-9]+}/avatar', [StaffController::class, 'deleteAvatar']);
            $adm->post('/staff/{id:[0-9]+}/access', [StaffController::class, 'provisionAccess']);
            $adm->put('/staff/{id:[0-9]+}/permissions', [StaffController::class, 'updatePermissions']);
            $adm->patch('/staff/{id:[0-9]+}/access-status', [StaffController::class, 'updateAccessStatus']);
        })->add(new RoleMiddleware($adminOnlyRoles));
    })->add(OwnerAuthMiddleware::class);

    // ---------------------------------------------------------------------
    // Rutas limpias por negocio sin /s/: /{slug}, /{slug}/admin, /{slug}/login
    // (Al final para no interferir con ninguna ruta fija de la plataforma)
    // ---------------------------------------------------------------------
    $app->get('/{slug:[a-z0-9][a-z0-9-]*}[/]', [PageController::class, 'portal']);
    $app->get('/{slug:[a-z0-9][a-z0-9-]*}/admin[/]', [PageController::class, 'admin'])->add(OwnerAuthMiddleware::class);
    $app->get('/{slug:[a-z0-9][a-z0-9-]*}/admin/login[/]', [PageController::class, 'login']);
    $app->get('/{slug:[a-z0-9][a-z0-9-]*}/admin/change-password[/]', [PageController::class, 'changePassword'])->add(OwnerAuthMiddleware::class);
    $app->get('/{slug:[a-z0-9][a-z0-9-]*}/login[/]', [PageController::class, 'login']);
};
