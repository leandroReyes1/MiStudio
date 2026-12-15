/**
 * Portal público One-Page:
 *   - Navegación: Inicio · Servicios · [Productos] · Agendar cita
 *   - Panel derecho de Promociones / Anuncios (si está habilitado)
 *   - Flujo de reserva de 4 pasos + Comprobante con Google Calendar / .ics
 *   - Cuentas opcionales de clientes (Invitado / Sesión con correo o Google) + "Mis citas"
 */
function portal() {
    'use strict';

    const MAX_DAYS_SHOWN = 30;
    const WEEK_DAYS = [
        { value: 1, label: 'Lunes' }, { value: 2, label: 'Martes' }, { value: 3, label: 'Miércoles' },
        { value: 4, label: 'Jueves' }, { value: 5, label: 'Viernes' }, { value: 6, label: 'Sábado' },
        { value: 0, label: 'Domingo' },
    ];

    const STATUS_BADGE = {
        pending:     'bg-amber-100 text-amber-800',
        confirmed:   'bg-emerald-100 text-emerald-800',
        in_progress: 'bg-brand/25 text-brand',
        completed:   'bg-soft text-soft-contrast',
        cancelled:   'bg-rose-100 text-rose-800',
        no_show:     'bg-rose-100 text-rose-800',
    };

    const ORDER_STATUS_BADGE = {
        pending:   'bg-amber-100 text-amber-800',
        ready:     'bg-emerald-100 text-emerald-800',
        delivered: 'bg-soft text-soft-contrast',
        cancelled: 'bg-rose-100 text-rose-800',
    };

    return {
        WEEK_DAYS,
        STATUS_BADGE,
        ORDER_STATUS_BADGE,

        loading: true,
        fatalError: null,
        toast: null,
        darkMode: Theme.isDark(),
        mobileMenuOpen: false,
        activeSection: 'inicio',
        footerInView: false,

        config: {},
        categories: [],
        activeCategory: 'ALL',
        serviceCatalogTab: 'services', // 'services' | 'retouch'
        bookingModeTab: 'services',    // 'services' | 'retouch'
        retouchServiceIds: [],
        bookingCategory: null,
        staff: [],
        gallery: [],
        carouselIndex: 0,
        _carouselTimer: null,
        _carouselPaused: false,
        _carouselTouchX: null,
        products: [],
        promotions: [],
        promoHubModal: false,
        promoHubTab: 'loyalty', // 'loyalty' | 'memberships' | 'ads'
        loyaltyCards: [],
        membershipsCatalog: [],
        myMemberships: [],
        pendingMembershipPurchase: null,
        membershipPaying: false,
        _membershipBrick: null,
        membershipBookModal: false,
        activeBookingMembership: null,
        mbDate: null,
        mbSlots: [],
        mbSlotsLoading: false,
        mbQueue: [],
        mbBooking: false,
        useMembershipCredit: false,
        bookingPaymentChoice: 'online_card', // 'online_card' | 'cash_on_site' | 'transfer_on_site'
        activePhoto: null,

        // Cuenta de cliente (null = modo invitado)
        client: null,
        myAppointments: [],
        myAppointmentsLoading: false,
        myOrders: [],
        myOrdersLoading: false,
        myStudios: [],
        _orderStatusMap: null,
        switchingStudio: false,
        switchingStudioName: '',
        switchProgress: 0,
        authModal: false,
        authTab: 'login', // 'login' | 'register' | 'google_phone' | 'forgot' | 'reset'
        authSaving: false,
        authErrors: {},
        authForm: { identifier: '', password: '', name: '', phone: '', email: '', reset_code: '', new_password: '', confirm_password: '' },
        resetHint: null,
        devResetCode: null,
        pendingGoogle: null,
        profileModal: false,
        profileTab: 'menu', // 'menu' | 'appointments' | 'orders' | 'cart' | 'promotions' | 'studios' | 'profile'
        profileForm: { name: '', phone: '', email: '', current_password: '', new_password: '' },
        profileErrors: {},
        profileSaving: false,
        profileShowPassword: false,
        avatarUploading: false,
        clientAvatarBroken: false,

        bookingModal: false,
        step: 1,
        today: Fmt.today(),
        days: [],
        selection: { service: null, isRetouch: false, staff: null, staffChosen: false, date: null, slot: null },

        rescheduleModal: false,
        rescheduleAppt: null,
        rescheduleDate: null,
        rescheduleSlot: null,
        rescheduleSlots: [],
        rescheduleSlotsLoading: false,
        rescheduleSaving: false,

        slots: [],
        slotsLoading: false,
        slotsError: null,

        form: { name: '', phone: '', email: '', notes: '' },
        errors: {},
        submitting: false,
        receipt: null,
        mpBrickError: null,
        mpBrickLoading: false,
        apptPaymentMode: 'deposit', // 'deposit' | 'full'
        apptOnlinePayExpanded: false,
        _apptBrick: null,
        _orderBrick: null,

        // Carrito de productos y pedidos (recoger en sucursal o entrega a domicilio, pago en línea MP)
        cart: [],
        cartModal: false,
        cartStep: 'cart', // 'cart' | 'pay' | 'receipt'
        orderPrefLoading: false,
        _orderPollTimer: null,
        myAddresses: [],
        myAddressesLoading: false,
        selectedAddressId: null,
        addingNewAddress: false,
        savingAddress: false,
        openCartAfterAuth: false,
        openProfileTabAfterAuth: null,
        orderForm: {
            name: '',
            phone: '',
            email: '',
            notes: '',
            pickup_method: 'branch_pickup',
            payment_method: 'mercado_pago',
            delivery_address: {
                label: '',
                property_type: 'casa',
                street: '',
                ext_number: '',
                int_number: '',
                neighborhood: '',
                cross_streets: '',
                city: '',
                state: '',
                postal_code: '',
            },
        },
        orderErrors: {},
        orderSubmitting: false,
        orderReceipt: null,

        // PWA + Notificaciones (confirmación y recordatorios 2h / 30m)
        notifications: [],
        unreadNotifications: 0,
        notifModal: false,
        // Chat directo con el estudio
        chatModal: false,
        chatMessages: [],
        chatLoading: false,
        chatDraft: '',
        chatSending: false,
        chatUnread: 0,
        chatRetentionDays: 7,
        openChatAfterAuth: false,
        _chatTimer: null,
        // Llamadas de voz WebRTC en la app
        call: { status: 'idle', callId: null, clientId: null, peerName: '', peerSubtitle: '', muted: false, speaker: false, durationSec: 0, minimized: false },
        _callMgr: null,
        installGuideModal: false,
        installBannerOpen: false,
        notifPromptDismissed: false,
        firstLaunchPermsModal: false,
        appUpdateCount: 0,
        applyingUpdate: false,
        _lastChatUnread: null,
        legalModal: null, // null | 'privacy' | 'terms'
        helpModal: false,
        reviewsModal: false,
        reviews: {
            loading: false,
            submitting: false,
            showForm: false,
            summary: { average: 0, total: 0, distribution: { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 } },
            items: [],
            can_review: false,
            eligible_appointments: [],
            has_completed_appointments: false,
            form: { rating: 5, comment: '', appointment_id: '' },
        },
        notifPermission: 'default',
        isSecureOrigin: window.isSecureContext,
        isStandalone: false,
        isIosDevice: false,
        canInstallPwa: false,
        deferredInstallPrompt: null,
        swRegistration: null,
        _pollTimer: null,

        async init() {
            this.initPwa();
            window.addEventListener('mistudio-viewport-resize', () => {
                if (this.chatModal) this.scrollChatToBottom();
            });
            window.addEventListener('popstate', (ev) => {
                const slug = ev.state?.tenantSlug;
                if (slug && slug !== window.APP?.tenantSlug) {
                    this.switchStudio({ slug, name: slug }, { pushHistory: false });
                }
            });
            try {
                await this.loadStudioData();
                this.initScrollSpy();
            } catch (error) {
                this.fatalError = error.message;
            } finally {
                this.loading = false;
            }
        },

        async loadStudioData() {
            const [config, services, staff, gallery, me] = await Promise.all([
                Api.get('/api/public/config'),
                Api.get('/api/public/services'),
                Api.get('/api/public/staff'),
                Api.get('/api/public/gallery'),
                Api.get('/api/client-auth/me').catch(() => ({ data: { authenticated: false, client: null } })),
            ]);
            this.config = config.data;
            if (config.data?.reviews_summary) {
                this.reviews.summary = {
                    ...this.reviews.summary,
                    average: Number(config.data.reviews_summary.average || 0),
                    total: Number(config.data.reviews_summary.total || 0),
                };
            }
            this.chatRetentionDays = Number(config.data?.chat_retention_days || 7);
            this.categories = services.data;
            this.staff = staff.data;
            this.gallery = gallery.data || [];
            this.products = [];
            this.promotions = [];
            this.retouchServiceIds = Array.isArray(me.data?.retouch_service_ids) ? me.data.retouch_service_ids.map(Number) : [];
            this.setClient(me.data?.client || null);

            // Carga productos y promociones solo si el negocio los habilitó en Configuración.
            const extras = [];
            if (this.config.enable_products) {
                extras.push(Api.get('/api/public/products').then((r) => {
                    this.products = r.data || [];
                    this.loadCart();
                }).catch(() => {}));
            }
            if (this.config.enable_promotions) {
                extras.push(Api.get('/api/public/promotions').then((r) => { this.promotions = r.data || []; }).catch(() => {}));
                extras.push(this.loadLoyaltyAndMemberships());
            }
            this.syncDefaultPaymentChoice();
            if (extras.length) await Promise.all(extras);

            document.title = `Reserva tu cita · ${this.config.name}`;
            this.buildDays();
            this.startCarouselAutoplay();
            this.startNotificationPolling();
            this.initCallManager();
            if (this.client && window.PushClient && 'Notification' in window && Notification.permission === 'granted') {
                window.PushClient.subscribe('client').catch(() => {});
            }
            this.handlePortalDeepLink(window.location.href);
            this.handleOAuthReturnParams();
            this.handleOrderReturnParams();
            if ('serviceWorker' in navigator && !this._swPushBound) {
                this._swPushBound = true;
                navigator.serviceWorker.addEventListener('message', (ev) => {
                    if (ev.data?.type === 'PUSH_NAVIGATE' && ev.data?.url) {
                        this.handlePortalDeepLink(ev.data.url);
                    }
                });
            }
        },

        // -------------------------------------------------------------- Comentarios y Calificación con Estrellas
        async openReviews() {
            this.reviews.showForm = false;
            this.reviewsModal = true;
            await this.loadReviews();
        },

        async loadReviews() {
            this.reviews.loading = true;
            try {
                const { data } = await Api.get('/api/public/reviews');
                this.applyReviewsData(data);
            } catch (error) {
                this.notify(error.message || 'No se pudieron cargar los comentarios.');
            } finally {
                this.reviews.loading = false;
            }
        },

        applyReviewsData(data) {
            if (!data) return;
            if (data.summary) this.reviews.summary = data.summary;
            this.reviews.items = data.reviews || [];
            this.reviews.can_review = Boolean(data.can_review);
            this.reviews.eligible_appointments = data.eligible_appointments || [];
            this.reviews.has_completed_appointments = Boolean(data.has_completed_appointments);
            if (this.reviews.eligible_appointments.length && !this.reviews.form.appointment_id) {
                this.reviews.form.appointment_id = String(this.reviews.eligible_appointments[0].id);
            }
        },

        async submitReview() {
            const comment = (this.reviews.form.comment || '').trim();
            if (!comment || this.reviews.submitting) return;
            this.reviews.submitting = true;
            try {
                const payload = {
                    rating: Number(this.reviews.form.rating || 5),
                    comment,
                };
                if (this.reviews.form.appointment_id) {
                    payload.appointment_id = Number(this.reviews.form.appointment_id);
                }
                const { data } = await Api.post('/api/public/reviews', payload);
                if (data?.public) this.applyReviewsData(data.public);
                this.reviews.form = {
                    rating: 5,
                    comment: '',
                    appointment_id: this.reviews.eligible_appointments[0] ? String(this.reviews.eligible_appointments[0].id) : '',
                };
                this.reviews.showForm = false;
                this.notify('¡Gracias por tu comentario! Ya se publicó en el estudio.');
            } catch (error) {
                this.notify(error.message || 'No se pudo publicar tu comentario.');
            } finally {
                this.reviews.submitting = false;
            }
        },

        handlePortalDeepLink(rawUrl) {
            try {
                const u = new URL(rawUrl, window.location.origin);
                const open = u.searchParams.get('open');
                if (!open) return;
                if (open === 'chat') {
                    this.openChat();
                } else if (open === 'appointments' && this.client) {
                    this.openMyAppointments();
                }
                u.searchParams.delete('open');
                const clean = u.pathname + (u.searchParams.toString() ? '?' + u.searchParams.toString() : '') + u.hash;
                window.history.replaceState({}, '', clean);
            } catch (_) {}
        },

        async switchStudio(s, { pushHistory = true } = {}) {
            if (!s || !s.slug) return;
            if (s.is_current || s.slug === window.APP?.tenantSlug) {
                this.mobileMenuOpen = false;
                this.profileModal = false;
                return;
            }

            this.mobileMenuOpen = false;
            this.profileModal = false;
            this.bookingModal = false;
            this.chatModal = false;
            this.cartModal = false;
            this.notifModal = false;
            this.authModal = false;
            this.switchingStudioName = s.name || s.slug;
            this.switchProgress = 16;
            this.switchingStudio = true;
            this.syncBodyScroll();

            let tickTimer = null;
            try {
                // Relleno progresivo suave del logo de MiStudio mientras carga el estudio destino
                tickTimer = setInterval(() => {
                    if (this.switchProgress < 84) {
                        this.switchProgress = Math.min(84, this.switchProgress + 11);
                    }
                }, 140);

                this.stopChatPoll();
                if (this._pollTimer) { clearInterval(this._pollTimer); this._pollTimer = null; }
                if (this._callMgr?.destroy) { try { this._callMgr.destroy(); } catch (_) {} this._callMgr = null; }

                if (window.APP) window.APP.tenantSlug = s.slug;
                if (pushHistory && window.history?.pushState) {
                    // Conserva el mismo pathname (cambia solo ?studio=slug) para NUNCA salir
                    // del scope de la PWA instalada en Android y evitar la barra negra de Chrome.
                    const cur = new URL(window.location.href);
                    cur.searchParams.set('studio', s.slug);
                    window.history.pushState({ tenantSlug: s.slug }, '', cur.pathname + '?' + cur.searchParams.toString());
                }

                // Limpia estado del estudio anterior antes de cargar el nuevo
                this.fatalError = null;
                this.activeCategory = 'ALL';
                this.bookingCategory = null;
                this.step = 1;
                this.activeSection = 'inicio';
                this.selection = { service: null, staff: null, staffChosen: false, date: null, slot: null };
                this.slots = [];
                this.receipt = null;
                this.chatMessages = [];
                this.chatUnread = 0;
                this._lastChatUnread = null;
                this._orderStatusMap = null;
                this.notifications = [];
                this.unreadNotifications = 0;
                this.myAppointments = [];
                this.myOrders = [];
                this.cart = [];

                await this.loadStudioData();
                this.switchProgress = 100;
                window.scrollTo({ top: 0, behavior: 'instant' });
                await new Promise((r) => setTimeout(r, 320));
            } catch (error) {
                this.notify(error?.message || 'No se pudo cambiar de estudio.', 'error');
            } finally {
                if (tickTimer) clearInterval(tickTimer);
                this.switchingStudio = false;
                this.syncBodyScroll();
            }
        },

        syncAppBadge() {
            const total = (Number(this.unreadNotifications) || 0) + (Number(this.chatUnread) || 0);
            window.AppBadge?.set(total);
        },

        syncBodyScroll() {
            const locked = Boolean(
                this.bookingModal || this.cartModal || this.notifModal || this.chatModal ||
                this.installGuideModal || this.authModal || this.profileModal ||
                this.mobileMenuOpen || this.activePhoto || this.legalModal ||
                this.reviewsModal || this.helpModal || this.switchingStudio ||
                this.firstLaunchPermsModal || this.promoHubModal ||
                this.rescheduleModal || this.membershipBookModal
            );
            if (window.ScrollLock) {
                window.ScrollLock.set(locked);
            } else {
                document.documentElement.classList.toggle('modal-scroll-lock', locked);
                document.body.classList.toggle('modal-scroll-lock', locked);
            }
        },

        printClientHelp() {
            document.body.classList.add('ms-printing-client-help');
            const cleanup = () => {
                document.body.classList.remove('ms-printing-client-help');
                window.removeEventListener('afterprint', cleanup);
            };
            window.addEventListener('afterprint', cleanup);
            setTimeout(() => {
                window.print();
                setTimeout(cleanup, 1200);
            }, 60);
        },

        // -------------------------------------------------------------- Computados

        get staffLabel() { return this.config.staff_label || 'Especialista'; },
        get staffLabelPlural() { return Fmt.plural(this.staffLabel); },
        get stepLabels() { return ['Servicio', this.staffLabel, 'Horario', 'Confirmar']; },
        get socialLinks() { return Socials.from(this.config, false); },
        get showProducts() { return !!this.config.enable_products; },
        get showPromotionsRail() { return !!this.config.enable_promotions && this.promotions.length > 0; },

        get sortedCategories() {
            return [...this.categories]
                .sort((a, b) => String(a.category || '').localeCompare(String(b.category || ''), 'es'))
                .map((g) => ({
                    ...g,
                    services: [...(g.services || [])].sort((a, b) => String(a.name || '').localeCompare(String(b.name || ''), 'es')),
                }));
        },

        get filteredCategories() {
            return this.activeCategory === 'ALL'
                ? this.sortedCategories
                : this.sortedCategories.filter((g) => g.category === this.activeCategory);
        },

        get flatFilteredServices() {
            return this.filteredCategories.flatMap((g) =>
                g.services.map((s) => ({ ...s, category: g.category }))
            );
        },

        get bookingCategoryServices() {
            if (!this.bookingCategory) return [];
            const group = this.sortedCategories.find((g) => g.category === this.bookingCategory);
            return group ? group.services : [];
        },

        get todaySchedule() {
            const dow = new Date(`${this.today}T00:00:00`).getDay();
            return (this.config.business_schedules || []).find((s) => s.day_of_week === dow) || null;
        },

        get closure() {
            return this.config.closure?.is_closed ? this.config.closure : null;
        },

        get closureReopenText() {
            const c = this.closure;
            if (!c || !c.date || !c.time) return '';
            const tomorrow = Fmt.addDays(this.today, 1);
            if (c.date === this.today) return `hoy a las ${c.time}`;
            if (c.date === tomorrow) return `mañana a las ${c.time}`;
            return `el ${Fmt.dateLong(c.date)} a las ${c.time}`;
        },

        get isSelectedDateClosed() {
            return !!(this.closure && this.selection.date && this.selection.date < this.closure.date);
        },

        get upcomingAppointmentsCount() {
            return this.myAppointments.filter((a) => a.can_cancel).length;
        },

        get activeOrdersCount() {
            return this.myOrders.filter((o) => o.status === 'pending' || o.status === 'ready').length;
        },

        get profileActivityCount() {
            return this.upcomingAppointmentsCount + (this.showProducts ? this.activeOrdersCount : 0);
        },

        get cartCount() {
            return this.cart.reduce((sum, item) => sum + Number(item.quantity || 0), 0);
        },

        get cartTotal() {
            return this.cart.reduce((sum, item) => sum + Number(item.price || 0) * Number(item.quantity || 0), 0);
        },

        buildDays() {
            const total = Math.min(this.config.booking?.max_days_ahead ?? MAX_DAYS_SHOWN, MAX_DAYS_SHOWN);
            this.days = Array.from({ length: total + 1 }, (_, i) => Fmt.addDays(this.today, i));
        },

        // -------------------------------------------------------------- Navegación One-Page + Modal de Agendar
        scrollBookingTop() {
            this.$nextTick(() => {
                if (this.$refs.bookingModalBody) this.$refs.bookingModalBody.scrollTop = 0;
            });
        },

        resetBookingState() {
            if (this._apptBrick?.unmount) {
                try { this._apptBrick.unmount(); } catch (_) {}
                this._apptBrick = null;
            }
            this.selection = { service: null, staff: null, staffChosen: false, date: null, slot: null };
            this.bookingCategory = null;
            this.form.notes = '';
            this.receipt = null;
            this.errors = {};
            this.slots = [];
            this.mpBrickError = null;
            this.apptOnlinePayExpanded = false;
            this.apptPaymentMode = 'deposit';
            this.step = 1;
        },

        openBookingModal({ resetIfFinished = true } = {}) {
            this.mobileMenuOpen = false;
            this.profileModal = false;
            this.chatModal = false;
            this.cartModal = false;
            this.notifModal = false;
            if (resetIfFinished && this.step === 6) {
                this.resetBookingState();
            }
            this.bookingModal = true;
            this.syncBodyScroll();
            this.scrollBookingTop();
        },

        closeBookingModal() {
            if (this.step === 5 && this.receipt && this.receipt.requires_payment && this.receipt.payment_status !== 'paid') {
                if (!window.confirm('¿Salir antes de completar tu pago? Tu cita quedará pendiente hasta realizar el pago.')) {
                    return;
                }
            }
            if (this._apptBrick?.unmount) {
                try { this._apptBrick.unmount(); } catch (_) {}
                this._apptBrick = null;
            }
            this.bookingModal = false;
            this.syncBodyScroll();
        },

        bookingBack() {
            if (this.step === 2) this.goTo(1);
            else if (this.step === 3) this.goTo(2);
            else if (this.step === 4) this.goTo(3);
            else if (this.step === 5 && this.apptOnlinePayExpanded && !this.receipt?.requires_payment) {
                this.apptOnlinePayExpanded = false;
                this.step = 6;
                this.scrollBookingTop();
            }
        },

        scrollToSection(id) {
            this.mobileMenuOpen = false;
            if (id === 'agendar') {
                this.openBookingModal();
                return;
            }
            this.activeSection = id;
            const el = document.getElementById(id);
            if (!el) return;
            const y = el.getBoundingClientRect().top + window.scrollY - 96;
            window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
        },

        scrollToTop() {
            this.mobileMenuOpen = false;
            this.activeSection = 'inicio';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        initScrollSpy() {
            const update = () => {
                const ids = this.showProducts ? ['inicio', 'servicios', 'productos'] : ['inicio', 'servicios'];
                let current = 'inicio';
                const marker = window.scrollY + 180;
                for (const id of ids) {
                    const el = document.getElementById(id);
                    if (el && el.offsetTop <= marker) current = id;
                }
                this.activeSection = current;

                const footer = document.getElementById('portal-footer');
                if (footer) {
                    const rect = footer.getBoundingClientRect();
                    // Oculta la barra flotante en cuanto toca el footer; vuelve a salir cuando el footer sale de pantalla.
                    if (!this.footerInView && rect.top <= window.innerHeight - 64) {
                        this.footerInView = true;
                    } else if (this.footerInView && rect.top >= window.innerHeight) {
                        this.footerInView = false;
                    }
                }
            };
            window.addEventListener('scroll', update, { passive: true });
            window.addEventListener('resize', update, { passive: true });
            this.$nextTick(update);
        },

        bookServiceFromCatalog(service, isRetouch = false) {
            if (this.step >= 5) this.resetBookingState();
            if (service?.category) this.bookingCategory = service.category;
            this.bookingModeTab = isRetouch ? 'retouch' : 'services';
            this.chooseService(service, isRetouch);
            this.openBookingModal({ resetIfFinished: false });
        },

        get eligibleRetouchServices() {
            if (!this.config?.enable_retouch || !this.client || !this.retouchServiceIds.length) return [];
            const idSet = new Set(this.retouchServiceIds.map(Number));
            const list = [];
            for (const group of this.categories) {
                for (const s of (group.services || [])) {
                    if (idSet.has(Number(s.id)) && s.retouch_price !== null && s.retouch_price !== undefined && Number(s.retouch_price) > 0) {
                        list.push({ ...s, category: group.category });
                    }
                }
            }
            return list;
        },

        get canShowRetouch() {
            return Boolean(this.config?.enable_retouch && this.client && this.eligibleRetouchServices.length > 0);
        },

        get hasAnyPaymentOption() {
            const card = Boolean(this.config?.accept_online_card && this.config?.mp_enabled);
            return card || Boolean(this.config?.accept_cash) || Boolean(this.config?.accept_transfer);
        },

        get activeMembershipForSelectedService() {
            if (!this.client || !this.selection?.service?.id || this.selection?.isRetouch) return null;
            const sid = Number(this.selection.service.id);
            return (this.myMemberships || []).find(
                (m) => m.status === 'active' && Number(m.service_id) === sid && Number(m.sessions_remaining) > 0
            ) || null;
        },

        syncDefaultPaymentChoice() {
            if (this.config?.accept_online_card && this.config?.mp_enabled) {
                this.bookingPaymentChoice = 'online_card';
            } else if (this.config?.accept_cash) {
                this.bookingPaymentChoice = 'cash_on_site';
            } else if (this.config?.accept_transfer) {
                this.bookingPaymentChoice = 'transfer_on_site';
            } else {
                this.bookingPaymentChoice = 'online_card';
            }
        },

        loyaltyPresetGlyph(name) {
            const map = { star: '★', heart: '♥', crown: '♛', sparkles: '✦', scissors: '✂', diamond: '◆', flower: '✿' };
            return map[name] || '★';
        },

        async loadLoyaltyAndMemberships() {
            try {
                const [lRes, mRes] = await Promise.all([
                    Api.get('/api/public/loyalty-cards').catch(() => ({ data: [] })),
                    Api.get('/api/public/memberships').catch(() => ({ data: { catalog: [], mine: [] } })),
                ]);
                this.loyaltyCards = lRes.data || [];
                this.membershipsCatalog = mRes.data?.catalog || [];
                this.myMemberships = mRes.data?.mine || [];
            } catch (_) {}
        },

        async openPromotionsHub(tab = 'loyalty') {
            this.promoHubTab = tab;
            await this.openProfile('promotions');
        },

        async buyMembership(plan) {
            if (!this.client) {
                this.promoHubTab = 'memberships';
                await this.openProfile('promotions');
                return;
            }
            this.membershipPaying = true;
            this.mpBrickError = null;
            try {
                const { data } = await Api.post(`/api/public/memberships/${plan.id}/purchase`, {});
                this.pendingMembershipPurchase = data;
                this.$nextTick(() => this.mountMembershipBrick(data));
            } catch (error) {
                this.notify(error.message || 'No se pudo iniciar la compra de la membresía.');
            } finally {
                this.membershipPaying = false;
            }
        },

        cancelPendingMembershipPay() {
            if (this._membershipBrick?.unmount) {
                try { this._membershipBrick.unmount(); } catch (_) {}
                this._membershipBrick = null;
            }
            this.pendingMembershipPurchase = null;
            this.mpBrickError = null;
        },

        async mountMembershipBrick(cm) {
            const pk = this.config?.mp_public_key;
            const el = document.getElementById('mp-membership-brick-container');
            if (!pk || !el || !window.MercadoPago) return;
            if (this._membershipBrick?.unmount) {
                try { this._membershipBrick.unmount(); } catch (_) {}
            }
            el.innerHTML = '';
            try {
                const mp = new window.MercadoPago(pk, { locale: 'es-MX' });
                const builder = mp.bricks();
                this._membershipBrick = await builder.create('cardPayment', 'mp-membership-brick-container', {
                    initialization: { amount: Number(cm.price_paid || 0), payer: { email: this.client?.email || '' } },
                    customization: { visual: { style: { theme: 'default' } } },
                    callbacks: {
                        onReady: () => {},
                        onSubmit: (cardFormData) => new Promise((resolve) => {
                            const body = {
                                token: cardFormData.token,
                                payment_method_id: cardFormData.payment_method_id,
                                issuer_id: cardFormData.issuer_id ? String(cardFormData.issuer_id) : undefined,
                                installments: Number(cardFormData.installments || 1),
                                payer_email: cardFormData.payer?.email || this.client?.email || 'cliente@mistudio.style',
                                device_id: typeof window.MP_DEVICE_SESSION_ID === 'string' ? window.MP_DEVICE_SESSION_ID.trim() : undefined,
                            };
                            Api.post(`/api/public/client-memberships/${cm.id}/pay`, body).then(({ data }) => {
                                if (String(data?.status || '').toLowerCase() === 'approved') {
                                    this.cancelPendingMembershipPay();
                                    this.loadLoyaltyAndMemberships();
                                    this.notify(data.status_message || '¡Membresía activada!');
                                } else {
                                    this.mpBrickError = data?.status_message || 'No se aprobó el pago. Intenta con otra tarjeta.';
                                }
                                resolve();
                            }).catch((err) => {
                                this.mpBrickError = err.message || 'Error procesando el pago.';
                                resolve();
                            });
                        }),
                        onError: () => {},
                    },
                });
            } catch (e) {
                this.mpBrickError = 'No se pudo cargar el formulario de pago.';
            }
        },

        openMembershipBooking(cm) {
            this.activeBookingMembership = cm;
            this.mbQueue = [];
            this.mbDate = this.defaultBookingDate();
            this.membershipBookModal = true;
            this.loadMembershipBookSlots();
        },

        selectMembershipBookDate(day) {
            this.mbDate = day;
            this.loadMembershipBookSlots();
        },

        async loadMembershipBookSlots() {
            if (!this.activeBookingMembership || !this.mbDate) return;
            this.mbSlotsLoading = true;
            this.mbSlots = [];
            try {
                const res = await Api.get('/api/public/availability', {
                    date: this.mbDate,
                    service_id: this.activeBookingMembership.service_id,
                });
                this.mbSlots = res.data?.slots || [];
            } catch (_) {
                this.mbSlots = [];
            } finally {
                this.mbSlotsLoading = false;
            }
        },

        isMembershipSlotQueued(date, startTime) {
            return this.mbQueue.some((x) => x.date === date && x.start_time === startTime);
        },

        toggleMembershipQueuedSlot(date, startTime) {
            const idx = this.mbQueue.findIndex((x) => x.date === date && x.start_time === startTime);
            if (idx >= 0) {
                this.mbQueue.splice(idx, 1);
                return;
            }
            const max = Number(this.activeBookingMembership?.sessions_remaining || 0);
            if (this.mbQueue.length >= max) {
                this.notify(`Solo puedes seleccionar hasta ${max} sesión(es) disponible(s).`);
                return;
            }
            this.mbQueue.push({ date, start_time: startTime });
        },

        async confirmMembershipBooking() {
            if (!this.activeBookingMembership || !this.mbQueue.length || this.mbBooking) return;
            this.mbBooking = true;
            try {
                const { data } = await Api.post(`/api/public/client-memberships/${this.activeBookingMembership.id}/book`, {
                    sessions: this.mbQueue,
                });
                this.membershipBookModal = false;
                this.mbQueue = [];
                await this.loadLoyaltyAndMemberships();
                await this.loadMyAppointments();
                this.notify(`¡Listo! Se agendaron ${(data.appointments || []).length} sesión(es) con tu membresía.`);
            } catch (error) {
                this.notify(error.message || 'No se pudieron agendar las sesiones.');
            } finally {
                this.mbBooking = false;
            }
        },

        bookStaffFromCatalog(member) {
            if (this.step >= 5) this.resetBookingState();
            this.selection.staff = member;
            this.selection.staffChosen = true;
            this.selection.slot = null;
            if (this.selection.service) {
                this.step = 3;
                this.selectDate(this.defaultBookingDate());
            } else {
                this.step = 1;
            }
            this.openBookingModal({ resetIfFinished: false });
        },

        scheduleForDay(dow) {
            return (this.config.business_schedules || []).find((s) => s.day_of_week === dow) || null;
        },

        get googleMapEmbedUrl() {
            if (this.config.maps_embed_url) return this.config.maps_embed_url;

            const url = (this.config.maps_url || '').trim();
            const address = (this.config.address || '').trim();

            if (url) {
                if (/google\.[^/]+\/maps\/embed/i.test(url)) return url;
                const dMatch = url.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/);
                if (dMatch) {
                    return `https://maps.google.com/maps?q=loc:${dMatch[1]},${dMatch[2]}&ll=${dMatch[1]},${dMatch[2]}&z=17&hl=es&output=embed`;
                }
                const qMatch = url.match(/[?&](?:q|ll|destination)=(?:loc:)?(-?\d+\.\d+)(?:%2C|,)(-?\d+\.\d+)/i);
                if (qMatch) {
                    return `https://maps.google.com/maps?q=loc:${qMatch[1]},${qMatch[2]}&ll=${qMatch[1]},${qMatch[2]}&z=17&hl=es&output=embed`;
                }
                const atMatch = url.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/);
                if (atMatch) {
                    return `https://maps.google.com/maps?q=loc:${atMatch[1]},${atMatch[2]}&ll=${atMatch[1]},${atMatch[2]}&z=17&hl=es&output=embed`;
                }
            }

            if (address) {
                return `https://maps.google.com/maps?q=${encodeURIComponent(address)}&z=17&hl=es&output=embed`;
            }

            return null;
        },

        get googleMapDirectionsUrl() {
            if (this.config.maps_url) return this.config.maps_url;
            if (this.config.address) return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(this.config.address)}`;
            return '#';
        },

        videoEmbed(url) {
            if (!url) return null;
            const raw = String(url).trim();

            // YouTube (videos normales, youtu.be y Shorts)
            const yt = raw.match(/(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
            if (yt) {
                const id = yt[1];
                return {
                    src: `https://www.youtube.com/embed/${id}?autoplay=1&mute=1&loop=1&playlist=${id}&playsinline=1&rel=0&modestbranding=1`,
                    vertical: /youtube\.com\/shorts\//i.test(raw),
                };
            }

            // TikTok (videos de PC, móvil y player/embed)
            const tt = raw.match(/tiktok\.com\/(?:@[^/?#]+\/video\/|v\/|embed\/v2\/|player\/v1\/)(\d{10,25})/i);
            if (tt) {
                return {
                    src: `https://www.tiktok.com/player/v1/${tt[1]}?autoplay=1&loop=1&controls=1&rel=0&music_info=0&description=0`,
                    vertical: true,
                };
            }

            // Facebook Reels / Videos / fb.watch
            if (/(?:facebook\.com\/(?:reel\/|watch\/?\?v=|[^/?#]+\/videos\/|share\/[rv]\/)|fb\.watch\/)/i.test(raw)) {
                return {
                    src: `https://www.facebook.com/plugins/video.php?href=${encodeURIComponent(raw)}&show_text=false&autoplay=true&mute=true&t=0`,
                    vertical: /\/reel\/|\/share\/r\//i.test(raw),
                };
            }

            // Instagram Reels / Posts (Meta no permite autoplay en su embed oficial)
            const ig = raw.match(/instagram\.com\/(?:reel|p)\/([A-Za-z0-9_-]+)/i);
            if (ig) {
                return {
                    src: `https://www.instagram.com/reel/${ig[1]}/embed/`,
                    vertical: true,
                };
            }

            return null;
        },

        // -------------------------------------------------------------- Carrito de productos y pedidos
        loadCart() {
            try {
                const raw = localStorage.getItem(this._storageKey('citas_cart'));
                const parsed = raw ? JSON.parse(raw) : [];
                if (!Array.isArray(parsed)) { this.cart = []; return; }
                const byId = new Map(this.products.map((p) => [Number(p.id), p]));
                this.cart = parsed
                    .map((row) => {
                        const prod = byId.get(Number(row.product_id));
                        if (!prod) return null;
                        const qty = Math.max(1, Math.min(99, parseInt(row.quantity, 10) || 1));
                        return { product_id: prod.id, name: prod.name, price: prod.price, image_url: prod.image_url, quantity: qty };
                    })
                    .filter(Boolean);
            } catch (_) {
                this.cart = [];
            }
        },

        persistCart() {
            try {
                const minimal = this.cart.map((c) => ({ product_id: c.product_id, quantity: c.quantity }));
                localStorage.setItem(this._storageKey('citas_cart'), JSON.stringify(minimal));
            } catch (_) {}
        },

        cartQty(productId) {
            const found = this.cart.find((c) => Number(c.product_id) === Number(productId));
            return found ? found.quantity : 0;
        },

        productStock(productId) {
            const p = this.products.find((x) => Number(x.id) === Number(productId));
            return p ? Math.max(0, Number(p.stock_quantity ?? 0)) : 99;
        },

        addToCart(product) {
            const maxStock = Math.max(0, Number(product.stock_quantity ?? 0));
            if (maxStock <= 0) {
                this.notify(`"${product.name}" está agotado por el momento.`);
                return;
            }
            const existing = this.cart.find((c) => Number(c.product_id) === Number(product.id));
            if (existing) {
                if (existing.quantity >= maxStock) {
                    this.notify(`Solo hay ${maxStock} unidad(es) disponibles de "${product.name}".`);
                    return;
                }
                existing.quantity = Math.min(maxStock, 99, existing.quantity + 1);
            } else {
                this.cart.push({
                    product_id: product.id,
                    name: product.name,
                    price: product.price,
                    image_url: product.image_url,
                    quantity: 1,
                });
            }
            this.persistCart();
            this.notify(`"${product.name}" agregado al carrito.`);
        },

        updateCartQty(productId, delta) {
            const idx = this.cart.findIndex((c) => Number(c.product_id) === Number(productId));
            if (idx === -1) return;
            const maxStock = this.productStock(productId);
            const next = this.cart[idx].quantity + delta;
            if (next <= 0) {
                this.cart.splice(idx, 1);
            } else if (delta > 0 && next > maxStock) {
                this.notify(`Solo hay ${maxStock} unidad(es) disponibles de "${this.cart[idx].name}".`);
                return;
            } else {
                this.cart[idx].quantity = Math.min(maxStock, 99, next);
            }
            this.persistCart();
        },

        removeFromCart(productId) {
            this.cart = this.cart.filter((c) => Number(c.product_id) !== Number(productId));
            this.persistCart();
        },

        emptyDeliveryAddress() {
            return {
                label: '',
                property_type: 'casa',
                street: '',
                ext_number: '',
                int_number: '',
                neighborhood: '',
                cross_streets: '',
                city: '',
                state: '',
                postal_code: '',
            };
        },

        promptCartAuth(tab = 'register') {
            this.openCartAfterAuth = true;
            this.cartModal = false;
            this.openAuth(tab);
        },

        async loadMyAddresses() {
            if (!this.client) {
                this.myAddresses = [];
                this.selectedAddressId = null;
                this.addingNewAddress = false;
                return;
            }
            this.myAddressesLoading = true;
            try {
                const { data } = await Api.get('/api/public/me/addresses');
                this.myAddresses = Array.isArray(data) ? data : [];
                if (this.myAddresses.length > 0) {
                    const current = this.myAddresses.find((a) => Number(a.id) === Number(this.selectedAddressId))
                        || this.myAddresses.find((a) => a.is_default)
                        || this.myAddresses[0];
                    if (current && !this.addingNewAddress) {
                        this.selectSavedAddress(current);
                    }
                } else {
                    this.selectedAddressId = null;
                    this.addingNewAddress = true;
                }
            } catch (_) {
                this.myAddresses = [];
            } finally {
                this.myAddressesLoading = false;
            }
        },

        selectSavedAddress(addr) {
            if (!addr) return;
            this.selectedAddressId = Number(addr.id);
            this.addingNewAddress = false;
            this.orderForm.delivery_address = {
                label: addr.label || '',
                property_type: addr.property_type || 'casa',
                street: addr.street || '',
                ext_number: addr.ext_number || '',
                int_number: addr.int_number || '',
                neighborhood: addr.neighborhood || '',
                cross_streets: addr.cross_streets || '',
                city: addr.city || '',
                state: addr.state || '',
                postal_code: addr.postal_code || '',
            };
            this.orderErrors = {};
        },

        startNewAddress() {
            this.addingNewAddress = true;
            this.selectedAddressId = null;
            this.orderForm.delivery_address = this.emptyDeliveryAddress();
            this.orderErrors = {};
        },

        cancelNewAddress() {
            if (!this.myAddresses.length) return;
            this.addingNewAddress = false;
            const preferred = this.myAddresses.find((a) => a.is_default) || this.myAddresses[0];
            if (preferred) this.selectSavedAddress(preferred);
        },

        validateDeliveryAddressFields() {
            const addr = this.orderForm.delivery_address || {};
            const errs = {};
            if (!(addr.street || '').trim()) errs.street = 'Ingresa la calle.';
            if (!(addr.ext_number || '').trim()) errs.ext_number = 'Ingresa el número exterior.';
            if (!(addr.property_type || '').trim()) errs.property_type = 'Selecciona el tipo de inmueble.';
            if (!(addr.neighborhood || '').trim()) errs.neighborhood = 'Ingresa la colonia o fraccionamiento.';
            if (!(addr.city || '').trim()) errs.city = 'Ingresa el municipio o ciudad.';
            if (!(addr.state || '').trim()) errs.state = 'Ingresa el estado.';
            if (!(addr.postal_code || '').trim() || (addr.postal_code || '').trim().length < 4) errs.postal_code = 'Ingresa un código postal válido.';
            return errs;
        },

        async saveNewAddress() {
            if (!this.client) {
                this.promptCartAuth('login');
                return;
            }
            const errs = this.validateDeliveryAddressFields();
            if (Object.keys(errs).length) {
                this.orderErrors = errs;
                return;
            }
            this.orderErrors = {};
            this.savingAddress = true;
            try {
                const addr = this.orderForm.delivery_address || {};
                const { data } = await Api.post('/api/public/me/addresses', {
                    label: (this.client?.name || '').trim().slice(0, 60) || undefined,
                    property_type: addr.property_type || 'casa',
                    street: (addr.street || '').trim(),
                    ext_number: (addr.ext_number || '').trim(),
                    int_number: (addr.int_number || '').trim() || undefined,
                    neighborhood: (addr.neighborhood || '').trim(),
                    cross_streets: (addr.cross_streets || '').trim() || undefined,
                    city: (addr.city || '').trim(),
                    state: (addr.state || '').trim(),
                    postal_code: (addr.postal_code || '').trim(),
                    is_default: this.myAddresses.length === 0,
                });
                this.myAddresses = Array.isArray(data?.addresses) ? data.addresses : this.myAddresses;
                if (data?.address) {
                    this.selectSavedAddress(data.address);
                }
                this.notify('Dirección guardada en Mis direcciones.');
            } catch (error) {
                if (error.status === 422) {
                    this.orderErrors = error.details || {};
                } else {
                    this.notify(error.message);
                }
            } finally {
                this.savingAddress = false;
            }
        },

        async setDefaultAddress(id) {
            try {
                const { data } = await Api.patch(`/api/public/me/addresses/${id}/default`, {});
                this.myAddresses = Array.isArray(data?.addresses) ? data.addresses : this.myAddresses;
                this.notify('Dirección marcada como predeterminada.');
            } catch (error) {
                this.notify(error.message);
            }
        },

        async deleteSavedAddress(id) {
            if (!window.confirm('¿Eliminar esta dirección guardada?')) return;
            try {
                const { data } = await Api.del(`/api/public/me/addresses/${id}`);
                this.myAddresses = Array.isArray(data?.addresses) ? data.addresses : [];
                if (this.myAddresses.length > 0) {
                    if (Number(this.selectedAddressId) === Number(id)) {
                        const next = this.myAddresses.find((a) => a.is_default) || this.myAddresses[0];
                        if (next) this.selectSavedAddress(next);
                    }
                } else {
                    this.selectedAddressId = null;
                    this.addingNewAddress = true;
                    this.orderForm.delivery_address = this.emptyDeliveryAddress();
                }
                this.notify('Dirección eliminada.');
            } catch (error) {
                this.notify(error.message);
            }
        },

        scrollCartTop() {
            this.$nextTick(() => {
                if (this.$refs.cartScroll) this.$refs.cartScroll.scrollTop = 0;
            });
        },

        get canPayOrderOnline() {
            return Boolean(this.config.mp_enabled);
        },

        get canPayOrderCash() {
            return this.orderForm.pickup_method === 'home_delivery'
                ? Boolean(this.config.store_cash_delivery_enabled)
                : Boolean(this.config.store_cash_pickup_enabled);
        },

        get canCheckoutOrder() {
            return this.canPayOrderOnline || this.canPayOrderCash;
        },

        syncOrderPaymentMethod() {
            if (this.orderForm.payment_method === 'cash' && !this.canPayOrderCash) {
                this.orderForm.payment_method = this.canPayOrderOnline ? 'mercado_pago' : 'mercado_pago';
            } else if (this.orderForm.payment_method === 'mercado_pago' && !this.canPayOrderOnline && this.canPayOrderCash) {
                this.orderForm.payment_method = 'cash';
            } else if (!this.orderForm.payment_method) {
                this.orderForm.payment_method = this.canPayOrderOnline ? 'mercado_pago' : (this.canPayOrderCash ? 'cash' : 'mercado_pago');
            }
        },

        setOrderPickupMethod(method) {
            this.orderForm.pickup_method = method;
            this.syncOrderPaymentMethod();
        },

        openCart() {
            this.orderErrors = {};
            this.orderReceipt = null;
            this.mpBrickError = null;
            this.cartStep = 'cart';
            if (this.client) {
                this.orderForm.name = this.orderForm.name || this.client.name || '';
                this.orderForm.phone = this.orderForm.phone || (this.client.phone ? Fmt.phone(this.client.phone) : '');
                this.orderForm.email = this.orderForm.email || this.client.email || '';
                this.loadMyAddresses();
            }
            const pickupOn = this.config.products_pickup_enabled !== false;
            const deliveryOn = Boolean(this.config.products_delivery_enabled);
            if (this.orderForm.pickup_method === 'home_delivery' && !deliveryOn) {
                this.orderForm.pickup_method = 'branch_pickup';
            } else if (this.orderForm.pickup_method === 'branch_pickup' && !pickupOn && deliveryOn) {
                this.orderForm.pickup_method = 'home_delivery';
            }
            this.syncOrderPaymentMethod();
            this.cartModal = true;
            this.syncBodyScroll();
            this.scrollCartTop();
        },

        stopOrderStatusPoll() {
            if (this._orderPollTimer) {
                clearInterval(this._orderPollTimer);
                this._orderPollTimer = null;
            }
        },

        startOrderStatusPoll(orderId) {
            this.stopOrderStatusPoll();
            if (!orderId || !this.client) return;
            let ticks = 0;
            const checkOnce = async () => {
                ticks += 1;
                if (ticks > 40 || !this.cartModal || this.cartStep !== 'receipt') {
                    this.stopOrderStatusPoll();
                    return;
                }
                try {
                    const { data } = await Api.get(`/api/public/orders/${orderId}/status`);
                    const st = String(data?.payment_status || '').toLowerCase();
                    const ord = data?.order || {};
                    if (st === 'paid') {
                        this.stopOrderStatusPoll();
                        this.orderReceipt = {
                            ...(this.orderReceipt || {}),
                            ...ord,
                            code: ord.code || ord.order_code || data.code,
                            order_code: ord.order_code || ord.code || data.code,
                            payment_status: 'paid',
                            status_message: data.status_message || '¡Pago aprobado!',
                            client: ord.client || { name: ord.client_name || this.client?.name || '' },
                        };
                        this.cart = [];
                        this.persistCart();
                        this.orderForm.notes = '';
                        Api.get('/api/public/products').then((r) => { this.products = r.data || []; }).catch(() => {});
                        if (this.client) this.loadMyOrders();
                        this.notify('¡Pago aprobado! Tu pedido quedó confirmado.');
                    } else if (st === 'rejected') {
                        this.stopOrderStatusPoll();
                        this.orderReceipt = {
                            ...(this.orderReceipt || {}),
                            ...ord,
                            payment_status: 'rejected',
                            mp_status: 'rejected',
                            status_message: data.status_message || 'Pago rechazado por el banco o medio de pago.',
                            client: ord.client || { name: ord.client_name || this.client?.name || '' },
                        };
                        this.notify('Pago rechazado por el banco o medio de pago.');
                    }
                } catch (_) {
                    // Silencioso en polling
                }
            };
            this._orderPollTimer = setInterval(checkOnce, 3500);
        },

        async payOrderWithPreference() {
            if (!this.orderReceipt?.id || this.orderPrefLoading) return;
            this.orderPrefLoading = true;
            this.mpBrickError = null;
            try {
                const deviceId = (typeof window.MP_DEVICE_SESSION_ID === 'string' && window.MP_DEVICE_SESSION_ID.trim())
                    ? window.MP_DEVICE_SESSION_ID.trim()
                    : undefined;
                const { data } = await Api.post(`/api/public/orders/${this.orderReceipt.id}/preference`, {
                    payer_email: this.orderReceipt.client?.email || this.orderForm.email || this.client?.email || undefined,
                    device_id: deviceId,
                });
                if (data?.checkout_url) {
                    window.location.href = data.checkout_url;
                    return;
                }
                this.mpBrickError = 'No se pudo obtener el enlace de Mercado Pago. Intenta de nuevo.';
            } catch (error) {
                this.mpBrickError = error?.message || 'No se pudo iniciar el pago con Mercado Pago.';
                this.notify(this.mpBrickError);
            } finally {
                this.orderPrefLoading = false;
            }
        },

        retryOrderPayment() {
            this.stopOrderStatusPoll();
            if (this._orderBrick?.unmount) {
                try { this._orderBrick.unmount(); } catch (_) {}
                this._orderBrick = null;
            }
            this.orderReceipt = null;
            this.mpBrickError = null;
            this.cartStep = 'cart';
            this.syncOrderPaymentMethod();
            this.scrollCartTop();
        },

        async handleOrderReturnParams() {
            let url;
            try { url = new URL(window.location.href); } catch (_) { return; }
            const orderPayment = (url.searchParams.get('order_payment') || '').toLowerCase();
            const orderId = Number(url.searchParams.get('order_id') || 0);
            if (!orderPayment && !orderId) return;

            url.searchParams.delete('order_payment');
            url.searchParams.delete('order_id');
            ['collection_id', 'collection_status', 'payment_id', 'status', 'external_reference', 'payment_type', 'merchant_order_id', 'preference_id', 'site_id', 'processing_mode', 'merchant_account_id'].forEach((k) => url.searchParams.delete(k));
            try {
                const qs = url.searchParams.toString();
                window.history.replaceState({}, document.title, (url.pathname || '/') + (qs ? `?${qs}` : '') + (url.hash || ''));
            } catch (_) {}

            if (!orderId || !this.client) return;

            try {
                const { data } = await Api.get(`/api/public/orders/${orderId}/status`);
                const ord = data?.order || {};
                const backendStatus = String(data?.payment_status || '').toLowerCase();
                const effectiveStatus = backendStatus === 'paid'
                    ? 'paid'
                    : ((backendStatus === 'rejected' || orderPayment === 'rejected' || orderPayment === 'failure') ? 'rejected' : 'pending');

                this.orderReceipt = {
                    ...ord,
                    code: ord.code || ord.order_code || data?.code,
                    order_code: ord.order_code || ord.code || data?.code,
                    payment_status: effectiveStatus,
                    status_message: effectiveStatus === 'rejected'
                        ? (data?.status_message || 'Pago rechazado por el banco o medio de pago.')
                        : (data?.status_message || ''),
                    client: ord.client || { name: ord.client_name || this.client?.name || '' },
                };
                this.cartStep = 'receipt';
                this.cartModal = true;
                this.syncBodyScroll();

                if (effectiveStatus === 'paid') {
                    this.cart = [];
                    this.persistCart();
                    this.orderForm.notes = '';
                    Api.get('/api/public/products').then((r) => { this.products = r.data || []; }).catch(() => {});
                    this.loadMyOrders();
                    this.notify('¡Pago aprobado! Aquí tienes la ficha de tu pedido.');
                } else if (effectiveStatus === 'rejected') {
                    this.notify('Pago rechazado por el banco o medio de pago.');
                } else {
                    this.startOrderStatusPoll(orderId);
                }
            } catch (_) {
                if (orderPayment === 'rejected' || orderPayment === 'failure') {
                    this.notify('Pago rechazado por el banco o medio de pago.');
                }
            }
        },

        closeCart() {
            if (this.cartStep === 'pay' && this.orderReceipt && this.orderReceipt.payment_status !== 'paid') {
                if (!window.confirm('¿Salir antes de completar tu pago? Tus productos seguirán en tu carrito y no se registrará ningún pedido.')) {
                    return;
                }
            }
            this.stopOrderStatusPoll();
            if (this._orderBrick?.unmount) {
                try { this._orderBrick.unmount(); } catch (_) {}
                this._orderBrick = null;
            }
            this.cartModal = false;
            this.cartStep = 'cart';
            this.orderReceipt = null;
            this.orderErrors = {};
            this.mpBrickError = null;
            this.syncBodyScroll();
        },

        async submitOrder() {
            this.orderErrors = {};
            if (!this.client) {
                this.promptCartAuth('login');
                return;
            }
            if (!this.cart.length) {
                this.orderErrors.items = 'Tu carrito está vacío.';
                return;
            }
            this.syncOrderPaymentMethod();
            if (!this.canCheckoutOrder) {
                this.orderErrors.general = 'Este estudio aún no ha habilitado un método de pago para esta modalidad de entrega.';
                return;
            }
            const selectedPayment = this.orderForm.payment_method === 'cash' ? 'cash' : 'mercado_pago';
            if (selectedPayment === 'cash' && !this.canPayOrderCash) {
                this.orderErrors.payment_method = 'El pago en efectivo no está habilitado para la modalidad de entrega seleccionada.';
                return;
            }
            if (selectedPayment === 'mercado_pago' && !this.canPayOrderOnline) {
                this.orderErrors.general = 'Este estudio aún no ha conectado Mercado Pago para cobros en línea.';
                return;
            }
            if ((this.orderForm.name || '').trim().length < 2) {
                this.orderErrors.client_name = 'Escribe tu nombre completo.';
            }
            if ((this.orderForm.phone || '').replace(/\D/g, '').length < 10) {
                this.orderErrors.client_phone = 'Escribe un WhatsApp de 10 dígitos.';
            }

            const isDelivery = this.orderForm.pickup_method === 'home_delivery';
            const useSavedAddress = isDelivery && !this.addingNewAddress && this.selectedAddressId && this.myAddresses.length > 0;
            if (isDelivery && !useSavedAddress) {
                Object.assign(this.orderErrors, this.validateDeliveryAddressFields());
            }
            if (Object.keys(this.orderErrors).length) return;

            this.orderSubmitting = true;
            try {
                const payload = {
                    client_name: this.orderForm.name.trim(),
                    client_phone: this.orderForm.phone,
                    client_email: (this.orderForm.email || this.client?.email || '').trim() || undefined,
                    pickup_method: this.orderForm.pickup_method,
                    payment_method: selectedPayment,
                    notes: this.orderForm.notes,
                    items: this.cart.map((c) => ({ product_id: c.product_id, quantity: c.quantity })),
                };
                if (isDelivery) {
                    if (useSavedAddress) {
                        payload.address_id = Number(this.selectedAddressId);
                    } else {
                        const addr = this.orderForm.delivery_address || {};
                        payload.delivery_address = {
                            label: (this.client?.name || '').trim().slice(0, 60) || undefined,
                            property_type: addr.property_type || 'casa',
                            street: (addr.street || '').trim(),
                            ext_number: (addr.ext_number || '').trim(),
                            int_number: (addr.int_number || '').trim() || undefined,
                            neighborhood: (addr.neighborhood || '').trim(),
                            cross_streets: (addr.cross_streets || '').trim() || undefined,
                            city: (addr.city || '').trim(),
                            state: (addr.state || '').trim(),
                            postal_code: (addr.postal_code || '').trim(),
                        };
                    }
                }

                const { data } = await Api.post('/api/public/orders', payload);
                this.orderReceipt = data;
                this.mpBrickError = null;
                this.addingNewAddress = false;

                if (selectedPayment === 'cash') {
                    // Pedido en efectivo confirmado de inmediato: vacía carrito, actualiza stock y muestra ficha
                    this.cartStep = 'receipt';
                    this.cart = [];
                    this.persistCart();
                    this.orderForm.notes = '';
                    this.scrollCartTop();
                    Api.get('/api/public/products').then((r) => { this.products = r.data || []; }).catch(() => {});
                    if (this.client) {
                        this.loadMyOrders();
                        if (isDelivery) this.loadMyAddresses();
                    }
                    this.notify('¡Pedido confirmado! Pagarás en efectivo al recibir tus productos.');
                } else {
                    // Pago en línea: NO vacía el carrito ni muestra pedido activo hasta que Mercado Pago apruebe el cobro
                    this.cartStep = 'pay';
                    this.scrollCartTop();
                    if (this.client && isDelivery) {
                        this.loadMyAddresses();
                    }
                    this.$nextTick(() => this.mountStudioBrick('order', data.id, Number(data.total_amount), data.client?.email || this.orderForm.email || this.client?.email || ''));
                }
            } catch (error) {
                if (error.status === 401) {
                    this.promptCartAuth('login');
                } else if (error.status === 422) {
                    const details = error.details || {};
                    this.orderErrors = { ...details };
                    const visible = ['client_name', 'client_phone', 'street', 'ext_number', 'property_type', 'neighborhood', 'city', 'state', 'postal_code', 'items', 'pickup_method', 'payment_method'];
                    const hidden = Object.entries(details).filter(([k, m]) => !visible.includes(k) && typeof m === 'string').map(([, m]) => m);
                    if (hidden.length || !Object.keys(details).length) {
                        this.orderErrors.general = hidden.length ? hidden.join(' ') : error.message;
                    }
                    this.scrollCartTop();
                } else {
                    this.orderErrors = { general: error.message };
                }
            } finally {
                this.orderSubmitting = false;
            }
        },

        productWhatsappUrl(product) {
            if (!this.config.whatsapp_number) return '#';
            return Fmt.wa(this.config.whatsapp_number, `Hola, me interesa el producto "${product.name}" (${Fmt.money(product.price)}). ¿Está disponible?`);
        },

        // -------------------------------------------------------------- Carrusel 3D desde el centro / Lightbox / Tema
        startCarouselAutoplay() {
            if (this._carouselTimer) clearInterval(this._carouselTimer);
            if (!this.gallery || this.gallery.length <= 1) return;
            this._carouselTimer = setInterval(() => {
                if (!this._carouselPaused && !document.hidden && !this.activePhoto) {
                    this.carouselNext();
                }
            }, 3400);
        },

        pauseCarousel() { this._carouselPaused = true; },
        resumeCarousel() { this._carouselPaused = false; },

        carouselPrev() {
            const len = this.gallery.length;
            if (len <= 1) return;
            this.carouselIndex = (this.carouselIndex - 1 + len) % len;
        },

        carouselNext() {
            const len = this.gallery.length;
            if (len <= 1) return;
            this.carouselIndex = (this.carouselIndex + 1) % len;
        },

        galleryOffset(idx) {
            const len = this.gallery.length;
            if (len <= 1) return 0;
            let diff = (idx - this.carouselIndex) % len;
            if (diff > len / 2) diff -= len;
            if (diff < -len / 2) diff += len;
            return diff;
        },

        gallerySlideStyle(idx) {
            const diff = this.galleryOffset(idx);
            const abs = Math.abs(diff);
            if (abs === 0) {
                return 'transform: translateX(0%) scale(1) rotateY(0deg); opacity: 1; z-index: 30;';
            }
            if (abs === 1) {
                const sign = diff > 0 ? 1 : -1;
                return `transform: translateX(${sign * 62}%) scale(0.82) rotateY(${sign * -18}deg); opacity: 0.85; z-index: 20;`;
            }
            if (abs === 2) {
                const sign = diff > 0 ? 1 : -1;
                return `transform: translateX(${sign * 105}%) scale(0.66) rotateY(${sign * -28}deg); opacity: 0.42; z-index: 10;`;
            }
            const sign = diff > 0 ? 1 : -1;
            return `transform: translateX(${sign * 130}%) scale(0.5) rotateY(${sign * -35}deg); opacity: 0; z-index: 1; pointer-events: none;`;
        },

        onGallerySlideClick(idx, item) {
            if (this.galleryOffset(idx) === 0) {
                this.openPhoto(item);
            } else {
                this.carouselIndex = idx;
            }
        },

        onCarouselTouchStart(event) {
            this._carouselTouchX = event.touches?.[0]?.clientX ?? null;
            this.pauseCarousel();
        },

        onCarouselTouchEnd(event) {
            const endX = event.changedTouches?.[0]?.clientX ?? null;
            if (this._carouselTouchX !== null && endX !== null) {
                const delta = endX - this._carouselTouchX;
                if (delta > 40) this.carouselPrev();
                else if (delta < -40) this.carouselNext();
            }
            this._carouselTouchX = null;
            this.resumeCarousel();
        },

        openPhoto(photo) { this.activePhoto = photo; },
        closePhoto() { this.activePhoto = null; },
        toggleTheme() { this.darkMode = Theme.toggle() === 'dark'; },

        // -------------------------------------------------------------- Stepper y Pasos de Reserva
        canGoTo(target) {
            if (target === 1) return true;
            if (target === 2) return !!this.selection.service;
            if (target === 3) return !!this.selection.service && this.selection.staffChosen;
            if (target === 4) return !!this.selection.slot;
            return false;
        },

        goTo(target) {
            if (!this.canGoTo(target)) return;
            this.step = target;
            this.$nextTick(() => {
                const stepper = document.getElementById('stepper');
                const targetY = stepper ? Math.max(0, stepper.getBoundingClientRect().top + window.scrollY - 100) : 0;
                if (stepper && window.scrollY > targetY) {
                    window.scrollTo({ top: targetY, behavior: 'smooth' });
                }
            });
        },

        defaultBookingDate() {
            if (this.closure && this.closure.date > this.today && this.days.includes(this.closure.date)) {
                return this.closure.date;
            }
            return this.today;
        },

        chooseService(service, isRetouch = false) {
            const effectiveService = isRetouch
                ? { ...service, price: Number(service.retouch_price ?? service.price) }
                : service;
            if (this.selection.service?.id !== effectiveService.id || this.selection.isRetouch !== Boolean(isRetouch)) {
                this.selection.slot = null;
            }
            this.selection.service = effectiveService;
            this.selection.isRetouch = Boolean(isRetouch);
            if (this.selection.staffChosen) {
                this.goTo(3);
                this.selectDate(this.selection.date || this.defaultBookingDate());
            } else {
                this.goTo(2);
            }
        },

        chooseStaff(member) {
            this.selection.staff = member;
            this.selection.staffChosen = true;
            this.selection.slot = null;
            this.goTo(3);
            this.selectDate(this.selection.date || this.defaultBookingDate());
        },

        jumpToReopenDate() {
            const target = this.closure?.date;
            if (!target || !this.days.includes(target)) return;
            this.selectDate(target);
            this.$nextTick(() => {
                const idx = this.days.indexOf(target);
                this.$refs.days?.children?.[idx]?.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
            });
        },

        async selectDate(day) {
            this.selection.date = day;
            this.selection.slot = null;
            await this.loadSlots();
        },

        nextDay() {
            const index = this.days.indexOf(this.selection.date);
            if (index > -1 && index < this.days.length - 1) {
                this.selectDate(this.days[index + 1]);
                this.$nextTick(() => {
                    this.$refs.days?.children?.[index + 1]?.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
                });
            }
        },

        async loadSlots() {
            this.slotsLoading = true;
            this.slotsError = null;
            this.slots = [];
            const requested = `${this.selection.date}|${this.selection.service.id}|${this.selection.staff?.id ?? ''}`;
            this._lastRequest = requested;

            try {
                const response = await Api.get('/api/public/availability', {
                    date: this.selection.date,
                    service_id: this.selection.service.id,
                    staff_id: this.selection.staff?.id,
                });
                if (this._lastRequest === requested) this.slots = response.data.slots;
            } catch (error) {
                if (this._lastRequest === requested) this.slotsError = error.message;
            } finally {
                if (this._lastRequest === requested) this.slotsLoading = false;
            }
        },

        chooseSlot(slot) {
            this.selection.slot = slot;
            this.goTo(4);
        },

        async submit() {
            this.errors = {};
            if (this.form.name.trim().length < 2) this.errors.client_name = 'Escribe tu nombre.';
            if (this.form.phone.replace(/\D/g, '').length < 10) this.errors.client_phone = 'Escribe un WhatsApp de 10 dígitos.';
            if (Object.keys(this.errors).length) return;

            this.submitting = true;
            try {
                if (this.client && !this.client.phone && this.form.phone.replace(/\D/g, '').length >= 10) {
                    try {
                        const phoneRes = await Api.post('/api/client-auth/phone', { phone: this.form.phone });
                        if (phoneRes?.data?.client) {
                            this.client = phoneRes.data.client;
                        }
                    } catch (_) {
                        // Si el teléfono ya pertenecía a otra cuenta, no bloqueamos la reserva
                    }
                }
                const activeMem = this.useMembershipCredit ? this.activeMembershipForSelectedService : null;
                const response = await Api.post('/api/public/appointments', {
                    service_id: this.selection.service.id,
                    is_retouch: Boolean(this.selection.isRetouch),
                    client_membership_id: activeMem ? activeMem.id : undefined,
                    payment_choice: activeMem ? undefined : this.bookingPaymentChoice,
                    staff_id: this.selection.staff?.id ?? null,
                    date: this.selection.date,
                    start_time: this.selection.slot.start,
                    client_name: this.form.name,
                    client_phone: this.form.phone,
                    client_email: (this.form.email || this.client?.email || '').trim() || undefined,
                    client_notes: this.form.notes,
                });
                this.receipt = response.data;
                if (response.data?.tracking_token) {
                    this.saveTrackingToken(response.data.tracking_token);
                }
                this.apptOnlinePayExpanded = false;
                const hasSplitDeposit = Number(this.receipt?.deposit_amount || 0) > 0
                    && Number(this.receipt?.deposit_amount || 0) < Number(this.receipt?.total_price || 0);
                this.apptPaymentMode = hasSplitDeposit ? 'deposit' : 'full';
                if (this.client) this.loadMyAppointments();
                this.pollNotifications({ silentInitial: false });
                if (this.receipt?.requires_payment && this.config.mp_enabled) {
                    // Paso 5 exclusivo: solo se muestra la pasarela de pago hasta que se confirme el pago
                    this.step = 5;
                    const initialAmt = this.apptPaymentMode === 'full'
                        ? Number(this.receipt.total_price || 0)
                        : Number(this.receipt.deposit_amount || this.receipt.total_price || 0);
                    this.$nextTick(() => this.mountStudioBrick('appointment', this.receipt.id, initialAmt, this.receipt.client?.email || this.form.email || this.client?.email || ''));
                } else {
                    // Sin pago requerido: directo al paso final (Paso 6 · Ficha de tu cita)
                    this.step = 6;
                }
                this.scrollBookingTop();
            } catch (error) {
                if (error.status === 422) {
                    this.errors = error.details;
                    const scheduleError = error.details.date || error.details.start_time;
                    if (scheduleError) {
                        this.notify(scheduleError);
                        this.selection.slot = null;
                        this.goTo(3);
                        this.loadSlots();
                    }
                } else if (error.status === 409) {
                    this.notify(error.message);
                    this.selection.slot = null;
                    this.goTo(3);
                    this.loadSlots();
                } else {
                    this.notify(error.message);
                }
            } finally {
                this.submitting = false;
            }
        },

        // -------------------------------------------------------------- Google Calendar + archivo .ics
        googleCalendarUrl(appt) {
            if (!appt) return '#';
            const date = appt.date;
            const start = (appt.start_time || '09:00').replace(':', '');
            const end = (appt.end_time || '10:00').replace(':', '');
            const dClean = date.replace(/-/g, '');
            const serviceName = appt.service?.name || appt.service_name || 'Cita';
            const staffName = appt.staff?.name || appt.staff_name || '';
            const title = `${serviceName} · ${this.config.name || 'Cita'}`;
            const details = [
                appt.code ? `Folio: ${appt.code}` : '',
                staffName ? `${this.staffLabel}: ${staffName}` : '',
                appt.total_price !== undefined ? `Total: ${Fmt.money(appt.total_price)}` : '',
                this.config.whatsapp_number ? `WhatsApp: ${Fmt.phone(this.config.whatsapp_number)}` : '',
            ].filter(Boolean).join('\n');

            const params = new URLSearchParams({
                action: 'TEMPLATE',
                text: title,
                dates: `${dClean}T${start}00/${dClean}T${end}00`,
                ctz: this.config.booking?.timezone || 'America/Mexico_City',
                details,
                location: this.config.address || '',
            });
            return `https://calendar.google.com/calendar/render?${params.toString()}`;
        },

        downloadIcs(appt) {
            if (!appt) return;
            const dClean = appt.date.replace(/-/g, '');
            const start = (appt.start_time || '09:00').replace(':', '');
            const end = (appt.end_time || '10:00').replace(':', '');
            const serviceName = appt.service?.name || appt.service_name || 'Cita';
            const staffName = appt.staff?.name || appt.staff_name || '';
            const tz = this.config.booking?.timezone || 'America/Mexico_City';
            const escape = (s) => String(s || '').replace(/\\/g, '\\\\').replace(/\n/g, '\\n').replace(/,/g, '\\,').replace(/;/g, '\\;');

            const lines = [
                'BEGIN:VCALENDAR',
                'VERSION:2.0',
                'PRODID:-//Citas SaaS//Reserva//ES',
                'BEGIN:VEVENT',
                `UID:${appt.code || Date.now()}@${this.config.slug || 'citas'}`,
                `DTSTART;TZID=${tz}:${dClean}T${start}00`,
                `DTEND;TZID=${tz}:${dClean}T${end}00`,
                `SUMMARY:${escape(serviceName + ' · ' + (this.config.name || ''))}`,
                `LOCATION:${escape(this.config.address || '')}`,
                `DESCRIPTION:${escape(`Folio: ${appt.code || ''} | ${this.staffLabel}: ${staffName}`)}`,
                'BEGIN:VALARM',
                'TRIGGER:-PT120M',
                'ACTION:DISPLAY',
                'DESCRIPTION:Recordatorio: tu cita es en 2 horas',
                'END:VALARM',
                'BEGIN:VALARM',
                'TRIGGER:-PT15M',
                'ACTION:DISPLAY',
                'DESCRIPTION:Recordatorio: tu cita comienza en 15 minutos',
                'END:VALARM',
                'END:VEVENT',
                'END:VCALENDAR',
            ].join('\r\n');

            const blob = new Blob([lines], { type: 'text/calendar;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `cita-${appt.code || appt.date}.ics`;
            a.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },

        reset() {
            this.resetBookingState();
            this.bookingModal = true;
            this.syncBodyScroll();
            this.scrollBookingTop();
        },

        // -------------------------------------------------------------- Cuenta de Cliente + Mi Perfil, Mis Citas y Mis Compras
        setClient(client) {
            this.client = client;
            this.clientAvatarBroken = false;
            if (client) {
                this.form.name = client.name || this.form.name;
                this.form.phone = client.phone ? Fmt.phone(client.phone) : this.form.phone;
                this.form.email = client.email || this.form.email;
                this.orderForm.email = client.email || this.orderForm.email;
                this.syncProfileForm(client);
                this.loadMyAppointments();
                this.loadMyStudios();
                this.loadMyAddresses();
                if (this.config.enable_products) this.loadMyOrders();
                if (this.config.enable_promotions) this.loadLoyaltyAndMemberships();
                this.pollNotifications({ silentInitial: true });
                this.pollChatUnread();
                this._callMgr?.startPolling();
                if (window.PushClient && 'Notification' in window && Notification.permission === 'granted') {
                    window.PushClient.subscribe('client').catch(() => {});
                }
                if (this.openChatAfterAuth) {
                    this.openChatAfterAuth = false;
                    this.$nextTick(() => this.openChat());
                }
                if (this.openCartAfterAuth) {
                    this.openCartAfterAuth = false;
                    this.$nextTick(() => this.openCart());
                }
                if (this.openProfileTabAfterAuth && this.authTab !== 'google_phone') {
                    const targetTab = this.openProfileTabAfterAuth;
                    this.openProfileTabAfterAuth = null;
                    this._clearPendingProfileTabStorage();
                    this.$nextTick(() => this.openProfile(targetTab));
                }
            } else {
                this.myAppointments = [];
                this.myOrders = [];
                this.myAddresses = [];
                this.selectedAddressId = null;
                this.addingNewAddress = false;
                this.myStudios = [];
                this.profileModal = false;
                this.notifications = [];
                this.unreadNotifications = 0;
                this.notifModal = false;
                this.stopChatPoll();
                this._callMgr?.stopPolling();
                this.chatMessages = [];
                this.chatUnread = 0;
                this.chatModal = false;
            }
        },

        syncProfileForm(client = this.client) {
            if (!client) return;
            this.profileForm = {
                name: client.name || '',
                phone: client.phone ? Fmt.phone(client.phone) : '',
                email: client.email || '',
                current_password: '',
                new_password: '',
            };
            this.profileErrors = {};
            this.profileShowPassword = false;
        },

        openAuth(tab = 'login') {
            this.authTab = tab;
            this.authErrors = {};
            this.pendingGoogle = null;
            this.resetHint = null;
            this.devResetCode = null;
            if (tab === 'register' && this.form.name && !this.authForm.name) {
                this.authForm.name = this.form.name;
                this.authForm.phone = this.form.phone;
            }
            this.authModal = true;
        },

        openForgotPassword() {
            this.authTab = 'forgot';
            this.authErrors = {};
            this.resetHint = null;
            this.devResetCode = null;
            this.authForm.reset_code = '';
            this.authForm.new_password = '';
            this.authForm.confirm_password = '';
        },

        startGoogleLogin() {
            const slug = (this.config?.slug || window.APP?.tenantSlug || '').trim();
            const startBase = (this.config?.google_oauth_start_url || 'https://mistudio.style/api/client-auth/google/start').trim();
            if (!slug || !startBase) {
                this.notify('El inicio de sesión con Google no está disponible en este momento.');
                return;
            }

            // Conservar el paso de reserva en curso para restaurarlo al volver del redirect OAuth
            try {
                if (this.selection?.service && this.selection?.slot && this.selection?.date) {
                    sessionStorage.setItem(`mistudio_oauth_booking_${slug}`, JSON.stringify({
                        saved_at: Date.now(),
                        step: this.step,
                        bookingModal: Boolean(this.bookingModal),
                        service_id: this.selection.service.id,
                        isRetouch: Boolean(this.selection.isRetouch),
                        staff_id: this.selection.staff?.id ?? null,
                        date: this.selection.date,
                        slot: this.selection.slot,
                        notes: this.form.notes || '',
                    }));
                }
            } catch (_) {}

            const url = new URL(window.location.href);
            url.searchParams.delete('ask_phone');
            url.searchParams.delete('google_auth_error');
            const cleanSearch = url.searchParams.toString();
            const returnTo = (url.pathname || '/') + (cleanSearch ? `?${cleanSearch}` : '') + (url.hash || '');

            const target = new URL(startBase, window.location.origin);
            target.searchParams.set('tenant', slug);
            target.searchParams.set('return_to', returnTo);

            // Redirección en la misma ventana: compatible con navegador y PWA standalone (iOS y Android)
            window.location.assign(target.toString());
        },

        handleOAuthReturnParams() {
            const url = new URL(window.location.href);
            const askPhone = url.searchParams.get('ask_phone');
            const oauthErr = url.searchParams.get('google_auth_error');
            let urlMutated = false;

            if (oauthErr) {
                const messages = {
                    cancelled: 'Inicio de sesión con Google cancelado.',
                    access_denied: 'Inicio de sesión con Google cancelado.',
                    expired: 'El enlace de acceso de Google expiró. Intenta de nuevo.',
                    oauth_failed: 'No se pudo completar el inicio de sesión con Google. Intenta de nuevo.',
                };
                this.notify(messages[oauthErr] || 'No se pudo iniciar sesión con Google. Intenta de nuevo.');
                url.searchParams.delete('google_auth_error');
                urlMutated = true;
            }

            // Restaurar reserva en curso si el cliente inició sesión con Google desde el Paso 4
            const slug = (this.config?.slug || window.APP?.tenantSlug || '').trim();
            if (this.client && slug) {
                try {
                    const key = `mistudio_oauth_booking_${slug}`;
                    const raw = sessionStorage.getItem(key);
                    if (raw) {
                        sessionStorage.removeItem(key);
                        const saved = JSON.parse(raw);
                        if (saved && Date.now() - Number(saved.saved_at || 0) < 15 * 60 * 1000) {
                            const allServices = (this.categories || []).flatMap((c) => c.services || []);
                            const svc = allServices.find((s) => Number(s.id) === Number(saved.service_id));
                            if (svc && saved.date && saved.slot) {
                                const effectiveSvc = saved.isRetouch
                                    ? { ...svc, price: Number(svc.retouch_price ?? svc.price) }
                                    : svc;
                                this.selection.service = effectiveSvc;
                                this.selection.isRetouch = Boolean(saved.isRetouch);
                                this.selection.staff = saved.staff_id
                                    ? (this.staff || []).find((st) => Number(st.id) === Number(saved.staff_id)) || null
                                    : null;
                                this.selection.date = saved.date;
                                this.selection.slot = saved.slot;
                                if (saved.notes) this.form.notes = saved.notes;
                                this.step = 4;
                                if (saved.bookingModal) this.bookingModal = true;
                            }
                        }
                    }
                } catch (_) {}
            }

            if (askPhone === '1') {
                url.searchParams.delete('ask_phone');
                urlMutated = true;
                if (this.client && !this.client.phone) {
                    this.pendingGoogle = { name: this.client.name || '', email: this.client.email || '' };
                    this.authForm.phone = this.form.phone || '';
                    this.authErrors = {};
                    this.authTab = 'google_phone';
                    this.authModal = true;
                }
            }

            // Si el cliente inició sesión con Google tras intentar abrir una pestaña del Perfil, llevarlo directo ahí
            if (this.client && !this.authModal) {
                const pendingTab = this._consumePendingProfileTabStorage();
                if (pendingTab) {
                    this.$nextTick(() => this.openProfile(pendingTab));
                }
            }

            if (urlMutated) {
                const cleanSearch = url.searchParams.toString();
                const cleanUrl = (url.pathname || '/') + (cleanSearch ? `?${cleanSearch}` : '') + (url.hash || '');
                try {
                    window.history.replaceState({}, document.title, cleanUrl);
                } catch (_) {}
            }
        },

        async submitAuth() {
            this.authSaving = true;
            this.authErrors = {};
            try {
                if (this.authTab === 'google_phone') {
                    const { data } = await Api.post('/api/client-auth/phone', {
                        phone: this.authForm.phone,
                    });
                    if (Array.isArray(data.retouch_service_ids)) {
                        this.retouchServiceIds = data.retouch_service_ids.map(Number);
                    }
                    this.setClient(data.client);
                    this.pendingGoogle = null;
                    this.authModal = false;
                    this.notify(`¡Listo, ${data.client.name}! Tu WhatsApp quedó vinculado.`);
                    const pendingTab = this.openProfileTabAfterAuth || this._consumePendingProfileTabStorage();
                    this.openProfileTabAfterAuth = null;
                    if (pendingTab) {
                        this.$nextTick(() => this.openProfile(pendingTab));
                    }
                    return;
                }
                if (this.authTab === 'forgot') {
                    const { data } = await Api.post('/api/public/auth/forgot-password', {
                        identifier: this.authForm.identifier,
                    });
                    this.resetHint = data.masked_email
                        ? `Enviamos un código de 6 dígitos a ${data.masked_email}.`
                        : (data.message || 'Si tu cuenta existe, te enviamos un código a tu correo.');
                    this.devResetCode = data.dev_reset_code || null;
                    this.authTab = 'reset';
                    return;
                }
                if (this.authTab === 'reset') {
                    if (this.authForm.new_password !== this.authForm.confirm_password) {
                        this.authErrors = { confirm_password: 'Las contraseñas no coinciden.' };
                        return;
                    }
                    const { data } = await Api.post('/api/public/auth/reset-password', {
                        identifier: this.authForm.identifier,
                        code: this.authForm.reset_code,
                        new_password: this.authForm.new_password,
                        confirm_password: this.authForm.confirm_password,
                    });
                    this.setClient(data.client);
                    this.authModal = false;
                    this.authForm.reset_code = '';
                    this.authForm.new_password = '';
                    this.authForm.confirm_password = '';
                    this.devResetCode = null;
                    this.notify(`¡Contraseña actualizada! Bienvenido(a), ${data.client.name}.`);
                    return;
                }
                if (this.authTab === 'login') {
                    const { data } = await Api.post('/api/public/auth/login', {
                        identifier: this.authForm.identifier,
                        password: this.authForm.password,
                    });
                    this.setClient(data.client);
                    this.authModal = false;
                    this.authForm.password = '';
                    this.notify(`¡Hola de nuevo, ${data.client.name}!`);
                } else {
                    const { data } = await Api.post('/api/public/auth/register', {
                        name: this.authForm.name,
                        phone: this.authForm.phone,
                        email: this.authForm.email,
                        password: this.authForm.password,
                    });
                    this.setClient(data.client);
                    this.authModal = false;
                    this.authForm.password = '';
                    this.notify(`Cuenta creada. ¡Bienvenido(a), ${data.client.name}!`);
                }
            } catch (error) {
                if (error.status === 422) {
                    this.authErrors = error.details || {};
                } else {
                    this.authErrors = { general: error.message };
                }
            } finally {
                this.authSaving = false;
            }
        },

        async logoutClient() {
            try {
                await Api.post('/api/client-auth/logout', {});
            } catch (_) {}
            this.setClient(null);
            this.retouchServiceIds = [];
            this.myAppointments = [];
            this.myOrders = [];
            this.myStudios = [];
            this.profileModal = false;
            if (this.config.enable_promotions) this.loadLoyaltyAndMemberships();
            this.notify('Sesión cerrada. Sigues navegando en modo invitado.');
        },

        _savePendingProfileTabStorage(tab) {
            try {
                const slug = (this.config?.slug || window.APP?.tenantSlug || 'default').trim();
                sessionStorage.setItem(`mistudio_after_auth_profile_tab_${slug}`, JSON.stringify({
                    tab,
                    promoHubTab: this.promoHubTab || 'loyalty',
                    saved_at: Date.now(),
                }));
            } catch (_) {}
        },

        _clearPendingProfileTabStorage() {
            try {
                const slug = (this.config?.slug || window.APP?.tenantSlug || 'default').trim();
                sessionStorage.removeItem(`mistudio_after_auth_profile_tab_${slug}`);
            } catch (_) {}
        },

        _consumePendingProfileTabStorage() {
            try {
                const slug = (this.config?.slug || window.APP?.tenantSlug || 'default').trim();
                const key = `mistudio_after_auth_profile_tab_${slug}`;
                const raw = sessionStorage.getItem(key);
                if (!raw) return null;
                sessionStorage.removeItem(key);
                const parsed = JSON.parse(raw);
                if (!parsed || Date.now() - Number(parsed.saved_at || 0) > 15 * 60 * 1000) return null;
                if (parsed.promoHubTab) this.promoHubTab = parsed.promoHubTab;
                return parsed.tab || null;
            } catch (_) {
                return null;
            }
        },

        get profileSectionTitle() {
            const titles = {
                menu: 'Mi cuenta',
                appointments: 'Mis Citas',
                orders: 'Mis Compras',
                cart: 'Mi Carrito',
                promotions: 'Promociones',
                studios: 'Mis Estudios',
                profile: 'Editar perfil',
            };
            return titles[this.profileTab] || 'Mi cuenta';
        },

        openCartShortcut() {
            if (this.client) {
                this.openProfile('cart');
            } else {
                this.openCart();
            }
        },

        async openProfile(tab = 'menu') {
            if (!this.client) {
                this.openProfileTabAfterAuth = tab;
                this._savePendingProfileTabStorage(tab);
                this.openAuth('login');
                return;
            }
            if ((tab === 'orders' || tab === 'cart') && !this.showProducts) tab = 'menu';
            if (tab === 'promotions' && !this.config.enable_promotions) tab = 'menu';
            this.profileTab = tab;
            this.syncProfileForm();
            this.profileModal = true;
            if (!this.myStudios.length) this.loadMyStudios();
            if (tab === 'appointments') await this.loadMyAppointments();
            if (tab === 'orders' && this.showProducts) await this.loadMyOrders();
            if (tab === 'promotions' && this.config.enable_promotions) await this.loadLoyaltyAndMemberships();
            if (tab === 'studios') await this.loadMyStudios();
        },

        async switchProfileTab(tab) {
            if ((tab === 'orders' || tab === 'cart') && !this.showProducts) return;
            if (tab === 'promotions' && !this.config.enable_promotions) return;
            this.profileTab = tab;
            if (tab === 'appointments') await this.loadMyAppointments();
            if (tab === 'orders' && this.showProducts) await this.loadMyOrders();
            if (tab === 'promotions' && this.config.enable_promotions) await this.loadLoyaltyAndMemberships();
            if (tab === 'studios') await this.loadMyStudios();
        },

        async saveProfile() {
            this.profileErrors = {};
            if ((this.profileForm.name || '').trim().length < 2) {
                this.profileErrors.name = 'Escribe tu nombre completo.';
            }
            if ((this.profileForm.phone || '').replace(/\D/g, '').length < 10) {
                this.profileErrors.phone = 'Escribe un WhatsApp de 10 dígitos.';
            }
            if (this.profileShowPassword && this.profileForm.new_password && this.profileForm.new_password.length < 6) {
                this.profileErrors.new_password = 'La nueva contraseña debe tener al menos 6 caracteres.';
            }
            if (Object.keys(this.profileErrors).length) return;

            this.profileSaving = true;
            try {
                const payload = {
                    name: this.profileForm.name.trim(),
                    phone: this.profileForm.phone,
                    email: (this.profileForm.email || '').trim(),
                };
                if (this.profileShowPassword && this.profileForm.new_password) {
                    payload.current_password = this.profileForm.current_password;
                    payload.new_password = this.profileForm.new_password;
                }
                const { data } = await Api.put('/api/public/me', payload);
                this.client = data.client;
                this.form.name = data.client.name || this.form.name;
                this.form.phone = data.client.phone ? Fmt.phone(data.client.phone) : this.form.phone;
                this.orderForm.name = data.client.name || this.orderForm.name;
                this.orderForm.phone = data.client.phone ? Fmt.phone(data.client.phone) : this.orderForm.phone;
                this.syncProfileForm(data.client);
                this.notify('¡Tu perfil se actualizó correctamente!');
            } catch (error) {
                if (error.status === 422) {
                    this.profileErrors = error.details || {};
                } else {
                    this.profileErrors = { general: error.message };
                }
            } finally {
                this.profileSaving = false;
            }
        },

        compressAvatarFile(file, maxSide = 400) {
            return new Promise((resolve) => {
                const reader = new FileReader();
                reader.onerror = () => resolve(file);
                reader.onload = () => {
                    const img = new Image();
                    img.onerror = () => resolve(file);
                    img.onload = () => {
                        const w = img.naturalWidth || img.width;
                        const h = img.naturalHeight || img.height;
                        if (!w || !h) { resolve(file); return; }
                        const side = Math.min(w, h);
                        const sx = Math.floor((w - side) / 2);
                        const sy = Math.floor((h - side) / 2);
                        const outSide = Math.min(maxSide, side);
                        const canvas = document.createElement('canvas');
                        canvas.width = outSide;
                        canvas.height = outSide;
                        const ctx = canvas.getContext('2d');
                        if (!ctx) { resolve(file); return; }
                        ctx.drawImage(img, sx, sy, side, side, 0, 0, outSide, outSide);
                        canvas.toBlob((blob) => {
                            if (!blob) { resolve(file); return; }
                            const ext = blob.type === 'image/webp' ? 'webp' : 'jpg';
                            resolve(new File([blob], `avatar.${ext}`, { type: blob.type || 'image/jpeg' }));
                        }, 'image/webp', 0.86);
                    };
                    img.src = reader.result;
                };
                reader.readAsDataURL(file);
            });
        },

        async onClientAvatarSelected(event) {
            const input = event?.target;
            const file = input?.files?.[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                this.notify('Usa una imagen en formato JPG, PNG o WebP.');
                input.value = '';
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                this.notify('La imagen no debe superar los 5 MB.');
                input.value = '';
                return;
            }
            this.avatarUploading = true;
            try {
                const compressed = await this.compressAvatarFile(file, 400);
                const { data } = await Api.upload('/api/public/me/avatar', compressed, 'file');
                this.client = data.client;
                this.clientAvatarBroken = false;
                this.notify('Foto de perfil actualizada.');
            } catch (error) {
                this.notify(error.message || 'No pudimos subir tu foto. Intenta de nuevo.');
            } finally {
                this.avatarUploading = false;
                if (input) input.value = '';
            }
        },

        async removeClientAvatar() {
            if (!this.client?.avatar_url || this.avatarUploading) return;
            this.avatarUploading = true;
            try {
                const { data } = await Api.del('/api/public/me/avatar');
                this.client = data.client;
                this.clientAvatarBroken = false;
                this.notify('Foto de perfil eliminada.');
            } catch (error) {
                this.notify(error.message || 'No pudimos quitar tu foto.');
            } finally {
                this.avatarUploading = false;
            }
        },

        async openMyAppointments() {
            await this.openProfile('appointments');
        },

        async loadMyAppointments() {
            if (!this.client) return;
            this.myAppointmentsLoading = true;
            try {
                const list = (await Api.get('/api/public/me/appointments')).data || [];
                this.myAppointments = list;
                const ids = new Set(this.retouchServiceIds.map(Number));
                for (const a of list) {
                    if (a.service_id && !['cancelled', 'no_show'].includes(a.status)) {
                        ids.add(Number(a.service_id));
                    }
                }
                this.retouchServiceIds = Array.from(ids);
            } catch (_) {
                this.myAppointments = [];
            } finally {
                this.myAppointmentsLoading = false;
            }
        },

        payPendingAppointment(appt) {
            this.profileModal = false;
            const totalPrice = Number(appt.total_price || 0);
            const depositAmt = Number(appt.deposit_amount || 0);
            const hasSplitDeposit = depositAmt > 0 && depositAmt < totalPrice;
            this.apptPaymentMode = hasSplitDeposit ? 'deposit' : 'full';
            this.receipt = {
                id: appt.id,
                code: appt.code,
                status: appt.status,
                status_label: appt.status_label,
                date: appt.date,
                start_time: appt.start_time,
                end_time: appt.end_time,
                is_retouch: Boolean(appt.is_retouch),
                total_price: totalPrice,
                deposit_amount: depositAmt > 0 ? depositAmt : totalPrice,
                payment_status: appt.payment_status,
                requires_payment: true,
                service: { id: appt.service_id, name: (appt.is_retouch ? 'Retoque · ' : '') + appt.service_name },
                staff: { id: appt.staff_id, name: appt.staff_name },
                client: { name: this.client?.name || '', phone: this.client?.phone || '', email: this.client?.email || '' },
            };
            this.bookingModal = true;
            this.step = 5;
            const initialAmt = this.apptPaymentMode === 'full' ? totalPrice : (depositAmt > 0 ? depositAmt : totalPrice);
            this.$nextTick(() => this.mountStudioBrick('appointment', appt.id, initialAmt, this.client?.email || ''));
        },

        openRescheduleModal(appt) {
            this.rescheduleAppt = appt;
            this.rescheduleDate = (appt.date && appt.date >= this.today) ? appt.date : this.defaultBookingDate();
            this.rescheduleSlot = null;
            this.rescheduleSlots = [];
            this.rescheduleModal = true;
            this.loadRescheduleSlots();
        },

        closeRescheduleModal() {
            this.rescheduleModal = false;
            this.rescheduleAppt = null;
            this.rescheduleSlot = null;
            this.rescheduleSlots = [];
        },

        selectRescheduleDate(day) {
            this.rescheduleDate = day;
            this.rescheduleSlot = null;
            this.loadRescheduleSlots();
        },

        async loadRescheduleSlots() {
            if (!this.rescheduleAppt || !this.rescheduleDate) return;
            this.rescheduleSlotsLoading = true;
            this.rescheduleSlots = [];
            try {
                const res = await Api.get('/api/public/availability', {
                    date: this.rescheduleDate,
                    service_id: this.rescheduleAppt.service_id,
                    staff_id: this.rescheduleAppt.staff_id || undefined,
                });
                this.rescheduleSlots = res.data?.slots || [];
            } catch (_) {
                this.rescheduleSlots = [];
            } finally {
                this.rescheduleSlotsLoading = false;
            }
        },

        async confirmReschedule() {
            if (!this.rescheduleAppt || !this.rescheduleDate || !this.rescheduleSlot) return;
            this.rescheduleSaving = true;
            try {
                await Api.patch(`/api/public/me/appointments/${this.rescheduleAppt.id}/reschedule`, {
                    date: this.rescheduleDate,
                    start_time: this.rescheduleSlot,
                    staff_id: this.rescheduleAppt.staff_id || undefined,
                });
                this.closeRescheduleModal();
                await this.loadMyAppointments();
                this.notify('¡Tu cita fue reagendada correctamente! Tu pago se conserva intacto.');
            } catch (error) {
                this.notify(error.message || 'No se pudo reagendar la cita.');
            } finally {
                this.rescheduleSaving = false;
            }
        },

        async cancelMyAppointment(appt) {
            const msg = `¿Seguro que deseas cancelar tu cita ${appt.code} (${appt.service_name})?\n\nImportante: si cancelas tu cita NO hay reembolso.\nSi solo necesitas cambiar el día o la hora, usa el botón «Reagendar» para no perder tu pago.`;
            if (!confirm(msg)) return;
            try {
                await Api.patch(`/api/public/me/appointments/${appt.id}/cancel`, {});
                await this.loadMyAppointments();
                this.notify('Cita cancelada correctamente.');
            } catch (error) {
                this.notify(error.message);
            }
        },

        studioHref(s) {
            if (!s) return '#';
            if (this.isStandalone && s.slug) {
                try {
                    const cur = new URL(window.location.href);
                    cur.searchParams.set('studio', s.slug);
                    return cur.pathname + '?' + cur.searchParams.toString();
                } catch (_) {}
            }
            return s.url || '#';
        },

        async loadMyStudios() {
            if (!this.client) return;
            try {
                this.myStudios = (await Api.get('/api/public/me/studios')).data || [];
            } catch (_) {
                this.myStudios = [];
            }
        },

        async openMyOrders() {
            await this.openProfile('orders');
        },

        async loadMyOrders() {
            if (!this.client) return;
            this.myOrdersLoading = true;
            try {
                this.myOrders = (await Api.get('/api/public/me/orders')).data || [];
            } catch (_) {
                this.myOrders = [];
            } finally {
                this.myOrdersLoading = false;
            }
        },

        async cancelMyOrder(order) {
            const paid = order.payment_status === 'paid';
            const msg = paid
                ? `¿Seguro que deseas cancelar tu pedido ${order.order_code}?\n\nTe reembolsaremos automáticamente ${Fmt.money(order.total_amount)} a la tarjeta con la que pagaste. El dinero puede tardar de 2 a 10 días hábiles en reflejarse, según tu banco.`
                : `¿Seguro que deseas cancelar tu pedido ${order.order_code}?`;
            if (!confirm(msg)) return;
            try {
                const { data } = await Api.patch(`/api/public/me/orders/${order.id}/cancel`, {});
                await this.loadMyOrders();
                this.notify(data?.refund?.refunded
                    ? `Pedido ${order.order_code} cancelado. Reembolso de ${Fmt.money(data.refund.amount)} enviado a tu tarjeta.`
                    : `Pedido ${order.order_code} cancelado.`);
            } catch (error) {
                this.notify(error.message);
            }
        },

        // -------------------------------------------------------------- PWA y Notificaciones en tiempo real
        initPwa() {
            this.isStandalone = window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;
            this.isIosDevice = /iphone|ipad|ipod/i.test(navigator.userAgent || '')
                || (navigator.platform === 'MacIntel' && Number(navigator.maxTouchPoints || 0) > 1);

            if (!window.isSecureContext || !('Notification' in window) || !('serviceWorker' in navigator)) {
                this.notifPermission = 'unsupported';
            } else {
                this.notifPermission = Notification.permission;
            }

            let dismissedForMode = false;
            try {
                dismissedForMode = localStorage.getItem(this._notifModeDismissKey()) === '1';
            } catch (_) {}
            if (dismissedForMode || this.notifPermission !== 'default') {
                this.notifPromptDismissed = true;
            }

            if (this.isStandalone) {
                try { localStorage.setItem(this._pwaInstalledKey(), '1'); } catch (_) {}
            }

            if (window.__pwaDeferredPrompt) {
                this.deferredInstallPrompt = window.__pwaDeferredPrompt;
                this.canInstallPwa = true;
                try {
                    localStorage.removeItem(this._notifModeDismissKey('standalone'));
                    localStorage.removeItem(this._pwaInstalledKey());
                } catch (_) {}
            }

            window.addEventListener('pwa-install-ready', () => {
                if (window.__pwaDeferredPrompt) {
                    this.deferredInstallPrompt = window.__pwaDeferredPrompt;
                    this.canInstallPwa = true;
                    try {
                        localStorage.removeItem(this._notifModeDismissKey('standalone'));
                        localStorage.removeItem(this._pwaInstalledKey());
                    } catch (_) {}
                }
            });

            window.addEventListener('beforeinstallprompt', (event) => {
                event.preventDefault();
                window.__pwaDeferredPrompt = event;
                this.deferredInstallPrompt = event;
                this.canInstallPwa = true;
                // Si el navegador ofrece instalar la PWA, significa que actualmente no está instalada:
                // limpia el estado standalone previo para que la próxima instalación vuelva a pedir permisos.
                try {
                    localStorage.removeItem(this._notifModeDismissKey('standalone'));
                    localStorage.removeItem(this._pwaInstalledKey());
                } catch (_) {}
            });

            window.addEventListener('appinstalled', () => {
                this.isStandalone = true;
                this.canInstallPwa = false;
                this.installBannerOpen = false;
                window.__pwaDeferredPrompt = null;
                this.deferredInstallPrompt = null;
                try { localStorage.setItem(this._pwaInstalledKey(), '1'); } catch (_) {}
                this._resetPortalPermsForFreshInstall();
                this.notify('¡App instalada! Ya puedes abrirla desde tu pantalla de inicio.');
                // En Windows / macOS / Android cuando Chrome transforma la pestaña actual en ventana PWA sin recargar
                if (window.isSecureContext && 'Notification' in window && 'serviceWorker' in navigator) {
                    setTimeout(() => {
                        if (!this.authModal && !this.bookingModal && !this.cartModal) {
                            this.firstLaunchPermsModal = true;
                            this.syncBodyScroll();
                        }
                    }, 450);
                }
            });

            // Banner flotante de instalación PWA: aparece en cada recarga mientras no esté en modo standalone y se cierra con la X
            if (!this.isStandalone) {
                setTimeout(() => {
                    if (!this.isStandalone) {
                        this.installBannerOpen = true;
                    }
                }, 700);
            }

            // Solicitud garantizada de Web Push en TODOS los dispositivos (celular, tablet, laptop · Android, iOS, Windows, macOS):
            //  - En PWA instalada (standalone): SIEMPRE pide permisos en la primera apertura de cada instalación (1ª, 2ª, 3ª vez),
            //    incluso si el usuario ya tiene sesión iniciada o ya había otorgado/descartado permisos en el navegador.
            //  - En navegador nuevo / incógnito: pide permisos de inmediato si Notification.permission === 'default'.
            let isFreshInstall = false;
            try {
                isFreshInstall = this.isStandalone && localStorage.getItem('mistudio_pwa_fresh_install_portal') === '1';
            } catch (_) {}
            const pushCapable = window.isSecureContext && 'Notification' in window && 'serviceWorker' in navigator;
            const shouldPromptStandalone = this.isStandalone && pushCapable && (isFreshInstall || !dismissedForMode);
            const shouldPromptBrowser = !this.isStandalone && pushCapable && Notification.permission === 'default' && !dismissedForMode;
            if (shouldPromptStandalone || shouldPromptBrowser) {
                setTimeout(() => {
                    if (!this.authModal && !this.bookingModal && !this.cartModal) {
                        this.firstLaunchPermsModal = true;
                        this.syncBodyScroll();
                    }
                }, 400);
            }

            if (window.AppUpdater) {
                this.appUpdateCount = window.AppUpdater.pendingCount || 0;
                window.addEventListener('mistudio-update-available', (ev) => {
                    this.appUpdateCount = Number(ev.detail?.count || 1);
                });
                window.AppUpdater.start();
            }

            if ('serviceWorker' in navigator && window.isSecureContext) {
                const swUrl = (window.APP.basePath || '') + '/sw.js';
                navigator.serviceWorker.register(swUrl, { scope: (window.APP.basePath || '') + '/' }).then((reg) => {
                    this.swRegistration = reg;
                }).catch(() => {});
            }
        },

        _pwaInstalledKey() {
            return this._storageKey('mistudio_pwa_installed_portal');
        },

        dismissInstallBanner() {
            // Solo oculta en esta carga; vuelve a aparecer al recargar la página
            this.installBannerOpen = false;
        },

        _notifModeDismissKey(mode = null) {
            const m = mode || (this.isStandalone ? 'standalone' : 'browser');
            return this._storageKey(`mistudio_notif_dismissed_portal_${m}`);
        },

        _markNotifPromptHandled() {
            this.notifPromptDismissed = true;
            this.firstLaunchPermsModal = false;
            this.syncBodyScroll();
            try {
                localStorage.setItem(this._notifModeDismissKey(), '1');
                if (this.isStandalone) {
                    localStorage.removeItem('mistudio_pwa_fresh_install_portal');
                }
            } catch (_) {}
        },

        _resetPortalPermsForFreshInstall() {
            this.notifPromptDismissed = false;
            try {
                localStorage.removeItem(this._notifModeDismissKey('standalone'));
                localStorage.setItem('mistudio_pwa_fresh_install_portal', '1');
            } catch (_) {}
        },

        dismissNotifPrompt() {
            this._markNotifPromptHandled();
        },

        dismissFirstLaunchPerms() {
            this._markNotifPromptHandled();
        },

        async acceptFirstLaunchPerms() {
            // Ejecuta Notification.requestPermission() de inmediato dentro del gesto de clic del usuario
            await this.enableDeviceNotifications(false);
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
                        this._resetPortalPermsForFreshInstall();
                        this.canInstallPwa = false;
                        this.installBannerOpen = false;
                        try { localStorage.setItem(this._pwaInstalledKey(), '1'); } catch (_) {}
                        this.notify('Instalando aplicación…');
                    }
                } catch (_) {}
                window.__pwaDeferredPrompt = null;
                this.deferredInstallPrompt = null;
                return;
            }
            if (await this._isPwaAlreadyInstalled()) {
                this.installBannerOpen = false;
                this.notify('La app ya está instalada en este dispositivo.');
                return;
            }
            this.installBannerOpen = false;
            this.installGuideModal = true;
        },

        async enableDeviceNotifications(includeMic = false) {
            if (!window.isSecureContext || !('Notification' in window)) {
                this.notifPermission = 'unsupported';
                this._markNotifPromptHandled();
                this.notify('Los avisos están activos dentro de la página. En HTTPS también llegarán como notificación del sistema.');
                return;
            }
            try {
                const result = await Notification.requestPermission();
                this.notifPermission = result;
                this._markNotifPromptHandled();

                if (result === 'granted') {
                    // Crea/sincroniza la suscripción Web Push VAPID de inmediato (si es invitado queda lista en el navegador y se asocia al iniciar sesión)
                    await window.PushClient?.subscribe('client', { sendToServer: Boolean(this.client) }).catch(() => false);

                    let micGranted = false;
                    if (includeMic && navigator.mediaDevices?.getUserMedia) {
                        try {
                            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                            stream.getTracks().forEach((t) => t.stop());
                            micGranted = true;
                        } catch (_) {}
                    }

                    this.notify(micGranted
                        ? '¡Notificaciones y micrófono activados! Recibirás avisos de citas, pedidos y llamadas.'
                        : '¡Notificaciones activadas! Recibirás recordatorios de tus citas y avisos de tus pedidos.');
                    this.dispatchDeviceNotification({
                        id: 'welcome-' + Date.now(),
                        title: 'MiStudio · Notificaciones activadas',
                        body: 'Recibirás recordatorios de tus citas y avisos de tus pedidos al instante.',
                    });
                } else if (result === 'denied') {
                    this.notify('Permiso de notificaciones denegado. Puedes activarlo en la configuración del navegador.');
                }
            } catch (_) {
                this._markNotifPromptHandled();
                this.notify('No se pudo solicitar el permiso de notificaciones.');
            }
        },

        _storageKey(prefix) {
            return `${prefix}_${window.APP?.tenantSlug || 'default'}`;
        },

        getTrackingTokens() {
            try {
                const raw = localStorage.getItem(this._storageKey('citas_track_tokens'));
                const parsed = raw ? JSON.parse(raw) : [];
                return Array.isArray(parsed) ? parsed.filter((t) => typeof t === 'string' && t.length > 10) : [];
            } catch (_) {
                return [];
            }
        },

        saveTrackingToken(token) {
            if (!token) return;
            const list = this.getTrackingTokens().filter((t) => t !== token);
            list.unshift(token);
            try {
                localStorage.setItem(this._storageKey('citas_track_tokens'), JSON.stringify(list.slice(0, 15)));
            } catch (_) {}
        },

        getAlertedNotifIds() {
            try {
                const raw = localStorage.getItem(this._storageKey('citas_alerted_notifs'));
                const parsed = raw ? JSON.parse(raw) : [];
                return Array.isArray(parsed) ? parsed : [];
            } catch (_) {
                return [];
            }
        },

        markAlertedNotifIds(ids) {
            if (!ids.length) return;
            const merged = [...new Set([...this.getAlertedNotifIds(), ...ids])].slice(-100);
            try {
                localStorage.setItem(this._storageKey('citas_alerted_notifs'), JSON.stringify(merged));
            } catch (_) {}
        },

        startNotificationPolling() {
            if (this._pollTimer) clearInterval(this._pollTimer);
            this.pollNotifications({ silentInitial: true });
            this._pollTimer = setInterval(() => {
                this.pollNotifications({ silentInitial: false });
            }, 15000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) this.pollNotifications({ silentInitial: false });
            });
        },

        async pollNotifications({ silentInitial = false } = {}) {
            const tokens = this.getTrackingTokens();
            // Sin sesión iniciada, solo sincronizamos silenciosamente el estado del comprobante si está abierto
            if (!this.client && (!this.receipt || !tokens.length)) return;

            try {
                const { data } = await Api.post('/api/public/notifications/poll', { tracking_tokens: tokens });
                const list = data?.notifications || [];
                const tracked = data?.tracked_appointments || [];

                // Actualiza en vivo el comprobante (ej. de Pendiente -> Confirmada / En proceso / Completada)
                if (this.receipt && tracked.length) {
                    const match = tracked.find((t) => Number(t.id) === Number(this.receipt.id));
                    if (match && match.status !== this.receipt.status) {
                        this.receipt = { ...this.receipt, status: match.status, status_label: match.status_label };
                        if (this.client) this.loadMyAppointments();
                    }
                }

                // Las notificaciones solo pertenecen al perfil del usuario con sesión iniciada
                if (!this.client) return;

                this.notifications = list;
                this.unreadNotifications = data?.unread_count || 0;
                if (!this.chatModal) this.pollChatUnread();
                if (this.showProducts) this.pollOrderStatuses({ silentInitial });

                // Dispara 1 alerta nativa limpia (agrupada si llegan varias juntas para evitar alertas de spam en Chrome)
                const alerted = new Set(this.getAlertedNotifIds());
                const fresh = list.filter((n) => !n.is_read && !alerted.has(n.id));
                if (fresh.length) {
                    this.markAlertedNotifIds(fresh.map((n) => n.id));
                    if (!silentInitial) {
                        const first = fresh[0];
                        if (fresh.length === 1) {
                            this.dispatchDeviceNotification(first);
                        } else {
                            this.dispatchDeviceNotification({
                                id: `batch-${first.id}`,
                                title: `${fresh.length} avisos nuevos · ${this.config.name || 'MiStudio'}`,
                                body: `${first.title}: ${first.body}`,
                            });
                        }
                        this.notify(`${first.title} · ${first.body}`);
                    }
                }
            } catch (_) {
                // Silencioso en polling de fondo
            }
        },

        async pollOrderStatuses({ silentInitial = false } = {}) {
            if (!this.client) return;
            try {
                const { data } = await Api.get('/api/public/me/orders');
                const orders = Array.isArray(data) ? data : [];
                const nextMap = {};
                orders.forEach((o) => { nextMap[o.id] = o.status; });

                if (this._orderStatusMap !== null && !silentInitial) {
                    const changed = orders.find((o) => this._orderStatusMap[o.id] && this._orderStatusMap[o.id] !== o.status);
                    if (changed) {
                        const label = changed.status_label || changed.status;
                        this.dispatchDeviceNotification({
                            id: `order-${changed.id}-${changed.status}`,
                            title: `Pedido ${changed.order_code || ('#' + changed.id)} · ${this.config.name || 'MiStudio'}`,
                            body: `Tu pedido ahora está: ${label}.`,
                        });
                        this.notify(`Pedido ${changed.order_code || ('#' + changed.id)}: ${label}.`);
                        this.myOrders = orders;
                    }
                }
                this._orderStatusMap = nextMap;
            } catch (_) {
                // Silencioso
            }
        },

        dispatchDeviceNotification(item) {
            if (this.notifPermission !== 'granted') return;
            const icon = (window.APP.basePath || '') + '/assets/brand/app-icon-192.png';
            const url = window.location.href;
            const payload = {
                type: 'SHOW_NOTIFICATION',
                title: item.title,
                body: item.body,
                icon,
                badge: icon,
                tag: `citas-${item.id}`,
                url,
            };

            if (navigator.serviceWorker?.controller) {
                navigator.serviceWorker.controller.postMessage(payload);
                return;
            }
            if (this.swRegistration?.showNotification) {
                this.swRegistration.showNotification(item.title, {
                    body: item.body,
                    icon,
                    badge: icon,
                    tag: payload.tag,
                    data: { url },
                }).catch(() => {});
                return;
            }
            try {
                new Notification(item.title, { body: item.body, icon, tag: payload.tag });
            } catch (_) {}
        },

        async openNotifications() {
            if (!this.client) return;
            this.notifModal = true;
            await this.pollNotifications({ silentInitial: true });
            const unreadIds = this.notifications.filter((n) => !n.is_read).map((n) => n.id);
            if (!unreadIds.length) return;
            try {
                await Api.post('/api/public/notifications/read', {
                    tracking_tokens: this.getTrackingTokens(),
                    ids: unreadIds,
                });
                this.notifications = this.notifications.map((n) => ({ ...n, is_read: true }));
                this.unreadNotifications = 0;
            } catch (_) {}
        },

        formatNotifTime(mysqlDateTime) {
            if (!mysqlDateTime) return '';
            const iso = String(mysqlDateTime).replace(' ', 'T');
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return mysqlDateTime;
            return d.toLocaleString('es-MX', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
        },

        // -------------------------------------------------------------- Chat directo con el estudio
        stopChatPoll() {
            if (this._chatTimer) {
                clearInterval(this._chatTimer);
                this._chatTimer = null;
            }
        },

        scrollChatToBottom() {
            this.$nextTick(() => {
                const el = this.$refs.portalChatList;
                if (el) el.scrollTop = el.scrollHeight;
            });
        },

        async pollChatUnread() {
            if (!this.client) {
                this.chatUnread = 0;
                this._lastChatUnread = null;
                return;
            }
            try {
                const { data } = await Api.get('/api/public/me/chat', { mark_read: 0 });
                const nextUnread = Number(data?.unread_count || 0);
                if (this._lastChatUnread !== null && nextUnread > this._lastChatUnread && (!this.chatModal || document.hidden)) {
                    const msgs = Array.isArray(data?.messages) ? data.messages : [];
                    const lastStudioMsg = [...msgs].reverse().find((m) => m.sender_type === 'studio');
                    const preview = lastStudioMsg?.message ? String(lastStudioMsg.message).slice(0, 100) : 'Tienes un nuevo mensaje en el chat.';
                    this.dispatchDeviceNotification({
                        id: 'chat-' + (lastStudioMsg?.id || Date.now()),
                        title: `Nuevo mensaje · ${this.config.name || 'MiStudio'}`,
                        body: preview,
                    });
                }
                this._lastChatUnread = nextUnread;
                this.chatUnread = nextUnread;
                if (data?.retention_days) this.chatRetentionDays = Number(data.retention_days);
            } catch (_) {
                // Silencioso en polling
            }
        },

        async openChat() {
            this.mobileMenuOpen = false;
            this.chatModal = true;
            if (!this.client) return;

            this.stopChatPoll();
            this.chatLoading = !this.chatMessages.length;
            try {
                const { data } = await Api.get('/api/public/me/chat');
                this.chatMessages = data?.messages || [];
                this.chatUnread = Number(data?.unread_count || 0);
                if (data?.retention_days) this.chatRetentionDays = Number(data.retention_days);
                this.scrollChatToBottom();
            } catch (error) {
                this.notify(error.message);
            } finally {
                this.chatLoading = false;
            }

            this._chatTimer = setInterval(() => {
                if (!document.hidden && this.chatModal && this.client) {
                    this.refreshChat();
                }
            }, 5000);
        },

        closeChat() {
            this.stopChatPoll();
            this.chatModal = false;
        },

        async refreshChat() {
            if (!this.client) return;
            try {
                const prevLastId = this.chatMessages.length ? this.chatMessages[this.chatMessages.length - 1].id : 0;
                const { data } = await Api.get('/api/public/me/chat');
                const msgs = data?.messages || [];
                this.chatMessages = msgs;
                this.chatUnread = Number(data?.unread_count || 0);
                if (data?.retention_days) this.chatRetentionDays = Number(data.retention_days);
                const newLastId = msgs.length ? msgs[msgs.length - 1].id : 0;
                if (newLastId !== prevLastId) {
                    this.scrollChatToBottom();
                }
            } catch (_) {
                // Silencioso en refresco
            }
        },

        async sendChat() {
            const text = (this.chatDraft || '').trim();
            if (!this.client || !text || this.chatSending) return;

            this.chatSending = true;
            try {
                const { data } = await Api.post('/api/public/me/chat', { message: text });
                if (data?.message) {
                    this.chatMessages = [...this.chatMessages, data.message];
                }
                this.chatDraft = '';
                this.chatUnread = 0;
                this.scrollChatToBottom();
            } catch (error) {
                this.notify(error.details?.message || error.message);
            } finally {
                this.chatSending = false;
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

        // -------------------------------------------------------------- Llamadas de voz WebRTC en la app
        get callDurationText() {
            return window.CallManager ? CallManager.formatDuration(this.call.durationSec) : '00:00';
        },

        initCallManager() {
            if (!window.CallManager || this._callMgr) return;
            this._callMgr = CallManager.create({
                role: 'client',
                isEnabled: () => !!this.client,
                getStudioName: () => this.config.name || 'Estudio',
                getIcon: () => (window.APP?.basePath || '') + '/assets/brand/app-icon-192.png',
                onState: (next) => { this.call = next; },
                onNotify: (msg) => this.notify(msg),
            });
            if (this.client) this._callMgr.startPolling();
        },

        startStudioCall() {
            if (!this.client) {
                this.openChatAfterAuth = true;
                this.closeChat();
                this.openAuth('login');
                return;
            }
            if (this.notifPermission === 'default' && window.isSecureContext && 'Notification' in window) {
                Notification.requestPermission().then((r) => { this.notifPermission = r; }).catch(() => {});
            }
            if (!this._callMgr) this.initCallManager();
            this._callMgr?.startCall({
                peerName: this.config.name || 'Estudio',
                peerSubtitle: 'Llamada directa en la app',
            });
        },

        answerCall() { this._callMgr?.answerCall(); },
        rejectCall() { this._callMgr?.rejectCall(); },
        hangupCall() { this._callMgr?.hangup('ended'); },
        toggleCallMute() { this._callMgr?.toggleMute(); },
        toggleCallSpeaker() { this._callMgr?.toggleSpeaker(); },
        setCallMinimized(val) { this._callMgr?.setMinimized(val); },

        get apptHasDepositChoice() {
            const dep = Number(this.receipt?.deposit_amount || 0);
            const tot = Number(this.receipt?.total_price || 0);
            return Boolean(this.receipt?.requires_payment && dep > 0 && tot > dep);
        },

        get apptPayAmount() {
            const dep = Number(this.receipt?.deposit_amount || 0);
            const tot = Number(this.receipt?.total_price || 0);
            if (this.apptPaymentMode === 'full' || dep <= 0 || dep >= tot) return tot;
            return dep;
        },

        get apptRemainingAmount() {
            const tot = Number(this.receipt?.total_price || 0);
            return Math.max(0, tot - this.apptPayAmount);
        },

        setApptPaymentMode(mode) {
            if (!this.receipt || !this.config.mp_enabled) return;
            const next = mode === 'full' ? 'full' : 'deposit';
            if (this.apptPaymentMode === next) return;
            this.apptPaymentMode = next;
            this.$nextTick(() => {
                this.mountStudioBrick(
                    'appointment',
                    this.receipt.id,
                    this.apptPayAmount,
                    this.receipt.client?.email || this.form.email || this.client?.email || ''
                );
            });
        },

        openOptionalApptOnlinePay() {
            if (!this.receipt || !this.config.mp_enabled) return;
            this.apptPaymentMode = 'full';
            this.apptOnlinePayExpanded = true;
            this.step = 5;
            this.scrollBookingTop();
            this.$nextTick(() => {
                this.mountStudioBrick(
                    'appointment',
                    this.receipt.id,
                    Number(this.receipt.total_price || 0),
                    this.receipt.client?.email || this.form.email || this.client?.email || ''
                );
            });
        },

        async mountStudioBrick(kind, refId, amount, email) {
            const pk = this.config.mp_public_key;
            if (!pk) return;
            if (typeof window.MercadoPago !== 'function') {
                setTimeout(() => this.mountStudioBrick(kind, refId, amount, email), 400);
                return;
            }
            const containerId = kind === 'appointment' ? 'mp-appt-brick' : 'mp-order-brick';
            const el = document.getElementById(containerId);
            if (!el) return;

            const prevKey = kind === 'appointment' ? '_apptBrick' : '_orderBrick';
            if (this[prevKey]?.unmount) {
                try { await this[prevKey].unmount(); } catch (_) {}
                this[prevKey] = null;
            }

            el.innerHTML = '';
            this.mpBrickError = null;
            this.mpBrickLoading = true;

            try {
                const mp = new window.MercadoPago(pk, { locale: 'es-MX' });
                const builder = mp.bricks();
                const controller = await builder.create('cardPayment', containerId, {
                    initialization: { amount: Number(amount), payer: { email: email || '' } },
                    customization: { visual: { style: { theme: 'default' } } },
                    callbacks: {
                        onReady: () => { this.mpBrickLoading = false; },
                        onSubmit: (cardFormData) => new Promise((resolve, reject) => {
                            const endpoint = kind === 'appointment'
                                ? `/api/public/appointments/${refId}/pay`
                                : `/api/public/orders/${refId}/pay`;
                            const deviceId = (typeof window.MP_DEVICE_SESSION_ID === 'string' && window.MP_DEVICE_SESSION_ID.trim())
                                ? window.MP_DEVICE_SESSION_ID.trim()
                                : undefined;
                            const body = {
                                token: cardFormData.token,
                                payment_method_id: cardFormData.payment_method_id,
                                issuer_id: cardFormData.issuer_id ? String(cardFormData.issuer_id) : undefined,
                                installments: Number(cardFormData.installments || 1),
                                payer_email: cardFormData.payer?.email || email || this.client?.email || undefined,
                                identification: cardFormData.payer?.identification || undefined,
                                device_id: deviceId,
                            };
                            if (kind === 'appointment') {
                                body.payment_mode = this.apptPaymentMode;
                            }
                            this.mpBrickError = null;
                            Api.post(endpoint, body).then(({ data }) => {
                                const mpStatus = String(data?.status || '').toLowerCase();
                                if (mpStatus === 'rejected' || mpStatus === 'cancelled') {
                                    const reason = data?.status_message || 'Pago rechazado por el banco o Mercado Pago. Intenta con otra tarjeta.';
                                    this.mpBrickError = reason;
                                    this.notify(reason);
                                    if (kind === 'order') this.scrollCartTop();
                                    else this.scrollBookingTop();
                                    resolve();
                                    return;
                                }

                                if (kind === 'appointment') {
                                    const isFull = Boolean(data.is_full_paid || this.apptPaymentMode === 'full');
                                    const appt = data.appointment || {};
                                    if (this._apptBrick?.unmount) {
                                        try { this._apptBrick.unmount(); } catch (_) {}
                                        this._apptBrick = null;
                                    }
                                    this.receipt = {
                                        ...this.receipt,
                                        status: appt.status || this.receipt.status,
                                        status_label: appt.status === 'confirmed' ? 'Confirmada' : this.receipt.status_label,
                                        payment_status: mpStatus === 'approved' ? 'paid' : (appt.payment_status || 'pending'),
                                        deposit_amount: Number(data.amount || this.apptPayAmount),
                                        requires_payment: mpStatus !== 'approved' && appt.payment_status !== 'paid',
                                    };
                                    this.apptOnlinePayExpanded = false;
                                    this.step = 6;
                                    this.scrollBookingTop();
                                    resolve();
                                    if (this.client) this.loadMyAppointments();
                                    this.notify(
                                        mpStatus === 'approved'
                                            ? (isFull ? '¡Pago completo aprobado! Tu cita quedó confirmada y liquidada.' : '¡Anticipo aprobado! Tu cita quedó confirmada.')
                                            : (data.status_message || 'Pago recibido y en validación.')
                                    );
                                } else if (kind === 'order') {
                                    if (this._orderBrick?.unmount) {
                                        try { this._orderBrick.unmount(); } catch (_) {}
                                        this._orderBrick = null;
                                    }
                                    const ord = data.order || {};
                                    const paid = mpStatus === 'approved' || ord.payment_status === 'paid';
                                    this.orderReceipt = {
                                        ...this.orderReceipt,
                                        code: ord.code || ord.order_code || this.orderReceipt.code,
                                        order_code: ord.order_code || ord.code || this.orderReceipt.order_code,
                                        status: ord.status || this.orderReceipt.status,
                                        status_label: ord.status_label || this.orderReceipt.status_label,
                                        payment_status: paid ? 'paid' : (ord.payment_status || 'pending'),
                                        payment_label: ord.payment_label || this.orderReceipt.payment_label,
                                        mp_status: mpStatus,
                                        mp_payment_id: data.payment_id || null,
                                    };
                                    if (paid) {
                                        this.stopOrderStatusPoll();
                                        this.cart = [];
                                        this.persistCart();
                                        this.orderForm.notes = '';
                                        Api.get('/api/public/products').then((r) => { this.products = r.data || []; }).catch(() => {});
                                        if (this.client) this.loadMyOrders();
                                    } else {
                                        this.startOrderStatusPoll(this.orderReceipt.id);
                                    }
                                    this.cartStep = 'receipt';
                                    this.scrollCartTop();
                                    resolve();
                                    this.notify(
                                        paid
                                            ? '¡Pago aprobado! Aquí tienes la ficha de tu pedido.'
                                            : (data.status_message || 'Tu pago está en validación; al aprobarse aparecerá tu pedido en Mis Compras.')
                                    );
                                } else {
                                    resolve();
                                }
                            }).catch((err) => {
                                const detailMsgs = err?.details && typeof err.details === 'object'
                                    ? Object.values(err.details).filter((m) => typeof m === 'string')
                                    : [];
                                const msg = detailMsgs.length
                                    ? detailMsgs.join(' ')
                                    : (err?.message || 'No se pudo procesar el pago. Intenta de nuevo.');
                                this.mpBrickError = msg;
                                this.notify(msg);
                                if (kind === 'order') this.scrollCartTop();
                                else this.scrollBookingTop();
                                reject(err);
                            });
                        }),
                        onError: (err) => {
                            this.mpBrickLoading = false;
                            this.mpBrickError = err?.message || 'Revisa los datos de tu tarjeta.';
                        },
                    },
                });
                this[prevKey] = controller;
            } catch (error) {
                this.mpBrickLoading = false;
                this.mpBrickError = error?.message || 'No se pudo cargar Mercado Pago.';
            }
        },

        notify(message) {
            const text = String(message || '').trim();
            if (!text) return;
            this.toast = text;
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => { this.toast = null; }, 3200);
        },
    };
}
