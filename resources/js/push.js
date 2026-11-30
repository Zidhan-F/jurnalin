// Notifikasi push di HP. Dimuat terpisah dari app.js, hanya saat kartu "Notifikasi di HP" tampil.
function applicationKey(publicKey) {
    const pad = '='.repeat((4 - (publicKey.length % 4)) % 4);
    const raw = atob((publicKey + pad).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

async function post(url, body, csrf) {
    const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) });
    return res.json().catch(() => ({}));
}

export async function isOn() {
    const reg = await navigator.serviceWorker.ready;
    return Boolean(await reg.pushManager.getSubscription());
}

/** @returns {Promise<{on: boolean, note: string}>} */
export async function toggle(publicKey, csrf) {
    const reg = await navigator.serviceWorker.ready;
    const current = await reg.pushManager.getSubscription();
    if (current) {
        await post('/push/berhenti', { endpoint: current.endpoint }, csrf);
        await current.unsubscribe();
        return { on: false, note: 'Notifikasi dimatikan di perangkat ini.' };
    }
    if (await Notification.requestPermission() !== 'granted') {
        return { on: false, note: 'Izin notifikasi ditolak. Ubah lewat ikon gembok di bilah alamat.' };
    }
    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: applicationKey(publicKey) });
    const json = await post('/push/langganan', sub.toJSON(), csrf);
    return { on: true, note: json.message || 'Notifikasi aktif di perangkat ini.' };
}
