/**
 * Onboarding B2B de MiStudio:
 *  Paso 1: Registro -> Paso 2: OTP -> Paso 3: Mercado Pago (Bricks / SPEI) -> Paso 4: Bienvenida + Redirección al Panel Admin
 */
function onboarding() {
    'use strict';

    const COUNTRY_CODES = [
        { iso: 'MX', name: 'México',        code: '+52' },
        { iso: 'US', name: 'EE. UU. / CA',  code: '+1' },
        { iso: 'ES', name: 'España',        code: '+34' },
        { iso: 'CO', name: 'Colombia',      code: '+57' },
        { iso: 'AR', name: 'Argentina',     code: '+54' },
        { iso: 'CL', name: 'Chile',         code: '+56' },
        { iso: 'PE', name: 'Perú',          code: '+51' },
        { iso: 'GT', name: 'Guatemala',     code: '+502' },
        { iso: 'CR', name: 'Costa Rica',    code: '+506' },
        { iso: 'EC', name: 'Ecuador',       code: '+593' },
        { iso: 'PA', name: 'Panamá',        code: '+507' },
        { iso: 'SV', name: 'El Salvador',   code: '+503' },
        { iso: 'HN', name: 'Honduras',      code: '+504' },
        { iso: 'UY', name: 'Uruguay',       code: '+598' },
        { iso: 'PY', name: 'Paraguay',      code: '+595' },
        { iso: 'BO', name: 'Bolivia',       code: '+591' },
        { iso: 'VE', name: 'Venezuela',     code: '+58' },
        { iso: 'BR', name: 'Brasil',        code: '+55' },
    ];

    return {
        countryCodes: COUNTRY_CODES,
        joinOpen: false,
        legalModal: null, // 'terms' | 'privacy' | null
        regMode: 'new', // 'new' | 'renew'
        step: 1,
        renewForm: { email: '', password: '' },
        config: {},
        selectedPlanSlug: 'mistudio-plus-1m',
        switchingPlan: false,
        submitting: false,
        resending: false,
        errors: {},
        toast: null,
        _toastTimer: null,

        form: {
            business_name: '',
            owner_name: '',
            owner_email: '',
            owner_email_confirm: '',
            owner_recovery_email: '',
            owner_phone_code: '+52',
            owner_phone: '',
            accept_terms: false,
        },

        registration: null,
        otpCode: '',
        devOtpCode: null,

        payTab: 'card', // 'card' (pago único) | 'auto' (cargo automático MP) | 'spei'
        cardBillingMode: 'one_time',
        recurringFallbackOpen: false,
        autoCheckoutBusy: false,
        autoCheckoutChecking: false,
        autoCheckoutUrl: '',
        startingTrial: false,
        trialOtpSent: false,
        trialOtpCode: '',
        trialOtpLoading: false,
        turnstileRegisterToken: '',
        turnstileTrialToken: '',
        _turnstileWidgetIds: {},
        brickController: null,
        brickError: null,
        speiData: null,
        _statusTimer: null,

        activation: null,
        redirectCountdown: 0,
        _redirectTimer: null,

        async init() {
            const params = new URLSearchParams(window.location.search);
            const returnRegId = Number(params.get('reg_id') || 0);
            const isPreapprovalReturn = params.get('preapproval_return') === '1' && returnRegId > 0;
            const returnPreapprovalId = (params.get('preapproval_id') || '').trim();

            if (params.get('renew') === '1' || window.location.hash === '#renovar') {
                this.joinOpen = true;
                this.regMode = 'renew';
                this.step = 1;
                if (params.get('email')) {
                    this.renewForm.email = params.get('email').trim();
                }
            } else if (isPreapprovalReturn || params.get('unirse') === '1' || window.location.hash === '#unirse') {
                this.joinOpen = true;
            }
            try {
                const { data } = await Api.get('/api/onboarding/config');
                this.config = data || {};
                if (data?.default_plan_slug) {
                    this.selectedPlanSlug = data.default_plan_slug;
                }
                if (data?.turnstile_site_key) {
                    this.$nextTick(() => this.renderTurnstile('register', 'turnstile-register-widget'));
                }
            } catch (error) {
                this.notify(error.message);
            }

            if (isPreapprovalReturn) {
                await this.handlePreapprovalReturn(returnRegId, returnPreapprovalId);
            }
        },

        async handlePreapprovalReturn(regId, preapprovalId) {
            this.joinOpen = true;
            this.step = 2;
            this.payTab = 'auto';
            this.autoCheckoutChecking = true;
            this.errors = {};
            try {
                const { data } = await Api.post(`/api/onboarding/${regId}/pay/preapproval-sync`, {
                    preapproval_id: preapprovalId || undefined,
                });
                this.registration = data;
                if (data?.plan_slug) this.selectedPlanSlug = data.plan_slug;
                if (data?.status === 'paid') {
                    this.showActivation(data);
                    return;
                }
                const st = (data?.preapproval_status || '').toLowerCase();
                if (st === 'cancelled' || st === 'paused') {
                    this.errors = { general: 'El cargo automático no se completó en Mercado Pago. Puedes intentarlo de nuevo o pagar con Tarjeta (Pago único) / SPEI.' };
                } else {
                    this.notify('Verificando la autorización de Mercado Pago…');
                    this.startStatusPolling();
                }
            } catch (error) {
                this.errors = { general: error.message || 'No se pudo verificar tu suscripción automática. Intenta de nuevo.' };
            } finally {
                this.autoCheckoutChecking = false;
            }
        },

        get plans() {
            if (Array.isArray(this.config?.plans) && this.config.plans.length) {
                return this.config.plans;
            }
            return [
                { slug: 'mistudio-plus-1m',  name: 'MiStudio Plus - Mensual',    billing_label: '1 Mes',   frequency: 1,  frequency_type: 'months', transaction_amount: 10.00, currency_id: 'MXN' },
                { slug: 'mistudio-plus-3m',  name: 'MiStudio Plus - Trimestral', billing_label: '3 Meses', frequency: 3,  frequency_type: 'months', transaction_amount: 15.00, currency_id: 'MXN' },
                { slug: 'mistudio-plus-12m', name: 'MiStudio Plus - Anual',      billing_label: '1 Año',   frequency: 12, frequency_type: 'months', transaction_amount: 20.00, currency_id: 'MXN' },
            ];
        },

        get selectedPlan() {
            return this.plans.find((p) => p.slug === this.selectedPlanSlug) || this.plans[0];
        },

        get trialDays() {
            const raw = this.config?.trial_days ?? this.selectedPlan?.trial_days ?? 0;
            return Math.max(0, Number(raw) || 0);
        },

        get isNewTrialEligible() {
            return this.trialDays > 0 && !this.registration?.is_renewal && this.regMode !== 'renew';
        },

        get isMpSandbox() {
            return Boolean(this.config?.is_sandbox ?? window.APP?.mpIsSandbox);
        },

        formatPlanAmount(amount) {
            const n = Number(amount || 0);
            return new Intl.NumberFormat('es-MX', {
                style: 'currency',
                currency: this.config?.currency || 'MXN',
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            }).format(n);
        },

        async selectPlan(slug) {
            if (!slug || this.selectedPlanSlug === slug) return;
            this.selectedPlanSlug = slug;
            this.errors = {};

            if (!this.registration?.registration_id || this.step !== 2) return;

            this.switchingPlan = true;
            this.speiData = null;
            try {
                const { data } = await Api.patch(`/api/onboarding/${this.registration.registration_id}/plan`, {
                    plan_slug: slug,
                });
                this.registration = { ...this.registration, ...data };
                if (this.payTab === 'card') {
                    await this.mountCardBrick();
                }
            } catch (error) {
                this.errors = { general: error.message };
            } finally {
                this.switchingPlan = false;
            }
        },

        openJoin() {
            this.joinOpen = true;
            window.scrollTo({ top: 0, behavior: 'smooth' });
            this.$nextTick(() => {
                document.getElementById('onb-business-name')?.focus();
            });
        },

        closeJoin() {
            if (this.step === 2) {
                if (!confirm('¿Deseas volver a la presentación? Tu avance se mantendrá si no recargas la página.')) {
                    return;
                }
            }
            this.joinOpen = false;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        scrollTo(id) {
            if (this.joinOpen) {
                this.joinOpen = false;
                this.$nextTick(() => {
                    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
                return;
            }
            document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },

        get previewSlug() {
            const raw = (this.form.business_name || '').trim();
            if (!raw) return '';
            return raw
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .slice(0, 50);
        },

        get selectedPhoneCountry() {
            return COUNTRY_CODES.find((c) => c.code === this.form.owner_phone_code) || { iso: 'INTL', name: 'Otro país', code: this.form.owner_phone_code || '+52' };
        },

        setPhoneCode(code) {
            const digits = String(code || '').replace(/\D/g, '').slice(0, 4);
            this.form.owner_phone_code = digits ? `+${digits}` : '+52';
        },

        buildFullPhone() {
            const codeDigits = String(this.form.owner_phone_code || '+52').replace(/\D/g, '') || '52';
            const raw = String(this.form.owner_phone || '').trim();
            const digits = raw.replace(/\D/g, '');
            if (!digits) return '';
            if (raw.startsWith('+')) return digits;
            if (digits.length > 10 && digits.startsWith(codeDigits)) return digits;
            return codeDigits + digits;
        },

        async submitRenewal() {
            if (this.submitting) return;
            this.errors = {};
            this.submitting = true;
            try {
                const { data } = await Api.post('/api/onboarding/renew/start', {
                    email: (this.renewForm.email || '').trim().toLowerCase(),
                    password: this.renewForm.password,
                    plan_slug: this.selectedPlanSlug,
                });
                this.registration = data;
                if (data?.plan_slug) this.selectedPlanSlug = data.plan_slug;
                this.step = 2;
                this.notify('Cuenta verificada. Elige tu modalidad y realiza tu pago para reanudarla.');
                window.scrollTo({ top: 0, behavior: 'smooth' });
                this.$nextTick(() => this.mountCardBrick());
            } catch (error) {
                if (error.status === 422 && error.details && Object.keys(error.details).length) {
                    this.errors = error.details;
                } else {
                    this.errors = { general: error.message };
                }
            } finally {
                this.submitting = false;
            }
        },

        async submitRegister() {
            this.errors = {};
            if ((this.form.owner_email || '').trim().toLowerCase() !== (this.form.owner_email_confirm || '').trim().toLowerCase()) {
                this.errors.owner_email_confirm = 'Los correos electrónicos no coinciden.';
                return;
            }
            if (!this.form.accept_terms) {
                this.errors.accept_terms = 'Debes aceptar los términos y la política de privacidad.';
                return;
            }
            this.submitting = true;
            try {
                const payload = {
                    ...this.form,
                    plan_slug: this.selectedPlanSlug,
                    owner_phone: this.buildFullPhone(),
                };
                if (this.config.turnstile_site_key) {
                    payload.turnstile_token = this.turnstileRegisterToken || '';
                }
                const { data } = await Api.post('/api/onboarding/register', payload);
                this.registration = data;
                this.trialOtpSent = false;
                this.trialOtpCode = '';
                this.turnstileTrialToken = '';
                this.step = 2;
                this.$nextTick(() => this.mountCardBrick());
                this.notify('Datos guardados. Completa tu pago en línea para activar tu suscripción.');
            } catch (error) {
                this.resetTurnstile('register');
                if (error.status === 422) {
                    this.errors = error.details || { general: error.message };
                } else {
                    this.errors = { general: error.message };
                }
            } finally {
                this.submitting = false;
            }
        },

        async submitOtp() {
            if (!this.registration?.registration_id) return;
            this.errors = {};
            this.submitting = true;
            try {
                const { data } = await Api.post(`/api/onboarding/${this.registration.registration_id}/verify-otp`, {
                    code: this.otpCode.trim(),
                });
                this.registration = { ...this.registration, ...data };
                if (data.status === 'paid') {
                    this.showActivation(data);
                    return;
                }
                this.step = 3;
                this.$nextTick(() => this.mountCardBrick());
            } catch (error) {
                this.errors = error.details || { code: error.message };
            } finally {
                this.submitting = false;
            }
        },

        async resendOtp() {
            if (!this.registration?.registration_id || this.resending) return;
            this.resending = true;
            try {
                const { data } = await Api.post(`/api/onboarding/${this.registration.registration_id}/resend-otp`, {});
                if (data?.dev_otp_code) this.devOtpCode = data.dev_otp_code;
                this.notify(data?.message || 'Código reenviado.');
            } catch (error) {
                this.notify(error.message);
            } finally {
                this.resending = false;
            }
        },

        switchPayTab(tab) {
            this.payTab = tab;
            this.errors = {};
            if (tab === 'card' && !this.isNewTrialEligible && !this.brickController) {
                this.$nextTick(() => this.mountCardBrick());
            }
        },

        async requestTrialOtp() {
            if (!this.registration?.registration_id || this.trialOtpLoading) return;
            this.trialOtpLoading = true;
            this.errors = {};
            try {
                const { data } = await Api.post(`/api/onboarding/${this.registration.registration_id}/resend-otp`, {});
                if (data?.already_verified) {
                    this.registration = { ...this.registration, email_verified: true };
                    this.$nextTick(() => this.renderTurnstile('trial', 'turnstile-trial-widget-verified'));
                    return;
                }
                this.trialOtpSent = true;
                if (data?.dev_otp_code) this.devOtpCode = data.dev_otp_code;
                this.notify(data?.message || 'Te enviamos un código de 6 dígitos a tu correo.');
                this.$nextTick(() => this.renderTurnstile('trial', 'turnstile-trial-widget'));
            } catch (error) {
                this.errors = { general: error.message || 'No se pudo enviar el código de verificación.' };
            } finally {
                this.trialOtpLoading = false;
            }
        },

        async verifyAndStartTrial() {
            if (!this.registration?.registration_id || this.startingTrial) return;
            const code = (this.trialOtpCode || '').trim();
            if (code.length < 6) {
                this.errors = { code: 'Ingresa el código de 6 dígitos enviado a tu correo.' };
                return;
            }
            this.startingTrial = true;
            this.errors = {};
            try {
                const { data: verified } = await Api.post(`/api/onboarding/${this.registration.registration_id}/verify-otp`, { code });
                this.registration = { ...this.registration, ...verified, email_verified: true };
                const trialPayload = { plan_slug: this.selectedPlanSlug };
                if (this.config.turnstile_site_key) {
                    trialPayload.turnstile_token = this.turnstileTrialToken || '';
                }
                const { data } = await Api.post(`/api/onboarding/${this.registration.registration_id}/start-trial`, trialPayload);
                this.showActivation(data);
            } catch (error) {
                this.resetTurnstile('trial');
                if (error.status === 422 && error.details) {
                    this.errors = error.details;
                } else {
                    this.errors = { general: error.message || 'No se pudo verificar o activar tu prueba gratuita.' };
                }
            } finally {
                this.startingTrial = false;
            }
        },

        async startFreeTrial() {
            if (!this.registration?.registration_id || this.startingTrial) return;
            if (!this.registration?.email_verified) {
                await this.requestTrialOtp();
                return;
            }
            this.startingTrial = true;
            this.errors = {};
            try {
                const trialPayload = { plan_slug: this.selectedPlanSlug };
                if (this.config.turnstile_site_key) {
                    trialPayload.turnstile_token = this.turnstileTrialToken || '';
                }
                const { data } = await Api.post(`/api/onboarding/${this.registration.registration_id}/start-trial`, trialPayload);
                this.showActivation(data);
            } catch (error) {
                this.resetTurnstile('trial');
                if (error.code === 'EMAIL_OTP_REQUIRED') {
                    this.registration = { ...this.registration, email_verified: false };
                    this.errors = { general: error.message };
                } else if (error.status === 422 && error.details) {
                    this.errors = error.details;
                } else {
                    this.errors = { general: error.message || 'No se pudo activar tu prueba gratuita. Intenta de nuevo.' };
                }
            } finally {
                this.startingTrial = false;
            }
        },

        ensureTurnstileScript() {
            if (!this.config?.turnstile_site_key) return Promise.resolve(false);
            if (window.turnstile) return Promise.resolve(true);
            return new Promise((resolve) => {
                const existing = document.getElementById('cf-turnstile-script');
                if (existing) {
                    existing.addEventListener('load', () => resolve(Boolean(window.turnstile)), { once: true });
                    return;
                }
                const s = document.createElement('script');
                s.id = 'cf-turnstile-script';
                s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
                s.async = true;
                s.defer = true;
                s.onload = () => resolve(Boolean(window.turnstile));
                s.onerror = () => resolve(false);
                document.head.appendChild(s);
            });
        },

        async renderTurnstile(slot, containerId) {
            if (!this.config?.turnstile_site_key) return;
            const ready = await this.ensureTurnstileScript();
            if (!ready || !window.turnstile) return;
            const el = document.getElementById(containerId);
            if (!el) return;
            if (this._turnstileWidgetIds[slot] !== undefined) {
                try { window.turnstile.remove(this._turnstileWidgetIds[slot]); } catch (_) {}
            }
            el.innerHTML = '';
            this._turnstileWidgetIds[slot] = window.turnstile.render(el, {
                sitekey: this.config.turnstile_site_key,
                callback: (token) => {
                    if (slot === 'register') this.turnstileRegisterToken = token;
                    else this.turnstileTrialToken = token;
                },
                'expired-callback': () => {
                    if (slot === 'register') this.turnstileRegisterToken = '';
                    else this.turnstileTrialToken = '';
                },
            });
        },

        resetTurnstile(slot) {
            if (slot === 'register') this.turnstileRegisterToken = '';
            else this.turnstileTrialToken = '';
            if (window.turnstile && this._turnstileWidgetIds[slot] !== undefined) {
                try { window.turnstile.reset(this._turnstileWidgetIds[slot]); } catch (_) {}
            }
        },

        async startAutoCheckout() {
            if (!this.registration?.registration_id || this.autoCheckoutBusy) return;
            this.autoCheckoutBusy = true;
            this.errors = {};
            try {
                const { data } = await Api.post(`/api/onboarding/${this.registration.registration_id}/pay/preapproval-checkout`, {
                    plan_slug: this.selectedPlanSlug,
                });
                if (!data?.init_point) {
                    throw new Error('No se recibió el enlace de pago automático de Mercado Pago.');
                }
                this.autoCheckoutUrl = data.init_point;
                window.location.href = data.init_point;
            } catch (error) {
                this.errors = { general: error.message || 'No se pudo iniciar el cargo automático en Mercado Pago.' };
                this.autoCheckoutBusy = false;
            }
        },

        async mountCardBrick(attempt = 0) {
            if (this.isNewTrialEligible) return;
            const pk = this.config.mp_public_key || window.APP?.mpPublicKey || '';
            if (!pk || pk.startsWith('PEGA_') || pk.startsWith('<')) {
                this.brickError = 'Falta configurar MP_PUBLIC_KEY válido en el servidor.';
                return;
            }
            if (typeof window.MercadoPago !== 'function') {
                if (attempt >= 15) {
                    this.brickError = 'No se pudo cargar la pasarela de pago en línea. Recarga la página con Ctrl+Shift+R o desactiva bloqueadores de anuncios.';
                    return;
                }
                if (attempt === 2 && !document.querySelector('script[data-mp-fallback]')) {
                    const s = document.createElement('script');
                    s.src = 'https://sdk.mercadopago.com/js/v2';
                    s.async = true;
                    s.dataset.mpFallback = '1';
                    document.head.appendChild(s);
                }
                setTimeout(() => this.mountCardBrick(attempt + 1), 400);
                return;
            }
            const container = document.getElementById('mp-card-brick-container');
            if (!container) return;
            if (this.brickController && typeof this.brickController.unmount === 'function') {
                try { await this.brickController.unmount(); } catch (_) {}
                this.brickController = null;
            }
            container.innerHTML = '';
            this.brickError = null;

            const activeAmount = Number(this.selectedPlan?.transaction_amount || this.registration?.amount || this.config.subscription_price || 10);

            try {
                const mp = new window.MercadoPago(pk, { locale: 'es-MX' });
                const bricksBuilder = mp.bricks();
                this.brickController = await bricksBuilder.create('cardPayment', 'mp-card-brick-container', {
                    initialization: {
                        amount: activeAmount,
                        payer: { email: this.registration?.owner_email || this.form.owner_email },
                    },
                    customization: {
                        visual: { style: { theme: 'default' } },
                        paymentMethods: { maxInstallments: 1 },
                    },
                    callbacks: {
                        onReady: () => {},
                        onSubmit: (cardFormData) => new Promise((resolve, reject) => {
                            this.errors = {};
                            this.recurringFallbackOpen = false;
                            const deviceId = (typeof window.MP_DEVICE_SESSION_ID === 'string' && window.MP_DEVICE_SESSION_ID.trim())
                                ? window.MP_DEVICE_SESSION_ID.trim()
                                : undefined;
                            Api.post(`/api/onboarding/${this.registration.registration_id}/pay/subscription`, {
                                plan_slug: this.selectedPlanSlug,
                                billing_mode: this.cardBillingMode,
                                card_token_id: cardFormData.token,
                                payment_method_id: cardFormData.payment_method_id,
                                issuer_id: cardFormData.issuer_id ? String(cardFormData.issuer_id) : undefined,
                                installments: 1,
                                payer_email: cardFormData.payer?.email || this.registration.owner_email,
                                device_id: deviceId,
                            }).then(({ data }) => {
                                resolve();
                                if (data.status === 'paid') {
                                    this.showActivation(data);
                                } else {
                                    this.startStatusPolling();
                                    this.notify('Pago en validación. Te redirigiremos al confirmarse.');
                                }
                            }).catch((err) => {
                                if (err?.code === 'RECURRING_CARD_REJECTED') {
                                    this.recurringFallbackOpen = true;
                                    this.errors = {};
                                    resolve();
                                    return;
                                }
                                this.errors = { general: err.message };
                                reject(err);
                            });
                        }),
                        onError: (err) => {
                            console.error('[MercadoPago Brick onError]', err);
                            this.brickError = err?.message || 'Error al cargar el formulario de pago con tarjeta.';
                        },
                    },
                });
            } catch (error) {
                console.error('[MercadoPago Brick catch]', error);
                this.brickError = error?.message || 'No se pudo cargar el formulario de pago en línea.';
            }
        },

        async generateSpei() {
            if (!this.registration?.registration_id || this.submitting) return;
            this.errors = {};
            this.submitting = true;
            try {
                const { data } = await Api.post(`/api/onboarding/${this.registration.registration_id}/pay/spei`, {
                    plan_slug: this.selectedPlanSlug,
                    payer_email: this.registration.owner_email,
                });
                if (data.status === 'paid') {
                    this.showActivation(data);
                    return;
                }
                this.speiData = data.spei || {};
                this.startStatusPolling();
                this.notify('Datos SPEI generados. Esperando tu transferencia.');
            } catch (error) {
                this.errors = { general: error.message };
            } finally {
                this.submitting = false;
            }
        },

        startStatusPolling() {
            if (this._statusTimer || !this.registration?.registration_id) return;
            this._statusTimer = setInterval(async () => {
                try {
                    const { data } = await Api.get(`/api/onboarding/${this.registration.registration_id}/status`);
                    if (data.status === 'paid') {
                        clearInterval(this._statusTimer);
                        this._statusTimer = null;
                        this.showActivation(data);
                    }
                } catch (_) {}
            }, 4000);
        },

        showActivation(data) {
            if (this._statusTimer) {
                clearInterval(this._statusTimer);
                this._statusTimer = null;
            }
            this.activation = data;
            this.step = 3;
            if (data?.payment_id || data?.mp_preapproval_id) {
                console.info('[MiStudio Suscripción] payment_id:', data.payment_id || data.mp_preapproval_id);
            }
            // Sin redirección automática: el usuario decide cuándo iniciar sesión desde la pantalla de confirmación.
            this.cancelAutoRedirect();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        cancelAutoRedirect() {
            if (this._redirectTimer) {
                clearInterval(this._redirectTimer);
                this._redirectTimer = null;
            }
            this.redirectCountdown = 0;
        },

        copyText(text, msg = 'Copiado') {
            if (!text) return;
            navigator.clipboard?.writeText(String(text)).then(() => this.notify(msg)).catch(() => {});
        },

        notify(message) {
            this.toast = message;
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => { this.toast = null; }, 4500);
        },
    };
}
