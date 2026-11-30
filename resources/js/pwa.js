/**
 * PWA Entry Point — Parent/Student Progressive Web App
 *
 * Loads Alpine.js for lightweight interactivity in Livewire v4 components.
 *
 * PWA Service Worker Rules (AGENTS.md / docs/11-ui-ux-guidelines.md):
 *  - Service Worker caches ONLY static app-shell assets (this JS, fonts, icons).
 *  - NEVER cache authenticated HTML pages or /api/v1/* JSON responses.
 *  - Offline attendance roster lives strictly in IndexedDB (minimal fields only).
 *  - IndexedDB is wiped on explicit user logout; preserved on 401/419 expiry.
 */

import Alpine from 'alpinejs';

window.Alpine = Alpine;
Alpine.start();

// Stage 6+: Import offline attendance sync module, service worker registration,
//           push notification handlers, and PWA install prompt logic.
