// U00 Onboarding (pembuka) sebelum halaman Masuk, mengikuti Figma U00 v2 (14 frame, sekitar 16,6 detik).
// Tiap pasangan: [jeda sebelum transisi (detik), durasi (detik), easing], dari frame ke frame berikutnya.
const EX = 'cubic-bezier(0.16, 1, 0.3, 1)';
const IO = 'cubic-bezier(0.76, 0, 0.24, 1)';
const WAKTU = [
    [0.5, 0.8, EX], [0.6, 0.9, EX], [0.5, 0.9, EX], [0.5, 0.8, EX], [0.6, 0.6, IO], [0.12, 0.55, IO], [0.15, 0.4, IO],
    [0.05, 0.9, EX], [0.9, 0.8, IO], [0.1, 0.9, EX], [0.8, 1.0, IO], [0.15, 0.9, EX], [0.15, 0.9, EX], [0.2, 0.9, EX],
];

function mulai() {
    const html = document.documentElement;
    const akar = document.getElementById('pembuka');
    if (!akar || !html.classList.contains('onb')) {
        akar?.remove();
        return;
    }

    try {
        sessionStorage.setItem('hk-pembuka', '1');
    } catch (e) {
        // Mode privat tanpa penyimpanan: tetap diputar.
    }

    const q = (s) => akar.querySelector(s);
    const qa = (s) => [...akar.querySelectorAll(s)];
    const halaman = (s) => [...document.querySelectorAll(`[data-onb="${s}"]`)];
    const bagian = [document.querySelector('aside'), document.querySelector('main')].filter(Boolean);
    const animasi = [];
    let selesai = false;

    bagian.forEach((b) => b.setAttribute('inert', ''));

    const gerak = (el, kf, durasi, easing) => {
        if (!el) return null;
        const a = el.animate(kf, { duration: durasi * 1000, easing, fill: 'forwards' });
        animasi.push(a);
        return a;
    };
    const tunggu = (detik) => new Promise((r) => setTimeout(r, detik * 1000));

    const angka = (n, d, e) => {
        const s = String(n).padStart(3, '0');
        qa('.pembuka-kolom').forEach((k, i) => gerak(k, { transform: `translateY(${-Number(s[i]) * 10}%)` }, d, e));
    };
    const bar = (persen, d, e) => gerak(q('.pembuka-bar-isi'), { width: `${Math.max(8, 1.6 * persen)}px` }, d, e);
    const kata = (teks, d, e) => {
        const k = q('.pembuka-kata');
        gerak(k, { opacity: 0, transform: 'translateY(-6px)' }, d * 0.35, e)?.finished.then(() => {
            k.textContent = teks;
            gerak(k, [{ opacity: 0, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], d * 0.65, e);
        }).catch(() => {});
    };
    const masuk = (els, d, e, geser = '24px') => els.forEach((el) => gerak(el, [{ opacity: 0, transform: `translateY(${geser})` }, { opacity: 1, transform: 'none' }], d, e));
    const keluar = (els, d, e) => els.forEach((el) => gerak(el, { opacity: 0 }, d, e));

    const langkah = [
        // 1 ke 2: brand, Lewati, kata, ticker, dan caption muncul.
        (d, e) => masuk([q('.pembuka-brand'), q('.pembuka-meta'), q('.pembuka-lewati'), q('.pembuka-kata'), q('.pembuka-ticker'), q('.pembuka-caption')], d, e, '8px'),
        // 2 ke 3, 3 ke 4, 4 ke 5: angka bergulir, bar memanjang, kata berganti.
        (d, e) => { angka(37, d, e); bar(37, d, e); kata('Menata kamar', d, e); },
        (d, e) => { angka(74, d, e); bar(74, d, e); kata('Menghitung tagihan', d, e); },
        (d, e) => { angka(100, d, e); bar(100, d, e); kata('Siap dipakai', d, e); },
        // 5 ke 6: semua memudar, bar menjadi garis selebar layar.
        (d, e) => {
            keluar([q('.pembuka-brand'), q('.pembuka-meta'), q('.pembuka-lewati'), q('.pembuka-kata'), q('.pembuka-ticker'), q('.pembuka-caption'), q('.pembuka-bar')], d * 0.6, e);
            gerak(q('.pembuka-angka'), { opacity: 0, transform: 'translateY(40px)' }, d, e);
            gerak(q('.pembuka-terang'), { opacity: 1 }, d, e);
            gerak(q('.pembuka-tirai'), [
                { opacity: 1, width: '160px', marginLeft: '-80px', height: '8px', marginTop: '-4px', borderRadius: '9999px' },
                { opacity: 1, width: '100vw', marginLeft: '-50vw', height: '3px', marginTop: '-1.5px', borderRadius: '0px' },
            ], d, e);
        },
        // 6 ke 7: tirai emas menutup penuh.
        (d, e) => gerak(q('.pembuka-tirai'), { height: '100vh', marginTop: '-50vh' }, d, e),
        // 7 ke 8, 8 ke 9: nama naik dari bawah, lalu tampil penuh dengan label.
        (d, e) => gerak(q('.pembuka-teks > span'), { transform: 'translateY(55%)' }, d, e),
        (d, e) => {
            gerak(q('.pembuka-teks > span'), { transform: 'translateY(0)' }, d, e);
            gerak(q('.pembuka-label'), [{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }], d, e);
        },
        // 9 ke 10: tirai tersapu ke atas, nama ikut pergi, logo kecil muncul.
        (d, e) => {
            gerak(q('.pembuka-tirai'), [{ clipPath: 'inset(0 0 0 0)' }, { clipPath: 'inset(0 0 100% 0)' }], d, e);
            gerak(q('.pembuka-nama'), { opacity: 0, transform: 'translate(-50%, -70%)' }, d, e);
            gerak(q('.pembuka-mark'), { opacity: 1 }, d, e);
        },
        // 10 ke 11: logo membesar.
        (d, e) => gerak(q('.pembuka-mark'), { transform: 'scale(1)' }, d, e),
        // 11 ke 12: halaman Masuk terbuka, logo pindah ke posisi logo halaman.
        (d, e) => {
            gerak(q('.pembuka-latar'), { opacity: 0 }, d, e);
            const tujuan = document.querySelector('[data-onb="logo"] img')?.getBoundingClientRect();
            const mark = q('.pembuka-mark');
            if (tujuan) {
                const dx = tujuan.left + tujuan.width / 2 - window.innerWidth / 2;
                const dy = tujuan.top + tujuan.height / 2 - window.innerHeight / 2;
                gerak(mark, { transform: `translate(${dx}px, ${dy}px) scale(${tujuan.width / 112})` }, d, e)?.finished.then(() => {
                    halaman('logo').forEach((l) => {
                        gerak(l, { opacity: 1 }, 0.01, 'linear');
                        l.querySelectorAll(':scope > span').forEach((s) => gerak(s, { opacity: 0 }, 0.01, 'linear'));
                    });
                    mark.style.visibility = 'hidden';
                }).catch(() => {});
            } else {
                gerak(mark, { opacity: 0 }, d, e);
            }
        },
        // 12 ke 13: judul baris 1. 13 ke 14: judul baris 2.
        (d, e) => {
            masuk(halaman('j1'), d, e);
            halaman('logo').forEach((l) => l.querySelectorAll(':scope > span').forEach((s) => gerak(s, { opacity: 1 }, d, e)));
        },
        (d, e) => masuk(halaman('j2'), d, e),
        // 14 ke halaman Masuk: area form meluncur dari kanan.
        (d, e) => halaman('form').forEach((f) => gerak(f, [{ opacity: 0, transform: 'translateX(40vw)' }, { opacity: 1, transform: 'none' }], d, e)),
    ];

    const akhiri = () => {
        if (selesai) return;
        selesai = true;
        html.classList.remove('onb');
        akar.remove();
        animasi.forEach((a) => a.cancel());
        bagian.forEach((b) => b.removeAttribute('inert'));
        document.removeEventListener('keydown', tombol);
    };
    const tombol = (ev) => {
        if (ev.key === 'Escape') akhiri();
    };

    q('.pembuka-lewati').addEventListener('click', akhiri);
    document.addEventListener('keydown', tombol);

    (async () => {
        for (let i = 0; i < WAKTU.length; i++) {
            const [jeda, durasi, easing] = WAKTU[i];
            await tunggu(jeda);
            if (selesai) return;
            langkah[i](durasi, easing);
            await tunggu(durasi);
            if (selesai) return;
        }
        akhiri();
    })();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mulai);
} else {
    mulai();
}
