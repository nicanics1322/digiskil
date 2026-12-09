(function () {
  'use strict';

  const statusEl = document.getElementById('offlinePageStatus');
  const controls = Array.from(document.querySelectorAll('.offline-controls[data-module-id]'));

  function pageMessage(text, kind) {
    if (!statusEl) return;
    statusEl.textContent = text;
    statusEl.className = 'offline-page-status' + (kind ? ' ' + kind : '');
  }

  function setCardMessage(container, text, kind) {
    let message = container.querySelector('.offline-course-message');
    if (!message) {
      message = document.createElement('p');
      message.className = 'offline-course-message';
      message.setAttribute('aria-live', 'polite');
      container.appendChild(message);
    }
    message.textContent = text;
    if (kind) message.dataset.kind = kind;
  }

  async function registerOfflineShell() {
    if (!('serviceWorker' in navigator)) throw new Error('Offline saving needs a modern browser with service-worker support.');
    if (!window.isSecureContext) throw new Error('Offline saving requires a secure HTTPS connection. Open DigiSkil using its HTTPS address.');
    const registration = await navigator.serviceWorker.register(new URL('../sw.php?i=1', window.location.href), { scope: '../' });
    await navigator.serviceWorker.ready;
    return registration;
  }

  function versionedCacheUrl(url, version) {
    const parsed = new URL(url, window.location.href);
    parsed.searchParams.set('offline_v', version.slice(0, 20));
    return parsed.href;
  }

  async function storageCheck(bytes) {
    if (navigator.storage && navigator.storage.persist) {
      try { await navigator.storage.persist(); } catch (ignore) {}
    }
    if (navigator.storage && navigator.storage.estimate) {
      const estimate = await navigator.storage.estimate();
      const remaining = (estimate.quota || Infinity) - (estimate.usage || 0);
      if (bytes > remaining * 0.9) {
        throw new Error('There may not be enough free space on this device. Remove unused downloads or free device storage, then try again.');
      }
    }
  }

  async function downloadCourse(moduleId, container, button) {
    button.disabled = true;
    const originalLabel = button.textContent;
    const opened = container.querySelector('.offline-open-link');
    setCardMessage(container, 'Checking approval and preparing the course…');
    let cacheName = '';
    try {
      await registerOfflineShell();
      const response = await fetch(`offline_course_package.php?module_id=${encodeURIComponent(moduleId)}`, { credentials: 'same-origin', cache: 'no-store' });
      const data = await response.json().catch(() => ({}));
      if (!response.ok || !data.ok || !data.course) {
        const detail = Array.isArray(data.issues) ? '\n' + data.issues.join('\n') : '';
        throw new Error((data.error || 'The course package could not be prepared.') + detail);
      }

      const course = data.course;
      const assets = course.assets || [];
      const totalBytes = assets.reduce((sum, asset) => sum + (Number(asset.size) || 0), 0);
      await storageCheck(totalBytes);
      cacheName = `digiskil-course-${moduleId}-${String(course.version).slice(0, 16)}-${Date.now()}`;
      const cache = await caches.open(cacheName);
      const assetMap = {};
      let complete = 0;
      for (const asset of assets) {
        const assetUrl = new URL(asset.url, window.location.href);
        if (assetUrl.origin !== window.location.origin) throw new Error('A course resource is hosted on another site and cannot be saved offline.');
        setCardMessage(container, `Saving course files: ${complete + 1} of ${assets.length}…`);
        const fileResponse = await fetch(assetUrl.href, { credentials: 'same-origin', cache: 'no-store' });
        if (!fileResponse.ok) throw new Error(`Could not download “${asset.title || asset.filename || 'course file'}”. Check that the file is still on the server.`);
        const cacheUrl = versionedCacheUrl(assetUrl.href, course.version);
        await cache.put(cacheUrl, fileResponse.clone());
        assetMap[assetUrl.href] = cacheUrl;
        complete++;
      }

      course.assetMap = assetMap;
      course.cacheName = cacheName;
      course.savedAt = new Date().toISOString();
      const previous = await DigiSkilOffline.getCourse(moduleId);
      await DigiSkilOffline.saveCourse({ moduleId: Number(moduleId), course, cacheName, savedAt: course.savedAt });
      if (previous && previous.cacheName && previous.cacheName !== cacheName) await caches.delete(previous.cacheName);
      if (opened) opened.hidden = false;
      button.textContent = 'Update offline course';
      setCardMessage(container, `Saved on this device (${assets.length} files). Open the offline course before disconnecting to check that it loads.`, 'success');
      if (opened) opened.focus({ preventScroll: true });
      await checkCourseVersion(moduleId, container, button);
    } catch (error) {
      if (cacheName) await caches.delete(cacheName).catch(() => {});
      setCardMessage(container, error.message || 'The course could not be saved. Please try again.', 'error');
    } finally {
      button.disabled = false;
      if (button.textContent === 'Checking…') button.textContent = originalLabel;
    }
  }

  async function checkCourseVersion(moduleId, container, button) {
    const current = await DigiSkilOffline.getCourse(moduleId).catch(() => null);
    if (!current || !current.course || !navigator.onLine) return;
    try {
      const response = await fetch(`offline_course_package.php?module_id=${encodeURIComponent(moduleId)}&mode=version`, { credentials: 'same-origin', cache: 'no-store' });
      const data = await response.json();
      if (response.ok && data.ok && data.version && data.version !== current.course.version) {
        setCardMessage(container, 'A newer course version is available. Connect to the internet and choose Update offline course.', 'update');
        if (button) button.textContent = 'Update offline course';
      }
    } catch (ignore) {}
  }

  async function init() {
    try {
      await registerOfflineShell();
      if (navigator.onLine) pageMessage('Offline course storage is ready on this device. Connect to the internet before saving a course.', 'success');
    } catch (error) {
      pageMessage(error.message, 'error');
    }

    for (const container of controls) {
      const moduleId = Number(container.dataset.moduleId);
      const button = container.querySelector('.offline-download-button');
      const openLink = container.querySelector('.offline-open-link');
      if (!moduleId) continue;
      const saved = await DigiSkilOffline.getCourse(moduleId).catch(() => null);
      if (saved && saved.course) {
        if (openLink) openLink.hidden = false;
        if (button) button.textContent = 'Update offline course';
        const savedEvents = await DigiSkilOffline.listEvents(moduleId).catch(() => []);
        const pendingEvents = savedEvents.filter(event => event.status !== 'synced').length;
        if (pendingEvents) setCardMessage(container, `${pendingEvents} saved item${pendingEvents === 1 ? '' : 's'} waiting to sync when you reconnect.`, 'update');
        else setCardMessage(container, 'Course saved on this device. No offline work is waiting to sync.', 'success');
        checkCourseVersion(moduleId, container, button);
      }
      if (button) button.addEventListener('click', () => downloadCourse(moduleId, container, button));
    }
  }

  if (window.DigiSkilOffline) init();
})();