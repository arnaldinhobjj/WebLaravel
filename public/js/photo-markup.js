// Drawing on photos before they upload: arrows, circles and a pen, to show
// exactly where the problem is. Any file input marked data-photo-markup offers
// it for each picture chosen; other files pass straight through. The drawing is
// flattened into the picture, so what is saved is what everyone sees.
(function () {
    const EDITABLE = ['image/jpeg', 'image/png', 'image/webp'];
    const MAX_SIDE = 2400;
    const COLOURS = { red: '#e02424', yellow: '#facc15', white: '#ffffff' };

    let dialog;
    const build = () => {
        dialog = document.createElement('dialog');
        dialog.className = 'dialog photo-markup';
        dialog.setAttribute('aria-labelledby', 'photo-markup-title');
        dialog.innerHTML = `
            <div class="dialog-head">
                <h2 id="photo-markup-title">Draw on the photo</h2>
                <span class="muted small" data-pm-count></span>
            </div>
            <div class="photo-markup-tools" role="toolbar" aria-label="Drawing tools">
                <button type="button" class="btn btn-sm" data-pm-tool="arrow" aria-pressed="true">Arrow</button>
                <button type="button" class="btn btn-sm" data-pm-tool="circle" aria-pressed="false">Circle</button>
                <button type="button" class="btn btn-sm" data-pm-tool="pen" aria-pressed="false">Pen</button>
                <span class="photo-markup-colours">
                    <button type="button" class="photo-markup-swatch" data-pm-colour="red" aria-label="Red" aria-pressed="true"></button>
                    <button type="button" class="photo-markup-swatch" data-pm-colour="yellow" aria-label="Yellow" aria-pressed="false"></button>
                    <button type="button" class="photo-markup-swatch" data-pm-colour="white" aria-label="White" aria-pressed="false"></button>
                </span>
                <button type="button" class="btn btn-sm" data-pm-undo disabled>Undo</button>
            </div>
            <div class="photo-markup-stage"><canvas data-pm-canvas aria-label="Photo to draw on"></canvas></div>
            <div class="form-actions photo-markup-actions">
                <button type="button" class="btn" data-pm-skip>Use without drawing</button>
                <button type="button" class="btn btn-primary" data-pm-done>Use this photo</button>
            </div>`;
        document.body.append(dialog);
    };

    const loadImage = (file) => new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('not an image')); };
        img.src = url;
    });

    const drawShape = (ctx, shape, scale) => {
        ctx.strokeStyle = COLOURS[shape.colour];
        ctx.fillStyle = COLOURS[shape.colour];
        ctx.lineWidth = Math.max(3, 6 * scale);
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        const [a, b] = [shape.points[0], shape.points[shape.points.length - 1]];
        ctx.beginPath();
        if (shape.tool === 'pen') {
            shape.points.forEach((p, i) => (i ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y)));
            ctx.stroke();
        } else if (shape.tool === 'circle') {
            ctx.ellipse((a.x + b.x) / 2, (a.y + b.y) / 2, Math.abs(b.x - a.x) / 2 || 1, Math.abs(b.y - a.y) / 2 || 1, 0, 0, Math.PI * 2);
            ctx.stroke();
        } else {
            const angle = Math.atan2(b.y - a.y, b.x - a.x);
            const head = Math.max(18, 30 * scale);
            ctx.moveTo(a.x, a.y);
            ctx.lineTo(b.x, b.y);
            ctx.stroke();
            ctx.beginPath();
            ctx.moveTo(b.x, b.y);
            ctx.lineTo(b.x - head * Math.cos(angle - Math.PI / 7), b.y - head * Math.sin(angle - Math.PI / 7));
            ctx.lineTo(b.x - head * Math.cos(angle + Math.PI / 7), b.y - head * Math.sin(angle + Math.PI / 7));
            ctx.closePath();
            ctx.fill();
        }
    };

    // One photo: resolves with the drawn-on file, or the original if nothing was drawn or they skipped.
    const editOne = (file, position, total) => new Promise((resolve) => {
        loadImage(file).then((img) => {
            if (!dialog) build();
            const canvas = dialog.querySelector('[data-pm-canvas]');
            const ctx = canvas.getContext('2d');
            const ratio = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
            canvas.width = Math.round(img.naturalWidth * ratio);
            canvas.height = Math.round(img.naturalHeight * ratio);
            const scale = Math.max(canvas.width, canvas.height) / 1200;
            const shapes = [];
            let current = null;
            let tool = 'arrow';
            let colour = 'red';
            const undo = dialog.querySelector('[data-pm-undo]');
            const redraw = () => {
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                [...shapes, current].filter(Boolean).forEach((shape) => drawShape(ctx, shape, scale));
                undo.disabled = shapes.length === 0;
            };
            const at = (event) => {
                const box = canvas.getBoundingClientRect();
                return { x: (event.clientX - box.left) * (canvas.width / box.width), y: (event.clientY - box.top) * (canvas.height / box.height) };
            };
            const press = (selector, attr, value) => dialog.querySelectorAll(selector).forEach((b) => b.setAttribute('aria-pressed', String(b.getAttribute(attr) === value)));

            dialog.querySelector('[data-pm-count]').textContent = total > 1 ? `Photo ${position} of ${total}` : '';
            press('[data-pm-tool]', 'data-pm-tool', tool);
            press('[data-pm-colour]', 'data-pm-colour', colour);
            redraw();

            const controller = new AbortController();
            const on = (el, type, fn) => el.addEventListener(type, fn, { signal: controller.signal });
            dialog.querySelectorAll('[data-pm-tool]').forEach((b) => on(b, 'click', () => { tool = b.dataset.pmTool; press('[data-pm-tool]', 'data-pm-tool', tool); }));
            dialog.querySelectorAll('[data-pm-colour]').forEach((b) => on(b, 'click', () => { colour = b.dataset.pmColour; press('[data-pm-colour]', 'data-pm-colour', colour); }));
            on(undo, 'click', () => { shapes.pop(); redraw(); });
            on(canvas, 'pointerdown', (event) => {
                event.preventDefault();
                canvas.setPointerCapture(event.pointerId);
                current = { tool, colour, points: [at(event)] };
            });
            on(canvas, 'pointermove', (event) => {
                if (!current) return;
                if (current.tool === 'pen') current.points.push(at(event));
                else current.points[1] = at(event);
                redraw();
            });
            const lift = () => {
                if (current && current.points.length > 1) shapes.push(current);
                current = null;
                redraw();
            };
            on(canvas, 'pointerup', lift);
            on(canvas, 'pointercancel', lift);

            const finish = (useDrawing) => {
                controller.abort();
                dialog.close();
                if (!useDrawing || shapes.length === 0) { resolve(file); return; }
                const type = file.type === 'image/png' ? 'image/png' : 'image/jpeg';
                canvas.toBlob((blob) => {
                    if (!blob) { resolve(file); return; }
                    const name = type === 'image/jpeg' ? file.name.replace(/\.(png|webp)$/i, '.jpg') : file.name;
                    resolve(new File([blob], name, { type, lastModified: Date.now() }));
                }, type, 0.9);
            };
            on(dialog.querySelector('[data-pm-done]'), 'click', () => finish(true));
            on(dialog.querySelector('[data-pm-skip]'), 'click', () => finish(false));
            // Escape keeps the photo as it was.
            on(dialog, 'cancel', (event) => { event.preventDefault(); finish(false); });
            dialog.showModal();
        }).catch(() => resolve(file));
    });

    // Every chosen file, with the pictures drawn on (or not) one after another.
    const edit = async (files) => {
        const list = [...files];
        const pictures = list.filter((file) => EDITABLE.includes(file.type));
        if (!pictures.length || typeof HTMLDialogElement === 'undefined') return list;
        const out = [];
        let position = 0;
        for (const file of list) {
            out.push(EDITABLE.includes(file.type) ? await editOne(file, ++position, pictures.length) : file);
        }
        return out;
    };
    const toFileList = (files) => {
        const transfer = new DataTransfer();
        files.forEach((file) => transfer.items.add(file));
        return transfer.files;
    };

    window.FortValePhotoMarkup = { edit, toFileList };

    // Plain file fields in a form (drop zones that upload at once call edit() themselves).
    document.querySelectorAll('input[type=file][data-photo-markup]:not([data-drop-input])').forEach((input) => {
        input.addEventListener('change', async () => {
            if (!input.files.length) return;
            const edited = await edit(input.files);
            input.files = toFileList(edited);
        });
    });
})();
