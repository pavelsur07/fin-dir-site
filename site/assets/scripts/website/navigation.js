(() => {
    const trackGoal = (goalName) => {
        const ymId = window.VF_ANALYTICS && window.VF_ANALYTICS.ymCounterId;

        if (typeof window.ym === 'function' && ymId && ymId !== 'YM_COUNTER_ID') {
            window.ym(ymId, 'reachGoal', goalName);
        }
    };

    const initializeMenu = () => {
        document.querySelectorAll('[data-vf-menu-open]').forEach((openButton) => {
            const dialog = document.getElementById(openButton.getAttribute('aria-controls'));

            if (!(dialog instanceof HTMLDialogElement)) {
                return;
            }

            const panel = dialog.querySelector('[data-vf-menu-panel]');
            const scroller = dialog.querySelector('[data-vf-menu-scroll]') || panel;
            const closeButton = dialog.querySelector('[data-vf-menu-close]');

            if (!(panel instanceof HTMLElement) || !(closeButton instanceof HTMLButtonElement)) {
                return;
            }

            let closeTimer;
            let restoreFocus = true;
            let lockedScrollX = 0;
            let lockedScrollY = 0;
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
            const focusableElements = () => [...dialog.querySelectorAll('a[href], button:not(:disabled)')]
                .filter((element) => element.getClientRects().length > 0);

            const holdPagePosition = () => {
                window.scrollTo({ left: lockedScrollX, top: lockedScrollY, behavior: 'instant' });
            };

            const preventBackdropScroll = (event) => {
                if (!panel.contains(event.target)) {
                    event.preventDefault();
                }
            };

            const lockPage = () => {
                window.addEventListener('scroll', holdPagePosition);
                dialog.addEventListener('wheel', preventBackdropScroll, { passive: false });
                dialog.addEventListener('touchmove', preventBackdropScroll, { passive: false });
            };

            const unlockPage = () => {
                window.removeEventListener('scroll', holdPagePosition);
                dialog.removeEventListener('wheel', preventBackdropScroll);
                dialog.removeEventListener('touchmove', preventBackdropScroll);
            };

            const finishClose = (event) => {
                if (event && (event.target !== panel || event.propertyName !== 'transform')) {
                    return;
                }

                window.clearTimeout(closeTimer);
                panel.removeEventListener('transitionend', finishClose);

                panel.classList.remove('translate-x-0');
                panel.classList.add('translate-x-full');

                if (dialog.open) {
                    dialog.close();
                }

                dialog.dataset.state = 'closed';
                openButton.setAttribute('aria-expanded', 'false');
                unlockPage();

                if (restoreFocus && openButton.isConnected && getComputedStyle(openButton).display !== 'none') {
                    openButton.focus({ preventScroll: true });
                }
            };

            const requestClose = (shouldRestoreFocus = true) => {
                if (!dialog.open || dialog.dataset.state === 'closing') {
                    return;
                }

                restoreFocus = shouldRestoreFocus;
                dialog.dataset.state = 'closing';
                panel.classList.remove('translate-x-0');
                panel.classList.add('translate-x-full');

                if (reducedMotion.matches) {
                    finishClose();

                    return;
                }

                panel.addEventListener('transitionend', finishClose, { once: true });
                closeTimer = window.setTimeout(finishClose, 250);
            };

            openButton.addEventListener('click', () => {
                if (dialog.open) {
                    return;
                }

                dialog.dataset.state = 'closed';
                lockedScrollX = window.scrollX;
                lockedScrollY = window.scrollY;
                dialog.showModal();
                lockPage();
                holdPagePosition();
                openButton.setAttribute('aria-expanded', 'true');

                panel.getBoundingClientRect();
                window.requestAnimationFrame(() => {
                    if (!dialog.open) {
                        return;
                    }

                    dialog.dataset.state = 'open';
                    panel.classList.remove('translate-x-full');
                    panel.classList.add('translate-x-0');
                    closeButton.focus({ preventScroll: true });
                });
            });

            closeButton.addEventListener('click', () => requestClose());
            dialog.addEventListener('cancel', (event) => {
                event.preventDefault();
                requestClose();
            });
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) {
                    requestClose();

                    return;
                }

                // «Записаться на разбор»: панель закрывается без анимации до открытия окна записи,
                // фокус после окна lead-modal.js вернёт на кнопку меню.
                if (event.target instanceof Element && event.target.closest('[data-vf-lead-modal-open]') && document.querySelector('[data-vf-lead-modal]')) {
                    restoreFocus = false;
                    dialog.dataset.state = 'closing';
                    finishClose();
                }
            });
            dialog.addEventListener('keydown', (event) => {
                if (event.key !== 'Tab') {
                    const maxScroll = scroller.scrollHeight - scroller.clientHeight;
                    const upward = ['ArrowUp', 'PageUp', 'Home'].includes(event.key);
                    const downward = ['ArrowDown', 'PageDown', 'End', ' '].includes(event.key);

                    if (' ' === event.key && event.target instanceof HTMLButtonElement) {
                        return;
                    }

                    if ((upward && scroller.scrollTop <= 0) || (downward && scroller.scrollTop >= maxScroll)) {
                        event.preventDefault();
                    }

                    return;
                }

                const focusable = focusableElements();
                const first = focusable[0];
                const last = focusable.at(-1);

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last?.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first?.focus();
                }
            });
            window.addEventListener('resize', () => {
                if (dialog.open && getComputedStyle(openButton).display === 'none') {
                    restoreFocus = false;
                    finishClose();
                }
            });
        });
    };

    // Раскрывающиеся блоки шапки: кнопка [data-vf-disclosure] + блок по aria-controls (атрибут hidden).
    // Вид кнопки -- варианты aria-expanded:* в разметке, JS меняет только атрибуты.
    // [data-vf-dropdown] (меню «Услуги» на десктопе) дополнительно закрывается по Esc (фокус -- на кнопку),
    // клику вне пункта [data-vf-dropdown-root] (li кнопки и панели), уходу фокуса из него и переходу по ссылке.
    const initializeDisclosures = () => {
        document.querySelectorAll('[data-vf-disclosure]').forEach((button) => {
            const target = document.getElementById(button.getAttribute('aria-controls'));

            if (!(target instanceof HTMLElement)) {
                return;
            }

            const isOpen = () => button.getAttribute('aria-expanded') === 'true';
            const setOpen = (open) => {
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
                target.hidden = !open;
            };

            setOpen(isOpen());
            button.addEventListener('click', () => {
                setOpen(!isOpen());

                if (isOpen() && button.hasAttribute('data-vf-dropdown')) {
                    trackGoal('nav_services_open');
                }
            });

            const root = button.closest('[data-vf-dropdown-root]');

            if (!button.hasAttribute('data-vf-dropdown') || !(root instanceof HTMLElement)) {
                return;
            }

            document.addEventListener('click', (event) => {
                if (isOpen() && event.target instanceof Node && !root.contains(event.target)) {
                    setOpen(false);
                }
            });
            root.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && isOpen()) {
                    setOpen(false);
                    button.focus();
                }
            });
            root.addEventListener('focusout', (event) => {
                if (isOpen() && event.relatedTarget instanceof Node && !root.contains(event.relatedTarget)) {
                    setOpen(false);
                }
            });
            target.addEventListener('click', (event) => {
                if (event.target instanceof Element && event.target.closest('a')) {
                    setOpen(false);
                }
            });
        });
    };

    // Липкая шапка: JS ставит только атрибуты, оформление -- data-scrolled:* и group-data-compact:* в разметке.
    // data-scrolled -- тень после начала прокрутки; data-compact -- сжатие 72 -> 64 после прокрутки на 72px.
    // Слушатель пассивный, работа раз в кадр. Порог сжатия с гистерезисом 8px (разница высот): иначе смена высоты
    // шапки сдвигает прокрутку (scroll anchoring) и шапка дёргалась бы у порога.
    const initializeStickyHeader = () => {
        const compactAt = 72;
        const hysteresis = 8;

        document.querySelectorAll('[data-vf-component="navbar"]').forEach((header) => {
            let frame = 0;
            let compact = false;

            const update = () => {
                frame = 0;
                const offset = window.scrollY;

                if (compact) {
                    compact = offset > compactAt - hysteresis;
                } else {
                    compact = offset > compactAt;
                }
                header.toggleAttribute('data-scrolled', offset > 0);
                header.toggleAttribute('data-compact', compact);
            };

            update();
            window.addEventListener('scroll', () => {
                if (frame === 0) {
                    frame = window.requestAnimationFrame(update);
                }
            }, { passive: true });
        });
    };

    const initializeCookieNotice = () => {
        const cookieNotice = document.getElementById('cookieNotice');
        const cookieAccept = document.getElementById('cookieAccept');
        const cookieNecessary = document.getElementById('cookieNecessary');
        // Выбор хранится 12 месяцев: {choice: 'all' | 'necessary', expires: мс}. Ключ прежнего баннера ('1')
        // согласием не считается: его удаляем и показываем уведомление заново (см. analytics.js).
        // Чтение выбора и событие о нём -- в analytics.js (VF_CONSENT): их используют Метрика и чат.
        const consent = window.VF_CONSENT;
        const cookieStorageKey = 'vf_cookie_choice';
        const legacyStorageKey = 'vf_cookie_notice_accepted';
        const choiceLifetime = 365 * 24 * 60 * 60 * 1000;
        let settingsOpener = null;
        let hideTimer;

        const saveCookieChoice = (choice) => {
            try {
                window.localStorage.setItem(cookieStorageKey, JSON.stringify({ choice, expires: Date.now() + choiceLifetime }));
                window.localStorage.removeItem(legacyStorageKey);
            } catch (error) {
                console.warn('Не удалось сохранить выбор cookie в localStorage.', error);
            }
        };

        const hasCookieChoice = () => {
            try {
                const stored = JSON.parse(window.localStorage.getItem(cookieStorageKey));
                if (stored && typeof stored.expires === 'number' && stored.expires > Date.now()) {
                    return true;
                }
                window.localStorage.removeItem(legacyStorageKey);

                return false;
            } catch (error) {
                return false;
            }
        };

        // Отказ от необязательных cookie: удаляем то, что сайт уже успел записать. Cookie Метрики
        // ставятся на домен сайта и его родительский домен -- стираем во всех вариантах.
        const removeOptionalData = () => {
            try {
                window.localStorage.removeItem(attributionKey);
            } catch (error) {
                // Хранилище недоступно -- записи в нём тоже нет.
            }

            // Метрика дублирует идентификатор посетителя в хранилищах браузера (_ym_uid и др.).
            [window.localStorage, window.sessionStorage].forEach((store) => {
                try {
                    Object.keys(store).filter((key) => key.startsWith('_ym')).forEach((key) => store.removeItem(key));
                } catch (error) {
                    // Хранилище недоступно -- записей в нём нет.
                }
            });

            const host = window.location.hostname;
            const domains = ['', host, `.${host}`];
            const parts = host.split('.');
            if (parts.length > 2) {
                domains.push(`.${parts.slice(-2).join('.')}`);
            }
            document.cookie.split(';').map((pair) => pair.split('=')[0].trim())
                .filter((name) => name.startsWith('_ym'))
                .forEach((name) => {
                    domains.forEach((domain) => {
                        document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/${domain ? `; domain=${domain}` : ''}`;
                    });
                });
        };

        // Браузер не прокручивает к элементу, который уже в пределах экрана, даже если его
        // закрывает прилипший к низу экрана баннер. Докручиваем сами, пока он открыт (WCAG 2.4.11).
        const keepFocusAboveNotice = (event) => {
            const target = event.target;
            // Только клавиатурный фокус: докрутка между mousedown и mouseup увела бы клик мимо цели.
            // Открытый dialog (мобильное меню) в top layer, баннер его не закрывает.
            if (getComputedStyle(cookieNotice).position !== 'fixed'
                || !(target instanceof HTMLElement) || cookieNotice.contains(target)
                || !target.matches(':focus-visible') || target.closest('dialog[open]')) {
                return;
            }
            window.requestAnimationFrame(() => {
                const rect = target.getBoundingClientRect();
                // Карточка у левого нижнего угла: мешает только элементу, который пересекается с ней и по горизонтали.
                const card = cookieNotice.firstElementChild.getBoundingClientRect();
                const overlap = rect.left < card.right && rect.right > card.left ? rect.bottom - card.top : 0;
                // Верх элемента не уводим за экран и под липкую шапку (scroll-padding-top у html):
                // большой контейнер (main после skip link) не прокручивается.
                const topInset = parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0;
                const distance = Math.min(overlap + 16, rect.top - topInset - 16);
                if (overlap > 0 && distance > 0) {
                    window.scrollBy({ top: distance, behavior: 'instant' });
                }
            });
        };

        // force -- повторный показ по ссылке «Настройки cookie», когда выбор уже сделан.
        const showCookieNotice = (force = false) => {
            if (!cookieNotice || (!force && hasCookieChoice())) {
                return;
            }
            window.clearTimeout(hideTimer);
            cookieNotice.hidden = false;
            document.addEventListener('focusin', keepFocusAboveNotice);
            // Reflow фиксирует стартовое состояние (opacity-0), иначе fade не проигрывается.
            // data-visible включает data-visible:* варианты Tailwind в разметке баннера.
            void cookieNotice.offsetHeight;
            cookieNotice.dataset.visible = '';
        };

        const hideCookieNotice = () => {
            if (!cookieNotice) {
                return;
            }
            // До перевода фокуса: иначе keepFocusAboveNotice прокрутил бы страницу к низу main.
            document.removeEventListener('focusin', keepFocusAboveNotice);
            // Фокус на кнопке, которая сейчас спрячется, ушёл бы на body и сбросил порядок Tab.
            const main = document.getElementById('main-content');
            const restoreFocus = cookieNotice.contains(document.activeElement);
            const inFlow = getComputedStyle(cookieNotice).position !== 'fixed';
            delete cookieNotice.dataset.visible;
            if (inFlow) {
                cookieNotice.hidden = true;
            } else {
                hideTimer = window.setTimeout(() => {
                    cookieNotice.hidden = true;
                }, 250);
            }
            if (restoreFocus && settingsOpener) {
                settingsOpener.focus();
            } else if (main && restoreFocus) {
                main.focus({ preventScroll: true });
            }
            settingsOpener = null;
        };

        const chooseCookies = (choice) => () => {
            const previous = consent ? consent.choice() : null;
            saveCookieChoice(choice);
            hideCookieNotice();

            if (choice === 'necessary') {
                removeOptionalData();
                // Метрика и чат уже загружены на этой странице: без перезагрузки они продолжили бы работу.
                if (previous === 'all') {
                    window.location.reload();

                    return;
                }
            }

            // Метрика, чат и запись источника перехода ждут это событие (VF_CONSENT.whenAccepted).
            document.dispatchEvent(new CustomEvent(consent ? consent.eventName : 'vf:cookie-choice', { detail: { choice } }));
        };

        if (cookieAccept) {
            cookieAccept.addEventListener('click', chooseCookies('all'));
        }

        if (cookieNecessary) {
            cookieNecessary.addEventListener('click', chooseCookies('necessary'));
        }

        // Ссылка «Настройки cookie» в футере: выбор можно изменить в любой момент.
        document.querySelectorAll('[data-vf-cookie-settings]').forEach((button) => {
            button.addEventListener('click', () => {
                settingsOpener = button;
                showCookieNotice(true);
                if (cookieNecessary) {
                    if (getComputedStyle(cookieNotice).position !== 'fixed') {
                        cookieNotice.scrollIntoView({ block: 'center', behavior: 'instant' });
                    }
                    cookieNecessary.focus({ preventScroll: true });
                }
            });
        });

        // Отказ, сделанный раньше, остаётся в силе: данные, записанные до него, не возвращаются.
        if (consent && consent.choice() === 'necessary') {
            removeOptionalData();
        }

        showCookieNotice();
    };

    // Источник визитов для заявки: первый визит и последний значимый (не прямой заход).
    // Хранится только в браузере (localStorage vf_attr), на сервер уходит вместе с заявкой.
    // Порядок и сроки описаны в политике конфиденциальности, раздел 3.1.
    const attributionKey = 'vf_attr';
    const visitGapMs = 30 * 60 * 1000;
    const attributionTtlMs = 90 * 24 * 60 * 60 * 1000;
    const searchHosts = /(^|\.)(yandex\.[a-z]+|ya\.ru|google\.[a-z.]+|bing\.com|go\.mail\.ru|duckduckgo\.com)$/;
    const socialHosts = /(^|\.)(vk\.com|vk\.ru|t\.me|telegram\.org|ok\.ru|dzen\.ru|youtube\.com|youtu\.be)$/;

    // Запись старше 90 дней с последнего визита удаляется при любом чтении:
    // устаревший источник не уйдёт с заявкой даже со страницы, открытой внутренним переходом.
    const readAttribution = () => {
        try {
            const data = JSON.parse(window.localStorage.getItem(attributionKey));

            if (!data || data.v !== 1 || !data.first || typeof data.last_seen !== 'number') {
                return null;
            }
            if (Date.now() - data.last_seen * 1000 > attributionTtlMs) {
                window.localStorage.removeItem(attributionKey);
                return null;
            }

            return data;
        } catch (error) {
            return null;
        }
    };

    // Касание текущей страницы. null -- переход внутри сайта: источник не меняется.
    const currentTouch = () => {
        const params = new URLSearchParams(window.location.search);
        const touch = { ts: Math.floor(Date.now() / 1000), landing: window.location.pathname.slice(0, 200) };

        ['source', 'medium', 'campaign', 'content', 'term'].forEach((key) => {
            const value = params.get(`utm_${key}`);
            if (value) {
                touch[key] = value.slice(0, 200);
            }
        });

        const click = {};
        ['yclid', 'gclid'].forEach((key) => {
            const value = params.get(key);
            if (value) {
                click[key] = value.slice(0, 100);
            }
        });
        if (Object.keys(click).length > 0) {
            touch.click = click;
        }

        let referrer = null;
        try {
            referrer = document.referrer ? new URL(document.referrer) : null;
        } catch (error) {
            referrer = null;
        }
        const internal = referrer !== null && referrer.origin === window.location.origin;
        if (referrer && !internal) {
            // Только origin: путь и query чужого сайта могут содержать персональные данные.
            touch.referrer = referrer.origin;
        }

        if (touch.source || touch.medium || touch.campaign || touch.click) {
            touch.channel = (touch.medium || '').toLowerCase().replace(/[^a-z0-9_-]/g, '').slice(0, 32) || 'paid';
        } else if (internal) {
            return null;
        } else if (!referrer) {
            touch.channel = 'direct';
        } else if (searchHosts.test(referrer.hostname)) {
            touch.channel = 'organic';
        } else if (socialHosts.test(referrer.hostname)) {
            touch.channel = 'social';
        } else {
            touch.channel = 'referral';
        }

        return touch;
    };

    const sameSource = (a, b) => ['channel', 'source', 'medium', 'campaign', 'referrer']
        .every((key) => (a[key] || '') === (b[key] || ''))
        && JSON.stringify(a.click || {}) === JSON.stringify(b.click || {});

    // Источник перехода -- необязательные данные: ведётся только после выбора «Принять».
    // Касание страницы входа запоминается в памяти и записывается, если посетитель
    // примет cookie на этой же странице; при «Только необходимые» не записывается.
    const initializeAttribution = () => {
        const touch = currentTouch();

        if (window.VF_CONSENT) {
            window.VF_CONSENT.whenAccepted(() => recordAttribution(touch));
        }
    };

    const recordAttribution = (touch) => {
        const now = Date.now();
        let data = readAttribution();

        if (!data) {
            // Без записи и с внутренним переходом источник неизвестен -- не выдумываем его.
            if (!touch) {
                return;
            }
            data = { v: 1, first: touch, last: touch, visits: 1 };
        } else if (touch) {
            const significant = touch.channel !== 'direct';
            // Перезагрузка страницы сохраняет прежний реферер -- это не новый визит.
            const newVisit = now - data.last_seen * 1000 > visitGapMs || (significant && !sameSource(touch, data.last || {}));

            if (newVisit) {
                data.visits = Math.min((data.visits || 1) + 1, 10000);
                if (significant) {
                    data.last = touch;
                }
            }
        }

        data.last_seen = Math.floor(now / 1000);

        try {
            window.localStorage.setItem(attributionKey, JSON.stringify(data));
        } catch (error) {
            // Хранилище недоступно (приватный режим, запрет): форма уйдёт без источника.
        }
    };

    const attributionForForm = () => {
        if (!window.VF_CONSENT || !window.VF_CONSENT.accepted()) {
            return '';
        }

        const data = readAttribution();

        return data ? JSON.stringify({ v: 1, first: data.first, last: data.last, visits: data.visits }) : '';
    };

    const initializeLeadForms = () => {
        document.querySelectorAll('.js-cta-click').forEach((element) => {
            element.addEventListener('click', () => {
                trackGoal('cta_click');
            });
        });

        document.querySelectorAll('.js-telegram-click').forEach((element) => {
            element.addEventListener('click', () => {
                trackGoal('telegram_click');
            });
        });

        const newSubmissionId = () => {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                return window.crypto.randomUUID();
            }

            // Старые браузеры: id пустой, сервер выдаст свой (защиты от повтора не будет).
            return '';
        };

        const setHidden = (form, name, value) => {
            let input = form.elements.namedItem(name);

            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                form.append(input);
            }

            input.value = value;
        };

        const clearErrors = (form) => {
            form.querySelectorAll('[data-vf-lead-field-error]').forEach((element) => element.remove());
            form.querySelectorAll('[aria-invalid="true"]').forEach((field) => {
                field.removeAttribute('aria-invalid');
                field.removeAttribute('aria-describedby');
            });
        };

        const showFieldError = (form, name, message) => {
            let field = form.elements.namedItem(name);

            // Группа radio (чипы, переключатель): ошибка относится к группе, фокус -- на первую кнопку.
            if (field instanceof RadioNodeList) {
                field = field[0];
            }

            if (!(field instanceof HTMLElement) || field.type === 'hidden') {
                return false;
            }

            const component = field.closest('[data-vf-component]');
            if (!component) {
                return false;
            }

            const feedback = document.createElement('div');
            feedback.className = 'type-t7 font-medium text-error';
            feedback.id = `${field.id}-feedback`;
            feedback.dataset.vfLeadFieldError = '';
            feedback.textContent = message;

            // Подсветку даёт вариант aria-invalid:* в компоненте -- JS меняет только атрибуты.
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', feedback.id);
            // У checkbox корень -- flex-строка: текст ошибки внутри сжал бы подпись.
            if (component.dataset.vfComponent === 'checkbox') {
                component.after(feedback);
            } else {
                component.append(feedback);
            }

            return true;
        };

        // ClientID Метрики связывает заявку с визитами в Метрике. Метрика загружается только после
        // «Принять» (metrika.js подписан на выбор раньше этого скрипта и успевает создать window.ym).
        // Метрика заблокирована -- колбэк не придёт, поле останется пустым, отправка его не ждёт.
        let ymClientId = '';
        const ymId = window.VF_ANALYTICS && window.VF_ANALYTICS.ymCounterId;
        const requestYmClientId = () => {
            if (typeof window.ym !== 'function' || !ymId) {
                return;
            }
            window.ym(ymId, 'getClientID', (clientId) => {
                ymClientId = /^\d{1,32}$/.test(String(clientId)) ? String(clientId) : '';
                document.querySelectorAll('[data-vf-lead-form]').forEach((form) => {
                    setHidden(form, 'ym_client_id', ymClientId);
                });
            });
        };
        if (window.VF_CONSENT) {
            window.VF_CONSENT.whenAccepted(requestYmClientId);
        }

        // Поле «Другое» и подсказка контакта зависят от выбранных radio. Без JS поле «Другое»
        // видно всегда, чтобы форма отправлялась; прячет его только скрипт.
        const syncConditionalFields = (form) => {
            const other = form.querySelector('[data-vf-other-field]');
            if (other) {
                const trigger = form.querySelector(`input[name="${other.dataset.vfOtherFor}"]:checked`);
                const needed = Boolean(trigger) && trigger.value === other.dataset.vfOtherValue;
                other.hidden = !needed;
                other.querySelector('input').disabled = !needed;
            }

            const contact = form.querySelector('[data-vf-contact-input]');
            const type = form.querySelector('input[name="contact_type"]:checked');
            if (contact && type) {
                contact.placeholder = type.dataset.vfPlaceholder || contact.placeholder;
                contact.setAttribute('inputmode', type.dataset.vfInputmode || 'text');
                contact.setAttribute('autocomplete', type.dataset.vfAutocomplete || 'off');
            }
        };

        document.querySelectorAll('[data-vf-lead-form]').forEach((form) => {
            syncConditionalFields(form);
            form.addEventListener('change', () => syncConditionalFields(form));
            form.addEventListener('reset', () => setTimeout(() => syncConditionalFields(form)));

            const success = form.querySelector('[data-vf-lead-success]');
            const failure = form.querySelector('[data-vf-lead-error]');
            const submit = form.querySelector('[type="submit"]');
            const submitLabel = submit ? submit.textContent : '';
            const fallback = 'Не удалось отправить заявку. Попробуйте ещё раз или напишите нам в Telegram: @vashfindir_ru.';

            let openedAt = performance.now();

            const referrerOrigin = () => {
                try {
                    return document.referrer ? new URL(document.referrer).origin : '';
                } catch (error) {
                    return '';
                }
            };

            const prepare = () => {
                openedAt = performance.now();
                setHidden(form, 'submission_id', newSubmissionId());
                setHidden(form, 'page_url', window.location.pathname);
                // Только origin: путь и query чужого сайта могут содержать персональные данные.
                setHidden(form, 'referrer', referrerOrigin());
                new URLSearchParams(window.location.search).forEach((value, key) => {
                    if (key.startsWith('utm_')) {
                        setHidden(form, key, value.slice(0, 200));
                    }
                });
                setHidden(form, 'attribution', attributionForForm());
                setHidden(form, 'ym_client_id', ymClientId);
            };

            prepare();

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                // Источник и ClientID -- по выбору в момент отправки: «Принять» могли нажать уже
                // после открытия страницы, а «Только необходимые» -- в соседней вкладке.
                const accepted = Boolean(window.VF_CONSENT && window.VF_CONSENT.accepted());
                setHidden(form, 'attribution', attributionForForm());
                setHidden(form, 'ym_client_id', accepted ? ymClientId : '');
                clearErrors(form);
                success.hidden = true;
                failure.hidden = true;
                submit.disabled = true;
                submit.textContent = 'Отправляем…';
                // Длительность по часам самого браузера: расхождение с сервером не важно.
                setHidden(form, 'fill_ms', String(Math.round(performance.now() - openedAt)));

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { Accept: 'application/json' },
                    });
                    const payload = await response.json().catch(() => ({}));

                    if (response.status === 201) {
                        // Цель -- только после ответа сервера: заявка действительно сохранена.
                        trackGoal('lead_form_submit');
                        form.reset();
                        prepare();
                        success.hidden = false;
                        // Окно записи (lead-modal.js) запоминает отправку и показывает свой экран успеха.
                        form.dispatchEvent(new CustomEvent('vf:lead-submitted', { bubbles: true, detail: { formKey: form.dataset.vfFormKey } }));
                        return;
                    }

                    if (response.status === 422 && payload.errors) {
                        const unplaced = Object.entries(payload.errors)
                            .filter(([name, message]) => !showFieldError(form, name, message))
                            .map(([, message]) => message);
                        failure.textContent = unplaced.length > 0 ? unplaced.join(' ') : 'Проверьте поля формы.';
                        failure.hidden = false;
                        const firstInvalid = form.querySelector('[aria-invalid="true"]');
                        if (firstInvalid) {
                            firstInvalid.focus();
                        }
                        return;
                    }

                    failure.textContent = payload.error || fallback;
                    failure.hidden = false;
                } catch (error) {
                    failure.textContent = fallback;
                    failure.hidden = false;
                } finally {
                    submit.disabled = false;
                    submit.textContent = submitLabel;
                }
            });
        });
    };

    const initialize = () => {
        document.querySelectorAll('a[href^="tel:"]').forEach((link) => {
            link.addEventListener('click', () => {
                if (window.VF_CONSENT?.accepted()) {
                    trackGoal('phone_click');
                }
            });
        });
        initializeMenu();
        initializeDisclosures();
        initializeStickyHeader();
        initializeCookieNotice();
        initializeAttribution();
        initializeLeadForms();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
})();
