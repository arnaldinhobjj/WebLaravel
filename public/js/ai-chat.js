// The /ai chat. The browser talks to the person's chosen AI directly (local
// or cloud), offers it Fort Vale's skills as tools, runs the skills it asks
// for through Fort Vale (as the person), and saves every turn.
//
// Chat history is kept in one neutral shape and translated for each kind of
// AI, so adding a provider means adding one adapter, not changing the chat:
//   { role: 'user' | 'assistant' | 'tool', content: string,
//     calls?: [{ id, name, input }]             (assistant asked for skills)
//     call_id?, name?, ok?, by?: 'ai' | 'you'   (a skill's result) }
(() => {
    const chat = document.querySelector('[data-ai-chat]');
    if (!chat) return;

    const MAX_SKILL_CALLS = 8;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const read = (selector) => JSON.parse(chat.querySelector(selector)?.textContent || 'null');
    const connections = read('[data-ai-connections]') || [];
    const skills = read('[data-ai-skills]') || { abilities: [], recipes: [] };
    const abilities = new Map(skills.abilities.map((skill) => [skill.name, skill]));
    const history = (read('[data-ai-history]') || []).map((saved) => ({ ...(saved.meta || {}), id: saved.id, role: saved.role, content: saved.content || '' }));

    const list = chat.querySelector('[data-ai-messages]');
    const empty = chat.querySelector('[data-ai-empty]');
    const error = chat.querySelector('[data-ai-error]');
    const form = chat.querySelector('[data-ai-form]');
    const input = chat.querySelector('[data-ai-input]');
    const send = chat.querySelector('[data-ai-send]');
    const stop = chat.querySelector('[data-ai-stop]');
    const picker = chat.querySelector('[data-ai-connection]');
    const menu = chat.querySelector('[data-skill-menu]');
    const menuHead = chat.querySelector('[data-skill-menu-head]');
    const menuList = chat.querySelector('[data-skill-list]');
    const skillForm = chat.querySelector('[data-skill-form]');

    let conversationId = chat.dataset.conversationId || null;
    let controller = null;

    // Saved messages carry their id; an edit deletes from the edited message's id on.
    const keepable = (message) => message.role !== 'assistant' || message.content || message.calls;
    let saving = Promise.resolve();
    let pendingSaves = 0;
    let following = false;
    let pendingDeleteFrom = null;
    let unsavedMessages = [];
    const MAX_SAVED_AT_ONCE = 40; // AiController::storeMessages accepts up to 40 messages per request // a save that failed is tried again with the next one, so nothing is lost on reload
    // Copy and Edit stay hidden while a reply runs or is being saved.
    // `following`: an action's AI task is still writing this chat (see followTask).
    const busy = () => Boolean(controller) || pendingSaves > 0 || following;
    const showBusy = () => chat.classList.toggle('is-busy', busy());
    const toast = (message) => window.FortValeToast?.(message, { position: 'top' });
    const noTools = new Set(); // connections whose model refused tools

    const connection = () => connections.find((item) => String(item.id) === picker.value) || null;
    const showError = (message) => { error.textContent = message || ''; error.hidden = !message; };
    const post = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body),
        });
        return { ok: response.ok, status: response.status, body: await response.json().catch(() => ({})) };
    };

    // ---------- Showing messages ----------

    const scroll = () => { list.scrollTop = list.scrollHeight; };

    // A plain click on a link in an AI reply asks first: a reply can be steered by
    // pages the AI read, so the person sees the real address and chooses to open
    // or copy it. Cmd/Ctrl/Shift-click, middle click and the context menu open it
    // as usual (Alt-click asks too: in the browser it would download the page).
    // Email (mailto:) links skip the warning.
    let linkDialog = null;
    const linkWarning = () => {
        if (linkDialog) return linkDialog;
        linkDialog = document.createElement('dialog');
        linkDialog.className = 'dialog link-dialog';
        linkDialog.setAttribute('aria-labelledby', 'link-dialog-title');
        linkDialog.setAttribute('aria-describedby', 'link-dialog-url');
        linkDialog.innerHTML = `
            <div class="link-dialog-body">
                <svg class="link-dialog-icon" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>
                </svg>
                <p id="link-dialog-title" class="link-dialog-title">You are about to go to an outside website.</p>
                <p id="link-dialog-url" class="link-dialog-url" data-link-url></p>
            </div>
            <div class="link-dialog-actions">
                <button type="button" class="btn btn-primary btn-pill" data-link-go>Go to website</button>
                <button type="button" class="btn btn-pill" data-link-copy autofocus>Copy link</button>
            </div>`;
        linkDialog.addEventListener('click', (event) => { if (event.target === linkDialog) linkDialog.close(); });
        linkDialog.querySelector('[data-link-go]').addEventListener('click', () => {
            window.open(linkDialog.dataset.href, '_blank', 'noopener,noreferrer');
            linkDialog.close();
        });
        linkDialog.querySelector('[data-link-copy]').addEventListener('click', async () => {
            // Close first: an open modal sits above the toast and would hide it.
            linkDialog.close();
            const say = (message) => window.FortValeToast?.(message, { position: 'top' });
            try {
                await navigator.clipboard.writeText(linkDialog.dataset.href);
                say('Link copied to the clipboard');
            } catch {
                say('Couldn’t copy the link');
            }
        });
        document.body.append(linkDialog);
        return linkDialog;
    };
    list.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey) return;
        const link = event.target.closest('.is-markdown a[href]');
        if (!link || link.protocol === 'mailto:') return; // email links open the mail app, no warning
        event.preventDefault();
        const dialog = linkWarning();
        dialog.dataset.href = link.getAttribute('href');
        dialog.querySelector('[data-link-url]').textContent = link.getAttribute('href');
        dialog.showModal();
    });

    // The AI's replies are Markdown; what the person typed stays plain text.
    const show = (div, role, text) => {
        if (role === 'assistant' && window.FortValeMarkdown) {
            try {
                window.FortValeMarkdown.render(div, text);
                div.classList.add('is-markdown');
                return;
            } catch {
                // A reply the renderer can't handle (e.g. thousands of nested quotes) still shows, as plain text.
                div.classList.remove('is-markdown');
            }
        }
        div.textContent = text;
    };

    function bubble(role, text) {
        const item = document.createElement('li');
        item.className = `ai-message ai-message-${role}`;
        const div = document.createElement('div');
        div.className = 'ai-bubble';
        show(div, role, text);
        item.append(div);
        list.append(item);
        empty.hidden = true;
        scroll();
        return div;
    }

    function skillNote(message) {
        const item = document.createElement('li');
        item.className = 'ai-message ai-message-tool';
        const box = document.createElement('details');
        box.className = `ai-skill-note${message.ok === false ? ' is-error' : ''}`;
        const summary = document.createElement('summary');
        let result = {};
        try { result = JSON.parse(message.content); } catch { result = { summary: message.content }; }
        const who = message.by === 'you' ? 'You used' : 'Used';
        summary.append(`${who} `);
        const code = document.createElement('code');
        code.textContent = message.name;
        summary.append(code, `: ${result.summary || ''}`);
        const pre = document.createElement('pre');
        pre.textContent = JSON.stringify(result.data ?? result, null, 2);
        box.append(summary, pre);
        item.append(box);
        list.append(item);
        empty.hidden = true;
        scroll();
    }

    // ---------- Under each message: attachments, Copy, and Edit for your own ----------

    const COPY_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>';
    const EDIT_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16v4Z"/><path d="m13.5 6.5 4 4"/></svg>';

    function chips(files, removable) {
        const row = document.createElement('ul');
        row.className = 'ai-attachments';
        files.forEach((file, index) => {
            const chip = document.createElement('li');
            chip.className = 'ai-attachment';
            chip.textContent = file.image && !file.dataUrl && !file.image_id && file.source !== 'fortvale' ? `${file.name} (image not kept)` : file.name;
            chip.title = file.source === 'fortvale' ? 'From Fort Vale Files' : 'From your computer';
            if (removable) {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'ai-attachment-remove';
                remove.setAttribute('aria-label', `Remove ${file.name}`);
                remove.textContent = '×';
                remove.addEventListener('click', () => { pending.splice(index, 1); drawPending(); input.focus(); });
                chip.append(remove);
            }
            row.append(chip);
        });
        return row;
    }

    function actionButton(label, icon, onClick) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'ai-action';
        button.title = label;
        button.innerHTML = `${icon}<span class="sr-only">${label}</span>`;
        button.addEventListener('click', onClick);
        return button;
    }

    function decorate(item, message) {
        if (message.attachments?.length) item.querySelector('.ai-bubble').before(chips(message.attachments, false));
        const actions = document.createElement('div');
        actions.className = 'ai-actions';
        actions.append(actionButton(message.role === 'user' ? 'Copy your message' : 'Copy the answer', COPY_ICON, async () => {
            try {
                await navigator.clipboard.writeText(message.content);
                toast('Copied');
            } catch {
                toast('Couldn’t copy');
            }
        }));
        if (message.role === 'user') actions.append(actionButton('Edit', EDIT_ICON, () => edit(item, message)));
        item.append(actions);
    }

    // Editing a message drops it and everything after it, then asks again.
    function edit(item, message) {
        if (busy() || item.classList.contains('is-editing')) return;
        const bubbleDiv = item.querySelector('.ai-bubble');
        const box = document.createElement('form');
        box.className = 'ai-edit';
        const field = document.createElement('textarea');
        field.value = message.content;
        field.setAttribute('aria-label', 'Edit your message');
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn';
        cancel.textContent = 'Cancel';
        const go = document.createElement('button');
        go.type = 'submit';
        go.className = 'btn btn-primary';
        go.textContent = 'Send';
        const buttons = document.createElement('div');
        buttons.className = 'ai-edit-actions';
        buttons.append(cancel, go);
        box.append(field, buttons);

        const close = () => { box.remove(); bubbleDiv.hidden = false; item.classList.remove('is-editing'); };
        cancel.addEventListener('click', close);
        field.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') close();
            if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); box.requestSubmit(); }
        });
        box.addEventListener('submit', async (event) => {
            event.preventDefault();
            const text = field.value.trim();
            if ((!text && !message.attachments?.length) || busy()) return;
            const conn = connection();
            if (!conn || !conn.model) { showError('Choose an AI with a model under “Your AIs” first.'); return; }
            await saving; // the turn before must be saved first, so the edited message has its id
            if (busy()) return; // something else started meanwhile
            const index = history.indexOf(message);
            if (index === -1) return;
            pendingDeleteFrom = message.id ?? null; // never saved: nothing to delete on the server
            history.length = index;
            while (item.nextElementSibling) item.nextElementSibling.remove();
            item.remove();
            if (!list.children.length) empty.hidden = false;
            converse(text, message.attachments || []);
        });

        item.classList.add('is-editing');
        bubbleDiv.hidden = true;
        bubbleDiv.after(box);
        field.focus();
        field.setSelectionRange(field.value.length, field.value.length);
    }

    function render(message) {
        if (message.role === 'tool') return skillNote(message);
        if (message.role === 'assistant' && !message.content) return null;
        const div = bubble(message.role, message.content);
        decorate(div.parentElement, message);
        return div;
    }

    history.forEach(render);

    // ---------- Following an action's AI task (the ai/report step) ----------
    // The server writes this chat in the background; show each message as it
    // arrives. Chatting is paused until the task ends, then works as usual.

    following = Boolean(chat.dataset.taskUrl);
    showBusy();
    if (following) followTask();

    async function followTask() {
        const note = chat.querySelector('[data-ai-task]');
        const noteText = chat.querySelector('[data-ai-task-text]');
        const stopTask = chat.querySelector('[data-ai-task-stop]');
        const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
        let after = Number(chat.dataset.lastMessageId || 0);
        input.disabled = true;

        stopTask?.addEventListener('click', async () => {
            stopTask.disabled = true;
            const { body } = await post(chat.dataset.taskCancelUrl, {});
            // Say so at once; the next poll unlocks the chat when the server has finished.
            if (body?.badge?.status === 'stopping') noteText.textContent = 'Stopping… finishing what the AI was doing.';
            // Not stopped (e.g. the request failed): let the person try again.
            else if (body?.badge?.status !== 'cancelled') stopTask.disabled = false;
        });

        for (;;) {
            let body = null;
            try {
                const response = await fetch(`${chat.dataset.taskUrl}?after=${after}`, { headers: { Accept: 'application/json' } });
                if (response.ok) body = await response.json();
            } catch {
                // Offline for a moment: try again.
            }
            if (body) {
                for (const saved of body.messages) {
                    after = saved.id;
                    const message = { ...(saved.meta || {}), id: saved.id, role: saved.role, content: saved.content || '' };
                    history.push(message);
                    render(message);
                }
                if (body.status === 'queued') noteText.textContent = body.badge?.waiting ? 'Waiting for your other AI tasks to finish…' : 'Starting…';
                if (body.status === 'working') noteText.textContent = 'Your AI is working on this report… You can watch here; when it’s done, it’s saved in My files and you can carry on chatting.';
                // Stopping: the server is still writing its last messages, so chatting stays paused.
                if (body.status === 'stopping') noteText.textContent = 'Stopping… finishing what the AI was doing.';
                if (!['queued', 'working', 'stopping'].includes(body.status)) {
                    finishTask(note, noteText, stopTask, body);
                    return;
                }
            }
            await wait(2500);
        }
    }

    function finishTask(note, noteText, stopTask, body) {
        following = false;
        showBusy();
        input.disabled = false;
        stopTask.hidden = true;
        note.classList.add(body.status === 'done' ? 'is-done' : 'is-failed');
        noteText.textContent = body.status === 'done'
            ? 'Done: the report is saved in My files. You can carry on chatting to change it.'
            : `${body.status === 'cancelled' ? 'Stopped' : 'The report failed'}${body.error && body.error !== 'Stopped.' ? `: ${body.error}` : '.'} You can carry on chatting.`;
        if (body.status === 'done' && body.badge?.file_url) {
            const open = document.createElement('a');
            open.className = 'btn';
            open.href = body.badge.file_url;
            open.textContent = 'Open';
            // Opened: the badge goes away (keepalive, since this navigates away at once).
            open.addEventListener('click', () => fetch(body.badge.dismiss_url, { method: 'DELETE', keepalive: true, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }));
            note.append(open);
        }
        document.dispatchEvent(new CustomEvent('fortvale:ai-tasks-changed'));
    }

    // ---------- Translating the chat for each kind of AI ----------

    const systemText = () => {
        const own = chat.dataset.systemPrompt || '';
        const fortVale = skills.abilities.length
            ? 'You can use Fort Vale skills (tools) to look things up and act for the person, within their permissions. Ask before creating, changing, sending or deleting anything. Each skill answers with "ok" and a "summary": if ok is false, tell the person what went wrong and never guess the answer instead.'
            : '';
        const attached = 'Files the person attaches are already inside their message, between <attachment> tags: read them there rather than looking them up.';
        return [fortVale, attached, own].filter(Boolean).join('\n\n');
    };

    // Attached text files go to the AI inside the message; images as image parts.
    const attachmentName = (name) => String(name).replace(/["\r\n<>]/g, '');
    const userText = (message) => (message.attachments || []).reduce((text, file) => {
        if (file.text != null) return `${text}\n\n<attachment name="${attachmentName(file.name)}">\n${String(file.text).replace(/<\/attachment>/gi, '<\\/attachment>')}\n</attachment>`;
        if (file.image && !file.dataUrl) return `${text}\n\n[Image “${file.name}” was attached earlier]`;
        return text;
    }, message.content);
    const imagesOf = (message) => (message.attachments || []).filter((file) => file.image && file.dataUrl);

    const asText = (message) => `(I used the Fort Vale skill ${message.name}. Result: ${message.content})`;

    const adapters = {
        openai: {
            tools: () => skills.abilities.map((skill) => ({
                type: 'function',
                function: { name: skill.name, description: skill.description, parameters: skill.schema },
            })),
            messages(all) {
                const system = systemText();
                const out = system ? [{ role: 'system', content: system }] : [];
                for (const message of all) {
                    if (message.role === 'user') {
                        const images = imagesOf(message);
                        out.push({ role: 'user', content: images.length
                            ? [{ type: 'text', text: userText(message) }, ...images.map((file) => ({ type: 'image_url', image_url: { url: file.dataUrl } }))]
                            : userText(message) });
                    }
                    else if (message.role === 'assistant') {
                        out.push({
                            role: 'assistant',
                            content: message.content || null,
                            ...(message.calls?.length ? { tool_calls: message.calls.map((call) => ({ id: call.id, type: 'function', function: { name: call.name, arguments: JSON.stringify(call.input || {}) } })) } : {}),
                        });
                    } else if (message.call_id) out.push({ role: 'tool', tool_call_id: message.call_id, content: message.content });
                    else out.push({ role: 'user', content: asText(message) });
                }
                return out;
            },
            async stream(conn, all, tools, onText, signal) {
                const headers = { 'Content-Type': 'application/json' };
                if (conn.api_key) headers.Authorization = `Bearer ${conn.api_key}`;
                const body = { model: conn.model, messages: this.messages(all), stream: true, ...(tools.length ? { tools } : {}) };
                const response = await fetch(`${conn.base_url}/chat/completions`, { method: 'POST', headers, body: JSON.stringify(body), signal });
                if (!response.ok) throw new ProviderError(response.status, await response.text());

                let text = '';
                const calls = [];
                await readEvents(response, (data) => {
                    const delta = data.choices?.[0]?.delta || {};
                    if (delta.content) { text += delta.content; onText(text); }
                    for (const piece of delta.tool_calls || []) {
                        const index = piece.index ?? calls.length;
                        calls[index] ??= { id: piece.id || `call_${Date.now()}_${index}`, name: '', args: '' };
                        if (piece.id) calls[index].id = piece.id;
                        if (piece.function?.name) calls[index].name += piece.function.name;
                        if (piece.function?.arguments) {
                            calls[index].args += typeof piece.function.arguments === 'string' ? piece.function.arguments : JSON.stringify(piece.function.arguments);
                        }
                    }
                });
                return { text, calls: calls.filter(Boolean).map((call) => ({ id: call.id, name: call.name, input: parseInput(call.args) })) };
            },
        },

        anthropic: {
            tools: () => skills.abilities.map((skill) => ({ name: skill.name, description: skill.description, input_schema: skill.schema })),
            messages(all) {
                const out = [];
                const add = (role, block) => {
                    const last = out[out.length - 1];
                    if (last && last.role === role) last.content.push(block);
                    else out.push({ role, content: [block] });
                };
                for (const message of all) {
                    if (message.role === 'user') {
                        add('user', { type: 'text', text: userText(message) });
                        for (const file of imagesOf(message)) add('user', { type: 'image', source: { type: 'base64', media_type: file.type, data: file.dataUrl.split(',')[1] } });
                    }
                    else if (message.role === 'assistant') {
                        if (message.content) add('assistant', { type: 'text', text: message.content });
                        for (const call of message.calls || []) add('assistant', { type: 'tool_use', id: call.id, name: call.name, input: call.input || {} });
                    } else if (message.call_id) add('user', { type: 'tool_result', tool_use_id: message.call_id, content: message.content });
                    else add('user', { type: 'text', text: asText(message) });
                }
                return out;
            },
            async stream(conn, all, tools, onText, signal) {
                const headers = {
                    'Content-Type': 'application/json',
                    'x-api-key': conn.api_key || '',
                    'anthropic-version': '2023-06-01',
                    'anthropic-dangerous-direct-browser-access': 'true',
                };
                const system = systemText();
                const body = { model: conn.model, max_tokens: 4096, stream: true, messages: this.messages(all), ...(system ? { system } : {}), ...(tools.length ? { tools } : {}) };
                const response = await fetch(`${conn.base_url}/messages`, { method: 'POST', headers, body: JSON.stringify(body), signal });
                if (!response.ok) throw new ProviderError(response.status, await response.text());

                let text = '';
                const blocks = [];
                await readEvents(response, (data) => {
                    if (data.type === 'content_block_start' && data.content_block?.type === 'tool_use') {
                        blocks[data.index] = { id: data.content_block.id, name: data.content_block.name, json: '' };
                    } else if (data.type === 'content_block_delta') {
                        if (data.delta?.type === 'text_delta') { text += data.delta.text; onText(text); }
                        if (data.delta?.type === 'input_json_delta' && blocks[data.index]) blocks[data.index].json += data.delta.partial_json;
                    } else if (data.type === 'error') {
                        throw new ProviderError(500, data.error?.message || 'The AI reported an error.');
                    }
                });
                return { text, calls: blocks.filter(Boolean).map((block) => ({ id: block.id, name: block.name, input: parseInput(block.json) })) };
            },
        },
    };

    class ProviderError extends Error {
        constructor(status, body) {
            let said = String(body);
            try { said = JSON.parse(said).error?.message || said; } catch { /* not JSON: show it as sent */ }
            super(`Your AI answered ${status}: ${said.slice(0, 300)}`);
            this.status = status;
            this.body = String(body);
        }
    }

    function parseInput(text) {
        if (!text) return {};
        try { const value = JSON.parse(text); return value && typeof value === 'object' ? value : {}; } catch { return {}; }
    }

    // Server-sent events: "data: {...}" lines, one JSON object each.
    async function readEvents(response, onData) {
        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        for (;;) {
            const { done, value } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });
            const lines = buffer.split('\n');
            buffer = lines.pop();
            for (const line of lines) {
                if (!line.startsWith('data:')) continue;
                const data = line.slice(5).trim();
                if (data === '' || data === '[DONE]') continue;
                onData(JSON.parse(data));
            }
        }
    }

    // ---------- Running skills through Fort Vale ----------

    async function runSkill(name, skillInput) {
        const { body } = await post(chat.dataset.runUrl.replace('{name}', encodeURIComponent(name)), skillInput || {});
        return body && typeof body.ok === 'boolean' ? body : { ok: false, summary: 'Fort Vale couldn’t run that skill.' };
    }

    const resultMessage = (name, result, extra) => ({
        role: 'tool',
        name,
        ok: result.ok,
        content: JSON.stringify(result).slice(0, 20000),
        ...extra,
    });

    // ---------- Saving ----------

    // Saved as sent, minus image bytes (they stay in this page until it reloads).
    const toSaved = ({ id, role, content, ...meta }) => {
        if (meta.attachments) meta.attachments = meta.attachments.map(({ dataUrl, ...kept }) => kept);
        return { role, content: content ?? '', meta: Object.keys(meta).length ? meta : null };
    };

    // Images from your computer are uploaded once, so they survive a reload.
    async function storeImages(messages) {
        const unsaved = messages.flatMap((message) => message.attachments || [])
            .filter((file) => file.image && file.dataUrl && !file.image_id && file.source === 'computer');
        for (const file of unsaved) {
            const data = new FormData();
            data.append('image', await (await fetch(file.dataUrl)).blob(), file.name);
            const response = await fetch(chat.dataset.imageStoreUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: data });
            if (!response.ok) throw new Error('image not saved');
            file.image_id = (await response.json()).id;
        }
    }

    // Saves run one after another, so an edit never races the save before it.
    function save(newMessages, model) {
        if (!newMessages.length) return saving;
        pendingSaves++;
        showBusy();
        saving = saving.then(async () => {
            // Messages from a failed save go first, unless an edit has since removed them from the chat.
            const messages = [...unsavedMessages.filter((message) => history.includes(message)), ...newMessages];
            unsavedMessages = [];
            let saved = 0;
            try {
                if (!conversationId) {
                    const created = await post(chat.dataset.createUrl, { connection_id: connection()?.id ?? null });
                    if (!created.ok) throw new Error('not created');
                    conversationId = created.body.id;
                    window.history.replaceState(null, '', created.body.url);
                    pendingDeleteFrom = null;
                }
                // In order, at most MAX_SAVED_AT_ONCE per request (the server's limit); an edit's delete marker goes with the first.
                while (saved < messages.length) {
                    const batch = messages.slice(saved, saved + MAX_SAVED_AT_ONCE);
                    await storeImages(batch);
                    const body = { model, messages: batch.map(toSaved), ...(pendingDeleteFrom !== null ? { delete_from: pendingDeleteFrom } : {}) };
                    const result = await post(chat.dataset.saveUrl.replace('{id}', conversationId), body);
                    if (!result.ok) throw new Error('not saved');
                    pendingDeleteFrom = null; // only once it worked: a failed save left the old messages in place
                    batch.forEach((message, i) => { message.id = result.body.ids?.[i]; });
                    saved += batch.length;
                    addToChatList(result.body.title);
                }
            } catch {
                unsavedMessages = messages.slice(saved);
                showError('This part of the chat couldn’t be saved yet. It will be tried again with your next message.');
            } finally {
                pendingSaves--;
                showBusy();
            }
        });
        return saving;
    }

    function addToChatList(title) {
        const chats = document.querySelector('[data-ai-chat-list]');
        if (!chats || chats.querySelector(`a[href$="c=${conversationId}"]`)) return;
        chats.querySelector('.ai-no-chats')?.remove();
        const item = document.createElement('li');
        const link = document.createElement('a');
        link.href = `?c=${conversationId}`;
        link.className = 'is-active';
        link.textContent = title || 'New chat';
        item.append(link);
        chats.prepend(item);
    }

    // ---------- One turn: your message, the AI's answer, skills in between ----------

    async function converse(text, attachments = []) {
        const conn = connection();
        if (!conn || !conn.model) { showError('Choose an AI with a model under “Your AIs” first.'); return; }
        const adapter = adapters[conn.provider] || adapters.openai;
        showError('');

        const turn = [];
        const push = (message) => { history.push(message); turn.push(message); };
        const question = { role: 'user', content: text, ...(attachments.length ? { attachments } : {}) };
        push(question);
        decorate(bubble('user', text).parentElement, question);

        controller = new AbortController();
        showBusy();
        send.hidden = true; stop.hidden = false;
        await restoreImages();

        try {
            for (let step = 0; step <= MAX_SKILL_CALLS; step++) {
                const answer = bubble('assistant', 'Thinking…');
                answer.classList.add('is-thinking');
                const tools = skills.abilities.length && !noTools.has(conn.id) && step < MAX_SKILL_CALLS ? adapter.tools() : [];
                // Draw at most once per frame: re-rendering on every streamed chunk adds up on long replies.
                let latest = '', drawing = false;
                const onText = (sofar) => {
                    latest = sofar;
                    answer.classList.remove('is-thinking');
                    if (drawing) return;
                    drawing = true;
                    requestAnimationFrame(() => { drawing = false; show(answer, 'assistant', latest); scroll(); });
                };

                let reply;
                try {
                    reply = await adapter.stream(conn, history, tools, onText, controller.signal);
                } catch (failure) {
                    // Models that can't use tools refuse them: carry on without skills.
                    if (failure instanceof ProviderError && tools.length && /tool/i.test(failure.body)) {
                        noTools.add(conn.id);
                        reply = await adapter.stream(conn, history, [], onText, controller.signal);
                    } else {
                        throw failure;
                    }
                }

                const said = { role: 'assistant', content: reply.text, ...(reply.calls.length ? { calls: reply.calls } : {}) };
                if (!reply.text) answer.parentElement.remove(); else { show(answer, 'assistant', reply.text); decorate(answer.parentElement, said); scroll(); }
                push(said);
                if (!reply.calls.length) break;

                for (const call of reply.calls) {
                    const skill = abilities.get(call.name);
                    let result;
                    if (!skill) {
                        result = { ok: false, summary: `There's no skill called ${call.name}.` };
                    } else if (skill.changes && !window.confirm(`Your AI wants to use “${skill.title}” with:\n\n${JSON.stringify(call.input, null, 2)}\n\nAllow it?`)) {
                        result = { ok: false, summary: 'The person said no. Don’t try again unless they ask.' };
                    } else {
                        result = await runSkill(call.name, call.input);
                    }
                    const message = resultMessage(call.name, result, { call_id: call.id, by: 'ai' });
                    push(message);
                    skillNote(message);
                }
                if (step === MAX_SKILL_CALLS - 1) bubble('assistant', `(Stopped after ${MAX_SKILL_CALLS} skill uses.)`);
            }
        } catch (failure) {
            if (failure.name !== 'AbortError') {
                const missingModel = failure instanceof ProviderError && failure.status === 404 && /model/i.test(failure.body) && /not found|does not exist/i.test(failure.body);
                showError(failure instanceof TypeError
                    ? `Couldn’t reach ${conn.name} at ${conn.base_url}. Is it running, and does it allow this page (CORS)? See “Your AIs”.`
                    : missingModel
                        ? `${conn.name} doesn’t have the model “${conn.model}” (yet). If it’s still downloading, wait until it finishes (Ollama: “ollama list” shows downloaded models); otherwise pick another model under “Your AIs”.`
                        : failure.message);
            }
        } finally {
            controller = null;
            send.hidden = false; stop.hidden = true;
            list.querySelectorAll('.is-thinking').forEach((node) => node.parentElement.remove());
        }

        await save(turn.filter(keepable), conn.model);
    }

    picker?.addEventListener('change', () => showError(''));
    stop.addEventListener('click', () => controller?.abort());
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const text = input.value.trim();
        if ((!text && !pending.length) || busy()) return;
        if (!menu.hidden && shown.length) { pick(); return; }
        input.value = '';
        dismissed = false;
        closeMenu();
        const files = pending;
        pending = [];
        drawPending();
        converse(text, files);
    });

    // ---------- Attaching files: from your computer or Fort Vale Files ----------

    const MAX_FILES = 5;
    const MAX_TEXT = 190000; // characters; the server keeps up to 200 000
    const MAX_IMAGE = 5 * 1024 * 1024;
    const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
    const TEXT_NAME = /\.(txt|md|markdown|csv|tsv|json|xml|ya?ml|log|ini|conf|cfg|sql|html?|css|js|mjs|ts|tsx|jsx|php|py|rb|go|rs|java|kt|c|h|cpp|hpp|cs|sh|ps1|swift|vue)$/i;
    const isText = (type, name) => type.startsWith('text/') || /json|xml|yaml|csv|javascript/.test(type) || TEXT_NAME.test(name);
    const cut = (text) => (text.length > MAX_TEXT ? `${text.slice(0, MAX_TEXT)}\n[… cut off: the file is longer than this]` : text);
    const asDataUrl = (blob) => new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(blob);
    });

    const attachButton = chat.querySelector('[data-ai-attach]');
    const attachMenu = chat.querySelector('[data-ai-attach-menu]');
    const fileInput = chat.querySelector('[data-ai-file-input]');
    const fromFortVale = chat.querySelector('[data-ai-attach-fortvale]');
    const filePicker = chat.querySelector('[data-ai-file-picker]');
    const fileSearch = chat.querySelector('[data-ai-file-search]');
    const fileResults = chat.querySelector('[data-ai-file-results]');
    const pendingRow = chat.querySelector('[data-ai-pending]');
    let pending = [];

    // Fort Vale Files go through the same skills your AI uses, so your file permissions apply.
    fromFortVale.hidden = !(abilities.has('files_search') && abilities.has('files_read'));

    function drawPending() {
        pendingRow.replaceChildren(...chips(pending, true).children);
        pendingRow.hidden = !pending.length;
    }

    function addPending(file) {
        if (pending.length >= MAX_FILES) { showError(`Up to ${MAX_FILES} files per message.`); return; }
        pending.push(file);
        drawPending();
    }

    async function attachFromComputer(files) {
        showError('');
        for (const file of files) {
            const type = file.type || '';
            try {
                if (IMAGE_TYPES.includes(type)) {
                    if (file.size > MAX_IMAGE) { showError(`“${file.name}” is bigger than 5 MB.`); continue; }
                    addPending({ name: file.name, type, source: 'computer', image: true, dataUrl: await asDataUrl(file) });
                } else if (isText(type, file.name)) {
                    addPending({ name: file.name, type: type || 'text/plain', source: 'computer', text: cut(await file.text()) });
                } else {
                    showError(`“${file.name}” can’t be read here. Attach text files (txt, csv, md, code…) or images (png, jpg, gif, webp).`);
                }
            } catch {
                showError(`Couldn’t read “${file.name}”.`);
            }
        }
    }

    // After a reload the page has only each image's reference: load your stored
    // images, and Fort Vale Files images again (with your permissions), before asking.
    async function restoreImages() {
        const missing = history.flatMap((message) => message.attachments || [])
            .filter((file) => file.image && !file.dataUrl && (file.image_id || (file.source === 'fortvale' && file.file_id)));
        await Promise.all(missing.map(async (file) => {
            try {
                const response = await fetch(file.image_id
                    ? chat.dataset.imageUrl.replace('{id}', file.image_id)
                    : chat.dataset.fileRawUrl.replace('{id}', file.file_id));
                if (response.ok) file.dataUrl = await asDataUrl(new Blob([await response.blob()], { type: file.type }));
            } catch {
                // Still sent as "[Image … was attached earlier]".
            }
        }));
    }

    async function attachFromFortVale(file) {
        showError('');
        try {
            if (IMAGE_TYPES.includes(file.type)) {
                if (file.size > MAX_IMAGE) { showError(`“${file.name}” is bigger than 5 MB.`); return; }
                const response = await fetch(chat.dataset.fileRawUrl.replace('{id}', file.id));
                if (!response.ok) throw new Error('not readable');
                const blob = new Blob([await response.blob()], { type: file.type });
                addPending({ name: file.name, type: file.type, source: 'fortvale', file_id: file.id, image: true, dataUrl: await asDataUrl(blob) });
            } else {
                const result = await runSkill('files_read', { file: file.id });
                if (!result.ok) { showError(result.summary); return; }
                addPending({ name: file.name, type: file.type, source: 'fortvale', file_id: file.id, text: cut(result.data?.text || '') });
            }
        } catch {
            showError(`Couldn’t attach “${file.name}”.`);
        }
    }

    let searchTimer = null;
    async function searchFortVale() {
        const words = fileSearch.value.trim();
        if (!words) {
            const hint = document.createElement('li');
            hint.className = 'muted small ai-file-none';
            hint.textContent = 'Type part of a file name.';
            fileResults.replaceChildren(hint);
            return;
        }
        const result = await runSkill('files_search', { search: words });
        if (fileSearch.value.trim() !== words) return; // a newer search is on its way
        const files = result.ok ? (result.data?.files || []) : [];
        if (!files.length) {
            const none = document.createElement('li');
            none.className = 'muted small ai-file-none';
            none.textContent = result.ok ? 'No files match.' : result.summary;
            fileResults.replaceChildren(none);
            return;
        }
        fileResults.replaceChildren(...files.map((file) => {
            const item = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'ai-file-choice';
            const name = document.createElement('strong');
            name.textContent = file.name;
            const where = document.createElement('span');
            where.textContent = file.folder || '';
            button.append(name, where);
            button.addEventListener('click', async () => { closeAttach(); await attachFromFortVale(file); input.focus(); });
            item.append(button);
            return item;
        }));
    }

    function closeAttach() {
        attachMenu.hidden = true;
        filePicker.hidden = true;
        attachButton.setAttribute('aria-expanded', 'false');
    }

    attachButton.addEventListener('click', () => {
        const opening = attachMenu.hidden && filePicker.hidden;
        closeAttach();
        if (opening) { closeMenu(); attachMenu.hidden = false; attachButton.setAttribute('aria-expanded', 'true'); }
    });
    chat.querySelector('[data-ai-attach-computer]').addEventListener('click', () => { closeAttach(); fileInput.click(); });
    fromFortVale.addEventListener('click', () => {
        attachMenu.hidden = true;
        filePicker.hidden = false;
        fileSearch.value = '';
        fileSearch.focus();
        searchFortVale();
    });
    fileSearch.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(searchFortVale, 250); });
    fileInput.addEventListener('change', async () => { await attachFromComputer([...fileInput.files]); fileInput.value = ''; input.focus(); });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-ai-attach], [data-ai-attach-menu], [data-ai-file-picker]')) closeAttach();
    });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !(attachMenu.hidden && filePicker.hidden)) { closeAttach(); attachButton.focus(); } });

    // Dropping files on the message box attaches them.
    const composeWrap = form.parentElement;
    composeWrap.addEventListener('dragover', (event) => { if (event.dataTransfer?.types.includes('Files')) { event.preventDefault(); composeWrap.classList.add('is-over'); } });
    composeWrap.addEventListener('dragleave', () => composeWrap.classList.remove('is-over'));
    composeWrap.addEventListener('drop', (event) => {
        if (!event.dataTransfer?.files.length) return;
        event.preventDefault();
        composeWrap.classList.remove('is-over');
        attachFromComputer([...event.dataTransfer.files]);
    });

    // ---------- Calling skills yourself: type "/" ----------
    // Typing "/" at the start of the message opens the menu; every letter after
    // it narrows the list. ↑ ↓ move, Enter or Tab picks, Esc closes.

    const entries = [
        ...skills.abilities.map((skill) => ({ kind: 'skill', ...skill })),
        ...skills.recipes.map((recipe) => ({ kind: 'recipe', ...recipe })),
    ];
    let shown = [];
    let selected = 0;
    let dismissed = false; // Esc closed the menu for this "/…" text

    // The menu is for "/" plus a skill name: once there's a space or a new line,
    // it's an ordinary message (e.g. "/var/log is full").
    const query = () => (/^\/[^\s]*$/.test(input.value) && !dismissed ? input.value.slice(1) : null);

    function closeMenu() {
        menu.hidden = true;
        input.removeAttribute('aria-activedescendant');
    }

    // Best matches first: the start of the name or title, then a word inside, then the description.
    function matches(words) {
        if (!words) return entries;
        const rank = (entry) => {
            const name = entry.name.toLowerCase();
            const title = entry.title.toLowerCase();
            if (name.startsWith(words) || title.startsWith(words)) return 0;
            if (name.includes(words) || title.includes(words)) return 1;
            if (words.split(/\s+/).every((word) => `${name} ${title} ${entry.description.toLowerCase()}`.includes(word))) return 2;
            return 9;
        };
        return entries.map((entry) => [rank(entry), entry]).filter(([score]) => score < 9).sort((a, b) => a[0] - b[0]).map(([, entry]) => entry);
    }

    function showMenu() {
        const words = query();
        if (words === null || busy()) { closeMenu(); return; }
        skillForm.hidden = true;
        shown = matches(words.toLowerCase().trim()).slice(0, 40);
        selected = Math.min(selected, Math.max(shown.length - 1, 0));
        menuHead.textContent = words.trim() ? `Skills and recipes matching “${words.trim()}”` : 'Skills and recipes: keep typing to narrow them down';

        menuList.replaceChildren(...shown.map((entry, index) => {
            const item = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.id = `skill-option-${index}`;
            button.className = 'ai-skill-choice';
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', index === selected ? 'true' : 'false');
            const title = document.createElement('strong');
            title.textContent = entry.title;
            const meta = document.createElement('small');
            meta.textContent = entry.kind === 'recipe' ? 'Recipe' : (entry.changes ? `/${entry.name} · changes things` : `/${entry.name}`);
            const about = document.createElement('span');
            about.textContent = entry.description;
            button.append(title, meta, about);
            button.addEventListener('mousedown', (event) => event.preventDefault()); // keep focus in the message box
            button.addEventListener('click', () => { selected = index; pick(); });
            item.append(button);
            return item;
        }));
        if (!shown.length) {
            const item = document.createElement('li');
            item.className = 'muted small ai-skill-none';
            item.textContent = entries.length ? 'No skill or recipe matches. Press Enter to send this as a message, or delete letters to see more.' : 'No skills are available to you.';
            menuList.replaceChildren(item);
        }
        menu.hidden = false;
        if (shown.length) {
            input.setAttribute('aria-activedescendant', `skill-option-${selected}`);
            menuList.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
        }
    }

    function move(step) {
        if (!shown.length) return;
        selected = (selected + step + shown.length) % shown.length;
        showMenu();
    }

    function pick() {
        const entry = shown[selected];
        if (!entry) return;
        closeMenu();
        openForm(entry);
    }

    input.addEventListener('keydown', (event) => {
        if (!menu.hidden) {
            if (event.key === 'ArrowDown') { event.preventDefault(); move(1); return; }
            if (event.key === 'ArrowUp') { event.preventDefault(); move(-1); return; }
            if (((event.key === 'Enter' && !event.shiftKey) || event.key === 'Tab') && shown.length) { event.preventDefault(); pick(); return; }
            if (event.key === 'Escape') { event.preventDefault(); dismissed = true; closeMenu(); return; }
        }
        if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); form.requestSubmit(); }
    });
    input.addEventListener('input', () => {
        selected = 0;
        if (!input.value.startsWith('/') || input.value === '/') dismissed = false;
        showMenu();
    });
    input.addEventListener('blur', () => setTimeout(() => { if (document.activeElement !== input) closeMenu(); }, 150));
    input.addEventListener('focus', showMenu);

    function field(name, schema, required) {
        const label = document.createElement('label');
        label.className = 'field';
        const caption = document.createElement('span');
        caption.textContent = required ? `${name} (required)` : name;
        let control;
        if (schema.enum || schema.type === 'boolean') {
            control = document.createElement('select');
            const options = schema.enum || ['yes', 'no'];
            control.append(new Option('', ''), ...options.map((value) => new Option(value, value)));
        } else if (schema.type === 'object' || (schema.maxLength || 0) > 500) {
            control = document.createElement('textarea');
            control.rows = 3;
            if (schema.type === 'object') control.placeholder = '{"name": "value"}';
        } else {
            control = document.createElement('input');
            control.type = schema.type === 'integer' ? 'number' : 'text';
            if (schema.type === 'array') control.placeholder = 'separate with commas';
        }
        control.name = name;
        control.dataset.type = schema.type || 'string';
        if (required) control.required = true;
        label.append(caption, control);
        if (schema.description) {
            const help = document.createElement('small');
            help.className = 'muted';
            help.textContent = schema.description;
            label.append(help);
        }
        return label;
    }

    function valuesOf(target) {
        const values = {};
        for (const control of target.querySelectorAll('[name]')) {
            const raw = control.value.trim();
            if (raw === '') continue;
            values[control.name] = {
                integer: () => Number.parseInt(raw, 10),
                number: () => Number(raw),
                boolean: () => raw === 'yes',
                array: () => raw.split(',').map((part) => part.trim()).filter(Boolean),
                object: () => parseInput(raw),
            }[control.dataset.type]?.() ?? raw;
        }
        return values;
    }

    function openForm(entry) {
        closeMenu();
        input.value = '';
        const heading = document.createElement('p');
        heading.innerHTML = '<strong></strong> <span class="muted small"></span>';
        heading.querySelector('strong').textContent = entry.title;
        heading.querySelector('span').textContent = entry.kind === 'recipe' ? 'Recipe: your AI follows these instructions' : (entry.changes ? 'Runs as you and changes things' : 'Runs as you');
        const fields = document.createElement('div');
        fields.className = 'field-row field-row-2';
        if (entry.kind === 'recipe') {
            for (const [name, definition] of Object.entries(entry.arguments || {})) {
                fields.append(field(name, { type: 'string', description: definition.description }, definition.required));
            }
        } else {
            const required = entry.schema.required || [];
            for (const [name, schema] of Object.entries(entry.schema.properties || {})) fields.append(field(name, schema, required.includes(name)));
        }
        const actions = document.createElement('div');
        actions.className = 'form-actions';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'btn';
        cancel.textContent = 'Cancel';
        cancel.addEventListener('click', () => { skillForm.hidden = true; input.focus(); });
        const go = document.createElement('button');
        go.type = 'submit';
        go.className = 'btn btn-primary';
        go.textContent = entry.kind === 'recipe' ? 'Send to my AI' : 'Run';
        actions.append(cancel, go);
        skillForm.replaceChildren(heading, fields, actions);
        skillForm.hidden = false;
        skillForm.onsubmit = async (event) => {
            event.preventDefault();
            if (busy()) { showError('Wait for the current answer to finish.'); return; }
            const values = valuesOf(skillForm);
            skillForm.hidden = true;
            if (entry.kind === 'recipe') {
                const { body } = await post(chat.dataset.recipeUrl.replace('{name}', encodeURIComponent(entry.name)), { arguments: values });
                if (!body.ok) { showError(body.summary || 'That recipe couldn’t be used.'); return; }
                converse(body.data.instructions);
                return;
            }
            const result = await runSkill(entry.name, values);
            const message = resultMessage(entry.name, result, { by: 'you' });
            history.push(message);
            skillNote(message);
            await save([message], null);
        };
        skillForm.querySelector('input, select, textarea')?.focus();
    }
})();

// "Your AIs": presets fill in the form, and Test connection lists the models.
document.querySelectorAll('[data-ai-connection-form]').forEach((form) => {
    const field = (name) => form.querySelector(`[data-ai-${name}]`);
    field('preset')?.addEventListener('change', (event) => {
        const option = event.target.selectedOptions[0];
        if (!option?.value) return;
        field('base-url').value = option.value;
        field('provider').value = option.dataset.provider;
        if (!field('name').value) field('name').value = option.dataset.name;
    });

    field('test').addEventListener('click', async () => {
        const result = field('test-result');
        const base = field('base-url').value.replace(/\/+$/, '');
        const key = field('api-key').value || field('api-key').dataset.savedKey || '';
        const anthropic = field('provider').value === 'anthropic';
        const headers = anthropic
            ? { 'x-api-key': key, 'anthropic-version': '2023-06-01', 'anthropic-dangerous-direct-browser-access': 'true' }
            : (key ? { Authorization: `Bearer ${key}` } : {});
        result.textContent = 'Connecting…';
        try {
            const response = await fetch(`${base}/models`, { headers });
            if (!response.ok) {
                const hint = !key && !/localhost|127\.0\.0\.1/.test(base) ? ' — add your API key first' : (response.status === 401 || response.status === 403 ? ' (check the API key)' : '');
                throw new Error(`answered ${response.status}${hint}`);
            }
            const models = ((await response.json()).data || []).map((model) => model.id).sort();
            if (!models.length) { result.textContent = 'Connected, but there are no models yet (e.g. run “ollama pull qwen2.5:7b”).'; return; }
            const select = field('model-select');
            const current = select.value;
            select.replaceChildren(...models.map((id) => new Option(id, id, false, id === current)));
            result.textContent = `Connected: ${models.length} ${models.length === 1 ? 'model' : 'models'}. Pick one and save.`;
        } catch (failure) {
            result.textContent = failure instanceof TypeError
                ? `Couldn’t reach ${base}. Is it running, and does it allow this page (CORS)?`
                : `It ${failure.message}.`;
        }
    });
});
