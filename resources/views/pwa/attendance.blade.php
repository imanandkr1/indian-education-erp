<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Teacher Offline Attendance — Indian Education ERP</title>
    <link rel="manifest" href="/manifest.webmanifest">
    @vite(['resources/css/pwa.css', 'resources/js/pwa.js'])
</head>
<body class="min-h-full font-sans antialiased">
    {{-- Safeguard #4: Strictly zero PII or Sanctum tokens embedded in server-rendered HTML --}}
    <div x-data="erpTeacherAttendance()" class="mx-auto max-w-3xl px-4 py-6 space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
            <div>
                <h1 class="text-lg font-bold tracking-tight">Teacher Offline Attendance</h1>
                <p class="text-xs text-slate-500">Static-only Service Worker · Minimal IndexedDB Queue · Server-Wins</p>
            </div>

            <div class="flex items-center gap-2">
                <span
                    class="inline-flex items-center rounded-full px-3 py-1.5 text-xs font-semibold"
                    :class="{
                        'bg-emerald-100 text-emerald-800': statusPill.tone === 'green',
                        'bg-amber-100 text-amber-800': statusPill.tone === 'amber',
                        'bg-blue-100 text-blue-800': statusPill.tone === 'blue',
                        'bg-rose-100 text-rose-800': statusPill.tone === 'red',
                    }"
                    x-text="statusPill.text"
                ></span>

                <template x-if="authenticated">
                    <button
                        type="button"
                        @click="requestLogout()"
                        class="erp-touch-btn rounded-lg border border-slate-300 px-3 text-xs font-medium hover:bg-slate-100 dark:border-slate-700"
                    >
                        Logout
                    </button>
                </template>
            </div>
        </header>

        <template x-if="!authenticated || reauthRequired">
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-base font-semibold" x-text="reauthRequired ? 'Session Expired — Re-authenticate (Offline Queue Preserved)' : 'Sign In to Teacher Attendance PWA'"></h2>
                <p class="mt-1 text-xs text-amber-700 dark:text-amber-300" x-show="reauthRequired">
                    HTTP 401/419 detected. Your queued offline attendance batches remain safe in IndexedDB and will resume syncing immediately after login.
                </p>

                <div class="mt-4 space-y-3" x-show="!requiresTwoFactor">
                    <input x-model="loginIdentifier" type="text" placeholder="Email or Phone" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <input x-model="loginPassword" type="password" placeholder="Password" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <button type="button" @click="submitLogin()" class="erp-touch-btn w-full rounded-lg bg-blue-700 px-4 text-sm font-semibold text-white">
                        Sign In via Sanctum
                    </button>
                </div>

                <div class="mt-4 space-y-3" x-show="requiresTwoFactor">
                    <input x-model="loginOtpCode" type="text" placeholder="6-digit Authenticator OTP" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <button type="button" @click="submitTwoFactor()" class="erp-touch-btn w-full rounded-lg bg-blue-700 px-4 text-sm font-semibold text-white">
                        Verify 2FA Code
                    </button>
                </div>

                <p class="mt-2 text-xs text-rose-600" x-text="authError" x-show="authError"></p>
            </section>
        </template>

        <template x-if="authenticated && !reauthRequired">
            <main class="space-y-4">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <select
                        class="erp-touch-btn rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-900"
                        :value="selectedSectionId"
                        @change="selectSection($event.target.value)"
                    >
                        <template x-for="sec in rosters" :key="sec.section_id">
                            <option :value="sec.section_id" x-text="sec.label"></option>
                        </template>
                    </select>

                    <input type="date" x-model="attendanceDate" class="erp-touch-btn rounded-lg border border-slate-300 px-3 text-sm dark:border-slate-700 dark:bg-slate-900">

                    <div class="flex gap-2">
                        <button type="button" @click="fetchOfflineRoster()" class="erp-touch-btn flex-1 rounded-lg border border-slate-300 px-3 text-xs font-semibold dark:border-slate-700">
                            Refresh Roster
                        </button>
                        <button type="button" @click="attemptSyncPending()" class="erp-touch-btn flex-1 rounded-lg bg-slate-800 px-3 text-xs font-semibold text-white">
                            Sync Now
                        </button>
                    </div>
                </div>

                <template x-if="activeSection">
                    <div class="rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                            <h2 class="font-semibold text-sm" x-text="activeSection.label"></h2>
                            <span class="text-xs text-slate-500" x-text="`${activeSection.students.length} students`"></span>
                        </div>

                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template x-for="stu in activeSection.students" :key="stu.student_enrollment_id">
                                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                                    <div>
                                        <p class="text-sm font-medium" x-text="stu.full_name"></p>
                                        <p class="text-xs text-slate-500" x-text="`Roll: ${stu.roll_number || '—'}`"></p>
                                    </div>
                                    <div class="flex gap-1.5">
                                        <template x-for="st in ['present', 'absent', 'late']" :key="st">
                                            <button
                                                type="button"
                                                @click="marksMap[stu.student_enrollment_id] = st"
                                                class="erp-touch-btn rounded-lg px-3 text-xs font-semibold capitalize transition"
                                                :class="marksMap[stu.student_enrollment_id] === st
                                                    ? (st === 'absent' ? 'bg-rose-600 text-white' : (st === 'late' ? 'bg-amber-600 text-white' : 'bg-emerald-600 text-white'))
                                                    : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'"
                                                x-text="st"
                                            ></button>
                                        </template>
                                    </div>
                                </li>
                            </template>
                        </ul>

                        <div class="border-t border-slate-200 p-4 dark:border-slate-800">
                            <button type="button" @click="queueActiveSectionBatch()" class="erp-touch-btn w-full rounded-lg bg-blue-700 px-4 text-sm font-semibold text-white">
                                Save & Queue Attendance Batch (Offline-Ready)
                            </button>
                        </div>
                    </div>
                </template>
            </main>
        </template>

        <section x-show="failedConflicts.length > 0" class="rounded-xl border border-rose-300 bg-rose-50 p-4 dark:border-rose-800 dark:bg-rose-950/40">
            <h3 class="text-sm font-semibold text-rose-900 dark:text-rose-200">Failed Sync Drawer (Server-Wins Conflicts)</h3>
            <ul class="mt-2 space-y-2">
                <template x-for="conflict in failedConflicts" :key="conflict.local_batch_key">
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white p-3 text-xs shadow-xs dark:bg-slate-900">
                        <div>
                            <p class="font-semibold" x-text="`${conflict.local_batch_key} — ${conflict.reason_code}`"></p>
                            <p class="text-slate-600 dark:text-slate-400" x-text="conflict.message"></p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-if="conflict.attendance_session_id">
                                <div class="flex items-center gap-1.5">
                                    <input
                                        type="text"
                                        x-model="correctionReasons[conflict.local_batch_key]"
                                        placeholder="Correction reason..."
                                        class="erp-touch-btn rounded border border-slate-300 px-2 text-xs dark:border-slate-700 dark:bg-slate-800"
                                    >
                                    <button type="button" @click="requestCorrectionForConflict(conflict)" class="erp-touch-btn rounded bg-amber-600 px-3 font-semibold text-white">
                                        Request Correction
                                    </button>
                                </div>
                            </template>
                            <button type="button" @click="dismissConflict(conflict.local_batch_key)" class="erp-touch-btn rounded border border-slate-300 px-3 font-medium">
                                Dismiss
                            </button>
                        </div>
                    </li>
                </template>
            </ul>
        </section>

        <template x-if="logoutConfirmOpen">
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
                <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl dark:bg-slate-900">
                    <h3 class="text-base font-semibold">Unsynced Offline Attendance Queued</h3>
                    <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">
                        You have <span class="font-bold" x-text="pendingBatches.length"></span> unsynced batch(es). Logging out permanently wipes IndexedDB offline rosters and pending sync data on this device.
                    </p>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" @click="logoutConfirmOpen = false" class="erp-touch-btn rounded-lg border border-slate-300 px-4 text-xs font-medium">
                            Cancel & Sync First
                        </button>
                        <button type="button" @click="confirmLogoutAndWipe()" class="erp-touch-btn rounded-lg bg-rose-600 px-4 text-xs font-semibold text-white">
                            Logout & Wipe Device Store
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <p class="text-xs text-slate-500" x-text="statusMessage" x-show="statusMessage"></p>
    </div>
</body>
</html>
