// Passkeys: adding one in Settings ([data-passkey-register]) and signing in
// with one on the sign-in page ([data-passkey-login]). Talks to the
// laravel/passkeys routes in JSON.
(function () {
    const supported = window.PublicKeyCredential && navigator.credentials;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

    const fromB64 = (value) => {
        const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
        const padded = base64 + '='.repeat((4 - (base64.length % 4)) % 4);
        return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0)).buffer;
    };
    const toB64 = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

    const creationOptions = (o) => PublicKeyCredential.parseCreationOptionsFromJSON
        ? PublicKeyCredential.parseCreationOptionsFromJSON(o)
        : { ...o, challenge: fromB64(o.challenge), user: { ...o.user, id: fromB64(o.user.id) }, excludeCredentials: (o.excludeCredentials || []).map((c) => ({ ...c, id: fromB64(c.id) })) };
    const requestOptions = (o) => PublicKeyCredential.parseRequestOptionsFromJSON
        ? PublicKeyCredential.parseRequestOptionsFromJSON(o)
        : { ...o, challenge: fromB64(o.challenge), allowCredentials: (o.allowCredentials || []).map((c) => ({ ...c, id: fromB64(c.id) })) };

    const credentialJson = (credential) => {
        if (typeof credential.toJSON === 'function') return credential.toJSON();
        const r = credential.response;
        const response = { clientDataJSON: toB64(r.clientDataJSON) };
        if (r.attestationObject) {
            response.attestationObject = toB64(r.attestationObject);
            response.transports = r.getTransports ? r.getTransports() : [];
        }
        if (r.authenticatorData) response.authenticatorData = toB64(r.authenticatorData);
        if (r.signature) response.signature = toB64(r.signature);
        if (r.userHandle) response.userHandle = toB64(r.userHandle);
        return { id: credential.id, rawId: toB64(credential.rawId), type: credential.type, response, clientExtensionResults: credential.getClientExtensionResults() };
    };

    const send = (url, method, body) => fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
    });

    const firstError = async (response) => {
        try {
            const data = await response.json();
            return Object.values(data.errors || {})[0]?.[0] || data.message;
        } catch (e) {
            return null;
        }
    };

    document.querySelectorAll('[data-passkey-register]').forEach((form) => {
        const error = form.querySelector('[data-passkey-error]');
        if (!supported) {
            error.textContent = 'This browser can’t make passkeys.';
            form.querySelector('button').disabled = true;
            return;
        }
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            error.textContent = '';
            try {
                const optionsResponse = await send(form.dataset.optionsUrl, 'GET');
                if (optionsResponse.status === 423) {
                    window.location = form.dataset.confirmUrl;
                    return;
                }
                if (!optionsResponse.ok) throw new Error(await firstError(optionsResponse) || 'Couldn’t start adding a passkey.');
                const { options } = await optionsResponse.json();
                const credential = await navigator.credentials.create({ publicKey: creationOptions(options) });
                const saved = await send(form.action, 'POST', { name: form.elements.name.value, credential: credentialJson(credential) });
                if (!saved.ok) throw new Error(await firstError(saved) || 'Couldn’t save the passkey.');
                window.location.reload();
            } catch (e) {
                error.textContent = e.name === 'NotAllowedError' ? 'Cancelled, or the device didn’t allow it.' : e.message;
            }
        });
    });

    document.querySelectorAll('[data-passkey-login]').forEach((button) => {
        const error = document.querySelector('[data-passkey-error]');
        if (!supported) {
            button.hidden = true;
            return;
        }
        button.addEventListener('click', async () => {
            error.textContent = '';
            try {
                const optionsResponse = await send(button.dataset.optionsUrl, 'GET');
                if (!optionsResponse.ok) throw new Error(await firstError(optionsResponse) || 'Couldn’t start passkey sign-in.');
                const { options } = await optionsResponse.json();
                const credential = await navigator.credentials.get({ publicKey: requestOptions(options) });
                const remember = document.querySelector('input[name="remember"]')?.checked || false;
                const signedIn = await send(button.dataset.loginUrl, 'POST', { credential: credentialJson(credential), remember });
                if (!signedIn.ok) throw new Error(await firstError(signedIn) || 'That passkey didn’t work.');
                window.location = (await signedIn.json()).redirect;
            } catch (e) {
                error.textContent = e.name === 'NotAllowedError' ? 'Cancelled, or the device didn’t allow it.' : e.message;
            }
        });
    });
})();
