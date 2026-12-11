(() => {
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const revealEls = document.querySelectorAll('[data-reveal]');

    if (!prefersReduced && revealEls.length && 'IntersectionObserver' in window) {
        document.documentElement.classList.add('has-motion');
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { rootMargin: '0px 0px -36px 0px', threshold: 0.06 });

        revealEls.forEach((el) => {
            const rect = el.getBoundingClientRect();
            if (rect.top < window.innerHeight * 0.96) {
                el.classList.add('is-visible');
            } else {
                observer.observe(el);
            }
        });
    } else {
        revealEls.forEach((el) => el.classList.add('is-visible'));
    }

    const siteHeader = document.querySelector('.site-header');
    if (siteHeader) {
        const onScroll = () => siteHeader.classList.toggle('is-scrolled', window.scrollY > 18);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
    }

    const navToggle = document.querySelector('[data-nav-toggle]');
    const navMenu = document.querySelector('[data-nav-menu]');
    const navLabel = document.querySelector('[data-nav-label]');
    if (navToggle && navMenu) {
        const setMenuOpen = (open) => {
            navToggle.setAttribute('aria-expanded', String(open));
            navMenu.classList.toggle('is-open', open);
            if (navLabel) {
                navLabel.textContent = open ? 'Close' : 'Menu';
            }
        };

        navToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = navToggle.getAttribute('aria-expanded') === 'true';
            setMenuOpen(!isOpen);
        });

        document.addEventListener('click', (e) => {
            if (navMenu.classList.contains('is-open') && !navMenu.contains(e.target) && !navToggle.contains(e.target)) {
                setMenuOpen(false);
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && navMenu.classList.contains('is-open')) {
                setMenuOpen(false);
                navToggle.focus();
            }
        });
    }

    // Membership eligibility self-check
    const eligibilityChecks = document.querySelectorAll('[data-eligibility-check]');
    const eligibilityStatus = document.querySelector('[data-eligibility-status]');
    if (eligibilityChecks.length && eligibilityStatus) {
        const updateEligibility = () => {
            const checked = Array.from(eligibilityChecks).filter((el) => el.checked).length;
            const total = eligibilityChecks.length;
            if (checked === total) {
                eligibilityStatus.className = 'check-result is-ready';
                eligibilityStatus.textContent = 'All 4 constitutional criteria met — your firm appears eligible to apply for TTIG membership.';
            } else if (checked > 0) {
                eligibilityStatus.className = 'check-result is-partial';
                eligibilityStatus.textContent = `${checked} of ${total} eligibility criteria confirmed. All 4 criteria are mandatory for approval.`;
            } else {
                eligibilityStatus.className = 'check-result';
                eligibilityStatus.textContent = 'Tick each requirement above to verify your firm’s eligibility before downloading the form.';
            }
        };
        eligibilityChecks.forEach((el) => el.addEventListener('change', updateEligibility));
    }

    // Document readiness progress
    const docChecks = document.querySelectorAll('[data-doc-check]');
    const docProgress = document.querySelector('[data-doc-progress]');
    if (docChecks.length && docProgress) {
        const updateDocs = () => {
            const checked = Array.from(docChecks).filter((el) => el.checked).length;
            const total = docChecks.length;
            docProgress.textContent = checked === total
                ? `All ${total} document packs ready for submission.`
                : `${checked} of ${total} document items checked`;
        };
        docChecks.forEach((el) => el.addEventListener('change', updateDocs));
    }

    // Shared instant filter for Directory & Updates grids
    const initFilterableGrid = ({
        rootSelector,
        searchSelector,
        pillSelector,
        pillAttr,
        alphaPillSelector,
        alphaAttr,
        cardAlphaAttr,
        cardSelector,
        cardFilterAttr,
        countSelector,
        emptySelector,
        resetSelector,
        nounSingular,
        nounPlural,
    }) => {
        const root = document.querySelector(rootSelector);
        if (!root) {
            return;
        }
        const searchInput = searchSelector ? root.querySelector(searchSelector) : null;
        const pills = Array.from(root.querySelectorAll(pillSelector));
        const alphaPills = alphaPillSelector ? Array.from(root.querySelectorAll(alphaPillSelector)) : [];
        const cards = Array.from(root.querySelectorAll(cardSelector));
        const countEl = countSelector ? root.querySelector(countSelector) : null;
        const emptyEl = emptySelector ? root.querySelector(emptySelector) : null;
        const resetLink = resetSelector ? root.querySelector(resetSelector) : null;

        if (!cards.length) {
            return;
        }

        const activePill = pills.find((link) => link.classList.contains('is-active'));
        let activeValue = activePill ? (activePill.getAttribute(pillAttr) || 'All') : 'All';
        const activeAlphaPill = alphaPills.find((link) => link.classList.contains('is-active'));
        let activeAlpha = activeAlphaPill ? (activeAlphaPill.getAttribute(alphaAttr) || 'All') : 'All';

        const applyFilter = () => {
            const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
            let visible = 0;

            cards.forEach((card) => {
                const cardVal = card.getAttribute(cardFilterAttr) || '';
                const cardAlpha = cardAlphaAttr ? (card.getAttribute(cardAlphaAttr) || '') : '';
                const haystack = (card.getAttribute('data-search') || '').toLowerCase();
                const catOk = activeValue === 'All' || cardVal === activeValue;
                const alphaOk = !cardAlphaAttr || activeAlpha === 'All' || cardAlpha === activeAlpha;
                const queryOk = !query || haystack.includes(query);
                const show = catOk && alphaOk && queryOk;
                card.hidden = !show;
                if (show) {
                    visible++;
                }
            });

            if (countEl) {
                const total = cards.length;
                countEl.textContent = `Showing ${visible} of ${total} ${total === 1 ? nounSingular : nounPlural}`;
            }
            if (emptyEl) {
                emptyEl.hidden = visible > 0;
            }
            root.dispatchEvent(new CustomEvent('ttig:filtered'));
        };

        if (searchInput) {
            searchInput.addEventListener('input', applyFilter);
        }

        pills.forEach((link) => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                activeValue = link.getAttribute(pillAttr) || 'All';
                pills.forEach((item) => item.classList.toggle('is-active', item === link));
                applyFilter();
            });
        });

        alphaPills.forEach((link) => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                activeAlpha = link.getAttribute(alphaAttr) || 'All';
                alphaPills.forEach((item) => item.classList.toggle('is-active', item === link));
                applyFilter();
            });
        });

        if (resetLink) {
            resetLink.addEventListener('click', (e) => {
                e.preventDefault();
                activeValue = 'All';
                activeAlpha = 'All';
                if (searchInput) {
                    searchInput.value = '';
                }
                pills.forEach((item) => item.classList.toggle('is-active', item.getAttribute(pillAttr) === 'All'));
                alphaPills.forEach((item) => item.classList.toggle('is-active', item.getAttribute(alphaAttr) === 'All'));
                applyFilter();
            });
        }
    };

    initFilterableGrid({
        rootSelector: '[data-directory-root]',
        searchSelector: '[data-directory-search]',
        pillSelector: '[data-directory-cat]',
        pillAttr: 'data-directory-cat',
        alphaPillSelector: 'a[data-directory-alpha]',
        alphaAttr: 'data-directory-alpha',
        cardAlphaAttr: 'data-alpha',
        cardSelector: '[data-directory-card]',
        cardFilterAttr: 'data-category',
        countSelector: '[data-directory-count]',
        emptySelector: '[data-directory-empty]',
        resetSelector: '[data-directory-reset]',
        nounSingular: 'member',
        nounPlural: 'members',
    });

    initFilterableGrid({
        rootSelector: '[data-updates-root]',
        searchSelector: '[data-updates-search]',
        pillSelector: '[data-update-type]',
        pillAttr: 'data-update-type',
        cardSelector: '[data-update-card]',
        cardFilterAttr: 'data-type',
        countSelector: '[data-updates-count]',
        emptySelector: '[data-updates-empty]',
        resetSelector: '[data-updates-reset]',
        nounSingular: 'update',
        nounPlural: 'updates',
    });

    // Home News Marquee Pause/Resume
    const marquee = document.querySelector('[data-marquee]');
    const marqueeToggle = document.querySelector('[data-marquee-toggle]');
    if (marquee && marqueeToggle) {
        marqueeToggle.addEventListener('click', () => {
            const paused = marquee.classList.toggle('is-paused');
            marqueeToggle.setAttribute('aria-pressed', String(paused));
            marqueeToggle.textContent = paused ? 'Play' : 'Pause';
            marqueeToggle.setAttribute('aria-label', paused ? 'Play news ticker' : 'Pause news ticker');
        });
    }

    // Home Updates Slider / Carousel
    const updatesRoot = document.querySelector('[data-updates-root]');
    const slider = document.querySelector('[data-updates-slider]');
    const track = document.querySelector('[data-slider-track]');
    const prevBtn = document.querySelector('[data-slider-prev]');
    const nextBtn = document.querySelector('[data-slider-next]');
    const dotsWrap = document.querySelector('[data-slider-dots]');
    if (updatesRoot && slider && track) {
        let currentIndex = 0;
        let autoTimer = null;

        const visibleSlides = () => Array.from(track.querySelectorAll('[data-update-card]')).filter((el) => !el.hidden);

        const stepScroll = (idx) => {
            const slides = visibleSlides();
            if (!slides.length) {
                return;
            }
            currentIndex = (idx + slides.length) % slides.length;
            const target = slides[currentIndex];
            const left = target.offsetLeft - track.offsetLeft;
            slider.scrollTo({ left, behavior: prefersReduced ? 'auto' : 'smooth' });
            updateDots();
        };

        const updateDots = () => {
            if (!dotsWrap) {
                return;
            }
            const dots = Array.from(dotsWrap.querySelectorAll('button'));
            dots.forEach((btn, i) => btn.classList.toggle('is-active', i === currentIndex));
        };

        const rebuildDots = () => {
            const slides = visibleSlides();
            currentIndex = 0;
            slider.scrollTo({ left: 0, behavior: 'auto' });
            if (prevBtn) prevBtn.disabled = slides.length <= 1;
            if (nextBtn) nextBtn.disabled = slides.length <= 1;
            if (!dotsWrap) {
                return;
            }
            dotsWrap.innerHTML = '';
            if (slides.length <= 1) {
                return;
            }
            slides.forEach((_, idx) => {
                const dot = document.createElement('button');
                dot.type = 'button';
                dot.className = idx === 0 ? 'is-active' : '';
                dot.setAttribute('aria-label', `Go to post ${idx + 1}`);
                dot.addEventListener('click', () => stepScroll(idx));
                dotsWrap.appendChild(dot);
            });
        };

        const startAuto = () => {
            if (prefersReduced || autoTimer) {
                return;
            }
            autoTimer = window.setInterval(() => {
                if (visibleSlides().length > 1) {
                    stepScroll(currentIndex + 1);
                }
            }, 5500);
        };

        const stopAuto = () => {
            if (autoTimer) {
                window.clearInterval(autoTimer);
                autoTimer = null;
            }
        };

        if (prevBtn) {
            prevBtn.addEventListener('click', () => stepScroll(currentIndex - 1));
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', () => stepScroll(currentIndex + 1));
        }
        slider.addEventListener('mouseenter', stopAuto);
        slider.addEventListener('mouseleave', startAuto);
        slider.addEventListener('focusin', stopAuto);
        slider.addEventListener('focusout', startAuto);

        let scrollTick = null;
        slider.addEventListener('scroll', () => {
            window.clearTimeout(scrollTick);
            scrollTick = window.setTimeout(() => {
                const slides = visibleSlides();
                if (!slides.length) return;
                let closest = 0;
                let minDist = Infinity;
                slides.forEach((s, i) => {
                    const dist = Math.abs((s.offsetLeft - track.offsetLeft) - slider.scrollLeft);
                    if (dist < minDist) {
                        minDist = dist;
                        closest = i;
                    }
                });
                currentIndex = closest;
                updateDots();
            }, 80);
        }, { passive: true });

        updatesRoot.addEventListener('ttig:filtered', rebuildDots);
        rebuildDots();
        startAuto();
    }

    // Post Photo Gallery Lightbox
    const lightbox = document.querySelector('[data-lightbox]');
    const lightboxImg = document.querySelector('[data-lightbox-img]');
    const lightboxClose = document.querySelector('[data-lightbox-close]');
    if (lightbox && lightboxImg && typeof lightbox.showModal === 'function') {
        document.querySelectorAll('[data-lightbox-src]').forEach((link) => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                lightboxImg.src = link.getAttribute('data-lightbox-src') || '';
                lightboxImg.alt = link.getAttribute('data-lightbox-alt') || '';
                lightbox.showModal();
            });
        });
        if (lightboxClose) {
            lightboxClose.addEventListener('click', () => lightbox.close());
        }
        lightbox.addEventListener('click', (e) => {
            if (e.target === lightbox) {
                lightbox.close();
            }
        });
    }

    // Interactive Guild Event Calendar Widget
    const MONTHS = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ];
    const pad2 = (n) => String(n).padStart(2, '0');

    document.querySelectorAll('[data-event-calendar]').forEach((calRoot) => {
        const dataEl = calRoot.querySelector('[data-ecal-data]');
        const daysEl = calRoot.querySelector('[data-ecal-days]');
        const monthTitleEl = calRoot.querySelector('[data-ecal-month-title]');
        const agendaEl = calRoot.querySelector('[data-ecal-agenda]');
        const agendaTitleEl = calRoot.querySelector('[data-ecal-agenda-title]');
        const agendaSubEl = calRoot.querySelector('[data-ecal-agenda-sub]');
        const showAllBtn = calRoot.querySelector('[data-ecal-show-all]');
        const prevMonthBtn = calRoot.querySelector('[data-ecal-prev]');
        const nextMonthBtn = calRoot.querySelector('[data-ecal-next]');
        const todayBtn = calRoot.querySelector('[data-ecal-today]');
        if (!dataEl || !daysEl || !monthTitleEl || !agendaEl) {
            return;
        }

        let events = [];
        try {
            events = JSON.parse(dataEl.textContent || '[]');
            if (!Array.isArray(events)) events = [];
        } catch {
            events = [];
        }

        const todayStr = calRoot.getAttribute('data-today') || '';
        const initYear = Number(calRoot.getAttribute('data-init-year')) || new Date().getFullYear();
        const initMonth = (Number(calRoot.getAttribute('data-init-month')) || (new Date().getMonth() + 1)) - 1;
        let viewYear = initYear;
        let viewMonth = initMonth;
        let selectedDate = null;
        let filterByMonth = false;

        const byDate = new Map();
        events.forEach((ev) => {
            if (!ev || !ev.event_date) return;
            if (!byDate.has(ev.event_date)) {
                byDate.set(ev.event_date, []);
            }
            byDate.get(ev.event_date).push(ev);
        });

        const buildAgendaItem = (ev) => {
            const art = document.createElement('article');
            art.className = 'ecal-item';

            const badge = document.createElement('div');
            badge.className = 'ecal-date-badge';
            const dayStrong = document.createElement('strong');
            dayStrong.textContent = pad2(Number(ev.day) || 1);
            const monthSpan = document.createElement('span');
            monthSpan.textContent = ev.month_short || '';
            badge.append(dayStrong, monthSpan);

            const body = document.createElement('div');
            body.className = 'ecal-item-body';

            const meta = document.createElement('div');
            meta.className = 'ecal-item-meta';
            const typeSlug = String(ev.type || 'Event').toLowerCase().replace(/[^a-z0-9-]/g, '');
            const pill = document.createElement('span');
            pill.className = `update-type-pill update-type-${typeSlug}`;
            pill.textContent = ev.type || 'Event';
            const dateSmall = document.createElement('small');
            dateSmall.textContent = ev.full_date || ev.date_label || ev.event_date || '';
            meta.append(pill, dateSmall);

            const h4 = document.createElement('h4');
            const titleLink = document.createElement('a');
            titleLink.href = ev.url || '#';
            titleLink.textContent = ev.title || '';
            h4.appendChild(titleLink);
            body.append(meta, h4);

            if (ev.venue) {
                const venueP = document.createElement('p');
                venueP.className = 'ecal-venue';
                venueP.textContent = ev.venue;
                body.appendChild(venueP);
            }
            if (ev.summary) {
                const sumP = document.createElement('p');
                sumP.className = 'ecal-summary';
                sumP.textContent = ev.summary;
                body.appendChild(sumP);
            }

            const readLink = document.createElement('a');
            readLink.className = 'text-link ecal-link';
            readLink.href = ev.url || '#';
            readLink.textContent = 'Event Details →';
            body.appendChild(readLink);

            art.append(badge, body);
            return art;
        };

        const renderAgenda = () => {
            const monthPrefix = `${viewYear}-${pad2(viewMonth + 1)}-`;
            let list = events;
            if (selectedDate) {
                list = byDate.get(selectedDate) || [];
                const parsed = new Date(`${selectedDate}T00:00:00`);
                const pretty = Number.isNaN(parsed.getTime())
                    ? selectedDate
                    : parsed.toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
                if (agendaTitleEl) agendaTitleEl.textContent = `Events on ${pretty}`;
                if (agendaSubEl) {
                    agendaSubEl.textContent = list.length
                        ? `${list.length} scheduled guild event${list.length === 1 ? '' : 's'} on this date.`
                        : 'No guild events scheduled on this date.';
                }
                if (showAllBtn) showAllBtn.hidden = false;
            } else if (filterByMonth) {
                list = events.filter((ev) => String(ev.event_date || '').startsWith(monthPrefix));
                if (agendaTitleEl) agendaTitleEl.textContent = `Events in ${MONTHS[viewMonth]} ${viewYear}`;
                if (agendaSubEl) {
                    agendaSubEl.textContent = list.length
                        ? `${list.length} event${list.length === 1 ? '' : 's'} in ${MONTHS[viewMonth]} ${viewYear}.`
                        : `No events scheduled for ${MONTHS[viewMonth]} ${viewYear}.`;
                }
                if (showAllBtn) showAllBtn.hidden = false;
            } else {
                if (agendaTitleEl) agendaTitleEl.textContent = 'Upcoming & Scheduled Events';
                if (agendaSubEl) agendaSubEl.textContent = 'Click any highlighted date on the calendar to filter events.';
                if (showAllBtn) showAllBtn.hidden = true;
            }

            agendaEl.innerHTML = '';
            if (!list.length) {
                const empty = document.createElement('div');
                empty.className = 'ecal-empty';
                const strong = document.createElement('strong');
                strong.textContent = selectedDate || filterByMonth ? 'No events on this selection' : 'No events scheduled yet';
                const p = document.createElement('p');
                p.textContent = selectedDate || filterByMonth
                    ? 'Select another highlighted date on the calendar or click "Show All Events" to view the full schedule.'
                    : 'Guild General Body meetings, stakeholder workshops, and trade forums added in the Admin Panel with a calendar date will appear here.';
                empty.append(strong, p);
                agendaEl.appendChild(empty);
                return;
            }
            list.forEach((ev) => agendaEl.appendChild(buildAgendaItem(ev)));
        };

        const renderGrid = () => {
            const label = `${MONTHS[viewMonth]} ${viewYear}`;
            monthTitleEl.textContent = label;
            daysEl.setAttribute('aria-label', label);
            daysEl.innerHTML = '';

            const firstWeekday = new Date(viewYear, viewMonth, 1).getDay();
            const daysCount = new Date(viewYear, viewMonth + 1, 0).getDate();
            const monthPrefix = `${viewYear}-${pad2(viewMonth + 1)}-`;

            for (let i = 0; i < firstWeekday; i++) {
                const pad = document.createElement('span');
                pad.className = 'ecal-day is-empty';
                pad.setAttribute('aria-hidden', 'true');
                daysEl.appendChild(pad);
            }

            for (let d = 1; d <= daysCount; d++) {
                const dateKey = `${monthPrefix}${pad2(d)}`;
                const dayEvents = byDate.get(dateKey) || [];
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'ecal-day';
                if (dayEvents.length) btn.classList.add('has-event');
                if (dateKey === todayStr) btn.classList.add('is-today');
                if (dateKey === selectedDate) btn.classList.add('is-selected');
                btn.setAttribute('data-ecal-date', dateKey);
                btn.title = dayEvents.length ? dayEvents.map((e) => e.title).join(' · ') : `${d} ${MONTHS[viewMonth]} ${viewYear}`;
                btn.setAttribute('aria-label', `${d} ${MONTHS[viewMonth]} ${viewYear}${dayEvents.length ? ` — ${dayEvents.length} event(s)` : ''}`);

                const numSpan = document.createElement('span');
                numSpan.textContent = String(d);
                btn.appendChild(numSpan);

                if (dayEvents.length) {
                    const dot = document.createElement('i');
                    dot.className = 'ecal-dot';
                    dot.setAttribute('aria-hidden', 'true');
                    btn.appendChild(dot);
                }

                btn.addEventListener('click', () => {
                    selectedDate = selectedDate === dateKey ? null : dateKey;
                    filterByMonth = false;
                    renderGrid();
                    renderAgenda();
                });

                daysEl.appendChild(btn);
            }
        };

        if (prevMonthBtn) {
            prevMonthBtn.addEventListener('click', () => {
                viewMonth -= 1;
                if (viewMonth < 0) {
                    viewMonth = 11;
                    viewYear -= 1;
                }
                selectedDate = null;
                filterByMonth = true;
                renderGrid();
                renderAgenda();
            });
        }

        if (nextMonthBtn) {
            nextMonthBtn.addEventListener('click', () => {
                viewMonth += 1;
                if (viewMonth > 11) {
                    viewMonth = 0;
                    viewYear += 1;
                }
                selectedDate = null;
                filterByMonth = true;
                renderGrid();
                renderAgenda();
            });
        }

        if (todayBtn) {
            todayBtn.addEventListener('click', () => {
                viewYear = initYear;
                viewMonth = initMonth;
                selectedDate = null;
                filterByMonth = false;
                renderGrid();
                renderAgenda();
            });
        }

        if (showAllBtn) {
            showAllBtn.addEventListener('click', () => {
                selectedDate = null;
                filterByMonth = false;
                renderGrid();
                renderAgenda();
            });
        }

        renderGrid();
        renderAgenda();
    });

    // Contact / Enquiry composer (opens pre-filled email or copies enquiry)
    const enquiryForm = document.querySelector('[data-enquiry-form]');
    if (enquiryForm) {
        const feedback = enquiryForm.querySelector('[data-form-feedback]');
        const copyBtn = enquiryForm.querySelector('[data-copy-enquiry]');

        const buildMailPayload = () => {
            const data = new FormData(enquiryForm);
            const name = (data.get('name') || '').toString().trim();
            const company = (data.get('company') || '').toString().trim();
            const phone = (data.get('phone') || '').toString().trim();
            const topic = (data.get('topic') || 'General Enquiry').toString().trim();
            const message = (data.get('message') || '').toString().trim();
            const recipient = topic === 'Membership Application'
                ? 'contact@ttigkashmir.com'
                : 'ttigkashmir@gmail.com';
            const subject = `[TTIG Website] ${topic}${company ? ' — ' + company : ''}`;
            const body = [
                `Dear TTIG Secretariat,`,
                ``,
                `Name: ${name}`,
                `Firm / Company: ${company || 'N/A'}`,
                `Phone: ${phone || 'N/A'}`,
                `Topic: ${topic}`,
                ``,
                message,
            ].join('\n');
            return { name, message, recipient, subject, body };
        };

        enquiryForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const payload = buildMailPayload();
            if (!payload.name || !payload.message) {
                if (feedback) {
                    feedback.className = 'form-feedback is-error';
                    feedback.textContent = 'Please enter your name and message before opening your email client.';
                }
                return;
            }
            const mailtoUrl = `mailto:${payload.recipient}?subject=${encodeURIComponent(payload.subject)}&body=${encodeURIComponent(payload.body)}`;
            window.location.href = mailtoUrl;
            if (feedback) {
                feedback.className = 'form-feedback is-ok';
                feedback.textContent = `Opening your email client addressed to ${payload.recipient}. If it does not open automatically, use "Copy message".`;
            }
        });

        if (copyBtn) {
            copyBtn.addEventListener('click', async () => {
                const payload = buildMailPayload();
                if (!payload.name || !payload.message) {
                    if (feedback) {
                        feedback.className = 'form-feedback is-error';
                        feedback.textContent = 'Please enter your name and message first.';
                    }
                    return;
                }
                try {
                    await navigator.clipboard.writeText(`To: ${payload.recipient}\nSubject: ${payload.subject}\n\n${payload.body}`);
                    if (feedback) {
                        feedback.className = 'form-feedback is-ok';
                        feedback.textContent = `Copied formatted enquiry for ${payload.recipient} to clipboard.`;
                    }
                } catch {
                    if (feedback) {
                        feedback.className = 'form-feedback is-error';
                        feedback.textContent = 'Clipboard unavailable — please use the email button or email ttigkashmir@gmail.com directly.';
                    }
                }
            });
        }
    }
})();
