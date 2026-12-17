/* NSX Driver reader: shows a PDF as a magazine with page turns.
   Wide screens get two-page spreads (cover alone on the right, like print);
   narrow screens get one page at a time. Uses PDF.js (assets/vendor/pdfjs). */

const root = document.querySelector('[data-reader]');
if (root) start(root);

async function start(root) {
    const $ = (s) => root.querySelector(s);
    const stage = $('[data-stage]');
    const viewport = $('[data-viewport]');
    const book = $('[data-book]');
    const left = $('[data-side="left"]');
    const right = $('[data-side="right"]');
    const leaf = $('[data-leaf]');
    const front = leaf.querySelector('.leaf-front');
    const back = leaf.querySelector('.leaf-back');
    const status = $('[data-status]');
    const statusText = $('[data-status-text]');
    const bar = $('[data-bar]');
    const count = $('[data-count]');
    const scrub = $('[data-scrub]');
    const prevBtn = $('[data-prev]');
    const nextBtn = $('[data-next]');
    const zoomBtn = $('[data-zoom]');
    const fsBtn = $('[data-fullscreen]');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    let pdf, total = 0, aspect = 612 / 792;
    let spreadMode = false, zoomed = false;
    let cur = 1;            // a page in the current view
    let pageW = 0, pageH = 0;
    let busy = false, queued = null;
    const cache = new Map(); // page -> Promise<canvas> at the current size

    const fail = (msg) => {
        status.hidden = false;
        status.classList.add('is-error');
        statusText.textContent = msg;
    };

    let lib;
    try {
        lib = await import(root.dataset.lib);
        lib.GlobalWorkerOptions.workerSrc = root.dataset.worker;
        const task = lib.getDocument({ url: root.dataset.pdf, isEvalSupported: false });
        task.onProgress = ({ loaded, total: t }) => {
            if (t) statusText.textContent = `Loading the issue… ${Math.min(99, Math.round(loaded / t * 100))}%`;
        };
        pdf = await task.promise;
    } catch (err) {
        console.error(err);
        fail('This issue could not be loaded. Refresh the page to try again.');
        return;
    }

    total = pdf.numPages;
    const first = await pdf.getPage(1);
    const vp1 = first.getViewport({ scale: 1 });
    aspect = vp1.width / vp1.height;
    scrub.max = String(total);
    const fromHash = parseInt((location.hash.match(/p=(\d+)/) || [])[1], 10);
    if (fromHash >= 1 && fromHash <= total) cur = fromHash;

    /* ---------- views ---------- */

    // The pages shown together with page p: [leftPage|null, rightPage|null].
    function viewOf(p) {
        if (!spreadMode) return [p, null];
        if (p === 1) return [null, 1];
        const l = p % 2 === 0 ? p : p - 1;
        return [l, l + 1 <= total ? l + 1 : null];
    }
    const viewPages = (v) => v.filter(Boolean);
    const nextView = (v) => {
        const last = Math.max(...viewPages(v));
        return last < total ? viewOf(last + 1) : null;
    };
    const prevView = (v) => {
        const firstP = Math.min(...viewPages(v));
        return firstP > 1 ? viewOf(firstP - 1) : null;
    };

    /* ---------- sizing ---------- */

    function layout() {
        const fs = document.fullscreenElement === root;
        const availW = viewport.clientWidth;
        const top = viewport.getBoundingClientRect().top + (fs ? 0 : window.scrollY);
        const availH = fs
            ? window.innerHeight - bar.offsetHeight - 24
            : Math.max(320, window.innerHeight - (bar.offsetHeight || 64) - 32 - Math.min(top, 220));
        spreadMode = availW >= 720 && availW / availH > aspect * 1.25;
        const pagesAcross = spreadMode ? 2 : 1;
        let h = Math.min(availH, availW / pagesAcross / aspect);
        if (zoomed) h *= spreadMode ? 1.7 : 1.8;
        pageH = Math.floor(h);
        pageW = Math.floor(h * aspect);
        book.style.setProperty('--page-w', pageW + 'px');
        book.style.setProperty('--page-h', pageH + 'px');
        book.classList.toggle('is-spread', spreadMode);
        viewport.classList.toggle('is-zoomed', zoomed);
        cache.clear();
    }

    /* ---------- rendering ---------- */

    function render(p) {
        if (!cache.has(p)) {
            cache.set(p, (async () => {
                const page = await pdf.getPage(p);
                const base = page.getViewport({ scale: 1 });
                const dpr = Math.min(window.devicePixelRatio || 1, 2.5);
                const scale = (pageW * dpr) / base.width;
                const vp = page.getViewport({ scale });
                const c = document.createElement('canvas');
                c.width = Math.floor(vp.width);
                c.height = Math.floor(vp.height);
                await page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
                return c;
            })());
        }
        return cache.get(p);
    }

    async function paint(holder, p) {
        const canvas = holder.querySelector('canvas');
        holder.classList.toggle('is-empty', !p);
        if (!p) {
            canvas.width = canvas.height = 0;
            canvas.removeAttribute('aria-label');
            return;
        }
        const src = await render(p);
        canvas.width = src.width;
        canvas.height = src.height;
        canvas.getContext('2d').drawImage(src, 0, 0);
        canvas.setAttribute('aria-label', `Page ${p} of ${total}`);
    }

    function prefetch(v) {
        const n = nextView(v), b = prevView(v);
        [n, b].forEach((x) => x && viewPages(x).forEach(render));
    }

    function describe(v) {
        const ps = viewPages(v);
        if (ps.length === 1) return ps[0] === 1 ? `Cover, page 1 of ${total}` : `Page ${ps[0]} of ${total}`;
        return `Pages ${ps[0]}–${ps[1]} of ${total}`;
    }

    function updateUi(v) {
        count.value = describe(v);
        count.textContent = count.value;
        scrub.value = String(Math.min(...viewPages(v)));
        prevBtn.disabled = !prevView(v);
        nextBtn.disabled = !nextView(v);
        history.replaceState(null, '', '#p=' + Math.min(...viewPages(v)));
    }

    async function show(v) {
        await Promise.all(spreadMode ? [paint(left, v[0]), paint(right, v[1])] : [paint(left, v[0])]);
        right.hidden = !spreadMode;
        updateUi(v);
        prefetch(v);
    }

    /* ---------- page turns ---------- */

    function placeLeaf(side, width) {
        leaf.className = 'reader-leaf leaf-' + side;
        leaf.style.width = width + 'px';
        leaf.style.left = side === 'right' ? (spreadMode ? pageW : 0) + 'px' : '0px';
        leaf.hidden = false;
    }

    async function turn(dir) {
        if (busy) { queued = dir; return; }
        const v = viewOf(cur);
        const target = dir > 0 ? nextView(v) : prevView(v);
        if (!target) return;
        busy = true;
        const animate = !zoomed && !reduceMotion.matches && typeof leaf.animate === 'function';
        cur = Math.min(...viewPages(target));

        if (!animate) {
            await show(target);
        } else if (spreadMode) {
            // The sheet turns around the spine; what it reveals is painted first.
            if (dir > 0) {
                await Promise.all([paint(front, v[1]), paint(back, target[0])]);
                placeLeaf('right', pageW);
                await paint(right, target[1]);
                await leaf.animate(
                    [{ transform: 'rotateY(0deg)' }, { transform: 'rotateY(-180deg)' }],
                    { duration: 650, easing: 'cubic-bezier(.45,.05,.3,1)' }
                ).finished;
                await paint(left, target[0]);
            } else {
                await Promise.all([paint(front, v[0]), paint(back, target[1])]);
                placeLeaf('left', pageW);
                await paint(left, target[0]);
                await leaf.animate(
                    [{ transform: 'rotateY(0deg)' }, { transform: 'rotateY(180deg)' }],
                    { duration: 650, easing: 'cubic-bezier(.45,.05,.3,1)' }
                ).finished;
                await paint(right, target[1]);
            }
            leaf.hidden = true;
            updateUi(target);
            prefetch(target);
        } else {
            // One page: the current page lifts away to the left (or the
            // previous one swings back in over it).
            if (dir > 0) {
                await paint(front, v[0]);
                placeLeaf('right', pageW);
                await paint(left, target[0]);
                await leaf.animate(
                    [{ transform: 'rotateY(0deg)', opacity: 1 }, { transform: 'rotateY(-100deg)', opacity: 0 }],
                    { duration: 500, easing: 'cubic-bezier(.5,0,.6,1)' }
                ).finished;
            } else {
                await paint(front, target[0]);
                placeLeaf('right', pageW);
                await leaf.animate(
                    [{ transform: 'rotateY(-100deg)', opacity: 0 }, { transform: 'rotateY(0deg)', opacity: 1 }],
                    { duration: 500, easing: 'cubic-bezier(.4,0,.5,1)' }
                ).finished;
                await paint(left, target[0]);
            }
            leaf.hidden = true;
            updateUi(target);
            prefetch(target);
        }

        busy = false;
        if (queued !== null) {
            const q = queued;
            queued = null;
            turn(q);
        }
    }

    async function goTo(p) {
        cur = Math.max(1, Math.min(total, p));
        if (!busy) await show(viewOf(cur));
    }

    async function relayout() {
        layout();
        await show(viewOf(cur));
    }

    /* ---------- controls ---------- */

    prevBtn.addEventListener('click', () => turn(-1));
    nextBtn.addEventListener('click', () => turn(1));
    scrub.addEventListener('input', () => goTo(parseInt(scrub.value, 10)));

    // Arrow keys turn pages anywhere on the page except in form fields
    // (the page slider handles its own arrows).
    document.addEventListener('keydown', (e) => {
        const t = e.target;
        if (e.altKey || e.ctrlKey || e.metaKey || t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
        if (t.closest && t.closest('.site-header')) return;
        const keys = { ArrowRight: () => turn(1), ArrowLeft: () => turn(-1), PageDown: () => turn(1), PageUp: () => turn(-1),
                       Home: () => goTo(1), End: () => goTo(total) };
        if (keys[e.key]) { e.preventDefault(); keys[e.key](); }
    });

    // Click the right-hand page to go forward, the left-hand one to go back;
    // swipe on touch screens. Not while zoomed, where dragging scrolls.
    let downX = null, downY = 0;
    viewport.addEventListener('pointerdown', (e) => { downX = e.clientX; downY = e.clientY; });
    viewport.addEventListener('pointerup', (e) => {
        if (downX === null || zoomed) return;
        const dx = e.clientX - downX, dy = e.clientY - downY;
        downX = null;
        if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) {
            turn(dx < 0 ? 1 : -1);
        } else if (Math.abs(dx) < 6 && Math.abs(dy) < 6 && e.pointerType === 'mouse') {
            const r = book.getBoundingClientRect();
            if (e.clientX >= r.left && e.clientX <= r.right) turn(e.clientX > r.left + r.width / 2 ? 1 : -1);
        }
    });

    zoomBtn.addEventListener('click', async () => {
        zoomed = !zoomed;
        zoomBtn.setAttribute('aria-pressed', String(zoomed));
        zoomBtn.textContent = zoomed ? 'Zoom out' : 'Zoom in';
        await relayout();
        if (zoomed) viewport.scrollTo({ left: (viewport.scrollWidth - viewport.clientWidth) / 2, top: 0 });
    });

    if (document.fullscreenEnabled) {
        fsBtn.hidden = false;
        fsBtn.addEventListener('click', () => {
            document.fullscreenElement ? document.exitFullscreen() : root.requestFullscreen();
        });
        document.addEventListener('fullscreenchange', () => {
            fsBtn.textContent = document.fullscreenElement ? 'Exit full screen' : 'Full screen';
            root.classList.toggle('is-fullscreen', document.fullscreenElement === root);
            relayout();
        });
    }

    let resizeTimer;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => { if (!busy) relayout(); }, 150);
    });

    /* ---------- go ---------- */

    bar.hidden = false;
    book.hidden = false;
    layout();
    await show(viewOf(cur));
    status.hidden = true;
    prevBtn.hidden = nextBtn.hidden = false;
}
