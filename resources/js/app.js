import Alpine from 'alpinejs';

window.Alpine = Alpine;

// Theme Manager (light / dark / system)
window.b40Theme = {
    init() {
        const saved = localStorage.getItem('b40_theme') || 'system';
        this.apply(saved);
    },
    apply(mode) {
        localStorage.setItem('b40_theme', mode);
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        const isDark = mode === 'dark' || (mode === 'system' && prefersDark);
        document.documentElement.classList.toggle('dark', isDark);
    },
    toggle() {
        const isDark = document.documentElement.classList.contains('dark');
        this.apply(isDark ? 'light' : 'dark');
    },
};
window.b40Theme.init();

// Optional subtle Web Audio chime (only active if user explicitly enables sounds)
window.b40Sound = {
    enabled: localStorage.getItem('b40_sound') === '1',
    toggle() {
        this.enabled = !this.enabled;
        localStorage.setItem('b40_sound', this.enabled ? '1' : '0');
        return this.enabled;
    },
    chime(freq = 660, duration = 0.09) {
        if (!this.enabled || typeof AudioContext === 'undefined') return;
        try {
            const ctx = new AudioContext();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.08, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + duration);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + duration);
        } catch (_) {}
    },
};

// Auxiliary IndexedDB queue for unstable mobile connections (never primary DB!)
window.b40OfflineQueue = {
    dbName: 'b40_offline_ops_v1',
    storeName: 'pending_scores',
    openDb() {
        return new Promise((resolve, reject) => {
            if (!('indexedDB' in window)) return reject(new Error('IndexedDB no disponible'));
            const req = indexedDB.open(this.dbName, 1);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains(this.storeName)) {
                    db.createObjectStore(this.storeName, { keyPath: 'operation_uuid' });
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    },
    async enqueue(item) {
        const db = await this.openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(this.storeName, 'readwrite');
            tx.objectStore(this.storeName).put(item);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    },
    async list() {
        const db = await this.openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(this.storeName, 'readonly');
            const req = tx.objectStore(this.storeName).getAll();
            req.onsuccess = () => resolve((req.result || []).sort((a, b) => a.created_at - b.created_at));
            req.onerror = () => reject(req.error);
        });
    },
    async remove(opUuid) {
        const db = await this.openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(this.storeName, 'readwrite');
            tx.objectStore(this.storeName).delete(opUuid);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    },
    async clearAll() {
        try {
            const db = await this.openDb();
            const tx = db.transaction(this.storeName, 'readwrite');
            tx.objectStore(this.storeName).clear();
        } catch (_) {}
    },
};

// Adaptive Poller (pauses when tab hidden, respects ETag & version)
window.b40CreatePoller = function ({ url, version = 1, intervalMs = 3500, onUpdate, onStatus }) {
    let timer = null;
    let currentVersion = version;
    let stopped = false;

    const tick = async () => {
        if (stopped || document.visibilityState === 'hidden') return;
        try {
            const res = await fetch(`${url}?version=${currentVersion}`, {
                headers: { Accept: 'application/json' },
            });
            if (res.status === 304) {
                onStatus?.('synced');
                return;
            }
            if (res.ok) {
                const data = await res.json();
                if (!data.unchanged && data.version !== currentVersion) {
                    currentVersion = data.version;
                    onUpdate?.(data);
                }
                onStatus?.('synced');
            }
        } catch (_) {
            onStatus?.('offline');
        }
    };

    const scheduleNext = () => {
        if (stopped) return;
        const delay = document.visibilityState === 'hidden' ? intervalMs * 4 : intervalMs;
        timer = setTimeout(async () => {
            await tick();
            scheduleNext();
        }, delay);
    };

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && !stopped) {
            tick();
        }
    });

    scheduleNext();

    return {
        stop() {
            stopped = true;
            if (timer) clearTimeout(timer);
        },
        syncNow: tick,
        setVersion(v) {
            currentVersion = v;
        },
    };
};

// Register PWA Service Worker
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

Alpine.start();
