// Kotak keluar offline: presensi dan jurnal yang dikirim tanpa sinyal disimpan di HP,
// lalu terkirim sendiri saat sinyal kembali (event online, saat halaman dibuka, atau saat tab kembali aktif).
// Hanya form bertanda data-outbox yang ikut. Waktu pengambilan dicatat agar jam presensi tetap jujur.
// Dimuat terpisah dari app.js, hanya di halaman yang punya form data-outbox atau antrean tersisa.
export const OUTBOX_KEY = 'jurnalin-outbox';

const outbox = {
    read() { try { return JSON.parse(localStorage.getItem(OUTBOX_KEY) || '[]'); } catch (e) { return []; } },
    write(items) {
        try {
            if (items.length) localStorage.setItem(OUTBOX_KEY, JSON.stringify(items)); else localStorage.removeItem(OUTBOX_KEY);
            return true;
        } catch (e) { return false; }
    },
    queue(form, submitter) {
        const data = new FormData(form, submitter || undefined);
        const fields = [];
        for (const [k, v] of data.entries()) if (typeof v === 'string') fields.push([k, v]);
        fields.push(['captured_at', new Date().toISOString()]);
        const items = this.read();
        items.push({ id: Date.now() + '-' + Math.random().toString(36).slice(2, 7), action: form.action, label: form.dataset.outbox, fields });
        if (!this.write(items)) { this.say('Penyimpanan HP penuh. Kiriman belum bisa disimpan, coba lagi saat ada sinyal.'); return false; }
        this.render();
        return true;
    },
    say(text) { const el = document.querySelector('[data-outbox-status]'); if (el) { el.textContent = text; el.hidden = !text; } },
    render(extra = '') {
        const items = this.read();
        const text = items.length ? `${items.length} kiriman (${[...new Set(items.map((i) => i.label))].join(', ')}) menunggu sinyal. Akan terkirim otomatis.` : '';
        this.say([text, extra].filter(Boolean).join(' '));
    },
    sending: false,
    async flush() {
        if (this.sending || !navigator.onLine) return;
        let items = this.read();
        if (!items.length) { this.render(); return; }
        this.sending = true;
        const notes = [];
        for (const item of [...items]) {
            const body = new FormData();
            item.fields.forEach(([k, v]) => body.append(k, v));
            try {
                const res = await fetch(item.action, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Outbox': '1' } });
                if (res.status === 419 || res.status === 401) { notes.push('Masuk lagi untuk mengirim kiriman yang tertunda.'); break; }
                const json = await res.json().catch(() => ({}));
                items = items.filter((i) => i.id !== item.id);
                this.write(items);
                notes.push(res.ok ? `${item.label} terkirim.` : `${item.label} gagal: ${json.message || 'periksa lagi isiannya'}.`);
            } catch (e) { break; }
        }
        this.sending = false;
        this.render(notes.join(' '));
    },
};

export function startOutbox() {
    window.jurnalinOutbox = outbox;
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.outbox || navigator.onLine || e.defaultPrevented) return;
        e.preventDefault();
        if (outbox.queue(form, e.submitter)) form.dispatchEvent(new CustomEvent('outbox-queued', { bubbles: true }));
    });
    window.addEventListener('online', () => outbox.flush());
    document.addEventListener('visibilitychange', () => { if (!document.hidden) outbox.flush(); });
    outbox.render();
    outbox.flush();
}
