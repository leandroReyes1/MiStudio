/**
 * MiStudio Control (https://control.mistudio.style)
 * Panel privado de gestión de suscriptores, vigencias, altas manuales y precios de planes.
 */
function superAdminApp() {
    const cfg = window.APP || {};
    const base = (cfg.basePath || '').replace(/\/+$/, '');

    async function api(method, path, body = null) {
        const opts = {
            method,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
        };
        if (body !== null) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        const res = await fetch(base + path, opts);
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
            const errObj = json.error && typeof json.error === 'object' ? json.error : null;
            const message = errObj?.message || (typeof json.error === 'string' ? json.error : null) || json.message || ('Error HTTP ' + res.status);
            const code = errObj?.code || json.code || 'HTTP_ERROR';
            const e = new Error(message);
            e.status = res.status;
            e.code = code;
            e.details = errObj?.details || json.details || null;
            throw e;
        }
        return json.data !== undefined ? json.data : json;
    }

    return {
        authState: 'checking', // checking | login | forbidden | ready
        authError: '',
        forbiddenMessage: '',
        user: null,

        loginForm: { identifier: '', password: '' },
        loginBusy: false,
        showPassword: false,

        tab: 'subscribers', // subscribers | plans
        loading: false,
        mpIsSandbox: Boolean(cfg.mpIsSandbox),

        stats: {
            total: 0,
            active: 0,
            courtesy: 0,
            expiring_soon: 0,
            expired: 0,
            suspended_cancelled: 0,
            mp_connected: 0,
            revenue_total: 0,
            revenue_month: 0,
        },
        subscribers: [],
        plans: [],
        planEdits: [],
        planTrialDays: 15,
        plansForceCreate: true,
        plansBusy: false,

        filters: {
            status: 'all',
            q: '',
        },

        // Modal: Nuevo suscriptor
        createOpen: false,
        createBusy: false,
        createResult: null,
        createError: '',
        createForm: {
            business_name: '',
            owner_name: '',
            owner_email: '',
            recovery_email: '',
            owner_phone: '',
            status: 'courtesy',
            period: 'trial',
            custom_days: 15,
            include_trial_days: true,
            bonus_trial_days: 15,
            payment_amount: '',
            payment_method: 'external_cash',
            expires_at: '',
        },

        // Modal: Registrar pago externo (acción "Pagado")
        payModalOpen: false,
        payModalBusy: false,
        payModalTarget: null,
        payModalForm: {
            period: '1m',
            custom_days: 30,
            method: 'external_cash',
            amount: '',
            note: '',
        },

        // Modal: Gestionar suscripción
        manageOpen: false,
        manageBusy: false,
        resendCredsBusy: false,
        manageTarget: null,
        manageForm: {
            name: '',
            owner_name: '',
            owner_email: '',
            owner_phone: '',
            status: 'active',
            plan_slug: 'mistudio-plus-1m',
            extend_months: '',
            extend_days: '',
            expires_at: '',
            record_payment: false,
            payment_amount: '',
            payment_method: 'external_cash',
            suspension_reason: '',
            cancel_mp: false,
        },

        // Modal: Historial de pagos
        paymentsOpen: false,
        paymentsLoading: false,
        paymentsTarget: null,
        paymentsList: [],

        toast: { show: false, type: 'success', text: '' },
        _toastTimer: null,
        _searchTimer: null,

        async init() {
            await this.checkAuth();
        },

        notify(text, type = 'success') {
            clearTimeout(this._toastTimer);
            this.toast = { show: true, type, text };
            this._toastTimer = setTimeout(() => { this.toast.show = false; }, 4200);
        },

        syncBodyScroll() {
            const locked = Boolean(this.createOpen || this.manageOpen || this.payModalOpen || this.paymentsOpen);
            if (window.ScrollLock) {
                window.ScrollLock.set(locked);
            } else {
                document.documentElement.classList.toggle('modal-scroll-lock', locked);
                document.body.classList.toggle('modal-scroll-lock', locked);
            }
        },

        async checkAuth() {
            this.authState = 'checking';
            this.authError = '';
            this.forbiddenMessage = '';
            try {
                const me = await api('GET', '/api/superadmin/me');
                this.user = me.user || null;
                this.authState = 'ready';
                await this.loadOverview();
            } catch (e) {
                if (e.status === 403) {
                    this.forbiddenMessage = e.message || 'Tu cuenta no tiene permisos para acceder a MiStudio Control.';
                    this.authState = 'forbidden';
                } else {
                    this.authState = 'login';
                }
            }
        },

        async submitLogin() {
            if (this.loginBusy) return;
            this.authError = '';
            if (!this.loginForm.identifier.trim() || !this.loginForm.password) {
                this.authError = 'Ingresa tu correo y contraseña de ID.';
                return;
            }
            this.loginBusy = true;
            try {
                await api('POST', '/api/superadmin/login', {
                    identifier: this.loginForm.identifier.trim(),
                    password: this.loginForm.password,
                });
                this.loginForm.password = '';
                await this.checkAuth();
            } catch (e) {
                this.authError = e.message || 'Credenciales incorrectas.';
            } finally {
                this.loginBusy = false;
            }
        },

        async logout() {
            try {
                await api('POST', '/api/superadmin/logout');
            } catch (_) {}
            this.user = null;
            this.subscribers = [];
            this.authState = 'login';
        },

        async loadOverview() {
            this.loading = true;
            try {
                const params = new URLSearchParams();
                if (this.filters.status && this.filters.status !== 'all') params.set('status', this.filters.status);
                if (this.filters.q.trim()) params.set('q', this.filters.q.trim());
                const qs = params.toString() ? ('?' + params.toString()) : '';
                const data = await api('GET', '/api/superadmin/overview' + qs);
                this.stats = data.stats || this.stats;
                this.subscribers = Array.isArray(data.subscribers) ? data.subscribers : [];
                this.plans = Array.isArray(data.plans) ? data.plans : [];
                this.mpIsSandbox = Boolean(data.mp_is_sandbox);
                this.planTrialDays = this.plans.length ? Number(this.plans[0].trial_days ?? 0) : 0;
                this.planEdits = this.plans.map((p) => ({
                    id: p.id,
                    slug: p.slug,
                    name: p.name,
                    billing_label: p.billing_label,
                    frequency: Number(p.frequency || 1),
                    frequency_type: p.frequency_type === 'days' ? 'days' : 'months',
                    transaction_amount: Number(p.transaction_amount).toFixed(2),
                    mercado_pago_plan_id: p.mercado_pago_plan_id || '',
                }));
            } catch (e) {
                if (e.status === 401 || e.status === 403) {
                    await this.checkAuth();
                    return;
                }
                this.notify(e.message || 'No se pudo cargar la información.', 'error');
            } finally {
                this.loading = false;
            }
        },

        onSearchInput() {
            clearTimeout(this._searchTimer);
            this._searchTimer = setTimeout(() => this.loadOverview(), 280);
        },

        setStatusFilter(st) {
            this.filters.status = st;
            this.loadOverview();
        },

        planAmountForPeriod(period) {
            const slugMap = { '1m': 'mistudio-plus-1m', '3m': 'mistudio-plus-3m', '12m': 'mistudio-plus-12m' };
            const slug = slugMap[period];
            const found = slug ? this.plans.find((p) => p.slug === slug) : null;
            return found ? Number(found.transaction_amount).toFixed(2) : '';
        },

        openCreate() {
            this.createResult = null;
            this.createError = '';
            const tDays = Math.max(0, Number(this.planTrialDays) || 15);
            this.createForm = {
                business_name: '',
                owner_name: '',
                owner_email: '',
                recovery_email: '',
                owner_phone: '',
                status: 'courtesy',
                period: tDays > 0 ? 'trial' : 'days',
                custom_days: tDays > 0 ? tDays : 15,
                include_trial_days: tDays > 0,
                bonus_trial_days: tDays,
                payment_amount: this.planAmountForPeriod('1m'),
                payment_method: 'external_cash',
                expires_at: '',
            };
            this.createOpen = true;
        },

        onCreateStatusChange() {
            const tDays = Math.max(0, Number(this.planTrialDays) || 0);
            if (this.createForm.status === 'active') {
                if (this.createForm.period === 'trial' || this.createForm.period === '15d') {
                    this.createForm.period = '1m';
                }
                this.createForm.include_trial_days = tDays > 0;
                this.createForm.bonus_trial_days = tDays;
                this.createForm.payment_amount = this.planAmountForPeriod(this.createForm.period) || this.createForm.payment_amount;
            } else {
                this.createForm.period = tDays > 0 ? 'trial' : 'days';
                this.createForm.custom_days = tDays > 0 ? tDays : 15;
            }
        },

        onCreatePeriodChange() {
            if (this.createForm.status === 'active') {
                const suggested = this.planAmountForPeriod(this.createForm.period);
                if (suggested) this.createForm.payment_amount = suggested;
            }
        },

        async submitCreate() {
            if (this.createBusy) return;
            this.createBusy = true;
            this.createError = '';
            try {
                const payload = { ...this.createForm };
                if (!payload.recovery_email.trim()) delete payload.recovery_email;
                if (!payload.owner_phone.trim()) delete payload.owner_phone;
                if (payload.period !== 'custom') delete payload.expires_at;
                if (payload.period !== 'days') delete payload.custom_days;
                if (payload.status !== 'active') {
                    delete payload.include_trial_days;
                    delete payload.bonus_trial_days;
                    delete payload.payment_amount;
                    delete payload.payment_method;
                }
                const res = await api('POST', '/api/superadmin/subscribers', payload);
                this.createResult = res;
                this.notify('Suscriptor creado y correo de acceso enviado.');
                await this.loadOverview();
            } catch (e) {
                const msg = e.message || 'No se pudo crear el suscriptor.';
                this.createError = msg;
                this.notify(msg, 'error');
            } finally {
                this.createBusy = false;
            }
        },

        openRecordPayment(sub) {
            this.payModalTarget = sub;
            const defaultPeriod = sub.subscription_plan === 'mistudio-plus-3m'
                ? '3m'
                : (sub.subscription_plan === 'mistudio-plus-12m' ? '12m' : '1m');
            this.payModalForm = {
                period: defaultPeriod,
                custom_days: 30,
                method: 'external_cash',
                amount: this.planAmountForPeriod(defaultPeriod),
                note: '',
            };
            this.payModalOpen = true;
        },

        onPayModalPeriodChange() {
            const suggested = this.planAmountForPeriod(this.payModalForm.period);
            if (suggested) this.payModalForm.amount = suggested;
        },

        async submitRecordPayment() {
            if (!this.payModalTarget || this.payModalBusy) return;
            this.payModalBusy = true;
            try {
                const payload = {
                    period: this.payModalForm.period,
                    method: this.payModalForm.method,
                    amount: this.payModalForm.amount === '' ? 0 : Number(this.payModalForm.amount),
                    note: (this.payModalForm.note || '').trim() || undefined,
                };
                if (this.payModalForm.period === 'days') {
                    payload.custom_days = Number(this.payModalForm.custom_days) || 30;
                }
                const res = await api('POST', `/api/superadmin/subscribers/${this.payModalTarget.id}/record-payment`, payload);
                this.notify(`Pago registrado para "${this.payModalTarget.name}". Vigente hasta ${this.formatDate(res.expires_at)}.`);
                this.payModalOpen = false;
                await this.loadOverview();
            } catch (e) {
                this.notify(e.message || 'No se pudo registrar el pago.', 'error');
            } finally {
                this.payModalBusy = false;
            }
        },

        openManage(sub) {
            this.manageTarget = sub;
            const rawDate = (sub.subscription_expires_at || '').slice(0, 10);
            this.manageForm = {
                name: sub.name || '',
                owner_name: sub.owner_name || '',
                owner_email: sub.owner_email || '',
                owner_phone: sub.owner_phone || '',
                status: sub.subscription_status || 'active',
                plan_slug: sub.subscription_plan || 'mistudio-plus-1m',
                period_mode: '',       // '' (sin cambio) | plan.slug | 'custom'
                apply_mode: 'from_today', // 'from_today' | 'extend'
                extend_months: '',
                extend_days: '',
                expires_at: rawDate,
                record_payment: false,
                payment_amount: '',
                payment_method: 'external_cash',
                suspension_reason: sub.suspension_reason || '',
                cancel_mp: false,
            };
            this.manageOpen = true;
        },

        planDurationLabel(p) {
            const freq = Math.max(1, Number(p?.frequency || 1));
            const type = p?.frequency_type === 'days' ? 'days' : 'months';
            if (type === 'days') return freq === 1 ? '1 Día' : `${freq} Días`;
            if (freq === 1) return '1 Mes';
            if (freq === 12) return '1 Año';
            if (freq === 24) return '2 Años';
            return `${freq} Meses`;
        },

        selectManagePlan(plan) {
            if (!plan) return;
            if (this.manageForm.period_mode === plan.slug) {
                this.manageForm.period_mode = '';
                this.manageForm.extend_months = '';
                this.manageForm.extend_days = '';
                return;
            }
            this.manageForm.period_mode = plan.slug;
            this.manageForm.plan_slug = plan.slug;
            this.manageForm.payment_amount = Number(plan.transaction_amount || 0).toFixed(2);
            if (['suspended', 'cancelled', 'past_due', 'pending_payment'].includes(this.manageForm.status)) {
                this.manageForm.status = 'active';
            }
            this.recomputeManagePlanExpiry();
        },

        selectManageCustom() {
            if (this.manageForm.period_mode === 'custom') {
                this.manageForm.period_mode = '';
                return;
            }
            this.manageForm.period_mode = 'custom';
            this.manageForm.extend_months = '';
            this.manageForm.extend_days = '';
            if (!this.manageForm.expires_at) {
                const rawDate = (this.manageTarget?.subscription_expires_at || '').slice(0, 10);
                this.manageForm.expires_at = rawDate || this.toIsoDate(new Date());
            }
        },

        setManageApplyMode(mode) {
            this.manageForm.apply_mode = mode === 'extend' ? 'extend' : 'from_today';
            this.recomputeManagePlanExpiry();
        },

        onManageCustomDate() {
            this.manageForm.period_mode = 'custom';
            this.manageForm.extend_months = '';
            this.manageForm.extend_days = '';
        },

        toIsoDate(d) {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${y}-${m}-${day}`;
        },

        recomputeManagePlanExpiry() {
            const plan = this.plans.find((p) => p.slug === this.manageForm.period_mode);
            if (!plan) return;
            const freq = Math.max(1, Number(plan.frequency || 1));
            const isDays = plan.frequency_type === 'days';

            if (this.manageForm.apply_mode === 'extend') {
                this.manageForm.extend_months = isDays ? '' : String(freq);
                this.manageForm.extend_days = isDays ? String(freq) : '';
                return;
            }

            // Fijar desde hoy: calcula la fecha exacta (hoy + duración del plan) y la envía como expires_at
            this.manageForm.extend_months = '';
            this.manageForm.extend_days = '';
            const target = new Date();
            if (isDays) {
                target.setDate(target.getDate() + freq);
            } else {
                target.setMonth(target.getMonth() + freq);
            }
            this.manageForm.expires_at = this.toIsoDate(target);
        },

        managePreviewDate() {
            const plan = this.plans.find((p) => p.slug === this.manageForm.period_mode);
            if (!plan) return '';
            const freq = Math.max(1, Number(plan.frequency || 1));
            const isDays = plan.frequency_type === 'days';
            let base = new Date();
            if (this.manageForm.apply_mode === 'extend') {
                const raw = this.manageTarget?.subscription_expires_at;
                if (raw) {
                    const parsed = new Date(String(raw).replace(' ', 'T'));
                    if (!Number.isNaN(parsed.getTime()) && parsed > base) {
                        base = parsed;
                    }
                }
            }
            if (isDays) {
                base.setDate(base.getDate() + freq);
            } else {
                base.setMonth(base.getMonth() + freq);
            }
            return base.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
        },

        async resendCredentials() {
            if (!this.manageTarget || this.resendCredsBusy) return;
            const email = this.manageTarget.owner_email || '';
            if (!email) {
                this.notify('Este estudio no tiene correo registrado.', 'error');
                return;
            }
            if (!window.confirm(`¿Regenerar contraseña temporal y reenviar las credenciales de "${this.manageTarget.name}" al correo ${email}?\n\nSus datos, citas y configuraciones no se verán afectados.`)) {
                return;
            }
            this.resendCredsBusy = true;
            try {
                const res = await api('POST', `/api/superadmin/subscribers/${this.manageTarget.id}/resend-credentials`, {});
                this.notify(res.message || `Credenciales enviadas a ${email}.`);
            } catch (e) {
                this.notify(e.message || 'No se pudieron reenviar las credenciales.', 'error');
            } finally {
                this.resendCredsBusy = false;
            }
        },

        async submitManage() {
            if (this.manageBusy || !this.manageTarget) return;
            this.manageBusy = true;
            try {
                const payload = {
                    name: (this.manageForm.name || '').trim(),
                    owner_name: (this.manageForm.owner_name || '').trim(),
                    owner_email: (this.manageForm.owner_email || '').trim(),
                    owner_phone: (this.manageForm.owner_phone || '').trim(),
                    status: this.manageForm.status,
                    plan_slug: this.manageForm.plan_slug,
                    cancel_mp: Boolean(this.manageForm.cancel_mp),
                };
                if (this.manageForm.status === 'suspended') {
                    payload.suspension_reason = (this.manageForm.suspension_reason || '').trim();
                }
                if (this.manageForm.period_mode === 'custom') {
                    if (this.manageForm.expires_at) {
                        payload.expires_at = this.manageForm.expires_at;
                    }
                } else if (this.manageForm.period_mode) {
                    if (this.manageForm.apply_mode === 'extend') {
                        if (this.manageForm.extend_months) {
                            payload.extend_months = Number(this.manageForm.extend_months);
                        } else if (this.manageForm.extend_days) {
                            payload.extend_days = Number(this.manageForm.extend_days);
                        }
                    } else if (this.manageForm.expires_at) {
                        payload.expires_at = this.manageForm.expires_at;
                    }
                }
                if (this.manageForm.record_payment && this.manageForm.period_mode) {
                    payload.record_payment = true;
                    payload.payment_amount = this.manageForm.payment_amount === '' ? 0 : Number(this.manageForm.payment_amount);
                    payload.payment_method = this.manageForm.payment_method || 'external_cash';
                }
                const res = await api('PATCH', `/api/superadmin/subscribers/${this.manageTarget.id}`, payload);
                let msg = 'Suscripción actualizada correctamente.';
                if (res.id_synced) msg += res.id_active ? ' Acceso habilitado en ID.' : ' Acceso suspendido en ID.';
                if (res.mp_cancel_note) msg += ' ' + res.mp_cancel_note;
                this.notify(msg);
                this.manageOpen = false;
                await this.loadOverview();
            } catch (e) {
                this.notify(e.message || 'No se pudo actualizar la suscripción.', 'error');
            } finally {
                this.manageBusy = false;
            }
        },

        async quickAction(sub, targetStatus) {
            const label = targetStatus === 'active'
                ? 'reactivar'
                : (targetStatus === 'cancelled' ? 'cancelar definitivamente' : 'suspender');
            let extra = '';
            if (targetStatus === 'suspended') {
                extra = sub.mp_preapproval_id
                    ? '\n\nSe bloqueará su acceso y se PAUSARÁN automáticamente los cobros en Mercado Pago para no cobrarle mientras esté suspendido.'
                    : '\n\nSe bloqueará su acceso hasta que decidas reactivarlo.';
            } else if (targetStatus === 'cancelled') {
                extra = '\n\nSe cancelará la membresía y los cobros recurrentes en Mercado Pago. Conservaremos sus datos para que pueda reanudar su estudio volviendo a pagar con sus mismas credenciales.';
            } else if (targetStatus === 'active' && sub.mp_preapproval_id) {
                extra = '\n\nSe habilitará su acceso y se reanudarán los cobros en Mercado Pago si estaban pausados.';
            }
            if (!window.confirm(`¿Confirmas ${label} la suscripción de "${sub.name}"?${extra}`)) return;
            let suspensionReason = '';
            if (targetStatus === 'suspended') {
                const entered = window.prompt('Motivo de suspensión (opcional — se mostrará al dueño si intenta iniciar sesión):', '');
                if (entered === null) return;
                suspensionReason = entered.trim();
            }
            try {
                const payload = {
                    status: targetStatus,
                    cancel_mp: targetStatus === 'cancelled' && Boolean(sub.mp_preapproval_id),
                };
                if (targetStatus === 'suspended' && suspensionReason) {
                    payload.suspension_reason = suspensionReason;
                }
                const res = await api('PATCH', `/api/superadmin/subscribers/${sub.id}`, payload);
                let msg = `Estado de "${sub.name}" actualizado a ${this.statusLabel(targetStatus)}.`;
                if (res.mp_cancel_note) msg += ' ' + res.mp_cancel_note;
                this.notify(msg);
                await this.loadOverview();
            } catch (e) {
                this.notify(e.message || 'No se pudo cambiar el estado.', 'error');
            }
        },

        async deleteSubscriber(sub) {
            if (!sub) return;
            if (!window.confirm(`¿Eliminar permanentemente el estudio "${sub.name}" (${sub.slug})?\n\nSe borrarán sus datos en MiStudio, se cancelará su cobro en Mercado Pago (si tenía) y se desactivará/eliminará en ID. Esta acción no se puede deshacer.`)) {
                return;
            }
            try {
                await api('DELETE', `/api/superadmin/subscribers/${sub.id}`);
                this.notify(`Estudio "${sub.name}" eliminado correctamente.`);
                await this.loadOverview();
            } catch (e) {
                this.notify(e.message || 'No se pudo eliminar el estudio.', 'error');
            }
        },

        async openPayments(sub) {
            this.paymentsTarget = sub;
            this.paymentsList = [];
            this.paymentsOpen = true;
            this.paymentsLoading = true;
            try {
                const data = await api('GET', `/api/superadmin/subscribers/${sub.id}`);
                this.paymentsList = Array.isArray(data.payments) ? data.payments : [];
            } catch (e) {
                this.notify(e.message || 'No se pudo cargar el historial de pagos.', 'error');
            } finally {
                this.paymentsLoading = false;
            }
        },

        async syncPlans() {
            if (this.plansBusy) return;
            const summary = this.planEdits
                .map((p) => `${this.planDurationLabel(p)}: $${p.transaction_amount} MXN`)
                .join(' · ');
            const trialLine = Number(this.planTrialDays) > 0
                ? `\nDías de prueba nuevos estudios: ${Number(this.planTrialDays)} días`
                : '\nDías de prueba: Desactivado (0 días)';
            if (!window.confirm(`¿Guardar estos planes (precios y duración) y sincronizarlos con tu cuenta de Mercado Pago?\n\n${summary}${trialLine}`)) return;
            this.plansBusy = true;
            try {
                const res = await api('POST', '/api/superadmin/plans/sync', {
                    force_create: Boolean(this.plansForceCreate),
                    trial_days: Math.max(0, Math.min(90, Number(this.planTrialDays) || 0)),
                    plans: this.planEdits.map((p) => ({
                        id: p.id,
                        transaction_amount: Number(p.transaction_amount),
                        frequency: Math.max(1, Number(p.frequency || 1)),
                        frequency_type: p.frequency_type === 'days' ? 'days' : 'months',
                    })),
                });
                this.notify(`Planes sincronizados en Mercado Pago (${res.synced_count || 0} planes · ${res.is_sandbox ? 'Sandbox' : 'Producción'}).`);
                await this.loadOverview();
            } catch (e) {
                this.notify(e.message || 'Error al sincronizar planes con Mercado Pago.', 'error');
            } finally {
                this.plansBusy = false;
            }
        },

        formatMoney(val) {
            const n = Number(val || 0);
            return '$' + n.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        formatDate(iso) {
            if (!iso) return 'Sin vencimiento';
            const d = new Date(String(iso).replace(' ', 'T'));
            if (Number.isNaN(d.getTime())) return String(iso).slice(0, 10);
            return d.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
        },

        formatDateTime(iso) {
            if (!iso) return '—';
            const d = new Date(String(iso).replace(' ', 'T'));
            if (Number.isNaN(d.getTime())) return String(iso);
            return d.toLocaleString('es-MX', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        },

        statusLabel(st) {
            const map = {
                active: 'Activo',
                courtesy: 'Cortesía',
                past_due: 'Pago vencido',
                pending_payment: 'Pendiente de pago',
                suspended: 'Suspendido',
                cancelled: 'Cancelado',
            };
            return map[st] || st || '—';
        },

        statusBadgeClass(st) {
            const map = {
                active: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
                courtesy: 'bg-[#C5A880]/15 text-[#E8D5B7] border-[#C5A880]/35',
                past_due: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
                pending_payment: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
                suspended: 'bg-rose-500/15 text-rose-300 border-rose-500/30',
                cancelled: 'bg-zinc-700/40 text-zinc-400 border-zinc-600/40',
            };
            return map[st] || 'bg-zinc-800 text-zinc-300 border-zinc-700';
        },

        billingBadgeClass(type) {
            const map = {
                automatic: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
                one_time: 'bg-amber-500/15 text-amber-200 border-amber-500/30',
                courtesy: 'bg-[#C5A880]/10 text-[#E8D5B7] border-[#C5A880]/25',
                manual: 'bg-zinc-800 text-zinc-300 border-zinc-700',
            };
            return map[type] || 'bg-zinc-800 text-zinc-300 border-zinc-700';
        },

        whatsappUrl(phone, name) {
            const digits = String(phone || '').replace(/\D+/g, '');
            if (!digits) return '#';
            const text = encodeURIComponent(`Hola, te contacto del equipo de MiStudio respecto a tu cuenta "${name || ''}".`);
            return `https://wa.me/${digits}?text=${text}`;
        },

        daysLabel(sub) {
            if (sub.days_remaining === null || sub.days_remaining === undefined) return 'Sin límite';
            if (sub.days_remaining < 0) return `Venció hace ${Math.abs(sub.days_remaining)}d`;
            if (sub.days_remaining === 0) return 'Vence hoy';
            if (sub.days_remaining === 1) return 'Vence mañana';
            return `${sub.days_remaining} días restantes`;
        },
    };
}
