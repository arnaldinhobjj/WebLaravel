// Forms marked data-offline-form (such as an inspection's answers) keep
// working without signal:
// - answers are saved on this device as they are typed, and put back if the
//   page is opened again before they were sent (and nobody has saved the
//   form since);
// - sending while offline keeps the form on this device, and it is sent on
//   its own once the device is back online (on any Fort Vale page).
// Both belong to the person who typed them: on a shared device, someone else
// signed in never sees or sends them.
(function () {
    const DB_NAME = 'fortvale-offline';
    const STORE = 'outbox';
    const user = document.querySelector('meta[name="fv-user"]')?.content || '';
    const draftKey = (form) => 'fv.draft:' + user + ':' + form.action;

    const openDb = () => new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, 1);
        request.onupgradeneeded = () => request.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
    const withStore = async (mode, work) => {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE, mode);
            const result = work(tx.objectStore(STORE));
            tx.oncomplete = () => resolve(result.result ?? result);
            tx.onerror = () => reject(tx.error);
        });
    };
    const allQueued = () => withStore('readonly', (store) => store.getAll());
    const queue = (entry) => withStore('readwrite', (store) => store.add(entry));
    const remove = (id) => withStore('readwrite', (store) => store.delete(id));
    const update = (entry) => withStore('readwrite', (store) => store.put(entry));

    const banner = (text, kind = '') => {
        let el = document.querySelector('[data-offline-banner]');
        if (!el) {
            el = document.createElement('p');
            el.dataset.offlineBanner = '';
            el.setAttribute('role', 'status');
            (document.querySelector('#content') || document.body).prepend(el);
        }
        el.className = 'notice offline-banner ' + kind;
        el.textContent = text;
        el.hidden = !text;
    };

    // Draft answers, saved as they are typed.
    // Each draft remembers the answers the page first showed. If the page now
    // shows different ones, the form was saved since (by this person or
    // someone else), so the draft is out of date and is dropped.
    const fieldsOf = (form) => [...new FormData(form).entries()].filter(([name, value]) => name !== '_token' && typeof value === 'string');
    const shown = new WeakMap();
    const saveDraft = (form) => {
        try { localStorage.setItem(draftKey(form), JSON.stringify({ at: Date.now(), shown: shown.get(form), fields: fieldsOf(form) })); } catch (e) {}
    };
    const restoreDraft = (form) => {
        let draft;
        try { draft = JSON.parse(localStorage.getItem(draftKey(form)) || 'null'); } catch (e) { return; }
        if (!draft) return;
        if (Date.now() - draft.at > 7 * 24 * 3600 * 1000 || draft.shown !== shown.get(form)) {
            try { localStorage.removeItem(draftKey(form)); } catch (e) {}
            return;
        }
        let changed = false;
        draft.fields.forEach(([name, value]) => {
            form.querySelectorAll(`[name="${CSS.escape(name)}"]`).forEach((input) => {
                if (input.type === 'radio' || input.type === 'checkbox') {
                    if (input.value === value && !input.checked) { input.checked = true; changed = true; }
                } else if (input.type !== 'file' && input.type !== 'hidden' && input.value !== value) {
                    input.value = value;
                    changed = true;
                }
            });
        });
        if (changed) banner('Answers you hadn’t sent yet were put back from this device.');
    };

    document.querySelectorAll('form[data-offline-form]').forEach((form) => {
        shown.set(form, JSON.stringify(fieldsOf(form)));
        restoreDraft(form);
        form.addEventListener('input', () => saveDraft(form));
        form.addEventListener('change', () => saveDraft(form));
        form.addEventListener('submit', async (event) => {
            // Online, the draft stays until the saved answers come back on the
            // page, so a send lost on a weak signal loses nothing.
            if (navigator.onLine) {
                return;
            }
            event.preventDefault();
            const fields = [...new FormData(form, event.submitter).entries()].filter(([name]) => name !== '_token');
            await queue({ user, url: form.action, title: form.dataset.offlineForm || document.title, fields, savedAt: Date.now() });
            try { localStorage.removeItem(draftKey(form)); } catch (e) {}
            banner('No signal. This is saved on this device and will be sent when you’re back online. Keep Fort Vale open or open it again later.', 'notice-warning');
        });
    });

    // Sending what was kept while offline.
    let syncing = false;
    const sync = async () => {
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        if (syncing || !navigator.onLine || !token || !window.indexedDB) return;
        syncing = true;
        try {
            const entries = (await allQueued()).filter((entry) => entry.user === user);
            let sent = 0;
            for (const entry of entries) {
                if (entry.failed) continue;
                const body = new FormData();
                body.append('_token', token);
                entry.fields.forEach(([name, value]) => body.append(name, value));
                try {
                    const response = await fetch(entry.url, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    if (response.status === 422) {
                        const data = await response.json().catch(() => ({}));
                        entry.failed = Object.values(data.errors || {})[0]?.[0] || 'It couldn’t be saved.';
                        await update(entry);
                    } else if (response.ok) {
                        await remove(entry.id);
                        sent++;
                    } else if (response.status === 403 || response.status === 404) {
                        entry.failed = 'It can’t be changed any more (it may have been finished or removed).';
                        await update(entry);
                    } else if (response.status === 401 || response.status === 419) {
                        break;
                    }
                } catch (e) {
                    break;
                }
            }
            const failed = (await allQueued()).filter((entry) => entry.user === user && entry.failed);
            if (failed.length) {
                banner(`“${failed[0].title}” was sent but not saved: ${failed[0].failed} Open it and send it again.`, 'notice-warning');
                await Promise.all(failed.map((entry) => remove(entry.id)));
            } else if (sent) {
                banner(sent === 1 ? 'Back online: what you saved without signal has been sent.' : `Back online: ${sent} things you saved without signal have been sent.`);
            }
        } finally {
            syncing = false;
        }
    };

    window.addEventListener('online', sync);
    window.addEventListener('offline', () => banner('No signal. Pages won’t open, but inspection answers you send are kept on this device.', 'notice-warning'));
    if ('indexedDB' in window) sync();

    // The app shell (installable app and offline page).
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    }
})();
