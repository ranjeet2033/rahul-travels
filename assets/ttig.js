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
