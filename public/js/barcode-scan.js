// Barcode and QR scanning for stock. A [data-scan] input takes a code typed
// or sent by a handheld scanner (they type the code and press Enter); its
// camera button reads codes with the phone's camera where the browser can
// (BarcodeDetector: Chrome and Edge, Android).
//   data-scan="count"  – a stocktake: adds 1 to the counted box of that SKU.
//   data-scan="lookup" – stock list: opens the item with that SKU.
//   data-scan="submit" – visitor pass on the reception tablet: sends the form.
(function () {
    const formats = ['qr_code', 'ean_13', 'ean_8', 'code_128', 'code_39', 'upc_a', 'upc_e', 'itf', 'data_matrix'];

    const say = (box, text, kind = '') => {
        const out = box.querySelector('[data-scan-message]');
        out.textContent = text;
        out.className = 'scan-message ' + kind;
    };

    const handle = (box, raw) => {
        const code = raw.trim();
        if (!code) return;
        if (box.dataset.scan === 'submit') {
            box.querySelector('[data-scan-field]').value = code;
            // requestSubmit checks the form first, such as the agree box.
            if (box.requestSubmit) { box.requestSubmit(); } else { box.submit(); }
            return;
        }
        if (box.dataset.scan === 'lookup') {
            const form = box.closest('form') || box.querySelector('form');
            form.elements.q.value = code;
            if (!form.elements.scan) {
                const flag = document.createElement('input');
                flag.type = 'hidden';
                flag.name = 'scan';
                flag.value = '1';
                form.append(flag);
            }
            form.submit();
            return;
        }
        const input = [...document.querySelectorAll('input[data-sku]')].find((el) => el.dataset.sku.toLowerCase() === code.toLowerCase());
        if (!input) {
            say(box, `${code} isn’t on this stocktake.`, 'is-error');
            return;
        }
        input.value = String((parseInt(input.value, 10) || 0) + 1);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        const row = input.closest('tr');
        row.scrollIntoView({ block: 'center', behavior: 'smooth' });
        row.classList.remove('scan-hit');
        void row.offsetWidth;
        row.classList.add('scan-hit');
        say(box, `${input.getAttribute('aria-label').replace(/^Counted /, '')}: ${input.value} counted. Remember to save.`);
    };

    document.querySelectorAll('[data-scan]').forEach((box) => {
        const field = box.querySelector('[data-scan-field]');
        field.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            handle(box, field.value);
            if (box.dataset.scan !== 'submit') field.value = '';
        });

        const button = box.querySelector('[data-scan-camera]');
        if (!button) return;
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices?.getUserMedia) {
            button.hidden = true;
            return;
        }

        const video = box.querySelector('video');
        let stream = null;
        let lastCode = '';
        let lastAt = 0;
        const stop = () => {
            stream?.getTracks().forEach((track) => track.stop());
            stream = null;
            video.hidden = true;
            button.textContent = 'Scan with camera';
        };

        button.addEventListener('click', async () => {
            if (stream) { stop(); return; }
            try {
                const detector = new BarcodeDetector({ formats: (await BarcodeDetector.getSupportedFormats()).filter((f) => formats.includes(f)) });
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                video.srcObject = stream;
                video.hidden = false;
                await video.play();
                button.textContent = 'Stop camera';
                const look = async () => {
                    if (!stream) return;
                    try {
                        const [found] = await detector.detect(video);
                        // The same code seen again within 2 seconds is the same scan.
                        if (found && (found.rawValue !== lastCode || Date.now() - lastAt > 2000)) {
                            lastCode = found.rawValue;
                            lastAt = Date.now();
                            navigator.vibrate?.(60);
                            handle(box, found.rawValue);
                            if (box.dataset.scan !== 'count') { stop(); return; }
                        }
                    } catch (e) {}
                    setTimeout(look, 250);
                };
                look();
            } catch (e) {
                stop();
                say(box, 'The camera couldn’t be opened. Check the browser’s camera permission, or type the code.', 'is-error');
            }
        });
    });
})();
