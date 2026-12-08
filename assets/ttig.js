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
