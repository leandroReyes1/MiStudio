/**
 * Panel administrativo (SPA ligera con Alpine.js + hash routing).
 * Secciones: #agenda · #services · #staff · #clients · #settings
 */
function admin() {
    'use strict';

    const STATUS = {
        pending:     { label: 'Pendiente',  cls: 'bg-amber-100 text-amber-800',     dot: 'bg-amber-400' },
        confirmed:   { label: 'Confirmada', cls: 'bg-emerald-100 text-emerald-800', dot: 'bg-emerald-500' },
        in_progress: { label: 'En proceso', cls: 'bg-brand/25 text-brand',          dot: 'bg-brand animate-pulse' },
        completed:   { label: 'Completada', cls: 'bg-soft text-soft-contrast',      dot: 'bg-brand' },
        cancelled:   { label: 'Cancelada',  cls: 'bg-rose-100 text-rose-800',       dot: 'bg-rose-500' },
        no_show:     { label: 'No asistió', cls: 'bg-rose-100 text-rose-800',       dot: 'bg-rose-500' },
    };

    // Transiciones de estado (En proceso y Completada se aplican automáticamente por horario).
    const TRANSITIONS = {
        pending:     ['confirmed', 'cancelled'],
        confirmed:   ['cancelled'],
        in_progress: ['completed', 'no_show'],
        completed:   [],
        cancelled:   ['confirmed'],
        no_show:     ['confirmed', 'completed'],
    };

    const ACTION = {
        confirmed:   { label: 'Confirmar',  cls: 'ring-emerald-200 text-emerald-700 hover:bg-emerald-50' },
        completed:   { label: 'Completar',  cls: 'ring-brand/40 text-brand hover:bg-soft' },
        cancelled:   { label: 'Cancelar',   cls: 'ring-rose-200 text-rose-700 hover:bg-rose-50' },
        no_show:     { label: 'No asistió', cls: 'ring-rose-200 text-rose-700 hover:bg-rose-50' },
    };

    const ORDER_STATUS = {
        pending:   { label: 'Pendiente',          cls: 'bg-amber-100 text-amber-800',     dot: 'bg-amber-400' },
        ready:     { label: 'Listo para recoger', cls: 'bg-soft text-soft-contrast',      dot: 'bg-brand' },
        delivered: { label: 'Entregado',          cls: 'bg-emerald-100 text-emerald-800', dot: 'bg-emerald-500' },
        cancelled: { label: 'Cancelado',          cls: 'bg-rose-100 text-rose-800',       dot: 'bg-rose-500' },
    };

    const ORDER_TRANSITIONS = {
        pending:   ['ready', 'delivered', 'cancelled'],
        ready:     ['delivered', 'cancelled'],
        delivered: [],
        cancelled: [],
    };

    const ORDER_ACTION = {
        ready:     { label: 'Listo para recoger', cls: 'ring-brand/50 text-brand hover:bg-soft' },
        delivered: { label: 'Marcar entregado',   cls: 'ring-emerald-200 text-emerald-700 hover:bg-emerald-50' },
        cancelled: { label: 'Cancelar',           cls: 'ring-rose-200 text-rose-700 hover:bg-rose-50' },
    };

    const DAYS = [
        { value: 1, label: 'Lunes' }, { value: 2, label: 'Martes' }, { value: 3, label: 'Miércoles' },
        { value: 4, label: 'Jueves' }, { value: 5, label: 'Viernes' }, { value: 6, label: 'Sábado' },
        { value: 0, label: 'Domingo' },
    ];

    const SECTIONS = ['agenda', 'clients', 'messages', 'services', 'products', 'orders', 'promotions', 'staff', 'gallery', 'settings', 'closure', 'reviews'];

    const SOCIAL_NETWORKS = [
        { key: 'instagram_url', label: 'Instagram', placeholder: '@minegocio' },
        { key: 'facebook_url', label: 'Facebook', placeholder: 'facebook.com/minegocio' },
        { key: 'tiktok_url', label: 'TikTok', placeholder: '@minegocio' },
        { key: 'x_url', label: 'X (Twitter)', placeholder: '@minegocio' },
        { key: 'threads_url', label: 'Threads', placeholder: '@minegocio' },
    ];

    const CHAT_RETENTION_OPTIONS = [
        { days: 3,  label: '3 días',  hint: 'Avisos puntuales' },
        { days: 7,  label: '7 días',  hint: 'Recomendado' },
        { days: 15, label: '15 días', hint: 'Seguimiento' },
        { days: 30, label: '30 días', hint: 'Historial amplio' },
    ];

    const STAFF_PERMISSION_OPTIONS = [
        { key: 'agenda',     label: 'Agenda y citas',       hint: 'Ver citas del día, agendar y cambiar estados' },
        { key: 'clients',    label: 'Clientes',             hint: 'Directorio, historial y notas de clientes' },
        { key: 'messages',   label: 'Mensajes (Chats)',     hint: 'Bandeja centralizada de chats y llamadas con clientes' },
        { key: 'orders',     label: 'Pedidos y caja',       hint: 'Revisar pedidos de productos y entregas' },
        { key: 'services',   label: 'Servicios',            hint: 'Crear, editar o desactivar servicios' },
        { key: 'products',   label: 'Productos',            hint: 'Administrar catálogo de productos en venta' },
        { key: 'promotions', label: 'Promociones',          hint: 'Publicar y gestionar anuncios, lealtad y membresías' },
        { key: 'gallery',    label: 'Galería de trabajos',  hint: 'Subir, ordenar o quitar fotografías' },
        { key: 'closure',    label: 'Cierre temporal',      hint: 'Activar o levantar cierres del local' },
        { key: 'reviews',    label: 'Comentarios',          hint: 'Ver, responder y moderar calificaciones con estrellas' },
    ];

    const DEFAULT_STAFF_PERMISSIONS = ['agenda', 'clients', 'messages', 'orders'];

    return {
        STATUS, TRANSITIONS, ACTION, ORDER_STATUS, ORDER_TRANSITIONS, ORDER_ACTION, DAYS,
        socialNetworks: SOCIAL_NETWORKS,
        chatRetentionOptions: CHAT_RETENTION_OPTIONS,
        staffPermissionOptions: STAFF_PERMISSION_OPTIONS,

        section: 'agenda',
        sidebarOpen: false,
        darkMode: Theme.isDark(),
        toasts: [],
        booting: true,
        authUser: null,
        showPwBanner: false,
        staffAccess: {
            mode: 'create',
            member: null,
            staff_id: '',
            name: '',
            email: '',
            recovery_email: '',
            permissions: [...DEFAULT_STAFF_PERMISSIONS],
            saving: false,
            tempPassword: null,
            emailSent: false,
            loginUrl: null,
        },
        account: {
            tab: 'password',
            saving: false,
            error: '',
            success: '',
            pw: { currentPassword: '', newPassword: '', confirmPassword: '', showCurrent: false, showNew: false, showConfirm: false },
            email: { step: 1, newEmail: '', currentPassword: '', sendTo: 'new_email', code: '', pendingEmail: '', sentTo: '', expiresInMinutes: 15, showCurrent: false },
            recovery: { recoveryEmail: '', currentPassword: '', showCurrent: false },
        },

        settings: {},
        services: [],
        serviceCategories: [],
        activeServiceCategory: 'ALL',
        categoryForm: { name: '' },
        returnToServiceModal: false,
        staff: [],

        agenda: { date: Fmt.today(), staffId: '', status: '', items: [], summary: {}, loading: false },
        calendar: {
            open: false,
            year: new Date().getFullYear(),
            month: new Date().getMonth(),
            monthMarkers: {},
            loadedKey: '',
        },
        calExport: {
            month: Fmt.today().slice(0, 7),
            staffId: '',
            theme: 'dark',
            loading: false,
            downloading: false,
            data: null,
        },
        clients: { q: '', page: 1, items: [], meta: {}, loading: false },
        inbox: { q: '', filter: 'all', items: [], loading: false },
        newChatPicker: { q: '', items: [], loading: false },
        reviewsUnrepliedCount: 0,
        reviewsAdmin: {
            items: [],
            summary: { average: 0, total: 0, visible_total: 0, unreplied_count: 0, distribution: { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 } },
            filter: 'all',
            rating: '',
            loading: false,
            replyingId: null,
            replyDraft: '',
            savingReply: false,
        },
        chatUnreadTotal: 0,
        _lastChatUnreadTotal: null,
        _lastApptAlertId: null,
        _lastOrderAlertId: null,
        _lastChatAlertId: null,
        chatUnreadByClient: {},
        chat: { client: null, messages: [], loading: false, draft: '', sending: false, retentionDays: 7, _timer: null },
        call: { status: 'idle', callId: null, clientId: null, peerName: '', peerSubtitle: '', muted: false, speaker: false, durationSec: 0, minimized: false },
        callNotifPermission: ('Notification' in window) ? Notification.permission : 'unsupported',
        permBannerDismissed: false,
        subBannerDismissed: false,
        isStandalone: false,
        isIosDevice: false,
        canInstallPwa: false,
        installBannerOpen: false,
        installGuideOpen: false,
        deferredInstallPrompt: null,
        firstLaunchPermsModal: false,
        appUpdateCount: 0,
        applyingUpdate: false,
        _callMgr: null,
        gallery: { items: [], loading: false, uploading: false, title: '', file: null, preview: null },
        products: { items: [], loading: false },
        orders: { q: '', status: '', items: [], summary: {}, loading: false },
        promotions: { items: [], loading: false, tab: 'upload', uploading: false, title: '', description: '', media_url: '', link_url: '', file: null, preview: null, fileIsVideo: false },
        promoSubTab: 'ads', // 'ads' | 'loyalty' | 'memberships'
        editMode: {
            client: false,
            service: false,
            product: false,
            staff: false,
            loyalty: false,
            membership: false,
            settings: false,
            schedule: false,
        },
        _editSnapshots: {},
        clientDossierTab: 'summary', // 'summary' | 'appointments' | 'loyalty' | 'memberships' | 'orders'
        chatReturnClient: null,
        loyaltyCards: [],
        loyaltyLoading: false,
        loyaltyForm: {},
        qrScan: { loading: false, busy: false, manualToken: '', cameraError: null, result: null, actionDone: null, actionMessage: '', _scanner: null },
        membershipsList: [],
        membershipsLoading: false,
        membershipForm: {},

        modal: null,
        saving: false,
        uploading: { logo: false, staffAvatar: false, productImage: false },
        logoFile: null,
        logoPreview: null,
        logoRemoved: false,
        staffAvatarFile: null,
        staffAvatarPreview: null,
        staffAvatarRemoved: false,
        productImageFile: null,
        productImagePreview: null,
        productImageRemoved: false,
        errors: {},

        apptForm: {},
        apptSlots: [],
        apptSlotsLoading: false,
        clientSuggestions: [],

        serviceForm: {},
        productForm: {},
        staffForm: {},
        scheduleForm: { staff: null, use_business_schedule: false, days: [] },
        clientForm: null,
        settingsForm: {},
        settingsOpen: { business: false, schedule: false },
        businessScheduleDays: [],
        businessScheduleErrors: {},
        savingBusinessSchedule: false,
        cancellingMembership: false,
        closureForm: { mode: 'today', date: '', time: '', reason: '' },
        savingClosure: false,

        // ============================================================ Arranque
        async init() {
            this.readHash();
            window.addEventListener('hashchange', () => { this.readHash(); this.loadSection(); });
            window.addEventListener('mistudio-viewport-resize', () => {
                if (this.modal === 'chat') this.scrollAdminChatToBottom();
            });

            this.searchClientsDebounced = debounce(() => { this.clients.page = 1; this.loadClients(); }, 300);
            this.searchInboxDebounced = debounce(() => this.loadInbox(), 250);
            this.searchNewChatClientsDebounced = debounce(() => this.loadNewChatClients(), 250);
            this.suggestClientsDebounced = debounce((q) => this.suggestClients(q), 300);
            this.searchOrdersDebounced = debounce(() => this.loadOrders(), 300);

            try {
                await Promise.all([this.loadSettings(), this.loadServices(), this.loadStaff(), this.loadAuthMe()]);
                this.readHash();
                if (this.canAccess('messages') || this.canAccess('clients')) {
                    this.loadChatUnread();
                    this.initCallManager();
                }
                if (this.settings.enable_products && this.canAccess('orders')) {
                    this.loadOrders({ silent: true });
                }
                this.loadSection();
                const params = new URLSearchParams(window.location.search);
                if (params.get('mp_connected') === '1') {
                    this.notify('¡Tu cuenta de Mercado Pago quedó conectada correctamente!');
                    params.delete('mp_connected');
                    const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '') + window.location.hash;
                    window.history.replaceState({}, '', cleanUrl);
                } else if (!this.isStaffRole && this.settings && this.settings.has_seen_welcome === false) {
                    this.modal = 'welcome';
                }
                // PWA instalable en Admin + modal automático de permisos al abrir por primera vez instalada
                this.initAdminPwa();

                // Suscripción Web Push VAPID en segundo plano si ya tiene permiso otorgado
                if (window.PushClient && 'Notification' in window && Notification.permission === 'granted') {
                    window.PushClient.subscribe('admin').catch(() => {});
                }

                // Deep-link desde notificaciones push (?open=chat&client_id=... o ?open=agenda)
                this.handleAdminDeepLink(window.location.href);
                if ('serviceWorker' in navigator) {
                    navigator.serviceWorker.addEventListener('message', (ev) => {
                        if (ev.data?.type === 'PUSH_NAVIGATE' && ev.data?.url) {
                            this.handleAdminDeepLink(ev.data.url);
                        }
                    });
                }

                // Auto-detección de actualizaciones del VPS
                if (window.AppUpdater) {
                    this.appUpdateCount = window.AppUpdater.pendingCount || 0;
                    window.addEventListener('mistudio-update-available', (ev) => {
                        this.appUpdateCount = Number(ev.detail?.count || 1);
                    });
                    window.AppUpdater.start();
                }

                // Refresco automático cada 10s para citas, pedidos, mensajes nuevos (también en segundo plano) y agenda en vivo
                this.pollAdminAlerts({ silentInitial: true });
                setInterval(() => {
                    this.pollAdminAlerts({ silentInitial: false });
                    if (this.canAccess('messages') || this.canAccess('clients')) {
                        this.loadChatUnread();
                        if (!document.hidden && this.section === 'messages' && !this.modal) {
                            this.loadInbox({ silent: true });
                        }
                    }
                    if (!document.hidden && this.section === 'agenda' && this.canAccess('agenda') && !this.modal) {
                        this.loadAgenda({ silent: true });
                    }
                }, 10000);
                document.addEventListener('visibilitychange', () => {
                    if (!document.hidden) this.pollAdminAlerts({ silentInitial: false });
                });

                // Renovación proactiva de sesión cada 10 min (antes de que caduque el access token de 15 min de ID)
                if (window.APP?.authSource === 'id') {
                    const keepAlive = () => {
                        if (window.__msRefreshPromise) return;
                        window.__msRefreshPromise = fetch(`${window.APP?.basePath || ''}/api/auth/refresh`, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: { 'Accept': 'application/json' },
                        }).catch(() => {}).finally(() => {
                            setTimeout(() => { window.__msRefreshPromise = null; }, 2000);
                        });
                    };
                    setInterval(keepAlive, 10 * 60 * 1000);
                }
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.booting = false;
            }
        },

        syncAppBadge() {
            const total = (Number(this.chatUnreadTotal) || 0)
                + (Number(this.orders?.summary?.pending) || 0)
                + (Number(this.reviewsUnrepliedCount) || 0);
            window.AppBadge?.set(total);
        },

        syncBodyScroll() {
            const locked = Boolean(this.modal || this.sidebarOpen || this.installGuideOpen || this.firstLaunchPermsModal);
            if (window.ScrollLock) {
                window.ScrollLock.set(locked);
            } else {
                document.documentElement.classList.toggle('modal-scroll-lock', locked);
                document.body.classList.toggle('modal-scroll-lock', locked);
            }
        },

        get isStaffRole() {
            return (this.authUser?.role || window.APP?.role || '') === 'staff';
        },

        get isMpSandbox() {
            return Boolean(window.APP?.mpIsSandbox);
        },

        get staffPermissions() {
            if (!this.isStaffRole) return STAFF_PERMISSION_OPTIONS.map((p) => p.key);
            const list = Array.isArray(this.authUser?.permissions)
                ? this.authUser.permissions
                : (Array.isArray(window.APP?.permissions) ? window.APP.permissions : DEFAULT_STAFF_PERMISSIONS);
            return list.length ? list : [...DEFAULT_STAFF_PERMISSIONS];
        },

        canAccess(sectionId) {
            if (!this.isStaffRole) return true;
            if (sectionId === 'staff' || sectionId === 'settings') return false;
            return this.staffPermissions.includes(sectionId);
        },

        get defaultSection() {
            return this.navItems[0]?.id || 'agenda';
        },

        readHash() {
            const hash = window.location.hash.replace('#', '');
            const allowedIds = this.navItems.map((i) => i.id);
            const fallback = allowedIds[0] || (this.isStaffRole ? (this.staffPermissions[0] || 'agenda') : 'agenda');
            if (SECTIONS.includes(hash) && this.canAccess(hash) && (!allowedIds.length || allowedIds.includes(hash))) {
                this.section = hash;
            } else {
                this.section = fallback;
            }
        },

        nav(section) {
            this.sidebarOpen = false;
            if (!this.canAccess(section)) {
                section = this.defaultSection;
            }
            if (window.location.hash === `#${section}`) this.loadSection();
            else window.location.hash = section;
        },

        toggleTheme() {
            this.darkMode = Theme.toggle() === 'dark';
        },

        async loadAuthMe() {
            try {
                const res = await fetch((window.APP?.basePath || '') + '/auth/me', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const data = await res.json().catch(() => null);
                if (data?.user) {
                    this.authUser = data.user;
                    this.showPwBanner = Boolean(data.user.recommendPasswordChange) && sessionStorage.getItem('auth_pw_banner_dismissed') !== '1';
                    if (!this.canAccess(this.section)) {
                        this.section = this.defaultSection;
                    }
                }
            } catch (_) {
                // No bloquear el panel si la comprobación no aplica o falla temporalmente
            }
        },

        dismissPwBanner() {
            this.showPwBanner = false;
            try { sessionStorage.setItem('auth_pw_banner_dismissed', '1'); } catch (_) {}
        },

        async logoutOwner() {
            try {
                await fetch((window.APP?.basePath || '') + '/auth/logout', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
            } catch (_) {}
            try {
                sessionStorage.removeItem('auth_pw_banner_dismissed');
                localStorage.setItem('mistudio_logout_ts', String(Date.now()));
            } catch (_) {}
            const base = window.APP?.basePath || '';
            const slug = this.settings.slug || window.APP?.tenantSlug || '';
            const onSub = Boolean(window.APP?.useSubdomains && window.APP?.baseDomain && window.location.hostname.toLowerCase().endsWith('.' + window.APP.baseDomain.toLowerCase()));
            const loginUrl = onSub ? `${base}/admin/login` : (slug ? `${base}/${slug}/admin/login` : `${base}/admin/login`);
            document.documentElement.style.visibility = 'hidden';
            window.location.replace(loginUrl);
        },

        async logoutAllDevices() {
            if (!confirm('¿Cerrar sesión en TODOS tus dispositivos conectados? Tendrás que volver a iniciar sesión.')) return;
            try {
                await fetch((window.APP?.basePath || '') + '/auth/logout-all', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
            } catch (_) {}
            try {
                sessionStorage.removeItem('auth_pw_banner_dismissed');
                localStorage.setItem('mistudio_logout_ts', String(Date.now()));
            } catch (_) {}
            const base = window.APP?.basePath || '';
            const slug = this.settings.slug || window.APP?.tenantSlug || '';
            const onSub = Boolean(window.APP?.useSubdomains && window.APP?.baseDomain && window.location.hostname.toLowerCase().endsWith('.' + window.APP.baseDomain.toLowerCase()));
            const loginUrl = onSub ? `${base}/admin/login` : (slug ? `${base}/${slug}/admin/login` : `${base}/admin/login`);
            document.documentElement.style.visibility = 'hidden';
            window.location.replace(loginUrl);
        },

        openAccountSecurity(tab = null) {
            this.sidebarOpen = false;
            const isAdminProfileEdit = !this.isStaffRole && ['password', 'email', 'recovery'].includes(tab);
            const resolvedTab = isAdminProfileEdit ? 'profile' : (tab || (this.isStaffRole ? 'password' : 'profile'));
            this.account = {
                tab: resolvedTab,
                editSection: isAdminProfileEdit ? tab : 'basic',
                saving: false,
                error: '',
                success: '',
                profileEditing: isAdminProfileEdit,
                profile: {
                    name: this.settings?.name || '',
                    owner_name: this.settings?.owner_name || this.authUser?.name || '',
                    owner_phone: this.settings?.owner_phone || this.settings?.whatsapp_number || '',
                },
                mpDisconnect: {
                    step: 0, // 0 = idle, 1 = waiting code, 2 = done
                    busy: false,
                    code: '',
                    sentEmail: '',
                    mpAppsUrl: 'https://www.mercadopago.com.mx/settings/account/apps',
                },
                paymentMethods: [],
                pmLoading: false,
                pmAddOpen: false,
                pmBusy: false,
                pmForm: { method_type: 'mp_account', label: '', account_hint: '', set_primary: false },
                pw: { currentPassword: '', newPassword: '', confirmPassword: '', showCurrent: false, showNew: false, showConfirm: false },
                email: { step: 1, newEmail: '', currentPassword: '', sendTo: 'new_email', code: '', pendingEmail: '', sentTo: '', expiresInMinutes: 15, showCurrent: false },
                recovery: { recoveryEmail: this.authUser?.recoveryEmail || '', currentPassword: '', showCurrent: false },
            };
            this.modal = 'account_security';
            this.loadAuthMe();
            if (!this.isStaffRole) {
                this.loadPaymentMethods();
            }
        },

        async saveAccountProfile() {
            this.account.error = '';
            this.account.success = '';
            const pf = this.account.profile;
            if (!pf.name.trim()) {
                this.account.error = 'Ingresa el nombre del negocio.';
                return;
            }
            this.account.saving = true;
            try {
                const { data } = await Api.put('/api/admin/settings', {
                    name: pf.name.trim(),
                    owner_name: (pf.owner_name || '').trim(),
                    owner_phone: (pf.owner_phone || '').trim(),
                    whatsapp_number: (pf.owner_phone || '').trim(),
                });
                this.settings = { ...this.settings, ...(data || {}) };
                this.account.profileEditing = false;
                this.account.success = 'Datos del perfil actualizados correctamente.';
            } catch (error) {
                this.account.error = error.message || 'No se pudieron actualizar los datos.';
            } finally {
                this.account.saving = false;
            }
        },

        async requestMpDisconnectCode() {
            this.account.error = '';
            this.account.success = '';
            this.account.mpDisconnect.busy = true;
            try {
                const { data } = await Api.post('/api/admin/mp/oauth/disconnect-request', {});
                this.account.mpDisconnect.step = 1;
                this.account.mpDisconnect.sentEmail = data?.email || '';
                this.account.success = data?.message || 'Te enviamos un código de 6 dígitos a tu correo.';
            } catch (error) {
                this.account.error = error.message || 'No se pudo enviar el código de verificación.';
            } finally {
                this.account.mpDisconnect.busy = false;
            }
        },

        async confirmMpDisconnectCode() {
            this.account.error = '';
            this.account.success = '';
            const code = (this.account.mpDisconnect.code || '').trim();
            if (code.length < 4) {
                this.account.error = 'Ingresa el código de 6 dígitos que llegó a tu correo.';
                return;
            }
            this.account.mpDisconnect.busy = true;
            try {
                const { data } = await Api.post('/api/admin/mp/oauth/disconnect-confirm', { code });
                this.account.mpDisconnect.step = 2;
                this.account.mpDisconnect.code = '';
                if (data?.mp_apps_url) this.account.mpDisconnect.mpAppsUrl = data.mp_apps_url;
                await this.loadSettings();
                this.account.success = data?.message || 'Cuenta de Mercado Pago desvinculada de MiStudio.';
            } catch (error) {
                this.account.error = error.message || 'Código inválido o expirado.';
            } finally {
                this.account.mpDisconnect.busy = false;
            }
        },

        async loadPaymentMethods() {
            if (!this.account) return;
            this.account.pmLoading = true;
            try {
                const { data } = await Api.get('/api/admin/payment-methods');
                this.account.paymentMethods = Array.isArray(data) ? data : [];
            } catch (_) {
                this.account.paymentMethods = [];
            } finally {
                this.account.pmLoading = false;
            }
        },

        async submitAddPaymentMethod() {
            this.account.error = '';
            this.account.success = '';
            const f = this.account.pmForm;
            if (!f.label.trim()) {
                this.account.error = 'Ingresa un nombre o etiqueta para este método de pago.';
                return;
            }
            this.account.pmBusy = true;
            try {
                const { data } = await Api.post('/api/admin/payment-methods', {
                    method_type: f.method_type,
                    label: f.label.trim(),
                    account_hint: (f.account_hint || '').trim(),
                    set_primary: Boolean(f.set_primary),
                });
                this.account.paymentMethods = Array.isArray(data) ? data : [];
                this.account.pmAddOpen = false;
                this.account.pmForm = { method_type: 'mp_account', label: '', account_hint: '', set_primary: false };
                this.account.success = 'Método de pago guardado correctamente.';
            } catch (error) {
                this.account.error = error.message || 'No se pudo agregar el método de pago.';
            } finally {
                this.account.pmBusy = false;
            }
        },

        async setPrimaryPaymentMethod(id) {
            this.account.error = '';
            this.account.pmBusy = true;
            try {
                const { data } = await Api.patch(`/api/admin/payment-methods/${id}/primary`, {});
                this.account.paymentMethods = Array.isArray(data) ? data : [];
                this.account.success = 'Método principal actualizado.';
            } catch (error) {
                this.account.error = error.message || 'No se pudo actualizar el método principal.';
            } finally {
                this.account.pmBusy = false;
            }
        },

        async removePaymentMethod(pm) {
            if ((this.account.paymentMethods || []).length <= 1) {
                this.account.error = 'Debes registrar otro método de pago antes de quitar el actual.';
                return;
            }
            if (!confirm(`¿Quitar el método de pago "${pm.label}"?`)) return;
            this.account.error = '';
            this.account.pmBusy = true;
            try {
                const { data } = await Api.del(`/api/admin/payment-methods/${pm.id}`);
                this.account.paymentMethods = Array.isArray(data) ? data : [];
                this.account.success = 'Método de pago eliminado.';
            } catch (error) {
                this.account.error = error.message || 'No se pudo eliminar el método de pago.';
            } finally {
                this.account.pmBusy = false;
            }
        },

        async submitAccountPassword() {
            this.account.error = '';
            this.account.success = '';
            const p = this.account.pw;
            if (!p.currentPassword || !p.newPassword || p.newPassword.length < 8) {
                this.account.error = 'Ingresa tu contraseña actual y una nueva de al menos 8 caracteres.';
                return;
            }
            if (p.confirmPassword && p.newPassword !== p.confirmPassword) {
                this.account.error = 'Las contraseñas nuevas no coinciden.';
                return;
            }
            this.account.saving = true;
            try {
                const res = await fetch((window.APP?.basePath || '') + '/auth/change-password', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({ currentPassword: p.currentPassword, newPassword: p.newPassword }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.account.error = data.error || data.message || 'No se pudo cambiar la contraseña.';
                    return;
                }
                this.account.pw = { currentPassword: '', newPassword: '', confirmPassword: '', showCurrent: false, showNew: false, showConfirm: false };
                this.showPwBanner = false;
                try { sessionStorage.removeItem('auth_pw_banner_dismissed'); } catch (_) {}
                this.account.success = 'Contraseña actualizada. Tus otras sesiones activas fueron cerradas por seguridad.';
                this.notify('Contraseña actualizada correctamente.');
                await this.loadAuthMe();
            } catch (_) {
                this.account.error = 'Error de conexión. Intenta de nuevo.';
            } finally {
                this.account.saving = false;
            }
        },

        async submitRequestEmailChange() {
            this.account.error = '';
            this.account.success = '';
            const em = this.account.email;
            if (!em.newEmail.trim() || !em.currentPassword) {
                this.account.error = 'Ingresa el nuevo correo y tu contraseña actual.';
                return;
            }
            this.account.saving = true;
            try {
                const res = await fetch((window.APP?.basePath || '') + '/auth/request-email-change', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({
                        newEmail: em.newEmail.trim(),
                        currentPassword: em.currentPassword,
                        sendTo: em.sendTo || 'new_email',
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.account.error = data.error || data.message || 'No se pudo enviar el código de verificación.';
                    return;
                }
                em.step = 2;
                em.code = '';
                em.pendingEmail = data.pendingEmail || em.newEmail.trim();
                em.sentTo = data.sentTo || em.pendingEmail;
                em.expiresInMinutes = Number(data.expiresInMinutes || 15);
                this.account.success = data.message || `Enviamos un código de 6 dígitos a ${em.sentTo}.`;
            } catch (_) {
                this.account.error = 'Error de conexión. Intenta de nuevo.';
            } finally {
                this.account.saving = false;
            }
        },

        async submitConfirmEmailChange() {
            this.account.error = '';
            this.account.success = '';
            const em = this.account.email;
            const code = String(em.code || '').replace(/\D+/g, '');
            if (code.length !== 6) {
                this.account.error = 'Ingresa el código numérico de 6 dígitos.';
                return;
            }
            this.account.saving = true;
            try {
                const res = await fetch((window.APP?.basePath || '') + '/auth/confirm-email-change', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({ code }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    if (data.code === 'EMAIL_CODE_EXHAUSTED') {
                        em.step = 1;
                        em.code = '';
                        this.account.error = 'Se agotaron los 3 intentos. Solicita un nuevo código de verificación.';
                    } else {
                        this.account.error = data.error || data.message || 'Código inválido o expirado.';
                    }
                    return;
                }
                em.step = 1;
                em.newEmail = '';
                em.currentPassword = '';
                em.code = '';
                if (data.user) {
                    this.authUser = { ...(this.authUser || {}), ...data.user };
                }
                this.account.success = data.message || 'Correo electrónico actualizado correctamente.';
                this.notify('Tu correo principal fue actualizado.');
                await Promise.all([this.loadAuthMe(), this.loadStaff()]);
            } catch (_) {
                this.account.error = 'Error de conexión. Intenta de nuevo.';
            } finally {
                this.account.saving = false;
            }
        },

        async submitRecoveryEmail() {
            this.account.error = '';
            this.account.success = '';
            const r = this.account.recovery;
            if (!r.recoveryEmail.trim() || !r.currentPassword) {
                this.account.error = 'Ingresa el correo de recuperación y tu contraseña actual.';
                return;
            }
            this.account.saving = true;
            try {
                const res = await fetch((window.APP?.basePath || '') + '/auth/recovery-email', {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({
                        recoveryEmail: r.recoveryEmail.trim(),
                        currentPassword: r.currentPassword,
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.account.error = data.error || data.message || 'No se pudo actualizar el correo de recuperación.';
                    return;
                }
                r.currentPassword = '';
                if (data.user) {
                    this.authUser = { ...(this.authUser || {}), ...data.user };
                } else if (this.authUser) {
                    this.authUser.recoveryEmail = r.recoveryEmail.trim();
                }
                this.account.success = data.message || 'Correo de recuperación actualizado correctamente.';
                this.notify('Correo de recuperación guardado.');
                await this.loadAuthMe();
            } catch (_) {
                this.account.error = 'Error de conexión. Intenta de nuevo.';
            } finally {
                this.account.saving = false;
            }
        },

        loadSection() {
            if (!this.canAccess(this.section)) {
                this.section = this.defaultSection;
            }
            if (this.section === 'agenda') this.loadAgenda();
            if (this.section === 'clients') this.loadClients();
            if (this.section === 'messages') this.loadInbox();
            if (this.section === 'products') this.loadProducts();
            if (this.section === 'orders') this.loadOrders();
            if (this.section === 'promotions') {
                this.loadPromotions();
                if (this.promoSubTab === 'loyalty') this.loadLoyaltyCards();
                if (this.promoSubTab === 'memberships') this.loadMemberships();
            }
            if (this.section === 'gallery') this.loadGallery();
            if (this.section === 'settings') {
                this.resetSettingsForm();
                this.syncBusinessSchedule();
            }
            if (this.section === 'closure') {
                this.initClosureForm();
            }
            if (this.section === 'reviews') {
                this.loadAdminReviews();
            }
        },

        get staffLabel() { return this.settings.staff_label || 'Especialista'; },
        get staffLabelPlural() { return Fmt.plural(this.staffLabel); },
        get activeStaff() { return this.staff.filter((m) => m.is_active); },
        get activeServices() { return this.services.filter((s) => s.is_active); },
        get selectedAgendaStaffLabel() {
            if (!this.agenda.staffId) return 'Todo el equipo';
            const m = this.staff.find((x) => String(x.id) === String(this.agenda.staffId));
            return m ? m.name + (m.is_active ? '' : ' (inactivo)') : 'Todo el equipo';
        },
        get selectedApptService() {
            return this.activeServices.find((s) => Number(s.id) === Number(this.apptForm.service_id)) || null;
        },
        get selectedApptStaffLabel() {
            if (!this.apptForm.staff_id) return 'Cualquiera disponible';
            const m = this.activeStaff.find((x) => String(x.id) === String(this.apptForm.staff_id));
            return m ? m.name : 'Cualquiera disponible';
        },
        get categories() {
            const set = new Set([
                ...this.serviceCategories.map((c) => c.name),
                ...this.services.map((s) => s.category),
            ].filter(Boolean));
            return [...set].sort((a, b) => a.localeCompare(b, 'es'));
        },
        get filteredServices() {
            if (this.activeServiceCategory === 'ALL') return this.services;
            return this.services.filter((s) => s.category === this.activeServiceCategory);
        },
        get portalUrl() {
            const slug = this.settings.slug || window.APP?.tenantSlug || '';
            const baseDomain = (window.APP?.baseDomain || '').toLowerCase();
            if (window.APP?.useSubdomains && slug && baseDomain) {
                return `${window.location.protocol}//${slug}.${baseDomain}`;
            }
            if (slug) return `${window.APP.basePath || ''}/${slug}`;
            return (window.APP.basePath || '') + '/' + (window.APP.tenantParam ? `?tenant=${encodeURIComponent(window.APP.tenantParam)}` : '');
        },

        get publicShareUrl() {
            const p = this.portalUrl;
            if (/^https?:\/\//i.test(p)) return p;
            const origin = (window.APP?.appUrl || window.location.origin).replace(/\/+$/, '');
            return origin + p;
        },

        get publicQrUrl() {
            return `https://api.qrserver.com/v1/create-qr-code/?size=360x360&margin=12&data=${encodeURIComponent(this.publicShareUrl)}`;
        },

        copyPublicLink() {
            const url = this.publicShareUrl;
            if (navigator.clipboard?.writeText) {
                navigator.clipboard.writeText(url).then(() => this.notify('Enlace público copiado.')).catch(() => this.notify(url));
            } else {
                this.notify(url);
            }
        },

        sharePublicLinkWhatsApp() {
            const text = `¡Hola! Agenda tu cita en línea en ${this.settings.name || 'nuestro estudio'}: ${this.publicShareUrl}`;
            window.open(`https://api.whatsapp.com/send?text=${encodeURIComponent(text)}`, '_blank', 'noopener');
        },

        openPublicShare() {
            this.sidebarOpen = false;
            this.modal = 'public_qr';
        },

        openPublicQr() {
            this.openPublicShare();
        },

        sharePublicPortal() {
            const url = this.publicShareUrl;
            const title = this.settings.name || 'MiStudio';
            const text = `Agenda tu cita en línea en ${title}:`;
            if (typeof navigator.share === 'function') {
                navigator.share({ title, text, url }).catch((err) => {
                    if (err && err.name === 'AbortError') return;
                    this.copyPublicLink();
                });
                return;
            }
            this.copyPublicLink();
            this.notify('Enlace copiado. En HTTPS/móvil se abre la lista de apps para compartir.');
        },

        async downloadPublicQr() {
            const filename = `qr-${(this.settings.slug || 'mistudio').replace(/[^a-z0-9-]+/gi, '-')}.png`;
            try {
                const res = await fetch(this.publicQrUrl);
                if (!res.ok) throw new Error('qr');
                const blob = await res.blob();
                const objUrl = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = objUrl;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(objUrl), 2500);
                this.notify('Código QR descargado.');
            } catch (_) {
                window.open(this.publicQrUrl, '_blank', 'noopener');
            }
        },

        async dismissWelcome() {
            if (this.modal === 'welcome') this.modal = null;
            if (this.settings.has_seen_welcome) return;
            this.settings.has_seen_welcome = true;
            try {
                await Api.post('/api/admin/welcome/seen', {});
            } catch (_) {}
        },

        async connectMercadoPago() {
            try {
                const { data } = await Api.get('/api/admin/mp/oauth/url');
                if (data?.url) {
                    window.location.href = data.url;
                }
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async cancelOwnMembership() {
            if (this.cancellingMembership) return;
            const ok = window.confirm(
                '¿Seguro que deseas cancelar tu membresía MiStudio Plus?\n\n'
                + '• Se cancelarán los cobros automáticos en Mercado Pago.\n'
                + '• Tu panel administrativo y tu portal público quedarán deshabilitados.\n'
                + '• Todos tus datos, servicios, clientes e historial se conservarán intactos: si decides volver, solo ingresa con tus mismas credenciales y vuelve a pagar para reanudar tu cuenta.'
            );
            if (!ok) return;
            this.cancellingMembership = true;
            try {
                const { data } = await Api.post('/api/admin/subscription/cancel', {});
                this.notify('Tu membresía fue cancelada. Redirigiendo…');
                try { await Api.post('/auth/logout', {}); } catch (_) {}
                window.location.href = data?.renew_url || 'https://mistudio.style/?renew=1';
            } catch (error) {
                this.notify(error.message || 'No se pudo cancelar la membresía.', 'error');
                this.cancellingMembership = false;
            }
        },

        async disconnectMercadoPago() {
            this.openAccountSecurity('billing');
        },

        async toggleDepositEnabled() {
            const next = !this.settings.deposit_enabled;
            try {
                const { data } = await Api.put('/api/admin/settings', { deposit_enabled: next });
                this.settings = data;
                this.notify(next ? 'Cobro de anticipo activado para citas en línea.' : 'Anticipo en citas desactivado.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async togglePaymentMethod(key) {
            const next = !this.settings[key];
            try {
                const { data } = await Api.put('/api/admin/settings', { [key]: next });
                this.settings = data;
                this.settingsForm[key] = data[key];
                const labels = {
                    accept_online_card: 'Pago con tarjeta en línea',
                    accept_cash: 'Pago en efectivo en sucursal',
                    accept_transfer: 'Pago por transferencia bancaria',
                };
                this.notify(`${labels[key] || 'Método de pago'} ${next ? 'activado' : 'desactivado'}.`);
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async saveTransferDetails() {
            try {
                const { data } = await Api.put('/api/admin/settings', {
                    transfer_bank: this.settingsForm.transfer_bank || '',
                    transfer_clabe: this.settingsForm.transfer_clabe || '',
                    transfer_holder: this.settingsForm.transfer_holder || '',
                });
                this.settings = data;
                this.notify('Datos bancarios de transferencia guardados.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async setDepositPercent(pct) {
            try {
                const { data } = await Api.put('/api/admin/settings', { deposit_percent: Number(pct) });
                this.settings = data;
                this.notify(`Anticipo actualizado al ${data.deposit_percent}%.`);
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        get navItems() {
            const items = [
                { id: 'agenda', label: 'Agenda', icon: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z' },
            ];
            if (this.settings.enable_products) {
                items.push({ id: 'orders', label: 'Pedidos', icon: 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 7h6m-6 4h4' });
            }
            items.push(
                { id: 'clients', label: 'Clientes', icon: 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM12 14a7 7 0 0 0-7 7h14a7 7 0 0 0-7-7Z' },
                { id: 'messages', label: 'Mensajes', icon: 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z' },
                { id: 'services', label: 'Servicios', icon: 'M4 6h16M4 12h16M4 18h7' },
            );
            if (this.settings.enable_products) {
                items.push({ id: 'products', label: 'Productos', icon: 'M16 11V7a4 4 0 0 0-8 0v4M5 9h14l1 12H4L5 9Z' });
            }
            if (this.settings.enable_promotions) {
                items.push({ id: 'promotions', label: 'Promociones', icon: 'M11 5.882V19.24a1.76 1.76 0 0 1-3.417.592l-2.147-6.15M18 13a3 3 0 1 0 0-6M5.436 13.683A4.001 4.001 0 0 1 7 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 0 1-1.564-.317Z' });
            }
            items.push(
                { id: 'staff', label: this.staffLabelPlural, icon: 'M17 20h5v-2a3 3 0 0 0-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 0 1 5.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 0 1 9.288 0M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z' },
                { id: 'gallery', label: 'Galería de trabajos', icon: 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z' },
                { id: 'settings', label: 'Configuración', icon: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 0 0-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 0 0 1.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065ZM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z' },
                { id: 'closure', label: 'Cerrar', icon: 'M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2Zm10-10V7a4 4 0 0 0-8 0v4h8Z' },
            );
            if (this.settings.enable_reviews !== false) {
                items.push({ id: 'reviews', label: 'Comentarios', icon: 'M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z' });
            }
            return items.filter((item) => this.canAccess(item.id));
        },

        // ============================================================ Acceso de Personal (ID · rol staff + permisos granulares)
        get staffAccounts() {
            return this.staff.filter((m) => Boolean(m.auth_user_id));
        },

        get staffWithoutAccount() {
            return this.staff.filter((m) => !m.auth_user_id);
        },

        get selectedStaffAccountTargetLabel() {
            if (!this.staffAccess.staff_id) return 'Nuevo colaborador (ej. Recepción / Caja)';
            const m = this.staffWithoutAccount.find((x) => String(x.id) === String(this.staffAccess.staff_id));
            return m ? m.name : 'Nuevo colaborador (ej. Recepción / Caja)';
        },

        permLabel(key) {
            return STAFF_PERMISSION_OPTIONS.find((p) => p.key === key)?.label || key;
        },

        toggleStaffPerm(key) {
            const list = Array.isArray(this.staffAccess.permissions) ? [...this.staffAccess.permissions] : [];
            const idx = list.indexOf(key);
            if (idx >= 0) list.splice(idx, 1);
            else list.push(key);
            this.staffAccess.permissions = list;
        },

        openCreateStaffAccount() {
            this.errors = {};
            this.staffAccess = {
                mode: 'create',
                member: null,
                staff_id: '',
                name: '',
                email: '',
                recovery_email: '',
                permissions: [...DEFAULT_STAFF_PERMISSIONS],
                saving: false,
                tempPassword: null,
                emailSent: false,
                loginUrl: null,
            };
            this.modal = 'staff_access';
        },

        openStaffAccess(member) {
            this.errors = {};
            this.staffAccess = {
                mode: 'link',
                member,
                staff_id: String(member.id),
                name: member.name || '',
                email: member.auth_email || '',
                recovery_email: '',
                permissions: Array.isArray(member.auth_permissions) && member.auth_permissions.length
                    ? [...member.auth_permissions]
                    : [...DEFAULT_STAFF_PERMISSIONS],
                saving: false,
                tempPassword: null,
                emailSent: false,
                loginUrl: null,
            };
            this.modal = 'staff_access';
        },

        openEditStaffPermissions(member) {
            this.errors = {};
            this.staffAccess = {
                mode: 'permissions',
                member,
                staff_id: String(member.id),
                name: member.name || '',
                email: member.auth_email || '',
                recovery_email: '',
                permissions: Array.isArray(member.auth_permissions) && member.auth_permissions.length
                    ? [...member.auth_permissions]
                    : [...DEFAULT_STAFF_PERMISSIONS],
                saving: false,
                tempPassword: null,
                emailSent: false,
                loginUrl: null,
            };
            this.modal = 'staff_access';
        },

        async submitStaffAccess() {
            this.errors = {};
            const perms = Array.isArray(this.staffAccess.permissions) ? this.staffAccess.permissions : [];
            if (!perms.length) {
                this.errors = { permissions: 'Selecciona al menos un módulo permitido.' };
                this.notify('Selecciona al menos un módulo permitido para el personal.', 'error');
                return;
            }

            this.staffAccess.saving = true;
            try {
                if (this.staffAccess.mode === 'permissions' && this.staffAccess.member) {
                    await Api.put(`/api/admin/staff/${this.staffAccess.member.id}/permissions`, { permissions: perms });
                    await this.loadStaff();
                    this.closeModal();
                    this.notify(`Permisos actualizados para ${this.staffAccess.member.name}.`);
                    return;
                }

                let data;
                const recEmail = (this.staffAccess.recovery_email || '').trim();
                if (this.staffAccess.mode === 'create') {
                    const payload = {
                        email: (this.staffAccess.email || '').trim(),
                        permissions: perms,
                    };
                    if (recEmail) payload.recovery_email = recEmail;
                    if (this.staffAccess.staff_id) {
                        payload.staff_id = Number(this.staffAccess.staff_id);
                    } else {
                        payload.name = (this.staffAccess.name || '').trim();
                    }
                    ({ data } = await Api.post('/api/admin/staff/accounts', payload));
                } else {
                    const member = this.staffAccess.member;
                    if (!member) return;
                    const payload = {
                        email: (this.staffAccess.email || '').trim(),
                        permissions: perms,
                    };
                    if (recEmail) payload.recovery_email = recEmail;
                    ({ data } = await Api.post(`/api/admin/staff/${member.id}/access`, payload));
                }

                await this.loadStaff();
                this.staffAccess.member = data.staff || this.staffAccess.member;
                this.staffAccess.tempPassword = data.temporary_password || null;
                this.staffAccess.emailSent = Boolean(data.email_sent);
                this.staffAccess.loginUrl = data.login_url || null;
                const staffName = data.staff?.name || this.staffAccess.name || 'el personal';
                this.notify(data.email_sent
                    ? `Cuenta staff creada en ID y credenciales enviadas a ${this.staffAccess.email}.`
                    : `Cuenta staff creada en ID para ${staffName}.`);
                if (!this.staffAccess.tempPassword) {
                    this.closeModal();
                }
            } catch (error) {
                this.handleError(error);
            } finally {
                this.staffAccess.saving = false;
            }
        },

        async toggleStaffAccess(member) {
            const next = !member.auth_active;
            const msg = next
                ? `¿Reactivar el acceso al panel operativo de ${member.name}?`
                : `¿Suspender el acceso de ${member.name}? Se cerrarán todas sus sesiones activas al instante.`;
            if (!confirm(msg)) return;
            try {
                await Api.patch(`/api/admin/staff/${member.id}/access-status`, { is_active: next });
                await this.loadStaff();
                this.notify(next ? `Acceso reactivado para ${member.name}.` : `Acceso suspendido y sesiones revocadas para ${member.name}.`);
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        // ============================================================ Datos base
        async loadSettings() {
            const response = await Api.get('/api/admin/settings');
            this.settings = response.data;
        },

        async loadServices() {
            const [srv, cats] = await Promise.all([
                Api.get('/api/admin/services'),
                Api.get('/api/admin/service-categories').catch(() => ({ data: [] })),
            ]);
            this.services = srv.data || [];
            this.serviceCategories = cats.data || [];
        },

        async loadStaff() {
            this.staff = (await Api.get('/api/admin/staff')).data;
        },

        // ============================================================ Agenda
        async loadAgenda({ silent = false } = {}) {
            if (!silent) this.agenda.loading = true;
            try {
                const response = await Api.get('/api/admin/appointments', {
                    date: this.agenda.date,
                    staff_id: this.agenda.staffId,
                    status: this.agenda.status,
                });
                this.agenda.items = response.data;
                this.agenda.summary = response.meta.summary;
            } catch (error) {
                if (!silent) this.notify(error.message, 'error');
            } finally {
                if (!silent) this.agenda.loading = false;
            }
        },

        availableActions(a) {
            const list = TRANSITIONS[a.status] || [];
            if (a.status === 'cancelled') {
                const endAt = new Date(`${a.appointment_date}T${a.end_time}:00`);
                if (endAt <= new Date()) return [];
            }
            return list;
        },

        shiftDate(days) {
            this.agenda.date = Fmt.addDays(this.agenda.date, days);
            this.syncCalendarMonth(this.agenda.date);
            this.loadAgenda();
        },

        goToday() {
            this.agenda.date = Fmt.today();
            this.syncCalendarMonth(this.agenda.date);
            this.loadAgenda();
        },

        // ------------------------------------------------------------ Mini Calendario de Agenda
        get calendarMonthLabel() {
            const d = new Date(this.calendar.year, this.calendar.month, 1);
            const txt = d.toLocaleDateString('es-MX', { month: 'long', year: 'numeric' });
            return txt ? txt.charAt(0).toUpperCase() + txt.slice(1) : '';
        },

        get calendarCells() {
            const y = this.calendar.year;
            const m = this.calendar.month;
            const first = new Date(y, m, 1);
            const offset = (first.getDay() + 6) % 7; // Lunes = 0 ... Domingo = 6
            const daysInMonth = new Date(y, m + 1, 0).getDate();
            const totalCells = offset + daysInMonth > 35 ? 42 : 35;
            const todayIso = Fmt.today();
            const selectedIso = this.agenda.date;
            const markers = this.calendar.monthMarkers || {};

            const cells = [];
            for (let i = 0; i < totalCells; i++) {
                const d = new Date(y, m, 1 - offset + i);
                const iso = Fmt.iso(d);
                const info = markers[iso];
                cells.push({
                    iso,
                    day: d.getDate(),
                    inMonth: d.getMonth() === m,
                    isToday: iso === todayIso,
                    isSelected: iso === selectedIso,
                    hasPending: (info?.pending || 0) > 0,
                    hasConfirmed: (info?.confirmed || 0) > 0,
                });
            }
            return cells;
        },

        syncCalendarMonth(isoDate) {
            if (!isoDate) return;
            const parts = String(isoDate).split('-').map(Number);
            if (parts.length === 3 && !Number.isNaN(parts[0]) && !Number.isNaN(parts[1])) {
                this.calendar.year = parts[0];
                this.calendar.month = parts[1] - 1;
            }
        },

        toggleCalendar() {
            this.calendar.open = !this.calendar.open;
            if (this.calendar.open) {
                this.syncCalendarMonth(this.agenda.date);
                this.loadCalendarMonth();
            }
        },

        shiftCalendarMonth(delta) {
            const d = new Date(this.calendar.year, this.calendar.month + delta, 1);
            this.calendar.year = d.getFullYear();
            this.calendar.month = d.getMonth();
            this.loadCalendarMonth();
        },

        pickAgendaDate(iso) {
            this.agenda.date = iso;
            this.syncCalendarMonth(iso);
            this.calendar.open = false;
            this.loadAgenda();
        },

        async loadCalendarMonth(force = false) {
            const y = this.calendar.year;
            const m = this.calendar.month;
            const key = `${y}-${m}-${this.agenda.staffId || 'all'}`;
            if (!force && this.calendar.loadedKey === key) return;

            const firstIso = Fmt.iso(new Date(y, m, 1));
            const lastIso = Fmt.iso(new Date(y, m + 1, 0));
            try {
                const response = await Api.get('/api/admin/appointments', {
                    date: firstIso,
                    date_to: lastIso,
                    staff_id: this.agenda.staffId,
                });
                const map = {};
                (response.data || []).forEach((a) => {
                    const day = a.appointment_date;
                    if (!map[day]) map[day] = { pending: 0, confirmed: 0 };
                    if (a.status === 'pending') map[day].pending++;
                    else if (['confirmed', 'in_progress', 'completed'].includes(a.status)) map[day].confirmed++;
                });
                this.calendar.monthMarkers = map;
                this.calendar.loadedKey = key;
            } catch (_) {
                // Mantiene los marcadores previos si falla en segundo plano
            }
        },

        async changeStatus(appointment, status) {
            if (status === 'cancelled' && !confirm(`¿Cancelar la cita de ${appointment.client_name} a las ${appointment.start_time}?${appointment.payment_status === 'paid' ? '\n\nNota: los anticipos de servicios no se reembolsan automáticamente (política de no reembolso).' : ''}`)) return;
            try {
                const response = await Api.patch(`/api/admin/appointments/${appointment.id}/status`, { status });
                Object.assign(appointment, response.data);
                this.notify(`Cita marcada como "${STATUS[status].label}".`);
                this.calendar.loadedKey = '';
                this.loadAgenda();
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        whatsappReminder(a) {
            return `Hola ${a.client_name.split(' ')[0]}, te recordamos tu cita de ${a.service_name} el ${Fmt.dateLong(a.appointment_date)} a las ${a.start_time} en ${this.settings.name}.`;
        },

        // ------------------------------------------------------------ Nueva cita manual
        openAppointment() {
            this.errors = {};
            this.apptSlots = [];
            this.clientSuggestions = [];
            this.apptForm = {
                is_retouch: false,
                service_id: this.activeServices[0]?.id ?? '',
                staff_id: this.agenda.staffId || '',
                date: this.agenda.date,
                start_time: '',
                client_id: null,
                client_name: '',
                client_phone: '',
                client_notes: '',
                custom_price: '',
                payment_mode: 'paid',
                payment_method: 'unpaid',
                status: 'confirmed',
                ignore_schedule: false,
            };
            this.modal = 'appointment';
            this.loadApptSlots();
        },

        openNewRetouch(client) {
            this.errors = {};
            this.apptSlots = [];
            this.clientSuggestions = [];
            const firstSvc = this.activeServices.find((s) => s.retouch_price !== null && s.retouch_price !== undefined) || this.activeServices[0] || null;
            const defaultPrice = firstSvc
                ? ((firstSvc.retouch_price !== null && firstSvc.retouch_price !== undefined) ? firstSvc.retouch_price : firstSvc.price)
                : '';
            this.apptForm = {
                is_retouch: true,
                service_id: firstSvc?.id ?? '',
                staff_id: this.agenda.staffId || '',
                date: this.agenda.date >= this.today ? this.agenda.date : this.today,
                start_time: '',
                client_id: client?.id ?? null,
                client_name: client?.name ?? '',
                client_phone: client?.phone ?? '',
                client_notes: '',
                custom_price: defaultPrice,
                payment_mode: 'unpaid',
                status: 'pending',
                ignore_schedule: false,
            };
            this.modal = 'appointment';
            this.loadApptSlots();
        },

        onApptServiceSelect(service) {
            this.apptForm.service_id = service.id;
            if (this.apptForm.is_retouch) {
                this.apptForm.custom_price = (service.retouch_price !== null && service.retouch_price !== undefined)
                    ? service.retouch_price
                    : service.price;
            }
            this.loadApptSlots();
        },

        get today() {
            const d = new Date();
            return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        },

        get apptDays() {
            const list = [];
            const base = new Date();
            base.setHours(12, 0, 0, 0);
            for (let i = 0; i < 60; i++) {
                const d = new Date(base.getTime() + i * 86400000);
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                list.push(`${y}-${m}-${day}`);
            }
            return list;
        },

        selectApptDate(day) {
            this.apptForm.date = day;
            this.apptForm.start_time = '';
            this.loadApptSlots();
        },

        async loadApptSlots() {
            const f = this.apptForm;
            this.apptSlots = [];
            if (!f.service_id || !f.date) return;
            this.apptSlotsLoading = true;
            try {
                const response = await Api.get('/api/public/availability', { date: f.date, service_id: f.service_id, staff_id: f.staff_id });
                this.apptSlots = response.data.slots || [];
                if (f.start_time && !this.apptSlots.some((s) => s.start === f.start_time)) {
                    f.start_time = '';
                }
            } catch (_) {
                this.apptSlots = [];
            } finally {
                this.apptSlotsLoading = false;
            }
        },

        async suggestClients(q) {
            if (!q || q.trim().length < 2) { this.clientSuggestions = []; return; }
            try {
                this.clientSuggestions = (await Api.get('/api/admin/clients', { q, per_page: 5 })).data;
            } catch (_) {
                this.clientSuggestions = [];
            }
        },

        pickClient(client) {
            this.apptForm.client_id = client.id;
            this.apptForm.client_name = client.name;
            this.apptForm.client_phone = client.phone;
            this.clientSuggestions = [];
        },

        async saveAppointment() {
            this.saving = true;
            this.errors = {};
            try {
                const payload = { ...this.apptForm, staff_id: this.apptForm.staff_id || null };
                if (!payload.client_id) delete payload.client_id;
                if (!payload.is_retouch) {
                    delete payload.custom_price;
                    delete payload.payment_mode;
                }
                const response = await Api.post('/api/admin/appointments', payload);
                this.closeModal();
                this.notify(
                    payload.is_retouch
                        ? `Retoque agendado con ${response.data.staff_name} a las ${response.data.start_time}.`
                        : `Cita agendada con ${response.data.staff_name} a las ${response.data.start_time}.`
                );
                this.agenda.date = response.data.appointment_date;
                this.syncCalendarMonth(this.agenda.date);
                this.calendar.loadedKey = '';
                this.loadAgenda();
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        // ============================================================ Categorías y Servicios
        openCategoryModal(fromService = false) {
            this.errors = {};
            this.categoryForm = { name: '' };
            this.returnToServiceModal = fromService;
            this.modal = 'category';
        },

        closeCategoryModal() {
            this.errors = {};
            if (this.returnToServiceModal) {
                this.returnToServiceModal = false;
                this.modal = 'service';
            } else {
                this.closeModal();
            }
        },

        async saveCategory() {
            this.saving = true;
            this.errors = {};
            try {
                const { data } = await Api.post('/api/admin/service-categories', { name: this.categoryForm.name });
                await this.loadServices();
                this.categoryForm = { name: '' };
                if (this.returnToServiceModal) {
                    this.serviceForm.category = data.name;
                    this.returnToServiceModal = false;
                    this.modal = 'service';
                    this.notify(`Categoría "${data.name}" creada y seleccionada.`);
                } else {
                    this.closeModal();
                    this.notify(`Categoría "${data.name}" creada.`);
                }
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        async deleteCategory(cat) {
            if (!confirm(`¿Eliminar la categoría "${cat.name}"?`)) return;
            try {
                await Api.del(`/api/admin/service-categories/${cat.id}`);
                if (this.activeServiceCategory === cat.name) this.activeServiceCategory = 'ALL';
                await this.loadServices();
                this.notify('Categoría eliminada.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        startEdit(key, formProp = null) {
            if (formProp && this[formProp]) {
                try {
                    this._editSnapshots[key] = JSON.parse(JSON.stringify(this[formProp]));
                } catch (_) {
                    this._editSnapshots[key] = null;
                }
            }
            this.errors = {};
            this.editMode[key] = true;
        },

        cancelEdit(key, formProp = null) {
            if (key === 'settings') {
                this.resetSettingsForm();
            } else if (key === 'schedule') {
                this.syncBusinessSchedule();
            } else if (formProp && this._editSnapshots[key]) {
                try {
                    this[formProp] = JSON.parse(JSON.stringify(this._editSnapshots[key]));
                } catch (_) {}
            }
            if (key === 'product') this.clearPendingProductImage();
            if (key === 'staff') this.clearPendingStaffAvatar();
            this.errors = {};
            this.editMode[key] = false;
        },

        openService(service = null) {
            this.errors = {};
            this.editMode.service = !service;
            const defaultCat = this.activeServiceCategory !== 'ALL'
                ? this.activeServiceCategory
                : (this.categories[0] || '');
            this.serviceForm = service
                ? { ...service, retouch_price: service.retouch_price ?? '' }
                : { id: null, category: defaultCat, name: '', description: '', price: '', retouch_price: '', duration_minutes: 30, buffer_minutes: 10, is_active: true };
            this.modal = 'service';
        },

        async saveService() {
            this.saving = true;
            this.errors = {};
            const f = this.serviceForm;
            const payload = {
                category: f.category, name: f.name, description: f.description, price: f.price,
                retouch_price: (f.retouch_price === '' || f.retouch_price === null || f.retouch_price === undefined) ? null : f.retouch_price,
                duration_minutes: f.duration_minutes, buffer_minutes: f.buffer_minutes, is_active: f.is_active,
            };
            try {
                if (f.id) await Api.put(`/api/admin/services/${f.id}`, payload);
                else await Api.post('/api/admin/services', payload);
                await this.loadServices();
                this.closeModal();
                this.notify(f.id ? 'Servicio actualizado.' : 'Servicio creado.');
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        async toggleService(service) {
            try {
                await Api.put(`/api/admin/services/${service.id}`, { is_active: !service.is_active });
                await this.loadServices();
                this.notify(service.is_active ? 'Servicio desactivado.' : 'Servicio activado.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async deleteService(service) {
            if (!confirm(`¿Eliminar "${service.name}"?`)) return;
            try {
                const { data } = await Api.del(`/api/admin/services/${service.id}`);
                await this.loadServices();
                this.notify(data.deleted ? 'Servicio eliminado.' : 'Tiene citas registradas: se desactivó para conservar el historial.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        // ============================================================ Helpers de horarios
        buildDaysEditor(sourceSchedules = []) {
            return DAYS.map((day) => {
                const s = sourceSchedules?.find((x) => x.day_of_week === day.value);
                return {
                    day_of_week: day.value,
                    label: day.label,
                    enabled: !!s,
                    start_time: s?.start_time || '09:00',
                    end_time: s?.end_time || '18:00',
                    has_break: !!s?.break_start,
                    break_start: s?.break_start || '14:00',
                    break_end: s?.break_end || '15:00',
                };
            });
        },

        serializeDays(days) {
            const enabled = days.filter((d) => d.enabled);
            const indexMap = Object.fromEntries(enabled.map((d, i) => [d.day_of_week, i]));
            const schedules = enabled.map((d) => ({
                day_of_week: d.day_of_week,
                start_time: d.start_time,
                end_time: d.end_time,
                break_start: d.has_break ? d.break_start : null,
                break_end: d.has_break ? d.break_end : null,
            }));
            return { schedules, indexMap };
        },

        copyDayToList(daysList, source) {
            daysList.forEach((d) => {
                if (d.enabled && d !== source) {
                    Object.assign(d, {
                        start_time: source.start_time, end_time: source.end_time,
                        has_break: source.has_break, break_start: source.break_start, break_end: source.break_end,
                    });
                }
            });
        },

        dayFieldError(errorsObj, indexMap, dayOfWeek) {
            const index = indexMap?.[dayOfWeek];
            if (index === undefined) return '';
            return Object.entries(errorsObj || {})
                .filter(([key]) => key.startsWith(`schedules.${index}.`))
                .map(([, message]) => message)
                .join(' ');
        },

        // ============================================================ Equipo
        clearPendingStaffAvatar() {
            if (this.staffAvatarPreview) URL.revokeObjectURL(this.staffAvatarPreview);
            this.staffAvatarFile = null;
            this.staffAvatarPreview = null;
            this.staffAvatarRemoved = false;
        },

        openStaff(member = null) {
            this.errors = {};
            this.editMode.staff = !member;
            this._staffScheduleIndex = {};
            this.clearPendingStaffAvatar();
            const useBusiness = member ? !!member.use_business_schedule : true;
            const sourceSchedules = member?.schedules?.length
                ? member.schedules
                : (this.settings.business_schedules || []);
            const parsedSpecialties = Fmt.list(member?.specialty);
            this.staffForm = member
                ? {
                    ...member,
                    specialties: parsedSpecialties.length ? parsedSpecialties : [''],
                    phone: member.phone ? Fmt.phone(member.phone) : '',
                    instagram_url: member.instagram_url || '',
                    facebook_url: member.facebook_url || '',
                    tiktok_url: member.tiktok_url || '',
                    x_url: member.x_url || '',
                    threads_url: member.threads_url || '',
                    use_business_schedule: useBusiness,
                    days: this.buildDaysEditor(sourceSchedules),
                }
                : {
                    id: null, name: '', specialty: '', specialties: [''], avatar_url: null,
                    phone: '', instagram_url: '', facebook_url: '', tiktok_url: '', x_url: '', threads_url: '',
                    commission_rate: 0, is_active: true, use_business_schedule: true,
                    days: this.buildDaysEditor(sourceSchedules),
                };
            this.modal = 'staff';
        },

        addSpecialty() {
            if (!Array.isArray(this.staffForm.specialties)) this.staffForm.specialties = [];
            this.staffForm.specialties.push('');
        },

        removeSpecialty(index) {
            this.staffForm.specialties.splice(index, 1);
            if (!this.staffForm.specialties.length) this.staffForm.specialties.push('');
        },

        moveSpecialty(index, delta) {
            const target = index + delta;
            if (target < 0 || target >= this.staffForm.specialties.length) return;
            const list = [...this.staffForm.specialties];
            const [item] = list.splice(index, 1);
            list.splice(target, 0, item);
            this.staffForm.specialties = list;
        },

        onStaffAvatarChange(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;

            delete this.errors.file_staff;
            if (this.staffAvatarPreview) URL.revokeObjectURL(this.staffAvatarPreview);
            this.staffAvatarFile = file;
            this.staffAvatarPreview = URL.createObjectURL(file);
            this.staffAvatarRemoved = false;
        },

        removeStaffAvatar() {
            if (this.staffAvatarPreview) URL.revokeObjectURL(this.staffAvatarPreview);
            this.staffAvatarFile = null;
            this.staffAvatarPreview = null;
            this.staffAvatarRemoved = true;
        },

        async saveStaff() {
            this.saving = true;
            this.errors = {};
            const f = this.staffForm;
            const cleanSpecialty = (f.specialties || [])
                .map((s) => String(s || '').trim())
                .filter(Boolean)
                .join('\n') || null;
            const payload = {
                name: f.name,
                specialty: cleanSpecialty,
                avatar_url: this.staffAvatarRemoved ? null : f.avatar_url,
                phone: f.phone,
                instagram_url: f.instagram_url,
                facebook_url: f.facebook_url,
                tiktok_url: f.tiktok_url,
                x_url: f.x_url,
                threads_url: f.threads_url,
                commission_rate: f.commission_rate,
                is_active: f.is_active,
                use_business_schedule: !!f.use_business_schedule,
            };
            if (!f.use_business_schedule) {
                const { schedules, indexMap } = this.serializeDays(f.days || []);
                this._staffScheduleIndex = indexMap;
                payload.schedules = schedules;
            }
            try {
                let saved;
                if (f.id) {
                    saved = (await Api.put(`/api/admin/staff/${f.id}`, payload)).data;
                    if (this.staffAvatarRemoved && !this.staffAvatarFile && f.avatar_url) {
                        await Api.del(`/api/admin/staff/${f.id}/avatar`);
                    }
                } else {
                    saved = (await Api.post('/api/admin/staff', payload)).data;
                }
                if (this.staffAvatarFile && saved?.id) {
                    try {
                        await Api.upload(`/api/admin/staff/${saved.id}/avatar`, this.staffAvatarFile);
                    } catch (uploadError) {
                        const msg = uploadError.details?.file || uploadError.message;
                        this.errors = { ...this.errors, file_staff: msg };
                        this.notify(msg, 'error');
                        await this.loadStaff();
                        if (!f.id) this.staffForm.id = saved.id;
                        return;
                    }
                }
                this.clearPendingStaffAvatar();
                await this.loadStaff();
                this.closeModal();
                this.notify(f.id ? 'Datos guardados correctamente.' : `${this.staffLabel} agregado correctamente.`);
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        async deleteStaff(member) {
            if (!confirm(`¿Eliminar a ${member.name}?`)) return;
            try {
                const { data } = await Api.del(`/api/admin/staff/${member.id}`);
                await this.loadStaff();
                this.notify(data.deleted ? 'Eliminado del equipo.' : 'Tiene citas registradas: se desactivó para conservar el historial.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        scheduleSummary(member) {
            const list = member.use_business_schedule
                ? (this.settings.business_schedules || [])
                : (member.schedules || []);
            if (!list.length) {
                return member.use_business_schedule ? 'Horario general (sin configurar)' : 'Sin horario configurado';
            }
            const daysText = DAYS.filter((d) => list.some((s) => s.day_of_week === d.value))
                .map((d) => d.label.slice(0, 3)).join(' · ');
            return member.use_business_schedule ? `Completo (${daysText})` : daysText;
        },

        get businessScheduleSummary() {
            const list = this.settings.business_schedules || [];
            if (!list.length) return 'Sin horario configurado';
            return DAYS.filter((d) => list.some((s) => s.day_of_week === d.value))
                .map((d) => d.label.slice(0, 3)).join(' · ');
        },

        openSchedule(member) {
            this.errors = {};
            this._scheduleIndex = {};
            const sourceSchedules = member.schedules?.length
                ? member.schedules
                : (this.settings.business_schedules || []);
            this.scheduleForm = {
                staff: member,
                use_business_schedule: !!member.use_business_schedule,
                days: this.buildDaysEditor(sourceSchedules),
            };
            this.modal = 'schedule';
        },

        copyScheduleToAll(source) {
            this.copyDayToList(this.scheduleForm.days, source);
        },

        scheduleError(day) {
            return this.dayFieldError(this.errors, this._scheduleIndex, day.day_of_week);
        },

        async saveSchedule() {
            this.saving = true;
            this.errors = {};
            const useBusiness = !!this.scheduleForm.use_business_schedule;
            const body = { use_business_schedule: useBusiness };
            if (!useBusiness) {
                const { schedules, indexMap } = this.serializeDays(this.scheduleForm.days);
                this._scheduleIndex = indexMap;
                body.schedules = schedules;
            }
            try {
                await Api.put(`/api/admin/staff/${this.scheduleForm.staff.id}/schedules`, body);
                await this.loadStaff();
                this.closeModal();
                this.notify('Horario guardado.');
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        // ============================================================ Exportar calendario de disponibilidad (Historia PNG)
        get exportMonthLabel() {
            const parts = String(this.calExport.month || '').split('-').map(Number);
            if (parts.length !== 2 || !parts[0] || !parts[1]) return '';
            const name = window.CalendarPoster?.MONTHS?.[parts[1] - 1] || '';
            return `${name} ${parts[0]}`;
        },

        get exportStaffLabel() {
            if (!this.calExport.staffId) return `Todo el equipo`;
            return this.staff.find((s) => String(s.id) === String(this.calExport.staffId))?.name || 'Todo el equipo';
        },

        get canShareCalendarFile() {
            return typeof navigator.share === 'function' && typeof navigator.canShare === 'function';
        },

        openCalendarExport() {
            this.calExport.month = (this.agenda.date || Fmt.today()).slice(0, 7);
            this.calExport.staffId = this.agenda.staffId ? String(this.agenda.staffId) : '';
            this.calExport.theme = this.darkMode ? 'dark' : 'light';
            this.modal = 'calendar_export';
            this.$nextTick(() => this.loadCalendarExport());
        },

        shiftExportMonth(delta) {
            const [y, m] = String(this.calExport.month || Fmt.today().slice(0, 7)).split('-').map(Number);
            const d = new Date(y, (m - 1) + delta, 1);
            this.calExport.month = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
            this.loadCalendarExport();
        },

        setExportTheme(theme) {
            this.calExport.theme = theme;
            this.renderCalendarExport();
        },

        setExportStaff(staffId) {
            this.calExport.staffId = staffId ? String(staffId) : '';
            this.loadCalendarExport();
        },

        async loadCalendarExport() {
            this.calExport.loading = true;
            try {
                const { data } = await Api.get('/api/admin/agenda/month-availability', {
                    month: this.calExport.month,
                    staff_id: this.calExport.staffId || undefined,
                });
                this.calExport.data = data;
                await this.renderCalendarExport();
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.calExport.loading = false;
            }
        },

        async renderCalendarExport() {
            await this.$nextTick();
            const canvas = this.$refs.calendarExportCanvas;
            if (!canvas || !this.calExport.data || !window.CalendarPoster) return;
            const staffName = this.calExport.staffId
                ? (this.staff.find((s) => String(s.id) === String(this.calExport.staffId))?.name || null)
                : null;
            await CalendarPoster.render(canvas, {
                availability: this.calExport.data,
                settings: this.settings,
                theme: this.calExport.theme,
                staffName,
                basePath: window.APP?.basePath || '',
            });
            // Pre-genera el File PNG para que navigator.share() se invoque de forma síncrona dentro del clic
            const blob = await CalendarPoster.toBlob(canvas);
            if (blob) {
                const slug = (this.settings.slug || 'calendario').replace(/[^a-z0-9-]+/gi, '-');
                this._exportBlob = blob;
                this._exportFile = new File([blob], `disponibilidad-${slug}-${this.calExport.month}.png`, { type: 'image/png' });
            } else {
                this._exportBlob = null;
                this._exportFile = null;
            }
        },

        async downloadCalendarImage() {
            const canvas = this.$refs.calendarExportCanvas;
            if (!canvas || !window.CalendarPoster || this.calExport.downloading) return;
            this.calExport.downloading = true;
            try {
                const blob = await CalendarPoster.toBlob(canvas);
                if (!blob) throw new Error('No se pudo generar la imagen.');
                const slug = (this.settings.slug || 'calendario').replace(/[^a-z0-9-]+/gi, '-');
                const filename = `disponibilidad-${slug}-${this.calExport.month}.png`;
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1500);
                this.notify('Calendario descargado en alta calidad (1080 × 1920).');
            } catch (error) {
                this.notify(error.message || 'No se pudo descargar la imagen.', 'error');
            } finally {
                this.calExport.downloading = false;
            }
        },

        shareCalendarImage() {
            if (!this._exportFile) {
                this.notify('Espera un segundo a que termine de generarse la imagen.', 'error');
                return;
            }

            if (typeof navigator.share !== 'function') {
                if (!window.isSecureContext) {
                    this.notify('El menú de apps del dispositivo requiere HTTPS (en tu dominio con SSL o activando SSL en Laragon abrirá WhatsApp, Instagram, etc.). Usa Descargar por ahora.', 'error');
                } else {
                    this.notify('Este navegador no soporta el menú nativo de compartir. Usa Descargar o Copiar.', 'error');
                }
                return;
            }

            const file = this._exportFile;
            const title = `Disponibilidad ${this.exportMonthLabel} · ${this.settings.name || ''}`;
            const canFiles = typeof navigator.canShare === 'function' ? navigator.canShare({ files: [file] }) : true;
            const payload = canFiles
                ? { files: [file], title }
                : { title, url: window.location.origin + this.portalUrl };

            // Invocación síncrona dentro del evento de clic para preservar el gesto del usuario en Android/iOS/Windows
            navigator.share(payload).catch((err) => {
                if (err?.name === 'AbortError') return;
                if (canFiles) {
                    navigator.share({ files: [file] }).catch((err2) => {
                        if (err2?.name !== 'AbortError') {
                            this.notify('Tu navegador no permitió compartir el archivo directamente. Usa Descargar o Copiar.', 'error');
                        }
                    });
                } else {
                    this.notify('No se pudo abrir la ventana de compartir en este navegador.', 'error');
                }
            });
        },

        async copyCalendarImage() {
            const blob = this._exportBlob || (this.$refs.calendarExportCanvas && window.CalendarPoster ? await CalendarPoster.toBlob(this.$refs.calendarExportCanvas) : null);
            if (!blob) return;
            try {
                if (navigator.clipboard && typeof navigator.clipboard.write === 'function' && typeof ClipboardItem !== 'undefined') {
                    await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
                    this.notify('Imagen copiada al portapapeles.');
                    return;
                }
                this.notify('Tu navegador requiere HTTPS para copiar imágenes al portapapeles. Usa Descargar.', 'error');
            } catch (_) {
                this.notify('No se pudo copiar la imagen en HTTP local. Usa Descargar.', 'error');
            }
        },

        // ============================================================ Clientes
        async loadClients() {
            this.clients.loading = true;
            try {
                const response = await Api.get('/api/admin/clients', { q: this.clients.q, page: this.clients.page, per_page: 20 });
                this.clients.items = response.data;
                this.clients.meta = response.meta;
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.clients.loading = false;
            }
        },

        clientsPage(delta) {
            this.clients.page = Math.min(Math.max(1, this.clients.page + delta), this.clients.meta.last_page || 1);
            this.loadClients();
        },

        async openClient(client, { returnToChat = false } = {}) {
            this.errors = {};
            this.clientDossierTab = 'summary';
            this.editMode.client = false;
            if (!returnToChat) this.chatReturnClient = null;
            try {
                const { data } = await Api.get(`/api/admin/clients/${client.id}`);
                this.clientForm = { ...data, phone: Fmt.phone(data.phone) };
                this.modal = 'client';
            } catch (error) {
                if (returnToChat) this.chatReturnClient = null;
                this.notify(error.message, 'error');
            }
        },

        membershipDurationInfo(m) {
            if (!m) return { totalDays: null, remainingLabel: '' };
            const parseDate = (s) => {
                if (!s) return null;
                const d = new Date(String(s).replace(' ', 'T'));
                return Number.isNaN(d.getTime()) ? null : d;
            };
            const start = parseDate(m.starts_at || m.created_at);
            const end = parseDate(m.expires_at);
            let totalDays = null;
            if (start && end) {
                totalDays = Math.max(1, Math.round((end.getTime() - start.getTime()) / 86400000));
            }
            let remainingLabel = '';
            if (end) {
                const diffDays = Math.ceil((end.getTime() - Date.now()) / 86400000);
                if (m.status === 'expired' || diffDays < 0) {
                    remainingLabel = 'Vencida el ' + Fmt.dateShort(String(m.expires_at).slice(0, 10));
                } else if (diffDays === 0) {
                    remainingLabel = 'Vence hoy (' + Fmt.dateShort(String(m.expires_at).slice(0, 10)) + ')';
                } else if (diffDays === 1) {
                    remainingLabel = '1 día restante · Vence ' + Fmt.dateShort(String(m.expires_at).slice(0, 10));
                } else {
                    remainingLabel = `${diffDays} días restantes · Vence ${Fmt.dateShort(String(m.expires_at).slice(0, 10))}`;
                }
            }
            return { totalDays, remainingLabel };
        },

        async saveClient() {
            if (!this.editMode.client) return;
            this.saving = true;
            this.errors = {};
            const f = this.clientForm;
            try {
                const { data } = await Api.put(`/api/admin/clients/${f.id}`, { name: f.name, phone: f.phone, technical_notes: f.technical_notes });
                this.clientForm = { ...data, phone: Fmt.phone(data.phone) };
                this.editMode.client = false;
                this.notify('Ficha actualizada.');
                this.loadClients();
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        // ============================================================ Alertas y notificaciones del dispositivo
        dispatchDeviceNotification({ title, body, tag, url }) {
            if (!window.isSecureContext || !('Notification' in window) || Notification.permission !== 'granted') return;
            const icon = (window.APP?.basePath || '') + '/assets/brand/app-icon-192.png';
            const targetUrl = url || window.location.href;
            const payload = {
                type: 'SHOW_NOTIFICATION',
                title: title || 'MiStudio Admin',
                body: body || '',
                icon,
                badge: icon,
                tag: tag || ('mistudio-admin-' + Date.now()),
                url: targetUrl,
            };
            try {
                if (navigator.serviceWorker?.controller) {
                    navigator.serviceWorker.controller.postMessage(payload);
                    return;
                }
                navigator.serviceWorker?.ready?.then((reg) => {
                    if (reg?.showNotification) {
                        reg.showNotification(payload.title, {
                            body: payload.body,
                            icon: payload.icon,
                            badge: payload.badge,
                            tag: payload.tag,
                            renotify: false,
                            silent: false,
                            data: { url: payload.url },
                        });
                    }
                }).catch(() => {});
            } catch (_) {
                try { new Notification(payload.title, { body: payload.body, icon: payload.icon, tag: payload.tag }); } catch (__) {}
            }
        },

        async pollAdminAlerts({ silentInitial = false } = {}) {
            try {
                const { data } = await Api.get('/api/admin/alerts/poll');
                if (!data) return;

                const studio = this.settings?.name || 'MiStudio';
                const baseAdminUrl = window.location.origin + window.location.pathname;

                // 1. Nueva cita reservada
                const appt = data.latest_appointment;
                if (appt && appt.id) {
                    if (this._lastApptAlertId !== null && appt.id > this._lastApptAlertId && !silentInitial && this.canAccess('agenda')) {
                        this.dispatchDeviceNotification({
                            title: `Nueva cita · ${studio}`,
                            body: `${appt.client_name} · ${appt.service_name} (${appt.appointment_date} ${appt.start_time})`,
                            tag: `mistudio-appt-${appt.id}`,
                            url: `${baseAdminUrl}#agenda`,
                        });
                        if (this.section === 'agenda' && !this.modal) this.loadAgenda({ silent: true });
                    }
                    this._lastApptAlertId = Math.max(this._lastApptAlertId || 0, appt.id);
                } else if (this._lastApptAlertId === null) {
                    this._lastApptAlertId = 0;
                }

                // 2. Nuevo pedido de tienda
                const order = data.latest_order;
                if (order && order.id) {
                    if (this._lastOrderAlertId !== null && order.id > this._lastOrderAlertId && !silentInitial && this.canAccess('orders')) {
                        this.dispatchDeviceNotification({
                            title: `Nuevo pedido ${order.order_code}`,
                            body: `${order.client_name} · ${Fmt.money(order.total_amount)}`,
                            tag: `mistudio-order-${order.id}`,
                            url: `${baseAdminUrl}#orders`,
                        });
                        this.loadOrders({ silent: true });
                    }
                    this._lastOrderAlertId = Math.max(this._lastOrderAlertId || 0, order.id);
                } else if (this._lastOrderAlertId === null) {
                    this._lastOrderAlertId = 0;
                }

                // 3. Nuevo mensaje de cliente en chat
                const chat = data.latest_chat;
                if (chat && chat.id) {
                    const readingSameClient = !document.hidden && this.modal === 'chat' && Number(this.chat?.client?.id) === Number(chat.client_id);
                    if (this._lastChatAlertId !== null && chat.id > this._lastChatAlertId && !silentInitial && (this.canAccess('messages') || this.canAccess('clients')) && !readingSameClient) {
                        this.dispatchDeviceNotification({
                            title: `Mensaje de ${chat.client_name}`,
                            body: chat.message || 'Nuevo mensaje en el chat.',
                            tag: `mistudio-chat-${chat.id}`,
                            url: `${baseAdminUrl}?open=chat&client_id=${chat.client_id}`,
                        });
                        if (this.section === 'messages') {
                            this.loadInbox({ silent: true });
                        }
                    }
                    this._lastChatAlertId = Math.max(this._lastChatAlertId || 0, chat.id);
                } else if (this._lastChatAlertId === null) {
                    this._lastChatAlertId = 0;
                }

                if (typeof data.chat_unread_total === 'number') {
                    this.chatUnreadTotal = data.chat_unread_total;
                    this._lastChatUnreadTotal = data.chat_unread_total;
                }
                if (typeof data.reviews_unreplied_count === 'number') {
                    this.reviewsUnrepliedCount = data.reviews_unreplied_count;
                }

                // 4. Recordatorios internos de citas próximas (1 hora y 15 min antes) cuando el panel está abierto
                if (Array.isArray(data.upcoming_reminders) && data.upcoming_reminders.length && this.canAccess('agenda')) {
                    for (const rem of data.upcoming_reminders) {
                        const remKey = `ms_rem_${rem.id}_${rem.window}`;
                        let already = false;
                        try { already = sessionStorage.getItem(remKey) === '1'; } catch (_) {}
                        if (!already) {
                            try { sessionStorage.setItem(remKey, '1'); } catch (_) {}
                            this.notify(rem.message);
                            this.dispatchDeviceNotification({
                                title: rem.window === '15m' ? `Cita en 15 min · ${rem.start_time}` : `Cita en 1 hora · ${rem.start_time}`,
                                body: rem.message,
                                tag: `mistudio-rem-${rem.id}-${rem.window}`,
                                url: `${baseAdminUrl}?open=agenda`,
                            });
                        }
                    }
                }
            } catch (_) {
                // Silencioso en polling de fondo
            }
        },

        async handleAdminDeepLink(rawUrl) {
            try {
                const u = new URL(rawUrl, window.location.origin);
                const open = u.searchParams.get('open');
                if (!open) return;
                if (open === 'agenda' && this.canAccess('agenda')) {
                    this.nav('agenda');
                } else if (open === 'chat' && (this.canAccess('messages') || this.canAccess('clients'))) {
                    const cid = Number(u.searchParams.get('client_id') || 0);
                    this.nav(this.canAccess('messages') ? 'messages' : 'clients');
                    if (cid > 0) {
                        const { data } = await Api.get(`/api/admin/clients/${cid}`);
                        if (data) this.openClientChat(data);
                    }
                }
                u.searchParams.delete('open');
                u.searchParams.delete('client_id');
                const clean = u.pathname + (u.searchParams.toString() ? '?' + u.searchParams.toString() : '') + u.hash;
                window.history.replaceState({}, '', clean);
            } catch (_) {}
        },

        // ============================================================ Bandeja centralizada de Mensajes
        async loadInbox({ silent = false } = {}) {
            if (!silent) this.inbox.loading = true;
            try {
                const params = {};
                if ((this.inbox.q || '').trim()) params.q = this.inbox.q.trim();
                if (this.inbox.filter === 'unread') params.unread = '1';
                const { data } = await Api.get('/api/admin/chats/inbox', params);
                this.inbox.items = data?.conversations || [];
                if (typeof data?.unread_total === 'number') {
                    this.chatUnreadTotal = data.unread_total;
                    this._lastChatUnreadTotal = data.unread_total;
                }
                if (data?.by_client) {
                    this.chatUnreadByClient = data.by_client;
                }
            } catch (error) {
                if (!silent) this.notify(error.message, 'error');
            } finally {
                if (!silent) this.inbox.loading = false;
            }
        },

        setInboxFilter(filter) {
            if (this.inbox.filter === filter) return;
            this.inbox.filter = filter;
            this.loadInbox();
        },

        openInboxConversation(conv) {
            if (!conv) return;
            this.openClientChat({
                id: conv.client_id,
                name: conv.client_name,
                phone: conv.client_phone,
                email: conv.client_email,
                avatar_url: conv.client_avatar_url || null,
            });
        },

        async openNewChatPicker() {
            this.newChatPicker = { q: '', items: [], loading: true };
            this.modal = 'new_chat';
            await this.loadNewChatClients();
        },

        async loadNewChatClients() {
            this.newChatPicker.loading = true;
            try {
                const { data } = await Api.get('/api/admin/clients', {
                    q: (this.newChatPicker.q || '').trim() || undefined,
                    page: 1,
                    per_page: 25,
                });
                this.newChatPicker.items = Array.isArray(data) ? data : (data?.clients || []);
            } catch (_) {
                this.newChatPicker.items = [];
            } finally {
                this.newChatPicker.loading = false;
            }
        },

        async openClientFromChat(client) {
            if (!client?.id || !this.canAccess('clients')) return;
            this.chatReturnClient = { ...client };
            this.stopAdminChatPoll();
            await this.openClient({ id: client.id }, { returnToChat: true });
        },

        async loadChatUnread() {
            try {
                const { data } = await Api.get('/api/admin/chat/unread');
                const nextTotal = Number(data?.total || 0);
                this._lastChatUnreadTotal = nextTotal;
                this.chatUnreadTotal = nextTotal;
                this.chatUnreadByClient = data?.by_client || {};
                if (this.clients.items.length) {
                    this.clients.items = this.clients.items.map((c) => ({
                        ...c,
                        unread_chat_count: Number(this.chatUnreadByClient[c.id] || 0),
                    }));
                }
            } catch (_) {
                // Silencioso en polling
            }
        },

        stopAdminChatPoll() {
            if (this.chat._timer) {
                clearInterval(this.chat._timer);
                this.chat._timer = null;
            }
        },

        scrollAdminChatToBottom() {
            this.$nextTick(() => {
                const el = this.$refs.adminChatList;
                if (el) el.scrollTop = el.scrollHeight;
            });
        },

        async openClientChat(client) {
            this.chatReturnClient = null;
            this.stopAdminChatPoll();
            this.errors = {};
            this.chat.client = {
                id: client.id,
                name: client.name,
                phone: client.phone,
                email: client.email || null,
                avatar_url: client.avatar_url || client.client_avatar_url || null,
            };
            this.chat.messages = [];
            this.chat.draft = '';
            this.chat.retentionDays = Number(this.settings.chat_retention_days || 7);
            this.chat.loading = true;
            this.modal = 'chat';

            try {
                const { data } = await Api.get(`/api/admin/clients/${client.id}/chat`);
                if (data?.client) this.chat.client = data.client;
                this.chat.messages = data?.messages || [];
                if (data?.retention_days) this.chat.retentionDays = Number(data.retention_days);
                this.scrollAdminChatToBottom();
                this.loadChatUnread();
                if (this.section === 'messages') this.loadInbox({ silent: true });
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.chat.loading = false;
            }

            this.chat._timer = setInterval(() => {
                if (!document.hidden && this.modal === 'chat' && this.chat.client) {
                    this.refreshAdminChat();
                }
            }, 5000);
        },

        async refreshAdminChat() {
            const clientId = this.chat.client?.id;
            if (!clientId) return;
            try {
                const prevLastId = this.chat.messages.length ? this.chat.messages[this.chat.messages.length - 1].id : 0;
                const { data } = await Api.get(`/api/admin/clients/${clientId}/chat`);
                const msgs = data?.messages || [];
                this.chat.messages = msgs;
                const newLastId = msgs.length ? msgs[msgs.length - 1].id : 0;
                if (newLastId !== prevLastId) {
                    this.scrollAdminChatToBottom();
                }
                this.loadChatUnread();
            } catch (_) {
                // Silencioso en refresco
            }
        },

        async sendAdminChat() {
            const clientId = this.chat.client?.id;
            const text = (this.chat.draft || '').trim();
            if (!clientId || !text || this.chat.sending) return;

            this.chat.sending = true;
            try {
                const { data } = await Api.post(`/api/admin/clients/${clientId}/chat`, { message: text });
                if (data?.message) {
                    this.chat.messages = [...this.chat.messages, data.message];
                }
                this.chat.draft = '';
                this.scrollAdminChatToBottom();
                this.loadChatUnread();
                if (this.section === 'messages') this.loadInbox({ silent: true });
            } catch (error) {
                this.notify(error.details?.message || error.message, 'error');
            } finally {
                this.chat.sending = false;
            }
        },

        formatChatTime(ts) {
            if (!ts) return '';
            const d = new Date(String(ts).replace(' ', 'T'));
            if (Number.isNaN(d.getTime())) return String(ts).slice(11, 16);
            const now = new Date();
            const hhmm = d.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', hour12: false });
            const sameDay = d.getFullYear() === now.getFullYear() && d.getMonth() === now.getMonth() && d.getDate() === now.getDate();
            if (sameDay) return hhmm;
            const yest = new Date(now);
            yest.setDate(now.getDate() - 1);
            const isYest = d.getFullYear() === yest.getFullYear() && d.getMonth() === yest.getMonth() && d.getDate() === yest.getDate();
            if (isYest) return `Ayer ${hhmm}`;
            return d.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' }) + ` ${hhmm}`;
        },

        // ============================================================ Llamadas de voz WebRTC en la app
        get callDurationText() {
            return window.CallManager ? CallManager.formatDuration(this.call.durationSec) : '00:00';
        },

        initCallManager() {
            if (!window.CallManager || this._callMgr) return;
            this._callMgr = CallManager.create({
                role: 'admin',
                getStudioName: () => this.settings.name || 'MiStudio',
                getIcon: () => (window.APP?.basePath || '') + '/assets/brand/app-icon-192.png',
                onState: (next) => { this.call = next; },
                onNotify: (msg, type = 'success') => this.notify(msg, type),
            });
            this._callMgr.startPolling();
        },

        startClientCall(client) {
            if (!client || !this._callMgr) return;
            if (this.callNotifPermission === 'default' && window.isSecureContext && 'Notification' in window) {
                Notification.requestPermission().then((p) => { this.callNotifPermission = p; }).catch(() => {});
            }
            this._callMgr.startCall({
                clientId: client.id,
                peerName: client.name,
                peerSubtitle: client.phone ? Fmt.phone(client.phone) : '',
            });
        },

        answerCall() { this._callMgr?.answerCall(); },
        rejectCall() { this._callMgr?.rejectCall(); },
        hangupCall() { this._callMgr?.hangup('ended'); },
        toggleCallMute() { this._callMgr?.toggleMute(); },
        toggleCallSpeaker() { this._callMgr?.toggleSpeaker(); },
        setCallMinimized(val) { this._callMgr?.setMinimized(val); },

        _permsPromptKey(mode = null) {
            const m = mode || (this.isStandalone ? 'standalone' : 'browser');
            return `mistudio_notif_dismissed_admin_${m}_${window.APP?.tenantSlug || 'default'}`;
        },

        _markAdminNotifHandled() {
            this.permBannerDismissed = true;
            this.firstLaunchPermsModal = false;
            this.syncBodyScroll();
            try {
                localStorage.setItem(this._permsPromptKey(), '1');
                if (this.isStandalone) {
                    localStorage.removeItem('mistudio_pwa_fresh_install_admin');
                }
            } catch (_) {}
        },

        _resetAdminPermsForFreshInstall() {
            this.permBannerDismissed = false;
            try {
                localStorage.removeItem(this._permsPromptKey('standalone'));
                localStorage.setItem('mistudio_pwa_fresh_install_admin', '1');
            } catch (_) {}
        },

        dismissPermBanner() {
            this._markAdminNotifHandled();
        },

        dismissSubBanner() {
            this.subBannerDismissed = true;
            try {
                sessionStorage.setItem('mistudio_sub_banner_dismissed', '1');
            } catch (_) {}
        },

        initAdminPwa() {
            this.isStandalone = window.matchMedia?.('(display-mode: standalone)').matches
                || window.navigator.standalone === true;
            this.isIosDevice = /iphone|ipad|ipod/i.test(navigator.userAgent || '')
                || (navigator.platform === 'MacIntel' && Number(navigator.maxTouchPoints || 0) > 1);

            if (!window.isSecureContext || !('Notification' in window) || !('serviceWorker' in navigator)) {
                this.callNotifPermission = 'unsupported';
            } else {
                this.callNotifPermission = Notification.permission;
            }

            let dismissedForMode = false;
            try {
                dismissedForMode = localStorage.getItem(this._permsPromptKey()) === '1';
            } catch (_) {}
            if (dismissedForMode || this.callNotifPermission !== 'default') {
                this.permBannerDismissed = true;
            }
            try {
                if (sessionStorage.getItem('mistudio_sub_banner_dismissed') === '1') {
                    this.subBannerDismissed = true;
                }
            } catch (_) {}

            if (this.isStandalone) {
                try { localStorage.setItem(this._pwaInstalledKey(), '1'); } catch (_) {}
            }

            if (window.__pwaDeferredPrompt) {
                this.deferredInstallPrompt = window.__pwaDeferredPrompt;
                this.canInstallPwa = true;
                try {
                    localStorage.removeItem(this._permsPromptKey('standalone'));
                    localStorage.removeItem(this._pwaInstalledKey());
                } catch (_) {}
            }
            window.addEventListener('pwa-install-ready', () => {
                if (window.__pwaDeferredPrompt) {
                    this.deferredInstallPrompt = window.__pwaDeferredPrompt;
                    this.canInstallPwa = true;
                    try {
                        localStorage.removeItem(this._permsPromptKey('standalone'));
                        localStorage.removeItem(this._pwaInstalledKey());
                    } catch (_) {}
                }
            });
            window.addEventListener('beforeinstallprompt', (event) => {
                event.preventDefault();
                window.__pwaDeferredPrompt = event;
                this.deferredInstallPrompt = event;
                this.canInstallPwa = true;
                // Si el navegador ofrece instalar la PWA, actualmente no está instalada:
                // limpia el estado standalone previo para que la próxima instalación vuelva a pedir permisos.
                try {
                    localStorage.removeItem(this._permsPromptKey('standalone'));
                    localStorage.removeItem(this._pwaInstalledKey());
                } catch (_) {}
            });
            window.addEventListener('appinstalled', () => {
                this.isStandalone = true;
                this.canInstallPwa = false;
                this.installBannerOpen = false;
                this.installGuideOpen = false;
                this.deferredInstallPrompt = null;
                window.__pwaDeferredPrompt = null;
                try { localStorage.setItem(this._pwaInstalledKey(), '1'); } catch (_) {}
                this._resetAdminPermsForFreshInstall();
                this.notify('¡App MiStudio Admin instalada! Ábrela desde tu pantalla de inicio.');
                // En Windows / macOS / Android cuando Chrome transforma la pestaña actual en ventana PWA sin recargar
                if (window.isSecureContext && 'Notification' in window && 'serviceWorker' in navigator) {
                    setTimeout(() => {
                        if (!this.modal) {
                            this.firstLaunchPermsModal = true;
                            this.syncBodyScroll();
                        }
                    }, 450);
                }
            });

            if ('serviceWorker' in navigator && window.isSecureContext) {
                navigator.serviceWorker.register((window.APP?.basePath || '') + '/sw.js', { scope: (window.APP?.basePath || '') + '/' }).catch(() => {});
            }

            // Banner flotante de instalación PWA: aparece en cada recarga mientras no esté en modo standalone y se cierra con la X
            if (!this.isStandalone) {
                setTimeout(() => {
                    if (!this.isStandalone) this.installBannerOpen = true;
                }, 700);
            }

            // Solicitud garantizada de Web Push en TODOS los dispositivos (celular, tablet, laptop · Android, iOS, Windows, macOS):
            //  - En PWA instalada (standalone): SIEMPRE pide permisos en la primera apertura de cada instalación (1ª, 2ª, 3ª vez),
            //    incluso si ya tiene cuenta activa o permisos previos en el navegador.
            //  - En navegador nuevo / incógnito: pide permisos de inmediato si Notification.permission === 'default'.
            let isFreshInstall = false;
            try {
                isFreshInstall = this.isStandalone && localStorage.getItem('mistudio_pwa_fresh_install_admin') === '1';
            } catch (_) {}
            const pushCapable = window.isSecureContext && 'Notification' in window && 'serviceWorker' in navigator;
            const shouldPromptStandalone = this.isStandalone && pushCapable && (isFreshInstall || !dismissedForMode);
            const shouldPromptBrowser = !this.isStandalone && pushCapable && Notification.permission === 'default' && !dismissedForMode;
            if (shouldPromptStandalone || shouldPromptBrowser) {
                setTimeout(() => {
                    if (!this.modal) {
                        this.firstLaunchPermsModal = true;
                        this.syncBodyScroll();
                    }
                }, 400);
            }
        },

        _pwaInstalledKey() {
            return `mistudio_pwa_installed_admin_${window.APP?.tenantSlug || 'default'}`;
        },

        dismissInstallBanner() {
            // Solo oculta en esta carga; vuelve a aparecer al recargar la página
            this.installBannerOpen = false;
        },

        async _isPwaAlreadyInstalled() {
            if (this.isStandalone) return true;
            try {
                if (typeof navigator.getInstalledRelatedApps === 'function') {
                    const apps = await navigator.getInstalledRelatedApps();
                    if (Array.isArray(apps) && apps.length > 0) return true;
                }
            } catch (_) {}
            try {
                if (localStorage.getItem(this._pwaInstalledKey()) === '1') return true;
            } catch (_) {}
            return false;
        },

        async promptInstallPwa() {
            const promptEvent = this.deferredInstallPrompt || window.__pwaDeferredPrompt;
            if (promptEvent) {
                try {
                    await promptEvent.prompt();
                    const choice = await promptEvent.userChoice;
                    if (choice?.outcome === 'accepted') {
                        this._resetAdminPermsForFreshInstall();
                        this.canInstallPwa = false;
                        this.installBannerOpen = false;
                        try { localStorage.setItem(this._pwaInstalledKey(), '1'); } catch (_) {}
                        this.notify('Instalando MiStudio Admin…');
                    }
                } catch (_) {}
                this.deferredInstallPrompt = null;
                window.__pwaDeferredPrompt = null;
                return;
            }
            if (await this._isPwaAlreadyInstalled()) {
                this.installBannerOpen = false;
                this.notify('La app ya está instalada en este dispositivo.');
                return;
            }
            this.installBannerOpen = false;
            this.installGuideOpen = true;
        },

        dismissFirstLaunchPerms() {
            this._markAdminNotifHandled();
        },

        async acceptFirstLaunchPerms() {
            // Ejecuta Notification.requestPermission() directo dentro del clic del usuario
            await this.requestDevicePermissions(false);
        },

        async applyAppUpdate() {
            if (this.applyingUpdate) return;
            this.applyingUpdate = true;
            try {
                if (window.AppUpdater) {
                    if (this.appUpdateCount === 0) {
                        const found = await window.AppUpdater.check(true);
                        this.appUpdateCount = Number(found || 0);
                        if (this.appUpdateCount === 0) {
                            this.notify('Tu app MiStudio ya está actualizada.');
                            this.applyingUpdate = false;
                            return;
                        }
                    }
                    this.notify('Descargando última actualización de MiStudio…');
                    await window.AppUpdater.applyUpdate();
                } else {
                    window.location.reload();
                }
            } catch (_) {
                this.applyingUpdate = false;
            }
        },

        async requestDevicePermissions(includeMic = true) {
            if (!window.isSecureContext || !('Notification' in window)) {
                this.callNotifPermission = 'unsupported';
                this._markAdminNotifHandled();
                this.notify('Tu navegador no soporta notificaciones del sistema.', 'error');
                return;
            }
            try {
                const perm = await Notification.requestPermission();
                this.callNotifPermission = perm;
                this._markAdminNotifHandled();

                if (perm === 'granted') {
                    // Registra y guarda la suscripción Web Push VAPID inmediatamente en el backend
                    await window.PushClient?.subscribe('admin').catch(() => false);

                    let micOk = false;
                    if (includeMic && navigator.mediaDevices?.getUserMedia) {
                        try {
                            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                            stream.getTracks().forEach((t) => t.stop());
                            micOk = true;
                        } catch (_) {}
                    }

                    this.notify(micOk
                        ? '¡Permisos activados! Recibirás alertas de citas, pedidos, mensajes y llamadas.'
                        : '¡Notificaciones activadas! Recibirás alertas al instante de citas y pedidos.');
                    this.dispatchDeviceNotification({
                        title: 'MiStudio Admin · Notificaciones activadas',
                        body: 'Recibirás alertas al instante cuando agenden una cita o hagan un pedido.',
                        tag: 'mistudio-admin-welcome',
                    });
                } else if (perm === 'denied') {
                    this.notify('Permiso de notificaciones denegado en el navegador.', 'error');
                }
            } catch (_) {
                this._markAdminNotifHandled();
                this.notify('No se pudo solicitar el permiso de notificaciones.', 'error');
            }
        },

        async enableCallNotifications() {
            return this.requestDevicePermissions();
        },

        // ============================================================ Configuración
        clearPendingLogo() {
            if (this.logoPreview) URL.revokeObjectURL(this.logoPreview);
            this.logoFile = null;
            this.logoPreview = null;
            this.logoRemoved = false;
        },

        resetSettingsForm() {
            this.clearPendingLogo();
            this.settingsForm = { ...this.settings };
            this.errors = {};
        },

        async saveSettings() {
            this.saving = true;
            this.errors = {};
            try {
                const payload = { ...this.settingsForm };
                if (this.logoRemoved && !this.logoFile) payload.logo_url = null;

                let { data } = await Api.put('/api/admin/settings', payload);

                if (this.logoRemoved && !this.logoFile && this.settings.logo_url) {
                    data = (await Api.del('/api/admin/settings/logo')).data;
                }
                if (this.logoFile) {
                    try {
                        data = (await Api.upload('/api/admin/settings/logo', this.logoFile)).data;
                    } catch (uploadError) {
                        const message = uploadError.details?.file || uploadError.message;
                        this.errors = { ...this.errors, file_logo: message };
                        this.notify(message, 'error');
                        return;
                    }
                }

                this.clearPendingLogo();
                this.settings = data;
                this.settingsForm = { ...data };
                this.editMode.settings = false;
                this.notify('Configuración guardada. Tu portal público ya muestra los cambios.');
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        async toggleProductDeliveryMode(key) {
            const otherKey = key === 'products_pickup_enabled' ? 'products_delivery_enabled' : 'products_pickup_enabled';
            const nextVal = !Boolean(this.settings[key]);
            if (!nextVal && !Boolean(this.settings[otherKey])) {
                this.notify('Debe quedar activa al menos una modalidad de entrega (tienda o domicilio).', 'error');
                // Fuerza re-render del checkbox
                this.settings = { ...this.settings };
                return;
            }
            try {
                const { data } = await Api.put('/api/admin/settings', { [key]: nextVal });
                this.settings = data;
                this.settingsForm.products_pickup_enabled = data.products_pickup_enabled;
                this.settingsForm.products_delivery_enabled = data.products_delivery_enabled;
                const label = key === 'products_delivery_enabled' ? 'Entrega a domicilio' : 'Recoger en tienda';
                this.notify(`${label} ${nextVal ? 'activada' : 'desactivada'}.`);
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async toggleStoreCashOption(key) {
            const nextVal = !Boolean(this.settings[key]);
            try {
                const { data } = await Api.put('/api/admin/settings', { [key]: nextVal });
                this.settings = data;
                this.settingsForm.store_cash_pickup_enabled = data.store_cash_pickup_enabled;
                this.settingsForm.store_cash_delivery_enabled = data.store_cash_delivery_enabled;
                const label = key === 'store_cash_delivery_enabled'
                    ? 'Efectivo en entrega a domicilio'
                    : 'Efectivo al recoger en sucursal';
                this.notify(`${label} ${nextVal ? 'activado' : 'desactivado'}.`);
            } catch (error) {
                this.settings = { ...this.settings };
                this.notify(error.message, 'error');
            }
        },

        deliveryPropertyLabel(type) {
            const map = {
                casa: 'Casa',
                departamento: 'Departamento',
                residencia: 'Residencia / Privada',
                oficina: 'Oficina / Local',
            };
            return map[type] || type || '—';
        },

        async copyOrderAddress(order) {
            const text = order?.delivery_address_text || '';
            if (!text) return;
            try {
                await navigator.clipboard.writeText(text);
                this.notify('Dirección copiada al portapapeles.');
            } catch (_) {
                this.notify('No se pudo copiar la dirección.', 'error');
            }
        },

        async toggleModule(key) {
            const next = !this.settings[key];
            try {
                const { data } = await Api.put('/api/admin/settings', { [key]: next });
                this.settings = data;
                this.settingsForm[key] = data[key];
                const label = key === 'enable_products'
                    ? 'Productos'
                    : (key === 'enable_retouch'
                        ? 'Retoques'
                        : (key === 'enable_reviews' ? 'Comentarios y estrellas' : 'Promociones'));
                this.notify(next ? `Módulo "${label}" habilitado.` : `Módulo "${label}" desactivado.`);
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        // ============================================================ Comentarios y Calificación con Estrellas
        async loadAdminReviews() {
            this.reviewsAdmin.loading = true;
            try {
                const params = {};
                if (this.reviewsAdmin.filter && this.reviewsAdmin.filter !== 'all') params.filter = this.reviewsAdmin.filter;
                if (this.reviewsAdmin.rating) params.rating = this.reviewsAdmin.rating;
                const { data } = await Api.get('/api/admin/reviews', params);
                this.reviewsAdmin.items = data?.reviews || [];
                if (data?.summary) {
                    this.reviewsAdmin.summary = data.summary;
                    this.reviewsUnrepliedCount = Number(data.summary.unreplied_count || 0);
                }
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.reviewsAdmin.loading = false;
            }
        },

        setReviewsFilter(filter) {
            if (this.reviewsAdmin.filter === filter) return;
            this.reviewsAdmin.filter = filter;
            this.loadAdminReviews();
        },

        setReviewsRatingFilter(rating) {
            if (this.reviewsAdmin.rating === rating) return;
            this.reviewsAdmin.rating = rating;
            this.loadAdminReviews();
        },

        startReviewReply(rev) {
            this.reviewsAdmin.replyingId = rev.id;
            this.reviewsAdmin.replyDraft = rev.owner_reply || '';
        },

        async saveReviewReply(rev) {
            if (this.reviewsAdmin.savingReply) return;
            this.reviewsAdmin.savingReply = true;
            try {
                const { data } = await Api.post(`/api/admin/reviews/${rev.id}/reply`, {
                    owner_reply: this.reviewsAdmin.replyDraft,
                });
                if (data?.review) {
                    this.reviewsAdmin.items = this.reviewsAdmin.items.map((x) => (x.id === rev.id ? data.review : x));
                }
                if (data?.summary) {
                    this.reviewsAdmin.summary = data.summary;
                    this.reviewsUnrepliedCount = Number(data.summary.unreplied_count || 0);
                }
                this.reviewsAdmin.replyingId = null;
                this.reviewsAdmin.replyDraft = '';
                this.notify('Respuesta pública guardada.');
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.reviewsAdmin.savingReply = false;
            }
        },

        async toggleReviewVisibility(rev) {
            const next = !rev.is_visible;
            try {
                const { data } = await Api.patch(`/api/admin/reviews/${rev.id}/visibility`, { is_visible: next });
                if (data?.review) {
                    this.reviewsAdmin.items = this.reviewsAdmin.items.map((x) => (x.id === rev.id ? data.review : x));
                }
                if (data?.summary) {
                    this.reviewsAdmin.summary = data.summary;
                }
                this.notify(next ? 'Comentario visible en el portal.' : 'Comentario ocultado del portal.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async saveRetouchDays() {
            const days = Math.max(0, Math.min(30, Number(this.settingsForm.retouch_payment_days_before ?? 1)));
            try {
                const { data } = await Api.put('/api/admin/settings', { retouch_payment_days_before: days });
                this.settings = data;
                this.settingsForm.retouch_payment_days_before = data.retouch_payment_days_before;
                this.notify(`Plazo de pago para retoques actualizado a ${days} día(s) antes.`);
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async setAutoConfirm(enabled) {
            if (Boolean(this.settings.auto_confirm_appointments) === Boolean(enabled)) return;
            try {
                const { data } = await Api.put('/api/admin/settings', { auto_confirm_appointments: Boolean(enabled) });
                this.settings = data;
                this.settingsForm.auto_confirm_appointments = data.auto_confirm_appointments;
                this.notify(enabled
                    ? 'Confirmación automática activada: las citas en horarios libres se confirmarán al instante.'
                    : 'Confirmación manual activada: confirmarás cada cita desde tu Agenda.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async setChatRetention(days) {
            const target = Number(days);
            if (Number(this.settings.chat_retention_days || 7) === target) return;
            try {
                const { data } = await Api.put('/api/admin/settings', { chat_retention_days: target });
                this.settings = data;
                this.settingsForm.chat_retention_days = data.chat_retention_days;
                this.chat.retentionDays = Number(data.chat_retention_days || target);
                this.loadChatUnread();
                this.notify(`Vigencia del chat actualizada: los mensajes se eliminarán después de ${this.chat.retentionDays} días.`);
            } catch (error) {
                this.notify(error.details?.chat_retention_days || error.message, 'error');
            }
        },

        // ============================================================ Productos
        async loadProducts() {
            this.products.loading = true;
            try {
                this.products.items = (await Api.get('/api/admin/products')).data || [];
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.products.loading = false;
            }
        },

        clearPendingProductImage() {
            if (this.productImagePreview) URL.revokeObjectURL(this.productImagePreview);
            this.productImageFile = null;
            this.productImagePreview = null;
            this.productImageRemoved = false;
        },

        openProduct(product = null) {
            this.errors = {};
            this.editMode.product = !product;
            this.clearPendingProductImage();
            this.productForm = product
                ? { ...product, stock_quantity: Number(product.stock_quantity ?? 0) }
                : { id: null, name: '', description: '', price: '', stock_quantity: 1, image_url: null, is_active: true };
            this.modal = 'product';
        },

        onProductImageChange(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;

            delete this.errors.file_product;
            if (this.productImagePreview) URL.revokeObjectURL(this.productImagePreview);
            this.productImageFile = file;
            this.productImagePreview = URL.createObjectURL(file);
            this.productImageRemoved = false;
        },

        removeProductImage() {
            if (this.productImagePreview) URL.revokeObjectURL(this.productImagePreview);
            this.productImageFile = null;
            this.productImagePreview = null;
            this.productImageRemoved = true;
        },

        async saveProduct() {
            this.saving = true;
            this.errors = {};
            const f = this.productForm;
            const payload = {
                name: f.name,
                description: f.description,
                price: f.price,
                stock_quantity: Math.max(0, parseInt(f.stock_quantity, 10) || 0),
                image_url: this.productImageRemoved ? null : f.image_url,
                is_active: f.is_active,
            };
            try {
                let saved;
                if (f.id) {
                    saved = (await Api.put(`/api/admin/products/${f.id}`, payload)).data;
                    if (this.productImageRemoved && !this.productImageFile && f.image_url) {
                        await Api.del(`/api/admin/products/${f.id}/image`);
                    }
                } else {
                    saved = (await Api.post('/api/admin/products', payload)).data;
                }
                if (this.productImageFile && saved?.id) {
                    try {
                        await Api.upload(`/api/admin/products/${saved.id}/image`, this.productImageFile);
                    } catch (uploadErr) {
                        const msg = uploadErr.details?.file || uploadErr.message;
                        this.errors = { ...this.errors, file_product: msg };
                        this.notify(msg, 'error');
                        await this.loadProducts();
                        if (!f.id) this.productForm.id = saved.id;
                        return;
                    }
                }
                this.clearPendingProductImage();
                await this.loadProducts();
                this.closeModal();
                this.notify(f.id ? 'Producto guardado.' : 'Producto agregado.');
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        async toggleProduct(product) {
            try {
                await Api.put(`/api/admin/products/${product.id}`, { is_active: !product.is_active });
                product.is_active = !product.is_active;
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async deleteProduct(product) {
            if (!confirm(`¿Eliminar el producto "${product.name}"?`)) return;
            try {
                await Api.del(`/api/admin/products/${product.id}`);
                await this.loadProducts();
                this.notify('Producto eliminado.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        // ============================================================ Pedidos (recoger en sucursal)
        async loadOrders({ silent = false } = {}) {
            if (!silent) this.orders.loading = true;
            try {
                const response = await Api.get('/api/admin/orders', {
                    q: this.orders.q,
                    status: this.orders.status,
                });
                this.orders.items = response.data || [];
                this.orders.summary = response.meta?.summary || {};
            } catch (error) {
                if (!silent) this.notify(error.message, 'error');
            } finally {
                if (!silent) this.orders.loading = false;
            }
        },

        async changeOrderStatus(order, status) {
            if (status === 'cancelled') {
                const paidOnline = order.payment_status === 'paid' && order.mp_payment_id;
                const msg = paidOnline
                    ? `¿Cancelar el pedido ${order.order_code} de ${order.client_name}?\n\nSe hará un REEMBOLSO AUTOMÁTICO de ${Fmt.money(order.total_amount)} a la tarjeta del cliente desde tu cuenta de Mercado Pago y el stock regresará al inventario.`
                    : `¿Cancelar el pedido ${order.order_code} de ${order.client_name}?`;
                if (!confirm(msg)) return;
            }
            try {
                const { data } = await Api.patch(`/api/admin/orders/${order.id}/status`, { status });
                Object.assign(order, data);
                if (status === 'cancelled' && data?.refund?.refunded) {
                    this.notify(`Pedido ${order.order_code} cancelado y reembolsado (${Fmt.money(data.refund.amount)}) al cliente.`);
                } else {
                    this.notify(`Pedido ${order.order_code} marcado como "${ORDER_STATUS[status].label}".`);
                }
                this.loadOrders({ silent: true });
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        orderWhatsappMessage(order) {
            const firstName = (order.client_name || '').split(' ')[0];
            if (order.status === 'ready') {
                return `Hola ${firstName}, tu pedido ${order.order_code} (${Fmt.money(order.total_amount)}) ya está listo para recoger en ${this.settings.name}.`;
            }
            return `Hola ${firstName}, recibimos tu pedido ${order.order_code} (${Fmt.money(order.total_amount)}) en ${this.settings.name}. Te avisaremos cuando esté listo para recoger.`;
        },

        formatDateTime(mysqlDateTime) {
            if (!mysqlDateTime) return '';
            const d = new Date(String(mysqlDateTime).replace(' ', 'T'));
            if (Number.isNaN(d.getTime())) return mysqlDateTime;
            return d.toLocaleString('es-MX', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        },

        // ============================================================ Promociones / Anuncios
        async loadPromotions() {
            this.promotions.loading = true;
            try {
                this.promotions.items = (await Api.get('/api/admin/promotions')).data || [];
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.promotions.loading = false;
            }
        },

        switchPromoSubTab(tab) {
            this.promoSubTab = tab;
            if (tab === 'ads') this.loadPromotions();
            if (tab === 'loyalty') this.loadLoyaltyCards();
            if (tab === 'memberships') this.loadMemberships();
        },

        // ============================================================ Tarjetas de Lealtad & QR
        async loadLoyaltyCards() {
            this.loyaltyLoading = true;
            try {
                this.loyaltyCards = (await Api.get('/api/admin/loyalty-cards')).data || [];
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.loyaltyLoading = false;
            }
        },

        openLoyaltyCard(card = null) {
            this.errors = {};
            this.editMode.loyalty = !card;
            this.loyaltyForm = card ? {
                ...card,
                unlimited_redemptions: card.max_redemptions === null || card.max_redemptions === undefined,
            } : {
                id: null,
                service_id: this.activeServices[0]?.id ?? '',
                title: '',
                stamps_required: 5,
                reward_description: '',
                unlimited_redemptions: true,
                max_redemptions: null,
                validation_mode: 'auto',
                stamp_icon_type: 'check',
                stamp_icon_value: null,
                is_active: true,
            };
            this.modal = 'loyalty_card';
        },

        async uploadLoyaltyStampIcon(event) {
            const file = event.target?.files?.[0];
            if (!file) return;
            try {
                const { data } = await Api.upload('/api/admin/loyalty-cards/icon', file);
                this.loyaltyForm.stamp_icon_value = data.url;
                this.notify('Ícono de sello subido.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async saveLoyaltyCard() {
            this.saving = true;
            this.errors = {};
            try {
                const f = this.loyaltyForm;
                const payload = {
                    service_id: f.service_id,
                    title: f.title,
                    stamps_required: f.stamps_required,
                    reward_description: f.reward_description,
                    unlimited_redemptions: Boolean(f.unlimited_redemptions),
                    max_redemptions: f.unlimited_redemptions ? null : f.max_redemptions,
                    validation_mode: f.validation_mode,
                    stamp_icon_type: f.stamp_icon_type,
                    stamp_icon_value: f.stamp_icon_value,
                    is_active: Boolean(f.is_active),
                };
                if (f.id) await Api.put(`/api/admin/loyalty-cards/${f.id}`, payload);
                else await Api.post('/api/admin/loyalty-cards', payload);
                await this.loadLoyaltyCards();
                this.closeModal();
                this.notify(f.id ? 'Tarjeta de lealtad actualizada.' : 'Tarjeta de lealtad creada.');
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        async toggleLoyaltyCard(card) {
            try {
                await Api.put(`/api/admin/loyalty-cards/${card.id}`, { is_active: !card.is_active });
                await this.loadLoyaltyCards();
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async deleteLoyaltyCard(card) {
            if (!confirm(`¿Eliminar la tarjeta "${card.title}" y todo su progreso?`)) return;
            try {
                await Api.del(`/api/admin/loyalty-cards/${card.id}`);
                await this.loadLoyaltyCards();
                this.notify('Tarjeta eliminada.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async openQrScanner() {
            this.qrScan = { loading: false, busy: false, manualToken: '', cameraError: null, result: null, actionDone: null, actionMessage: '', _scanner: null };
            this.modal = 'loyalty_scanner';
            this.$nextTick(() => this.startQrCamera());
        },

        async closeQrScanner() {
            await this.stopQrCamera();
            this.closeModal();
        },

        async stopQrCamera() {
            if (this.qrScan._scanner) {
                try { await this.qrScan._scanner.stop(); } catch (_) {}
                try { this.qrScan._scanner.clear(); } catch (_) {}
                this.qrScan._scanner = null;
            }
        },

        ensureHtml5QrcodeScript() {
            if (window.Html5Qrcode) return Promise.resolve(true);
            return new Promise((resolve) => {
                const existing = document.getElementById('html5-qrcode-script');
                if (existing) {
                    existing.addEventListener('load', () => resolve(Boolean(window.Html5Qrcode)), { once: true });
                    return;
                }
                const s = document.createElement('script');
                s.id = 'html5-qrcode-script';
                s.src = 'https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js';
                s.async = true;
                s.onload = () => resolve(Boolean(window.Html5Qrcode));
                s.onerror = () => resolve(false);
                document.head.appendChild(s);
            });
        },

        async startQrCamera() {
            await this.stopQrCamera();
            this.qrScan.cameraError = null;
            const ready = await this.ensureHtml5QrcodeScript();
            if (!ready || !window.Html5Qrcode) {
                this.qrScan.cameraError = 'No se pudo cargar el lector de cámara. Puedes pegar el código manualmente abajo.';
                return;
            }
            const el = document.getElementById('loyalty-qr-reader');
            if (!el) return;
            try {
                const scanner = new window.Html5Qrcode('loyalty-qr-reader');
                this.qrScan._scanner = scanner;
                await scanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: { width: 220, height: 220 } },
                    (decodedText) => {
                        this.stopQrCamera();
                        this.inspectQrToken(decodedText);
                    },
                    () => {},
                );
            } catch (err) {
                this.qrScan.cameraError = 'No se pudo acceder a la cámara (revisa permisos del navegador). Puedes ingresar el código manualmente.';
            }
        },

        async inspectQrToken(token) {
            const clean = String(token || '').trim();
            if (!clean) return;
            this.qrScan.loading = true;
            try {
                const { data } = await Api.post('/api/admin/loyalty/scan', { qr_token: clean });
                this.qrScan.result = data;
            } catch (error) {
                this.notify(error.message || 'QR no encontrado.', 'error');
            } finally {
                this.qrScan.loading = false;
            }
        },

        async confirmQrStamp() {
            if (!this.qrScan.result?.qr_token || this.qrScan.busy || this.qrScan.actionDone) return;
            this.qrScan.busy = true;
            try {
                const { data } = await Api.post('/api/admin/loyalty/stamp', { qr_token: this.qrScan.result.qr_token });
                this.qrScan.result = data;
                this.qrScan.actionDone = 'stamped';
                this.qrScan.actionMessage = data.ready_to_redeem
                    ? `¡Tarjeta completa! (${data.current_stamps} de ${data.stamps_required}) Lista para canjear.`
                    : `✓ Sello ${data.current_stamps} de ${data.stamps_required} registrado correctamente.`;
                this.notify(this.qrScan.actionMessage);
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.qrScan.busy = false;
            }
        },

        async confirmQrRedeem() {
            if (!this.qrScan.result?.qr_token || this.qrScan.busy || this.qrScan.actionDone) return;
            this.qrScan.busy = true;
            try {
                const { data } = await Api.post('/api/admin/loyalty/redeem', { qr_token: this.qrScan.result.qr_token });
                this.qrScan.result = data;
                this.qrScan.actionDone = 'redeemed';
                this.qrScan.actionMessage = '✓ Canje confirmado correctamente.';
                this.notify('¡Canje confirmado! La tarjeta se actualizó correctamente.');
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.qrScan.busy = false;
            }
        },

        resetQrScanner() {
            this.qrScan.result = null;
            this.qrScan.actionDone = null;
            this.qrScan.actionMessage = '';
            this.qrScan.manualToken = '';
            this.$nextTick(() => this.startQrCamera());
        },

        // ============================================================ Membresías
        async loadMemberships() {
            this.membershipsLoading = true;
            try {
                this.membershipsList = (await Api.get('/api/admin/memberships')).data || [];
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.membershipsLoading = false;
            }
        },

        openMembership(m = null) {
            this.errors = {};
            this.editMode.membership = !m;
            this.membershipForm = m ? { ...m } : {
                id: null,
                service_id: this.activeServices[0]?.id ?? '',
                name: '',
                description: '',
                sessions_count: 4,
                price: '',
                validity_days: 30,
                is_active: true,
            };
            this.modal = 'membership';
        },

        async saveMembership() {
            this.saving = true;
            this.errors = {};
            try {
                const f = this.membershipForm;
                const payload = {
                    service_id: f.service_id,
                    name: f.name,
                    description: f.description,
                    sessions_count: f.sessions_count,
                    price: f.price,
                    validity_days: f.validity_days,
                    is_active: Boolean(f.is_active),
                };
                if (f.id) await Api.put(`/api/admin/memberships/${f.id}`, payload);
                else await Api.post('/api/admin/memberships', payload);
                await this.loadMemberships();
                this.closeModal();
                this.notify(f.id ? 'Membresía actualizada.' : 'Membresía creada.');
            } catch (error) {
                this.handleError(error);
            } finally {
                this.saving = false;
            }
        },

        async toggleMembership(m) {
            try {
                await Api.put(`/api/admin/memberships/${m.id}`, { is_active: !m.is_active });
                await this.loadMemberships();
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async deleteMembership(m) {
            if (!confirm(`¿Eliminar la membresía "${m.name}"?`)) return;
            try {
                await Api.del(`/api/admin/memberships/${m.id}`);
                await this.loadMemberships();
                this.notify('Membresía eliminada.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        onPromotionFileChange(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;

            if (this.promotions.preview) URL.revokeObjectURL(this.promotions.preview);
            this.promotions.file = file;
            this.promotions.preview = URL.createObjectURL(file);
            this.promotions.fileIsVideo = String(file.type || '').startsWith('video/');
        },

        clearPromotionFile() {
            if (this.promotions.preview) URL.revokeObjectURL(this.promotions.preview);
            this.promotions.file = null;
            this.promotions.preview = null;
            this.promotions.fileIsVideo = false;
        },

        async submitPromotionUpload() {
            if (!this.promotions.file) {
                this.notify('Selecciona primero una foto o video.', 'error');
                return;
            }
            this.promotions.uploading = true;
            this.errors = {};
            try {
                const fd = new FormData();
                fd.append('file', this.promotions.file);
                if (this.promotions.title?.trim()) fd.append('title', this.promotions.title.trim());
                if (this.promotions.description?.trim()) fd.append('description', this.promotions.description.trim());
                if (this.promotions.link_url?.trim()) fd.append('link_url', this.promotions.link_url.trim());
                const { data } = await Api.upload('/api/admin/promotions/upload', fd);
                this.promotions.items.unshift(data);
                this.promotions.title = '';
                this.promotions.description = '';
                this.promotions.link_url = '';
                this.clearPromotionFile();
                this.notify('Anuncio promocional guardado y publicado.');
            } catch (error) {
                const msg = error.details?.file || error.message;
                this.notify(msg, 'error');
            } finally {
                this.promotions.uploading = false;
            }
        },

        async savePromotionLink() {
            this.promotions.uploading = true;
            this.errors = {};
            try {
                const { data } = await Api.post('/api/admin/promotions', {
                    title: this.promotions.title,
                    description: this.promotions.description,
                    media_url: this.promotions.media_url,
                    link_url: this.promotions.link_url,
                });
                this.promotions.items.unshift(data);
                this.promotions.title = '';
                this.promotions.description = '';
                this.promotions.media_url = '';
                this.promotions.link_url = '';
                this.notify('Promoción con enlace publicada.');
            } catch (error) {
                this.handleError(error);
            } finally {
                this.promotions.uploading = false;
            }
        },

        async togglePromotion(promo) {
            try {
                await Api.put(`/api/admin/promotions/${promo.id}`, { is_active: !promo.is_active });
                promo.is_active = !promo.is_active;
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async deletePromotion(promo) {
            if (!confirm(`¿Eliminar esta promoción${promo.title ? ' ("' + promo.title + '")' : ''}?`)) return;
            try {
                await Api.del(`/api/admin/promotions/${promo.id}`);
                this.promotions.items = this.promotions.items.filter((p) => p.id !== promo.id);
                this.notify('Promoción eliminada.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        videoEmbed(url) {
            if (!url) return null;
            const raw = String(url).trim();
            const yt = raw.match(/(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
            if (yt) {
                return { src: `https://www.youtube.com/embed/${yt[1]}?rel=0&modestbranding=1`, vertical: /youtube\.com\/shorts\//i.test(raw) };
            }
            const tt = raw.match(/tiktok\.com\/(?:@[^/?#]+\/video\/|v\/|embed\/v2\/|player\/v1\/)(\d{10,25})/i);
            if (tt) {
                return { src: `https://www.tiktok.com/player/v1/${tt[1]}?controls=1&rel=0&music_info=0&description=0`, vertical: true };
            }
            if (/(?:facebook\.com\/(?:reel\/|watch\/?\?v=|[^/?#]+\/videos\/|share\/[rv]\/)|fb\.watch\/)/i.test(raw)) {
                return {
                    src: `https://www.facebook.com/plugins/video.php?href=${encodeURIComponent(raw)}&show_text=false`,
                    vertical: /\/reel\/|\/share\/r\//i.test(raw),
                };
            }
            const ig = raw.match(/instagram\.com\/(?:reel|p)\/([A-Za-z0-9_-]+)/i);
            if (ig) {
                return { src: `https://www.instagram.com/reel/${ig[1]}/embed/`, vertical: true };
            }
            return null;
        },

        syncBusinessSchedule() {
            this.businessScheduleErrors = {};
            this._businessScheduleIndex = {};
            this.businessScheduleDays = this.buildDaysEditor(this.settings.business_schedules || []);
        },

        applyDefaultBusinessHours() {
            this.businessScheduleDays.forEach((d) => {
                d.enabled = d.day_of_week >= 1 && d.day_of_week <= 6;
                d.start_time = '09:00';
                d.end_time = '19:00';
                d.has_break = false;
                d.break_start = '14:00';
                d.break_end = '15:00';
            });
        },

        async saveBusinessSchedule() {
            this.savingBusinessSchedule = true;
            this.businessScheduleErrors = {};
            const { schedules, indexMap } = this.serializeDays(this.businessScheduleDays);
            this._businessScheduleIndex = indexMap;
            try {
                const { data } = await Api.put('/api/admin/settings/schedules', { schedules });
                this.settings = data;
                this.syncBusinessSchedule();
                this.editMode.schedule = false;
                await this.loadStaff();
                this.notify('Horario general guardado y aplicado a tu equipo de horario completo.');
            } catch (error) {
                if (error.status === 422) {
                    this.businessScheduleErrors = error.details || {};
                    this.notify('Revisa los horarios marcados.', 'error');
                } else {
                    this.notify(error.message, 'error');
                }
            } finally {
                this.savingBusinessSchedule = false;
            }
        },

        // ============================================================ Cierre temporal
        initClosureForm() {
            this.errors = {};
            const c = this.settings.closure;
            if (c?.is_closed && c.date && c.time) {
                const today = Fmt.today();
                const tomorrow = Fmt.addDays(today, 1);
                const mode = c.date === today ? 'today' : (c.date === tomorrow ? 'tomorrow' : 'custom');
                this.closureForm = { mode, date: c.date, time: c.time, reason: c.reason || '' };
            } else {
                this.setClosureMode('today');
            }
        },

        setClosureMode(mode) {
            const today = Fmt.today();
            const tomorrow = Fmt.addDays(today, 1);
            const reason = this.closureForm?.reason || '';

            if (mode === 'today') {
                const now = new Date();
                const nextHour = Math.min(23, now.getHours() + 2);
                const time = `${String(nextHour).padStart(2, '0')}:00`;
                this.closureForm = { mode, date: today, time, reason };
            } else if (mode === 'tomorrow') {
                const dow = new Date(`${tomorrow}T00:00:00`).getDay();
                const sched = (this.settings.business_schedules || []).find((s) => s.day_of_week === dow);
                this.closureForm = { mode, date: tomorrow, time: sched?.start_time || '09:00', reason };
            } else {
                this.closureForm = {
                    mode: 'custom',
                    date: this.closureForm?.date || tomorrow,
                    time: this.closureForm?.time || '09:00',
                    reason,
                };
            }
        },

        closureLabel(date, time) {
            if (!date || !time) return '';
            const today = Fmt.today();
            const tomorrow = Fmt.addDays(today, 1);
            if (date === today) return `hoy a las ${time}`;
            if (date === tomorrow) return `mañana a las ${time}`;
            return `el ${Fmt.dateLong(date)} a las ${time}`;
        },

        async saveClosure(isClosed) {
            this.savingClosure = true;
            this.errors = {};
            const payload = isClosed
                ? { is_closed: true, date: this.closureForm.date, time: this.closureForm.time, reason: this.closureForm.reason }
                : { is_closed: false };
            try {
                const { data } = await Api.put('/api/admin/settings/closure', payload);
                this.settings = data;
                this.initClosureForm();
                this.notify(isClosed
                    ? `Local cerrado temporalmente. Se reanuda ${this.closureLabel(data.closure.date, data.closure.time)}.`
                    : 'Local reabierto. Los clientes ya pueden agendar en los horarios normales.');
            } catch (error) {
                this.handleError(error);
            } finally {
                this.savingClosure = false;
            }
        },

        // ------------------------------------------------------------ Logo (selección con vista previa; guarda al presionar "Guardar cambios")
        onLogoChange(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;

            delete this.errors.file_logo;
            if (this.logoPreview) URL.revokeObjectURL(this.logoPreview);
            this.logoFile = file;
            this.logoPreview = URL.createObjectURL(file);
            this.logoRemoved = false;
        },

        removeLogoPending() {
            if (this.logoPreview) URL.revokeObjectURL(this.logoPreview);
            this.logoFile = null;
            this.logoPreview = null;
            this.logoRemoved = true;
        },

        // ============================================================ Galería de trabajos
        async loadGallery() {
            this.gallery.loading = true;
            try {
                const { data } = await Api.get('/api/admin/gallery');
                this.gallery.items = data || [];
            } catch (error) {
                this.notify(error.message, 'error');
            } finally {
                this.gallery.loading = false;
            }
        },

        onGalleryFileChange(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;

            if (this.gallery.preview) URL.revokeObjectURL(this.gallery.preview);
            this.gallery.file = file;
            this.gallery.preview = URL.createObjectURL(file);
        },

        clearGalleryDraft() {
            if (this.gallery.preview) URL.revokeObjectURL(this.gallery.preview);
            this.gallery.file = null;
            this.gallery.preview = null;
            this.gallery.title = '';
        },

        async submitGalleryPhoto() {
            if (!this.gallery.file) {
                this.notify('Selecciona primero una foto.', 'error');
                return;
            }

            this.gallery.uploading = true;
            try {
                const formData = new FormData();
                formData.append('file', this.gallery.file);
                if (this.gallery.title && this.gallery.title.trim()) {
                    formData.append('title', this.gallery.title.trim());
                }
                const { data } = await Api.upload('/api/admin/gallery', formData);
                this.gallery.items.push(data);
                this.clearGalleryDraft();
                this.notify('Foto guardada en la galería de trabajos.');
            } catch (error) {
                const message = error.details?.file || error.message;
                this.notify(message, 'error');
            } finally {
                this.gallery.uploading = false;
            }
        },

        async deleteGalleryPhoto(item) {
            if (!confirm(`¿Eliminar la foto "${item.title || 'Trabajo'}" de la galería?`)) return;
            try {
                await Api.del(`/api/admin/gallery/${item.id}`);
                this.gallery.items = this.gallery.items.filter((i) => i.id !== item.id);
                this.notify('Foto eliminada.');
            } catch (error) {
                this.notify(error.message, 'error');
            }
        },

        async moveGalleryPhoto(index, direction) {
            const targetIndex = index + direction;
            if (targetIndex < 0 || targetIndex >= this.gallery.items.length) return;

            const items = [...this.gallery.items];
            const [moved] = items.splice(index, 1);
            items.splice(targetIndex, 0, moved);
            this.gallery.items = items;

            try {
                const ids = items.map((i) => i.id);
                await Api.put('/api/admin/gallery/reorder', { ids });
            } catch (error) {
                this.notify(error.message, 'error');
                this.loadGallery();
            }
        },

        // ============================================================ Utilidades UI
        closeModal() {
            if (this.modal === 'welcome') {
                this.dismissWelcome();
                return;
            }
            if (this.modal === 'client' && this.chatReturnClient) {
                const backClient = this.chatReturnClient;
                this.chatReturnClient = null;
                this.openClientChat(backClient);
                return;
            }
            this.chatReturnClient = null;
            this.stopAdminChatPoll();
            this.clearPendingStaffAvatar();
            this.clearPendingProductImage();
            this.modal = null;
            this.errors = {};
        },

        handleError(error) {
            if (error.status === 422) {
                this.errors = error.details || {};
                this.notify('Revisa los campos marcados.', 'error');
            } else {
                this.notify(error.message, 'error');
            }
        },

        notify(message, type = 'success') {
            const text = String(message || '').trim();
            if (!text) return;
            clearTimeout(this._toastTimer);
            const current = this.toasts[0];
            if (current && current.message === text && current.type === type) {
                this._toastTimer = setTimeout(() => { this.toasts = this.toasts.filter((t) => t.id !== current.id); }, 3200);
                return;
            }
            const id = Date.now() + Math.random();
            this.toasts = [{ id, message: text, type }];
            this._toastTimer = setTimeout(() => { this.toasts = this.toasts.filter((t) => t.id !== id); }, 3200);
        },
    };
}
