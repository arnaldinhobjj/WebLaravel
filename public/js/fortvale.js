(() => {
    const root = document.documentElement;
    const isMobile = () => window.matchMedia('(max-width: 899px)').matches;

    // Sidebar: hidden completely when toggled. On desktop the choice is remembered;
    // on small screens it slides in over the content.
    const sidebarHidden = () => isMobile()
        ? !root.classList.contains('sidebar-open')
        : root.classList.contains('sidebar-collapsed');

    const syncSidebarButtons = () => {
        const hidden = sidebarHidden();
        document.querySelectorAll('.toolbar [data-sidebar-toggle]').forEach((button) => {
            button.setAttribute('aria-expanded', String(!hidden));
            button.title = hidden ? 'Show sidebar ( [ )' : 'Hide sidebar ( [ )';
        });
    };

    const toggleSidebar = () => {
        if (isMobile()) {
            root.classList.toggle('sidebar-open');
        } else {
            const collapsed = root.classList.toggle('sidebar-collapsed');
            try { localStorage.setItem('fv.sidebar', collapsed ? 'collapsed' : 'open'); } catch (e) {}
        }
        syncSidebarButtons();
    };

    document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            toggleSidebar();
            button.closest('details')?.removeAttribute('open');
        });
    });
    syncSidebarButtons();
    window.matchMedia('(max-width: 899px)').addEventListener('change', syncSidebarButtons);

    // Carousels: previous/next buttons page through a horizontally scrolling row.
    document.querySelectorAll('[data-carousel]').forEach((carousel) => {
        const track = carousel.querySelector('[data-carousel-track]');
        const controls = carousel.querySelector('[data-carousel-controls]');
        const prev = carousel.querySelector('[data-carousel-prev]');
        const next = carousel.querySelector('[data-carousel-next]');
        if (!track || !prev || !next) return;

        const update = () => {
            const maxScroll = track.scrollWidth - track.clientWidth;
            const canPrev = track.scrollLeft > 2;
            const canNext = track.scrollLeft < maxScroll - 2;
            prev.disabled = !canPrev;
            next.disabled = !canNext;
            controls.hidden = maxScroll <= 2;
            carousel.classList.toggle('can-prev', canPrev);
            carousel.classList.toggle('can-next', canNext);
        };

        const page = (direction) => {
            const visible = [...track.children].filter((item) => !item.hidden);
            const step = visible.length > 1 ? visible[1].offsetLeft - visible[0].offsetLeft : track.clientWidth;
            const perPage = Math.max(1, Math.floor(track.clientWidth / step));
            track.scrollBy({ left: direction * perPage * step, behavior: 'smooth' });
        };

        prev.addEventListener('click', () => page(-1));
        next.addEventListener('click', () => page(1));
        track.addEventListener('scroll', update, { passive: true });
        track.addEventListener('keydown', (event) => {
            if (event.target.closest('input, textarea, select')) return;
            if (event.key === 'ArrowRight') { event.preventDefault(); page(1); }
            if (event.key === 'ArrowLeft') { event.preventDefault(); page(-1); }
        });
        new ResizeObserver(update).observe(track);
        carousel.addEventListener('carousel:update', update);
        update();
    });

    // YAML editor: colored text drawn behind a transparent textarea; Tab inserts two spaces.
    document.querySelectorAll('[data-yaml-editor]').forEach((editor) => {
        const wrapper = document.createElement('div');
        wrapper.className = 'yaml-code';
        const highlight = document.createElement('pre');
        highlight.className = 'yaml-highlight';
        highlight.setAttribute('aria-hidden', 'true');
        editor.before(wrapper);
        wrapper.append(highlight, editor);

        const render = () => {
            highlight.innerHTML = highlightYaml(editor.value) + '\n ';
            highlight.scrollTop = editor.scrollTop;
            highlight.scrollLeft = editor.scrollLeft;
        };
        editor.addEventListener('input', render);
        editor.addEventListener('scroll', () => {
            highlight.scrollTop = editor.scrollTop;
            highlight.scrollLeft = editor.scrollLeft;
        });
        render();

        editor.addEventListener('keydown', (event) => {
            if (event.key !== 'Tab' || event.shiftKey || event.ctrlKey || event.metaKey || event.altKey) return;
            event.preventDefault();
            editor.setRangeText('  ', editor.selectionStart, editor.selectionEnd, 'end');
            render();
        });
    });

    // Ask before destructive submits.
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });

    // SOS, lone working check-ins and patrol checkpoints: add the phone's position
    // if it gives one within a few seconds, then send either way.
    document.querySelectorAll('form[data-geo-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented || !navigator.geolocation) return;
            event.preventDefault();
            let sent = false;
            const send = () => {
                if (sent) return;
                sent = true;
                form.querySelector('button[type=submit]').disabled = true;
                form.submit();
            };
            setTimeout(send, 5000);
            navigator.geolocation.getCurrentPosition((position) => {
                form.elements.latitude.value = position.coords.latitude;
                form.elements.longitude.value = position.coords.longitude;
                form.elements.accuracy.value = Math.round(position.coords.accuracy);
                send();
            }, send, { enableHighAccuracy: true, timeout: 4500, maximumAge: 60000 });
        });
    });

    // Only one dropdown open at a time.
    document.querySelectorAll('details.menu').forEach((menu) => {
        menu.addEventListener('toggle', () => {
            if (!menu.open) return;
            document.querySelectorAll('details.menu[open]').forEach((other) => {
                if (other !== menu) other.removeAttribute('open');
            });
        });
    });

    // Single-key shortcuts, ignored while typing.
    document.addEventListener('keydown', (event) => {
        const typing = event.target.closest('input, textarea, select, [contenteditable]');
        if (event.key === 'Escape') {
            document.querySelectorAll('details.menu[open]').forEach((menu) => menu.removeAttribute('open'));
        }
        if (typing || event.ctrlKey || event.metaKey || event.altKey) return;
        if (event.key === '[') {
            event.preventDefault();
            toggleSidebar();
        } else if (event.key.toLowerCase() === 'n' && document.body.dataset.newTicketUrl) {
            window.location.href = document.body.dataset.newTicketUrl;
        }
    });

    // Filter forms apply as soon as a value changes.
    document.querySelectorAll('form[data-auto-submit] select').forEach((select) => {
        select.addEventListener('change', () => select.form.requestSubmit());
    });

    // Ticket list: tick tickets, then change their status, priority or assignee together.
    document.querySelectorAll('form[data-bulk]').forEach((form) => {
        const items = () => [...document.querySelectorAll(`input[data-bulk-item][form="${form.id}"]`)];
        const all = document.querySelector('input[data-bulk-all]');
        const count = form.querySelector('[data-bulk-count]');
        const submit = form.querySelector('[data-bulk-submit]');
        const idleText = count.textContent;
        const refresh = () => {
            const checked = items().filter((item) => item.checked).length;
            form.classList.toggle('has-selection', checked > 0);
            count.textContent = checked ? `${checked} selected` : idleText;
            submit.disabled = checked === 0;
            if (all) {
                all.checked = checked > 0 && checked === items().length;
                all.indeterminate = checked > 0 && checked < items().length;
            }
        };
        items().forEach((item) => item.addEventListener('change', refresh));
        all?.addEventListener('change', () => { items().forEach((item) => { item.checked = all.checked; }); refresh(); });
        refresh();
    });

    // Ticket page: a saved reply goes into the reply box where the cursor is.
    document.querySelectorAll('select[data-insert-reply]').forEach((select) => {
        const field = document.getElementById(select.dataset.insertReply);
        if (!field) return;
        select.addEventListener('change', () => {
            const text = select.selectedOptions[0]?.dataset.body;
            select.value = '';
            if (!text) return;
            const start = field.selectionStart ?? field.value.length;
            const end = field.selectionEnd ?? field.value.length;
            field.setRangeText(text, start, end, 'end');
            field.focus();
            field.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    // A select's chosen option can explain itself in a hint below it.
    document.querySelectorAll('select[data-describe]').forEach((select) => {
        const hint = document.getElementById(select.dataset.describe);
        if (!hint) return;
        select.addEventListener('change', () => {
            hint.textContent = select.selectedOptions[0]?.dataset.description ?? '';
        });
    });

    document.addEventListener('click', (event) => {
        if (isMobile() && root.classList.contains('sidebar-open')
            && !event.target.closest('#sidebar, [data-sidebar-toggle]')) {
            root.classList.remove('sidebar-open');
            syncSidebarButtons();
        }

        // Close any open "more" menus when clicking elsewhere.
        document.querySelectorAll('details.menu[open]').forEach((menu) => {
            if (!menu.contains(event.target)) menu.removeAttribute('open');
        });
    });

    // Quick switcher: Ctrl/Cmd+K opens a box that jumps to any page or record.
    const switcher = document.querySelector('[data-quick-switcher]');
    if (switcher && typeof switcher.showModal === 'function') {
        const input = switcher.querySelector('[data-quick-switcher-input]');
        const results = switcher.querySelector('.quick-switcher-results');
        const hint = results.querySelector('.quick-switcher-hint');
        let timer = null;
        let latest = 0;
        const make = (tag, text, className) => {
            const node = document.createElement(tag);
            if (text) node.textContent = text;
            if (className) node.className = className;
            return node;
        };
        const options = () => [...results.querySelectorAll('a[role="option"]')];
        const select = (index) => {
            const links = options();
            links.forEach((link, i) => {
                link.classList.toggle('is-active', i === index);
                link.setAttribute('aria-selected', i === index ? 'true' : 'false');
            });
            if (links[index]) {
                input.setAttribute('aria-activedescendant', links[index].id);
                links[index].scrollIntoView({ block: 'nearest' });
            }
        };
        const render = (groups, term) => {
            results.replaceChildren();
            if (!groups.length) results.append(make('p', `Nothing found for “${term}”.`, 'muted small quick-switcher-hint'));
            let n = 0;
            groups.forEach((group) => {
                results.append(make('h4', group.label));
                group.items.forEach((item) => {
                    const link = make('a');
                    link.href = item.url;
                    link.id = `quick-switcher-option-${n++}`;
                    link.setAttribute('role', 'option');
                    link.append(make('strong', item.title));
                    if (item.detail) link.append(make('small', item.detail));
                    results.append(link);
                });
            });
            select(0);
        };
        const open = () => {
            if (switcher.open) return;
            input.value = '';
            results.replaceChildren(hint);
            switcher.showModal();
            input.focus();
        };
        input.addEventListener('input', () => {
            clearTimeout(timer);
            const term = input.value.trim();
            if (term.length < 2) { results.replaceChildren(hint); return; }
            timer = setTimeout(async () => {
                const ticket = ++latest;
                try {
                    const response = await fetch(`${switcher.dataset.findUrl}?q=${encodeURIComponent(term)}`, { headers: { Accept: 'application/json' } });
                    if (!response.ok || ticket !== latest) return;
                    render((await response.json()).groups, term);
                } catch (error) { /* offline: Enter still opens the results page */ }
            }, 150);
        });
        input.addEventListener('keydown', (event) => {
            const links = options();
            if (!links.length || !['ArrowDown', 'ArrowUp'].includes(event.key)) return;
            event.preventDefault();
            const current = links.findIndex((link) => link.classList.contains('is-active'));
            select(event.key === 'ArrowDown' ? (current + 1) % links.length : (current <= 0 ? links.length - 1 : current - 1));
        });
        switcher.querySelector('form').addEventListener('submit', (event) => {
            const active = results.querySelector('a.is-active');
            if (active) { event.preventDefault(); window.location.href = active.href; }
        });
        // A click on the backdrop closes it.
        switcher.addEventListener('click', (event) => { if (event.target === switcher) switcher.close(); });
        document.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                open();
            }
        });
        document.querySelectorAll('[data-open-quick-switcher]').forEach((button) => button.addEventListener('click', open));
    }

    // Search: typing filters favorites, actions and mentions (Ctrl/Cmd+K focuses it where there's no quick switcher).
    const search = document.querySelector('[data-search-input]');
    if (search) {
        document.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && !switcher) {
                event.preventDefault();
                search.focus();
                search.select();
            } else if (event.key === 'Escape' && document.activeElement === search) {
                if (!('searchServer' in search.dataset)) {
                    search.value = '';
                    search.dispatchEvent(new Event('input'));
                }
                search.blur();
            }
        });

        if (!('searchServer' in search.dataset)) search.addEventListener('input', () => {
            const query = search.value.trim().toLowerCase();
            document.querySelectorAll('[data-search-section]').forEach((section) => {
                const items = section.querySelectorAll('[data-search-item]');
                let visible = 0;
                items.forEach((item) => {
                    const match = !query || item.dataset.searchItem.toLowerCase().includes(query);
                    item.hidden = !match;
                    if (match) visible++;
                });
                const empty = section.querySelector('[data-search-empty]');
                if (empty) empty.hidden = !(query && items.length && visible === 0);
                section.querySelectorAll('.tile-add, .action-new').forEach((el) => { el.hidden = Boolean(query); });
                section.dispatchEvent(new Event('carousel:update'));
            });
        });
    }

    // Search across registers: on pages with nothing of their own to filter,
    // typing shows matching people, keys, permits and so on; Enter opens the full list.
    const findInput = document.querySelector('[data-find-url]');
    const findResults = document.getElementById('find-results');
    if (findInput && findResults && !document.querySelector('[data-search-section]')) {
        let timer = null;
        let latest = 0;
        const close = () => { findResults.hidden = true; findInput.setAttribute('aria-expanded', 'false'); };
        const element = (tag, text, className) => {
            const node = document.createElement(tag);
            if (text) node.textContent = text;
            if (className) node.className = className;
            return node;
        };
        const show = (groups, term) => {
            findResults.replaceChildren();
            if (!groups.length) {
                findResults.append(element('p', `Nothing found for “${term}”.`, 'find-none'));
            }
            groups.forEach((group) => {
                findResults.append(element('h4', group.label));
                group.items.forEach((item) => {
                    const link = element('a');
                    link.href = item.url;
                    link.setAttribute('role', 'option');
                    link.append(element('strong', item.title));
                    if (item.detail) link.append(element('small', item.detail));
                    findResults.append(link);
                });
            });
            const all = element('a', 'See all results', 'find-all');
            all.href = `${findInput.dataset.findUrl}?q=${encodeURIComponent(term)}`;
            findResults.append(all);
            findResults.hidden = false;
            findInput.setAttribute('aria-expanded', 'true');
        };
        findInput.addEventListener('input', () => {
            clearTimeout(timer);
            const term = findInput.value.trim();
            if (term.length < 2) { close(); return; }
            timer = setTimeout(async () => {
                const ticket = ++latest;
                try {
                    const response = await fetch(`${findInput.dataset.findUrl}?q=${encodeURIComponent(term)}`, { headers: { Accept: 'application/json' } });
                    if (!response.ok || ticket !== latest) return;
                    show((await response.json()).groups, term);
                } catch (error) { /* offline: Enter still opens the results page */ }
            }, 200);
        });
        findInput.addEventListener('keydown', (event) => {
            const links = [...findResults.querySelectorAll('a')];
            if (findResults.hidden || !links.length || !['ArrowDown', 'ArrowUp'].includes(event.key)) return;
            event.preventDefault();
            const current = links.findIndex((link) => link.classList.contains('is-active'));
            const next = event.key === 'ArrowDown' ? (current + 1) % links.length : (current <= 0 ? links.length - 1 : current - 1);
            links.forEach((link) => link.classList.remove('is-active'));
            links[next].classList.add('is-active');
            links[next].scrollIntoView({ block: 'nearest' });
        });
        findInput.form?.addEventListener('submit', (event) => {
            const active = findResults.hidden ? null : findResults.querySelector('a.is-active');
            if (active) { event.preventDefault(); window.location.href = active.href; }
        });
        document.addEventListener('click', (event) => { if (!findInput.form?.contains(event.target)) close(); });
        findInput.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(); });
    }

    // Knowledge base articles that may answer a ticket, under its subject, from the subject and description as they are typed.
    // Floor plans: while pinning, a click on the plan places the chosen desk or room there.
    document.querySelectorAll('[data-floor-plan-canvas]').forEach((canvas) => {
        const form = document.querySelector('[data-floor-plan-pin]');
        if (!form) return;
        canvas.addEventListener('click', (event) => {
            if (event.target.closest('.floor-pin')) return;
            const box = canvas.getBoundingClientRect();
            form.elements.x.value = Math.min(100, Math.max(0, ((event.clientX - box.left) / box.width) * 100)).toFixed(2);
            form.elements.y.value = Math.min(100, Math.max(0, ((event.clientY - box.top) / box.height) * 100)).toFixed(2);
            form.submit();
        });
    });

    document.querySelectorAll('[data-kb-suggest]').forEach((box) => {
        const form = box.closest('form');
        const subject = form?.querySelector('input[name="subject"]');
        const description = form?.querySelector('textarea[name="description"]');
        const list = box.querySelector('ul');
        if (!subject || !list) return;
        let timer = null;
        let asked = '';
        const suggest = async () => {
            const text = subject.value.trim();
            const more = (description?.value ?? '').trim().slice(0, 2000);
            const query = `q=${encodeURIComponent(text)}&more=${encodeURIComponent(more)}`;
            if (query === asked) return;
            asked = query;
            if (text.length < 2 && more.length < 2) { box.hidden = true; return; }
            try {
                const response = await fetch(`${box.dataset.kbSuggest}?${query}`, { headers: { Accept: 'application/json' } });
                if (!response.ok || query !== asked) return;
                const articles = await response.json();
                list.replaceChildren(...articles.map((article) => {
                    const item = document.createElement('li');
                    const link = document.createElement('a');
                    link.href = /^\/(?!\/)/.test(article.url) ? article.url : '#';
                    link.target = '_blank';
                    link.rel = 'noopener';
                    link.textContent = article.title;
                    item.append(link);
                    if (article.summary) {
                        const summary = document.createElement('span');
                        summary.className = 'muted';
                        summary.textContent = ` · ${article.summary}`;
                        item.append(summary);
                    }
                    return item;
                }));
                box.hidden = articles.length === 0;
            } catch (e) {
                box.hidden = true;
            }
        };
        [subject, description].forEach((field) => field?.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(suggest, 350); }));
        suggest();
    });

    // Print buttons.
    document.querySelectorAll('[data-print]').forEach((button) => {
        button.addEventListener('click', () => window.print());
    });

    // Dialogs.
    document.querySelectorAll('[data-dialog-open]').forEach((button) => {
        button.addEventListener('click', () => document.getElementById(button.dataset.dialogOpen)?.showModal());
    });
    document.querySelectorAll('[data-dialog-close]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
    });
    document.querySelectorAll('dialog').forEach((dialog) => {
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    });

    // Mention menu items.
    document.querySelectorAll('[data-expand-message]').forEach((button) => {
        button.addEventListener('click', () => {
            const mention = button.closest('.mention');
            const expanded = mention.classList.toggle('is-expanded');
            button.lastChild.textContent = expanded ? ' Collapse message' : ' Show full message';
            button.closest('details').removeAttribute('open');
        });
    });
    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                toast(`Copied ${button.dataset.copy}`);
            } catch (e) {
                toast('Could not copy to clipboard');
            }
            button.closest('details')?.removeAttribute('open');
        });
    });

    // Toasts.
    function toast(message, { position = 'bottom' } = {}) {
        document.querySelectorAll('[data-toast]').forEach((el) => el.remove());
        const el = document.createElement('div');
        el.className = position === 'top' ? 'toast toast-top' : 'toast';
        el.setAttribute('role', 'status');
        el.dataset.toast = '';
        el.textContent = message;
        document.body.appendChild(el);
        dismissLater(el);
    }

    function dismissLater(el) {
        setTimeout(() => {
            el.classList.add('is-hiding');
            setTimeout(() => el.remove(), 300);
        }, 3200);
    }

    document.querySelectorAll('[data-toast]').forEach(dismissLater);

    // Inspection follow-ups: shown only while the item they follow has the answer that asks them.
    document.addEventListener('change', (event) => {
        const match = event.target.name?.match(/^items\[(\d+)\]\[result\]$/);
        if (!match) return;
        document.querySelectorAll(`[data-follow-up-of="${match[1]}"]`).forEach((followUp) => {
            followUp.hidden = event.target.value !== followUp.dataset.showWhen;
        });
    });

    // For page scripts (e.g. the AI chat): FortValeToast('Saved', { position: 'top' }).
    window.FortValeToast = toast;
})();

/**
 * Turns YAML text into HTML with colored keys, strings, literals, ${{ }} values and comments.
 * shortcut: line-based, not a full YAML parser; good enough for action files.
 */
function highlightYaml(text) {
    const escape = (s) => s.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]);
    const span = (kind, s) => (s ? `<span class="y-${kind}">${s}</span>` : '');
    const withExpressions = (s) => s.split(/(\$\{\{.*?\}\})/).map((part, i) => (i % 2 ? span('expr', escape(part)) : escape(part))).join('');
    const value = (s) => {
        if (/^\s*(true|false|null|~|-?\d+(\.\d+)?)\s*$/.test(s)) return span('lit', escape(s));
        return s.split(/(\$\{\{.*?\}\}|"(?:[^"\\]|\\.)*"?|'[^']*'?|[A-Za-z_][\w.-]*(?=:(?:\s|$)))/).map((part, i) => {
            if (i % 2 === 0) return escape(part);
            if (part.startsWith('${{')) return span('expr', escape(part));
            if (part[0] === '"' || part[0] === "'") return span('str', withExpressions(part));
            return span('key', escape(part));
        }).join('');
    };
    const commentStart = (line) => {
        let quote = null;
        for (let i = 0; i < line.length; i++) {
            const c = line[i];
            if (quote) { if (c === quote) quote = null; continue; }
            if (c === '"' || c === "'") quote = c;
            else if (c === '#' && (i === 0 || /\s/.test(line[i - 1]))) return i;
        }
        return -1;
    };

    let blockIndent = -1; // indentation of the line that opened a | or > block
    return text.split('\n').map((line) => {
        const indent = line.match(/^\s*/)[0].length;
        if (blockIndent >= 0 && (line.trim() === '' || indent > blockIndent)) return span('str', withExpressions(line)) || '';
        blockIndent = -1;

        const hash = commentStart(line);
        const code = hash >= 0 ? line.slice(0, hash) : line;
        const comment = hash >= 0 ? span('comment', escape(line.slice(hash))) : '';
        const m = code.match(/^(\s*)(-\s+)?([^\s#'"{}\[\],:][^:]*?|"[^"]*"|'[^']*')(:)(?=\s|$)(.*)$/);
        if (/[|>][-+]?\s*$/.test(code)) blockIndent = indent;
        if (!m) {
            const dash = code.match(/^(\s*)(-\s+)(.*)$/);
            return (dash ? escape(dash[1]) + span('key', dash[2]) + value(dash[3]) : value(code)) + comment;
        }
        return escape(m[1]) + span('key', m[2] || '') + span('key', escape(m[3])) + m[4] + value(m[5]) + comment;
    }).join('\n');
}

// Tag permission grid: ticking anything on a page also ticks View; unticking View clears the row.
document.querySelectorAll('[data-permission-row]').forEach((row) => {
    const view = row.querySelector('[data-permission-view]');
    if (!view) return;
    row.querySelectorAll('input[type="checkbox"]').forEach((box) => {
        box.addEventListener('change', () => {
            if (box === view && !view.checked) {
                row.querySelectorAll('input[type="checkbox"]').forEach((other) => { other.checked = false; });
            } else if (box !== view && box.checked) {
                view.checked = true;
            }
        });
    });
});

// File upload: choosing or dropping files uploads them straight away (after
// drawing on any photos, where the input offers it: photo-markup.js).
document.querySelectorAll('[data-drop-zone]').forEach((zone) => {
    const input = zone.querySelector('[data-drop-input]');
    let sending = false;
    // The input may belong to a form outside the zone (form="…"), so submit its own form.
    const send = async (files) => {
        if (sending || !files.length) return;
        sending = true;
        const markup = window.FortValePhotoMarkup;
        if (markup && input.hasAttribute('data-photo-markup')) {
            input.files = markup.toFileList(await markup.edit(files));
        } else if (input.files !== files) {
            input.files = files;
        }
        input.form.submit();
    };
    input.addEventListener('change', () => send(input.files));
    ['dragenter', 'dragover'].forEach((type) => zone.addEventListener(type, (event) => {
        event.preventDefault();
        zone.classList.add('is-over');
    }));
    ['dragleave', 'drop'].forEach((type) => zone.addEventListener(type, () => zone.classList.remove('is-over')));
    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        send(event.dataTransfer.files);
    });
});

// Email page: search Files for attachments. Ticked files move to the top and stay while you search.
document.querySelectorAll('[data-file-picker]').forEach((picker) => {
    const chosen = picker.querySelector('[data-file-chosen]');
    const results = picker.querySelector('[data-file-results]');
    const status = picker.querySelector('[data-file-status]');
    const search = picker.querySelector('[data-file-search]');
    let timer;

    const choice = (file) => {
        const label = document.createElement('label');
        label.className = 'check';
        label.dataset.fileChoice = file.id;
        const box = document.createElement('input');
        box.type = 'checkbox';
        box.name = 'stored_files[]';
        box.value = file.id;
        const text = document.createElement('span');
        text.textContent = file.name;
        const where = document.createElement('small');
        where.textContent = file.path;
        text.append(where);
        label.append(box, text);
        return label;
    };

    picker.addEventListener('change', (event) => {
        const label = event.target.closest('[data-file-choice]');
        if (!label) return;
        (event.target.checked ? chosen : results).prepend(label);
    });

    search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
    search.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const query = search.value.trim();
            const response = await fetch(`${picker.dataset.url}?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const files = await response.json();
            const taken = new Set([...chosen.querySelectorAll('[data-file-choice]')].map((label) => label.dataset.fileChoice));
            const shown = files.filter((file) => !taken.has(String(file.id)));
            results.replaceChildren(...shown.map(choice));
            status.textContent = query === '' ? 'Recently changed:' : (shown.length ? `${shown.length} found:` : 'No files match.');
        }, 200);
    });
});

// Buttons that really change things ask first.
document.querySelectorAll('[data-confirm-click]').forEach((button) => {
    button.addEventListener('click', (event) => { if (!window.confirm(button.dataset.confirmClick)) event.preventDefault(); });
});

// Fields that only apply to some choices: data-show-for="kind:move,count"
// shows the element (and sends its fields) only for those values of the
// form's "kind" field.
document.querySelectorAll('[data-show-for]').forEach((element) => {
    const [name, values] = element.dataset.showFor.split(':');
    const field = element.closest('form')?.elements[name];
    if (!field) return;
    const sync = () => {
        const shown = values.split(',').includes(field.value);
        element.hidden = !shown;
        element.querySelectorAll('input, select, textarea').forEach((input) => { input.disabled = !shown; });
    };
    field.addEventListener('change', sync);
    sync();
});

// Keyboard users scroll wide tables and code blocks with the arrow keys, so a
// scrolling box with nothing focusable inside can take focus itself.
const focusableInside = 'a[href], button, input, select, textarea, summary, [tabindex]';
document.querySelectorAll('.table-scroll, pre').forEach((box) => {
    if (box.scrollWidth > box.clientWidth && !box.hasAttribute('tabindex') && !box.querySelector(focusableInside)) {
        box.tabIndex = 0;
    }
});

// The ? button: help for this page, with the tour one click away.
const helpPanel = document.querySelector('[data-help-panel]');
if (helpPanel) {
    document.querySelectorAll('[data-help-open]').forEach((button) => button.addEventListener('click', () => helpPanel.showModal()));
    helpPanel.querySelector('[data-help-close]')?.addEventListener('click', () => helpPanel.close());
    helpPanel.addEventListener('click', (event) => { if (event.target === helpPanel) helpPanel.close(); });
}

// First-run tour: a tip beside each part of the page frame in turn. Steps
// whose part isn't on screen (a page with its own search, a hidden
// sidebar) are left out. Finishing or skipping is saved so it starts once.
const tourSteps = document.querySelector('[data-tour-steps]');
if (tourSteps) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    let tip = null;
    let ring = null;
    let returnFocus = null;

    const visibleSteps = () => [...tourSteps.content.querySelectorAll('section')]
        .map((step) => ({ step, target: document.querySelector(`[data-tour="${step.dataset.target}"]`) }))
        .filter(({ target }) => target && target.getBoundingClientRect().width > 0);

    const finish = () => {
        tip?.remove();
        ring?.remove();
        tip = ring = null;
        document.removeEventListener('keydown', onKey);
        if (tourSteps.dataset.autostart !== undefined) {
            delete tourSteps.dataset.autostart;
            fetch(tourSteps.dataset.doneUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
        }
        returnFocus?.focus();
    };
    const onKey = (event) => { if (event.key === 'Escape') { event.preventDefault(); finish(); } };

    const show = (steps, index) => {
        const { step, target } = steps[index];
        target.scrollIntoView({ block: 'nearest' });
        const box = target.getBoundingClientRect();

        ring ??= document.body.appendChild(Object.assign(document.createElement('div'), { className: 'tour-ring' }));
        Object.assign(ring.style, { top: `${box.top - 4}px`, left: `${box.left - 4}px`, width: `${box.width + 8}px`, height: `${box.height + 8}px` });

        tip ??= document.body.appendChild(Object.assign(document.createElement('div'), { className: 'tour-tip' }));
        tip.setAttribute('role', 'dialog');
        tip.setAttribute('aria-labelledby', 'tour-tip-title');
        tip.innerHTML = '';
        const heading = step.querySelector('h2').cloneNode(true);
        Object.assign(heading, { id: 'tour-tip-title', tabIndex: -1, className: 'sub-title' });
        const progress = Object.assign(document.createElement('p'), { className: 'muted small', textContent: `${index + 1} / ${steps.length}` });
        const actions = Object.assign(document.createElement('div'), { className: 'tour-actions' });
        const button = (label, onClick, primary = false) => {
            const element = Object.assign(document.createElement('button'), { type: 'button', className: primary ? 'btn btn-primary btn-sm' : 'btn btn-sm', textContent: label });
            element.addEventListener('click', onClick);
            return actions.appendChild(element);
        };
        const labels = tourSteps.dataset;
        button(labels.skip ?? 'Skip', finish);
        if (index > 0) button(labels.back ?? 'Back', () => show(steps, index - 1));
        index < steps.length - 1
            ? button(labels.next ?? 'Next', () => show(steps, index + 1), true)
            : button(labels.done ?? 'Done', finish, true);
        tip.append(progress, heading, step.querySelector('p').cloneNode(true), actions);

        // Below the part if there's room, otherwise above; kept on screen.
        const width = Math.min(320, window.innerWidth - 24);
        const below = box.bottom + 12 + tip.offsetHeight < window.innerHeight;
        tip.style.width = `${width}px`;
        tip.style.left = `${Math.max(12, Math.min(box.left, window.innerWidth - width - 12))}px`;
        tip.style.top = `${below ? box.bottom + 12 : Math.max(12, box.top - tip.offsetHeight - 12)}px`;
        heading.focus();
    };

    const start = () => {
        const steps = visibleSteps();
        if (!steps.length) return;
        returnFocus = document.activeElement;
        document.addEventListener('keydown', onKey);
        show(steps, 0);
    };

    document.querySelectorAll('[data-tour-start]').forEach((button) => button.addEventListener('click', () => {
        helpPanel?.close();
        start();
    }));
    if (tourSteps.dataset.autostart !== undefined) start();
}
