/**
 * PWA Entry Point — Resilient Offline Attendance PWA (Stage 8)
 *
 * Security & Lifecycle Guarantees (AGENTS.md Rule 7 · docs/11-ui-ux-guidelines.md §4.3):
 *  - Minimal non-PII offline rosters ({ student_enrollment_id, student_id, roll_number, full_name }) live strictly in IndexedDB.
 *  - Every queued batch carries client-generated UUID v4 `client_sync_id`.
 *  - HTTP 401 / 419 pauses sync retries, preserves all IndexedDB pending batches, and prompts inline re-login.
 *  - Explicit logout warns when unsynced batches remain and wipes ALL IndexedDB offline stores cleanly.
 */

import Alpine from 'alpinejs';

const IDB_NAME = 'erp_teacher_attendance_v1';
const IDB_VERSION = 1;
const STORE_ROSTERS = 'rosters';
const STORE_PENDING = 'pending_batches';
const STORE_CONFLICTS = 'failed_conflicts';
const TOKEN_STORAGE_KEY = 'erp_pwa_sanctum_token';

function openAttendanceDb() {
    return new Promise((resolve, reject) => {
        const req = window.indexedDB.open(IDB_NAME, IDB_VERSION);
        req.onupgradeneeded = (event) => {
            const db = event.target.result;
            if (!db.objectStoreNames.contains(STORE_ROSTERS)) {
                db.createObjectStore(STORE_ROSTERS, { keyPath: 'section_id' });
            }
            if (!db.objectStoreNames.contains(STORE_PENDING)) {
                db.createObjectStore(STORE_PENDING, { keyPath: 'local_batch_key' });
            }
            if (!db.objectStoreNames.contains(STORE_CONFLICTS)) {
                db.createObjectStore(STORE_CONFLICTS, { keyPath: 'local_batch_key' });
            }
        };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    });
}

async function idbGetAll(storeName) {
    const db = await openAttendanceDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(storeName, 'readonly');
        const req = tx.objectStore(storeName).getAll();
        req.onsuccess = () => resolve(req.result || []);
        req.onerror = () => reject(req.error);
    });
}

async function idbPut(storeName, record) {
    const db = await openAttendanceDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(storeName, 'readwrite');
        tx.objectStore(storeName).put(record);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
}

async function idbDelete(storeName, key) {
    const db = await openAttendanceDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(storeName, 'readwrite');
        tx.objectStore(storeName).delete(key);
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
}

async function wipeAllIndexedDbStores() {
    const db = await openAttendanceDb();
    return new Promise((resolve, reject) => {
        const tx = db.transaction([STORE_ROSTERS, STORE_PENDING, STORE_CONFLICTS], 'readwrite');
        tx.objectStore(STORE_ROSTERS).clear();
        tx.objectStore(STORE_PENDING).clear();
        tx.objectStore(STORE_CONFLICTS).clear();
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
}

function sanitizeMinimalRosterSection(sec) {
    return {
        section_id: Number(sec.section_id),
        campus_id: Number(sec.campus_id),
        label: String(sec.label || ''),
        students: Array.isArray(sec.students)
            ? sec.students.map((st) => ({
                  student_enrollment_id: Number(st.student_enrollment_id),
                  student_id: Number(st.student_id),
                  roll_number: st.roll_number ?? null,
                  full_name: String(st.full_name || ''),
              }))
            : [],
    };
}

function generateClientSyncUuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}

export function createTeacherAttendanceComponent() {
    return {
        online: window.navigator.onLine,
        token: window.localStorage.getItem(TOKEN_STORAGE_KEY) || '',
        authenticated: false,
        reauthRequired: false,
        requiresTwoFactor: false,
        challengeToken: '',
        loginIdentifier: '',
        loginPassword: '',
        loginOtpCode: '',
        authError: '',
        syncing: false,
        statusMessage: '',
        rosters: [],
        pendingBatches: [],
        failedConflicts: [],
        failedDrawerOpen: false,
        correctionReasons: {},
        logoutConfirmOpen: false,
        selectedSectionId: null,
        attendanceDate: new Date().toISOString().slice(0, 10),
        attendanceMode: 'daily',
        marksMap: {},
        backoffAttempt: 0,
        retryTimerId: null,

        async init() {
            this.registerServiceWorker();
            window.addEventListener('online', () => {
                this.online = true;
                this.attemptSyncPending();
            });
            window.addEventListener('offline', () => {
                this.online = false;
            });

            await this.reloadIndexedDbState();
            this.authenticated = this.token.length > 0;

            if (this.authenticated && this.online) {
                await this.fetchOfflineRoster();
                await this.attemptSyncPending();
            }
        },

        registerServiceWorker() {
            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.register('/sw.js', { scope: '/pwa/' }).catch(() => {});
            }
        },

        async reloadIndexedDbState() {
            this.rosters = await idbGetAll(STORE_ROSTERS);
            this.pendingBatches = await idbGetAll(STORE_PENDING);
            this.failedConflicts = await idbGetAll(STORE_CONFLICTS);

            if (this.rosters.length > 0 && !this.selectedSectionId) {
                this.selectSection(this.rosters[0].section_id);
            }
        },

        get statusPill() {
            if (this.failedConflicts.length > 0) {
                return { text: `Action Required · ${this.failedConflicts.length} Server Conflict(s)`, tone: 'red' };
            }
            if (this.reauthRequired) {
                return { text: `Session Expired (401) · ${this.pendingBatches.length} Preserved Offline`, tone: 'amber' };
            }
            if (this.syncing) {
                return { text: 'Syncing...', tone: 'blue' };
            }
            if (!this.online || this.pendingBatches.length > 0) {
                return { text: `${this.online ? 'Online' : 'Offline'} · ${this.pendingBatches.length} Batches Queued`, tone: 'amber' };
            }
            return { text: 'Online · Synced', tone: 'green' };
        },

        get activeSection() {
            return this.rosters.find((r) => Number(r.section_id) === Number(this.selectedSectionId)) || null;
        },

        selectSection(sectionId) {
            this.selectedSectionId = Number(sectionId);
            const nextMap = {};
            const section = this.activeSection;
            if (section) {
                section.students.forEach((st) => {
                    nextMap[st.student_enrollment_id] = 'present';
                });
            }
            this.marksMap = nextMap;
        },

        async submitLogin() {
            this.authError = '';
            try {
                const res = await fetch('/api/v1/auth/login', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({
                        identifier: this.loginIdentifier,
                        password: this.loginPassword,
                        device_name: 'Teacher Offline PWA',
                    }),
                });
                const json = await res.json();
                if (!res.ok) {
                    this.authError = json.message || 'Authentication failed.';
                    return;
                }
                if (json.data?.requires_2fa) {
                    this.requiresTwoFactor = true;
                    this.challengeToken = json.data.challenge_token;
                    return;
                }
                await this.completeAuthentication(json.data.token);
            } catch {
                this.authError = 'Network unreachable. Try again once connected.';
            }
        },

        async submitTwoFactor() {
            this.authError = '';
            const res = await fetch('/api/v1/auth/2fa/verify', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    challenge_token: this.challengeToken,
                    otp_code: this.loginOtpCode,
                }),
            });
            const json = await res.json();
            if (!res.ok) {
                this.authError = json.message || '2FA verification failed.';
                return;
            }
            this.requiresTwoFactor = false;
            this.challengeToken = '';
            this.loginOtpCode = '';
            await this.completeAuthentication(json.data.token);
        },

        async completeAuthentication(newToken) {
            this.token = newToken;
            window.localStorage.setItem(TOKEN_STORAGE_KEY, newToken);
            this.authenticated = true;
            this.reauthRequired = false;
            this.loginPassword = '';
            this.backoffAttempt = 0;

            await this.fetchOfflineRoster();
            await this.attemptSyncPending();
        },

        async fetchOfflineRoster() {
            if (!this.token) return;
            const res = await fetch('/api/v1/attendance/offline-roster', {
                headers: { Authorization: `Bearer ${this.token}`, Accept: 'application/json' },
            });
            if (res.status === 401 || res.status === 419) {
                this.reauthRequired = true;
                return;
            }
            if (!res.ok) return;
            const json = await res.json();
            const sections = Array.isArray(json.data?.sections) ? json.data.sections : [];
            for (const sec of sections) {
                await idbPut(STORE_ROSTERS, sanitizeMinimalRosterSection(sec));
            }
            await this.reloadIndexedDbState();
        },

        async queueActiveSectionBatch() {
            const section = this.activeSection;
            if (!section) return;

            const batchKey = `sec${section.section_id}-${this.attendanceDate}-${this.attendanceMode}`;
            const batchPayload = {
                local_batch_key: batchKey,
                client_sync_id: generateClientSyncUuid(),
                campus_id: section.campus_id,
                section_id: section.section_id,
                attendance_date: this.attendanceDate,
                attendance_mode: this.attendanceMode,
                timetable_slot_id: null,
                records: section.students.map((st) => ({
                    student_enrollment_id: st.student_enrollment_id,
                    status: this.marksMap[st.student_enrollment_id] || 'present',
                })),
                queued_at: new Date().toISOString(),
            };

            await idbPut(STORE_PENDING, batchPayload);
            await this.reloadIndexedDbState();
            this.statusMessage = `Queued ${batchKey} locally in IndexedDB.`;

            if (this.online && !this.reauthRequired) {
                await this.attemptSyncPending();
            }
        },

        async attemptSyncPending() {
            if (this.syncing || !this.online || !this.token || this.reauthRequired) {
                return;
            }

            const queued = await idbGetAll(STORE_PENDING);
            if (queued.length === 0) return;

            this.syncing = true;
            try {
                // Group pending batches by campus_id while reusing each batch's client_sync_id
                for (const batch of queued) {
                    const res = await fetch('/api/v1/attendance/offline-sync', {
                        method: 'POST',
                        headers: {
                            Authorization: `Bearer ${this.token}`,
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                        },
                        body: JSON.stringify({
                            client_sync_id: batch.client_sync_id,
                            campus_id: batch.campus_id,
                            batches: [
                                {
                                    local_batch_key: batch.local_batch_key,
                                    section_id: batch.section_id,
                                    attendance_date: batch.attendance_date,
                                    attendance_mode: batch.attendance_mode,
                                    timetable_slot_id: batch.timetable_slot_id,
                                    records: batch.records,
                                },
                            ],
                        }),
                    });

                    // Mandatory 401/419 safeguard: halt sync loop WITHOUT clearing IndexedDB!
                    if (res.status === 401 || res.status === 419) {
                        this.reauthRequired = true;
                        this.statusMessage = 'Session expired. Unsynced attendance preserved offline — sign in again to resume.';
                        return;
                    }

                    if (!res.ok) {
                        this.scheduleExponentialBackoff();
                        return;
                    }

                    const json = await res.json();
                    const conflicts = Array.isArray(json.data?.rejected_conflicts) ? json.data.rejected_conflicts : [];
                    for (const conflict of conflicts) {
                        await idbPut(STORE_CONFLICTS, {
                            ...conflict,
                            local_records: batch.records,
                        });
                    }
                    await idbDelete(STORE_PENDING, batch.local_batch_key);
                }

                this.backoffAttempt = 0;
                await this.reloadIndexedDbState();
                if (this.failedConflicts.length > 0) {
                    this.failedDrawerOpen = true;
                }
            } catch {
                this.scheduleExponentialBackoff();
            } finally {
                this.syncing = false;
            }
        },

        scheduleExponentialBackoff() {
            if (this.retryTimerId) {
                clearTimeout(this.retryTimerId);
            }
            const delayMs = Math.min(60000, Math.pow(2, this.backoffAttempt) * 2000);
            this.backoffAttempt += 1;
            this.retryTimerId = setTimeout(() => this.attemptSyncPending(), delayMs);
        },

        async dismissConflict(localBatchKey) {
            await idbDelete(STORE_CONFLICTS, localBatchKey);
            await this.reloadIndexedDbState();
        },

        async requestCorrectionForConflict(conflict) {
            if (!this.token || !conflict.attendance_session_id || !Array.isArray(conflict.local_records) || conflict.local_records.length === 0) {
                return;
            }
            const reason = (this.correctionReasons[conflict.local_batch_key] || '').trim() || 'Offline sync captured mark prior to server lock';
            const firstRec = conflict.local_records[0];
            const res = await fetch('/api/v1/attendance/post-lock-requests', {
                method: 'POST',
                headers: {
                    Authorization: `Bearer ${this.token}`,
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({
                    attendance_session_id: conflict.attendance_session_id,
                    student_enrollment_id: firstRec.student_enrollment_id,
                    proposed_status: firstRec.status,
                    maker_reason: reason,
                }),
            });
            if (res.status === 401 || res.status === 419) {
                this.reauthRequired = true;
                return;
            }
            if (res.ok) {
                this.statusMessage = `Submitted Maker-Checker correction request for ${conflict.local_batch_key}.`;
                await this.dismissConflict(conflict.local_batch_key);
            }
        },

        requestLogout() {
            if (this.pendingBatches.length > 0) {
                this.logoutConfirmOpen = true;
                return;
            }
            this.confirmLogoutAndWipe();
        },

        async confirmLogoutAndWipe() {
            try {
                if (this.token && this.online) {
                    await fetch('/api/v1/auth/logout', {
                        method: 'POST',
                        headers: { Authorization: `Bearer ${this.token}`, Accept: 'application/json' },
                    });
                }
            } catch {
                // Ignore network failure during explicit client logout wipe
            }

            await wipeAllIndexedDbStores();
            window.localStorage.removeItem(TOKEN_STORAGE_KEY);
            this.token = '';
            this.authenticated = false;
            this.reauthRequired = false;
            this.logoutConfirmOpen = false;
            this.rosters = [];
            this.pendingBatches = [];
            this.failedConflicts = [];
            this.selectedSectionId = null;
            this.marksMap = {};
        },
    };
}

window.Alpine = Alpine;
window.erpTeacherAttendance = createTeacherAttendanceComponent;
window.erpWipeAttendanceIndexedDb = wipeAllIndexedDbStores;
Alpine.start();
