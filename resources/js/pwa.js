// Pendaftaran service worker dan langganan notifikasi push (FR-26, FR-53).
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const kunciVapid = () => document.querySelector('meta[name="vapid-public-key"]')?.content ?? '';

function keUint8(base64) {
    const pad = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

async function daftar() {
    if (!('serviceWorker' in navigator)) return null;
    return navigator.serviceWorker.register('/sw.js', { scope: '/' });
}

async function status() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return 'tidak-didukung';
    if (Notification.permission === 'denied') return 'ditolak';
    const reg = await navigator.serviceWorker.getRegistration('/');
    const sub = reg ? await reg.pushManager.getSubscription() : null;
    if (!sub) return 'belum';
    // Langganan di browser bisa milik akun lain yang pernah masuk di perangkat ini, jadi dicocokkan bila halaman menyebut miliknya.
    const milik = document.querySelector('meta[name="hilwa-langganan"]');
    if (milik && window.crypto?.subtle) {
        const hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(sub.endpoint));
        const hex = [...new Uint8Array(hash)].map((b) => b.toString(16).padStart(2, '0')).join('');
        if (!milik.content.split(',').includes(hex)) return 'belum';
    }
    return 'aktif';
}

async function aktifkan() {
    const reg = await daftar();
    if (!reg || !kunciVapid()) throw new Error('Notifikasi belum bisa dipakai di perangkat ini.');
    const izin = await Notification.requestPermission();
    if (izin !== 'granted') throw new Error('Izin notifikasi ditolak. Buka pengaturan browser untuk mengizinkan.');
    const siap = await navigator.serviceWorker.ready;
    const sub = await siap.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keUint8(kunciVapid()) });
    const res = await fetch('/push/langganan', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify(sub.toJSON()),
    });
    if (!res.ok) throw new Error('Gagal menyimpan langganan notifikasi.');
    return 'aktif';
}

async function matikan() {
    const reg = await navigator.serviceWorker.getRegistration('/');
    const sub = reg ? await reg.pushManager.getSubscription() : null;
    if (!sub) return 'belum';
    await fetch('/push/langganan', {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify({ endpoint: sub.endpoint }),
    });
    await sub.unsubscribe();
    return 'belum';
}

window.hilwaPush = { status, aktifkan, matikan };
daftar();
