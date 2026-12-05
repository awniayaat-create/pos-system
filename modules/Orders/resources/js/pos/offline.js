/**
 * Lets the cashier screen start without the server: a service worker keeps
 * the built assets and the last copy of this screen's page. The page's own
 * data (catalog, session) comes from the IndexedDB snapshot when it is newer.
 *
 * The worker's URL carries the build version, so a new deploy installs a
 * new worker that drops the old assets.
 */
export async function registerOffline(version) {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return false;
    try {
        await navigator.serviceWorker.register(`/pos-sw.js?v=${encodeURIComponent(version ?? '1')}`, { scope: '/pos/' });
        const registration = await navigator.serviceWorker.ready;
        // An Inertia visit loads this screen without a full page load: ask the worker to keep a copy of it.
        registration.active?.postMessage({ type: 'cache-page', url: location.href });
        return true;
    } catch {
        return false;
    }
}
