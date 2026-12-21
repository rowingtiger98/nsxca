// NSXCA — small progressive enhancements. The site works without JS.
(() => {
    const body = document.body;

    // Mobile nav
    const toggle = document.querySelector('[data-nav-toggle]');
    toggle?.addEventListener('click', () => {
        const open = body.classList.toggle('nav-open');
        toggle.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && body.classList.contains('nav-open')) {
            body.classList.remove('nav-open');
            toggle?.setAttribute('aria-expanded', 'false');
        }
    });

    // Nav drop-downs (<details>, so they open without JS too): close on outside click,
    // on Escape, and when another one opens.
    const drops = [...document.querySelectorAll('[data-nav-drop]')];
    drops.forEach((d) => d.addEventListener('toggle', () => {
        if (d.open) drops.forEach((o) => { if (o !== d) o.open = false; });
    }));
    document.addEventListener('click', (e) => {
        drops.forEach((d) => { if (d.open && !d.contains(e.target)) d.open = false; });
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        drops.forEach((d) => {
            if (d.open) { d.open = false; d.querySelector('summary')?.focus(); }
        });
    });

    // Event form: the attendee limit only matters when sign-ups are on.
    document.querySelectorAll('[data-rsvp-toggle]').forEach((box) => {
        const limit = box.form?.querySelector('[data-rsvp-limit]');
        const sync = () => { if (limit) limit.hidden = !box.checked; };
        box.addEventListener('change', sync);
        sync();
    });

    // Event form: choosing a region sets its usual time zone, unless one was picked by hand.
    document.querySelectorAll('[data-region-zones]').forEach((sel) => {
        const zone = sel.form?.querySelector('select[name="zone"]');
        if (!zone) return;
        const map = JSON.parse(sel.dataset.regionZones || '{}');
        let touched = false;
        zone.addEventListener('change', () => { touched = true; });
        sel.addEventListener('change', () => { if (!touched && map[sel.value]) zone.value = map[sel.value]; });
    });

    // Header shadow once scrolled
    const header = document.querySelector('[data-header]');
    const onScroll = () => header?.classList.toggle('is-scrolled', window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    // Countdown
    document.querySelectorAll('[data-countdown]').forEach((el) => {
        const target = new Date(el.dataset.countdown).getTime();
        const d = el.querySelector('[data-d]'), h = el.querySelector('[data-h]'), m = el.querySelector('[data-m]');
        // Tachometer: the needle climbs from 0 (a year out) to the top of the dial (event day).
        const needle = el.querySelector('[data-needle]');
        const [a0, a1, max] = (el.dataset.tach || '').split(',').map(Number);
        const tick = () => {
            const diff = Math.max(0, target - Date.now());
            const days = Math.floor(diff / 864e5);
            if (d) d.textContent = days;
            if (h) h.textContent = Math.floor((diff % 864e5) / 36e5);
            if (m) m.textContent = Math.floor((diff % 36e5) / 6e4);
            if (needle && max) {
                const deg = a0 + (a1 - a0) * Math.min(1, Math.max(0, 1 - days / 365));
                needle.setAttribute('transform', `rotate(${deg.toFixed(2)} 260 260)`);
            }
        };
        tick();
        setInterval(tick, 30000);
    });

    // Event filters (region / type)
    document.querySelectorAll('[data-filter-group]').forEach((group) => {
        const target = document.querySelector(group.dataset.filterGroup);
        if (!target) return;
        const cards = [...target.querySelectorAll('.event-card')];
        const empty = document.querySelector(group.dataset.empty || '#none');
        group.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-filter]');
            if (!btn) return;
            group.querySelectorAll('[data-filter]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
            const val = btn.dataset.filter;
            let shown = 0;
            cards.forEach((c) => {
                const match = val === 'all' || c.dataset.region === val || c.dataset.type === val;
                c.hidden = !match;
                if (match) shown++;
            });
            if (empty) empty.hidden = shown > 0;
        });
    });

    // Membership: US / International toggle
    document.querySelectorAll('[data-plan-toggle]').forEach((group) => {
        const plans = document.querySelectorAll('[data-plan-region]');
        group.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-region]');
            if (!btn) return;
            group.querySelectorAll('[data-region]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
            plans.forEach((p) => { p.hidden = p.dataset.planRegion !== btn.dataset.region; });
        });
    });
    // NSX Driver photo uploader: drag-and-drop + per-file status.
    // Without JS the form still posts normally.
    document.querySelectorAll('[data-uploader]').forEach((form) => {
        const zone = form.querySelector('.dropzone');
        const input = form.querySelector('input[type=file]');
        const chosen = form.querySelector('[data-chosen]');
        const status = form.querySelector('[data-status]');
        const button = form.querySelector('button[type=submit]');
        const grid = document.querySelector('[data-photo-grid]');
        const empty = document.querySelector('[data-photo-empty]');
        const count = document.querySelector('[data-photo-count]');
        const maxBytes = Number(form.dataset.maxBytes) || Infinity;
        const accepted = input.accept.split(',');
        let files = [];

        const row = (name, text, cls) => {
            const li = document.createElement('li');
            li.className = cls || '';
            const a = document.createElement('span'); a.textContent = name;
            const b = document.createElement('span'); b.textContent = text;
            li.append(a, b);
            status.append(li);
            return li;
        };
        const choose = (list) => {
            files = [...list];
            chosen.textContent = files.length ? `${files.length} photo${files.length > 1 ? 's' : ''} ready` : 'No photos chosen';
            status.replaceChildren();
        };

        ['dragenter', 'dragover'].forEach((t) => zone.addEventListener(t, (e) => { e.preventDefault(); zone.classList.add('is-over'); }));
        ['dragleave', 'drop'].forEach((t) => zone.addEventListener(t, (e) => { e.preventDefault(); zone.classList.remove('is-over'); }));
        zone.addEventListener('drop', (e) => choose(e.dataTransfer.files));
        input.addEventListener('change', () => choose(input.files));

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!files.length) { input.click(); return; }
            status.replaceChildren();
            const send = [];
            files.forEach((f) => {
                if (!accepted.includes(f.type)) row(f.name, 'not a JPG, PNG, GIF or WebP', 'err');
                else if (f.size > maxBytes) row(f.name, `over ${Math.round(maxBytes / 1048576)} MB`, 'err');
                else send.push(f);
            });
            button.disabled = true;
            // One request per photo keeps each under the server's post size limit.
            for (const f of send) {
                const li = row(f.name, 'Uploading…');
                const body = new FormData();
                body.append('_csrf', form.querySelector('[name=_csrf]').value);
                body.append('caption', form.querySelector('[name=caption]').value);
                body.append('photos[]', f);
                try {
                    const res = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
                    const data = await res.json().catch(() => ({ error: res.status === 419 ? 'Session expired, reload the page' : 'Upload failed' }));
                    const r = (data.results || [])[0];
                    if (r && r.ok) {
                        li.className = 'ok'; li.lastChild.textContent = 'Sent';
                        const fig = document.createElement('figure');
                        fig.className = 'photo';
                        const img = document.createElement('img'); img.src = r.url; img.alt = f.name;
                        const cap = document.createElement('figcaption');
                        const s = document.createElement('span'); s.textContent = f.name;
                        const d = document.createElement('small'); d.className = 'muted'; d.textContent = 'Just now';
                        cap.append(s, d); fig.append(img, cap);
                        grid.prepend(fig);
                        if (empty) empty.hidden = true;
                        if (count) count.textContent = `(${grid.children.length})`;
                    } else {
                        li.className = 'err'; li.lastChild.textContent = (r && r.error) || data.error || 'Upload failed';
                    }
                } catch {
                    li.className = 'err'; li.lastChild.textContent = 'Network error';
                }
            }
            button.disabled = false;
            files = []; input.value = ''; chosen.textContent = 'No photos chosen';
        });
    });
    // Image uploads (board photos, region banners): preview the chosen file before saving.
    document.querySelectorAll('[data-photo-input]').forEach((input) => {
        const img = input.closest('.photo-edit, .field')?.querySelector('[data-photo-preview]');
        if (!img) return;
        input.addEventListener('change', () => {
            const f = input.files && input.files[0];
            if (!f || !f.type.startsWith('image/')) return;
            img.src = URL.createObjectURL(f);
            img.hidden = false;
            img.parentElement.querySelector('svg')?.remove();
        });
    });
    // Forms that wait on Wild Apricot: a spinner on the submit button while the page works,
    // and no second submit. data-busy is the button text; a ticked [data-busy-label] box overrides it.
    document.querySelectorAll('form[data-busy]').forEach((form) => {
        const button = form.querySelector('button[type=submit]');
        if (!button) return;
        const idle = button.innerHTML;
        form.addEventListener('submit', (e) => {
            if (form.dataset.sending) { e.preventDefault(); return; }
            form.dataset.sending = '1';
            const ticked = form.querySelector('[data-busy-label]:checked');
            button.textContent = ticked ? ticked.dataset.busyLabel : form.dataset.busy;
            button.classList.add('is-busy');
            button.setAttribute('aria-busy', 'true');
            // Disable after the browser has taken the form's data, so the submit still goes through.
            setTimeout(() => { button.disabled = true; }, 0);
        });
        // Coming back with the Back button shows the page as it was left: reset it.
        window.addEventListener('pageshow', () => {
            delete form.dataset.sending;
            button.innerHTML = idle;
            button.disabled = false;
            button.classList.remove('is-busy');
            button.removeAttribute('aria-busy');
        });
    });
})();

// Reports: refreshing from Wild Apricot takes a while; say so.
document.querySelectorAll('[data-refresh-form]').forEach((form) => {
    form.addEventListener('submit', () => {
        const btn = form.querySelector('button');
        if (btn) { btn.disabled = true; btn.textContent = 'Refreshing… about 15 seconds'; }
    });
});

// Forms that need a yes first (e.g. deleting a photo).
document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
        if (!window.confirm(form.dataset.confirm)) e.preventDefault();
    });
});

// Photo viewer: links marked data-lightbox open the full photo over the page.
(() => {
    const links = [...document.querySelectorAll('a[data-lightbox]')];
    if (!links.length || typeof HTMLDialogElement !== 'function') return;
    const dlg = document.createElement('dialog');
    dlg.className = 'lightbox';
    dlg.setAttribute('aria-label', 'Photo');
    dlg.innerHTML = '<figure><img alt=""><figcaption></figcaption></figure>'
        + '<button type="button" class="lightbox-close" aria-label="Close">×</button>'
        + '<button type="button" class="lightbox-prev" aria-label="Previous photo">‹</button>'
        + '<button type="button" class="lightbox-next" aria-label="Next photo">›</button>';
    document.body.append(dlg);
    const img = dlg.querySelector('img');
    const cap = dlg.querySelector('figcaption');
    let at = 0;
    const show = (i) => {
        at = (i + links.length) % links.length;
        const a = links[at];
        img.src = a.href;
        img.alt = a.querySelector('img')?.alt || '';
        cap.textContent = a.dataset.caption || '';
        cap.hidden = !a.dataset.caption;
    };
    links.forEach((a, i) => a.addEventListener('click', (e) => {
        if (e.metaKey || e.ctrlKey || e.shiftKey) return;   // let "open in new tab" work
        e.preventDefault();
        show(i);
        dlg.showModal();
    }));
    dlg.querySelector('.lightbox-close').addEventListener('click', () => dlg.close());
    dlg.querySelector('.lightbox-prev').addEventListener('click', () => show(at - 1));
    dlg.querySelector('.lightbox-next').addEventListener('click', () => show(at + 1));
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') show(at - 1);
        if (e.key === 'ArrowRight') show(at + 1);
    });
    dlg.addEventListener('close', () => { img.removeAttribute('src'); });
    if (links.length < 2) dlg.querySelectorAll('.lightbox-prev, .lightbox-next').forEach((b) => { b.hidden = true; });
})();
