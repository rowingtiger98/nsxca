/* NSX Driver admin: when a web admin picks an issue's PDF, make its cover
   (page 1 as a JPEG) and suggest its story list (from the contents page) in
   the browser with PDF.js, so the server needs no PDF tools. The admin can
   change both before uploading. Also used on the edit page. */

const form = document.querySelector('[data-magazine-upload]');
if (form) start(form);

function start(form) {
    const $ = (s) => form.querySelector(s);
    const pdfInput = $('[data-pdf-input]');
    const coverInput = $('[data-cover-input]');
    const coverImg = $('[data-cover-img]');
    const coverStatus = $('[data-cover-status]');
    const highlights = $('[data-highlights]');
    const highlightsNote = $('[data-highlights-note]');
    const year = $('[data-year]');
    const number = $('[data-number]');
    const uploadBtn = $('[data-upload-btn]');
    const uploadStatus = $('[data-upload-status]');
    const maxBytes = parseInt(form.dataset.maxBytes || '0', 10);
    const MAX_STORIES = 10;
    let coverIsManual = false;
    let libPromise;

    const lib = () => libPromise ??= import(form.dataset.lib).then((m) => {
        m.GlobalWorkerOptions.workerSrc = form.dataset.worker;
        return m;
    });
    const open = async (src) => (await lib()).getDocument({ ...src, isEvalSupported: false }).promise;

    const setCoverStatus = (t) => { if (coverStatus) coverStatus.textContent = t; };
    const showCover = (blob) => {
        coverImg.src = URL.createObjectURL(blob);
        coverImg.hidden = false;
    };

    // Put a made-up file into the cover input, so it's sent with the form.
    function useCoverFile(blob) {
        const dt = new DataTransfer();
        dt.items.add(new File([blob], 'cover.jpg', { type: 'image/jpeg' }));
        coverInput.files = dt.files;
    }

    async function makeCover(pdf) {
        setCoverStatus('Making the cover from page 1…');
        const page = await pdf.getPage(1);
        const base = page.getViewport({ scale: 1 });
        const vp = page.getViewport({ scale: 1100 / base.height });
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(vp.width);
        canvas.height = Math.round(vp.height);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        await page.render({ canvasContext: ctx, viewport: vp }).promise;
        const blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.82));
        useCoverFile(blob);
        showCover(blob);
        coverIsManual = false;
        setCoverStatus(`Made from page 1 (${Math.round(blob.size / 1024)} KB).`);
    }

    /* ---------- story list from the contents page ---------- */

    // A page's text as lines, top to bottom.
    async function pageLines(page) {
        const tc = await page.getTextContent();
        const rows = [];
        for (const it of tc.items) {
            if (!it.str || !it.str.trim()) continue;
            const y = it.transform[5], x = it.transform[4];
            let row = rows.find((r) => Math.abs(r.y - y) < Math.max(2, (it.height || 10) * 0.4));
            if (!row) rows.push(row = { y, parts: [] });
            row.parts.push({ x, s: it.str });
        }
        rows.sort((a, b) => b.y - a.y);
        return rows.map((r) => r.parts.sort((a, b) => a.x - b.x).map((p) => p.s).join(' ').replace(/\s+/g, ' ').trim());
    }

    async function readContents(pdf) {
        const last = Math.min(pdf.numPages, 8);
        for (let p = 1; p <= last; p++) {
            const lines = await pageLines(await pdf.getPage(p));
            const at = lines.findIndex((l) => /^(table of )?contents$|^in this issue$/i.test(l.replace(/[^a-z ]/gi, '').trim()));
            if (at < 0) continue;
            const stories = [];
            for (let line of lines.slice(at + 1)) {
                line = line.replace(/[\s.·…_-]*\b\d{1,3}\s*$/, '').trim();          // page numbers, dot leaders
                if (!/[a-z]/i.test(line) || line.replace(/[^a-z]/gi, '').length < 4) continue;
                if (/^(by|words|story|text|images?|photos?|photography|cover( photo)?)\b/i.test(line)) continue;
                if (/www\.|\.(com|org)\b|@/i.test(line)) continue;
                if (!stories.includes(line)) stories.push(line);
                if (stories.length === MAX_STORIES) break;
            }
            if (stories.length) return { page: p, stories };
        }
        return null;
    }

    async function fillStories(pdf, { onlyIfEmpty }) {
        if (onlyIfEmpty && highlights.value.trim() && highlights.dataset.auto !== '1') return;
        const found = await readContents(pdf);
        if (found) {
            highlights.value = found.stories.join('\n');
            highlights.dataset.auto = '1';
            highlightsNote.textContent = `Filled in from the contents on page ${found.page}. Remove anything that isn’t a story, and keep the ones you want on the home page.`;
        } else {
            highlightsNote.textContent = 'No contents page was found in the first pages. Type the stories in, one per line, or leave this empty.';
        }
    }
    highlights?.addEventListener('input', () => { highlights.dataset.auto = '0'; });

    /* ---------- choosing files ---------- */

    pdfInput?.addEventListener('change', async () => {
        const file = pdfInput.files[0];
        uploadStatus.textContent = '';
        if (!file) return;
        if (maxBytes && file.size > maxBytes) {
            uploadStatus.textContent = `That PDF is ${(file.size / 1048576).toFixed(1)} MB; the most this server accepts is ${Math.floor(maxBytes / 1048576)} MB.`;
            pdfInput.value = '';
            return;
        }
        const name = file.name;
        const y = name.match(/(?:^|\D)((?:19|20)\d{2})(?:\D|$)/);
        const n = name.match(/issue[\s_-]*0*(\d{1,2})(?!\d)/i);
        if (y) year.value = y[1];
        if (n) number.value = n[1];

        try {
            const pdf = await open({ data: new Uint8Array(await file.arrayBuffer()) });
            if (!coverIsManual) await makeCover(pdf);
            await fillStories(pdf, { onlyIfEmpty: true });
            uploadStatus.textContent = `${pdf.numPages} pages. Check the details, then upload.`;
            pdf.destroy();
        } catch (err) {
            console.error(err);
            setCoverStatus('This PDF couldn’t be read here, so no cover was made. You can still upload it, and choose a cover image yourself.');
        }
    });

    coverInput?.addEventListener('change', () => {
        const f = coverInput.files[0];
        if (!f) return;
        coverIsManual = true;
        showCover(f);
        setCoverStatus('Using the picture you chose.');
    });

    // Edit page: work from the issue already on the server.
    const existing = form.dataset.existingPdf;
    let existingPdf;
    const loadExisting = () => existingPdf ??= open({ url: existing });
    $('[data-make-cover]')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        try { await makeCover(await loadExisting()); setCoverStatus(coverStatus.textContent + ' Save to keep it.'); }
        catch (err) { console.error(err); setCoverStatus('The PDF couldn’t be read, so no cover was made.'); }
        btn.disabled = false;
    });
    $('[data-read-contents]')?.addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        try { await fillStories(await loadExisting(), { onlyIfEmpty: false }); }
        catch (err) { console.error(err); highlightsNote.textContent = 'The PDF couldn’t be read.'; }
        btn.disabled = false;
    });

    form.addEventListener('submit', () => {
        if (!uploadBtn) return;
        uploadBtn.disabled = true;
        uploadStatus.textContent = 'Uploading… large issues can take a minute. Keep this page open.';
    });
}
