(function (global) {
  'use strict';

  const DB_NAME = 'digiskil-offline';
  const DB_VERSION = 1;
  const COURSE_STORE = 'courses';
  const EVENT_STORE = 'events';
  let dbPromise;

  function openDb() {
    if (dbPromise) return dbPromise;
    dbPromise = new Promise((resolve, reject) => {
      if (!('indexedDB' in global)) return reject(new Error('This browser does not support offline storage.'));
      const request = indexedDB.open(DB_NAME, DB_VERSION);
      request.onupgradeneeded = () => {
        const db = request.result;
        if (!db.objectStoreNames.contains(COURSE_STORE)) db.createObjectStore(COURSE_STORE, { keyPath: 'moduleId' });
        if (!db.objectStoreNames.contains(EVENT_STORE)) {
          const events = db.createObjectStore(EVENT_STORE, { keyPath: 'syncUuid' });
          events.createIndex('moduleId', 'moduleId', { unique: false });
        }
      };
      request.onsuccess = () => resolve(request.result);
      request.onerror = () => reject(request.error || new Error('Could not open offline storage.'));
      request.onblocked = () => reject(new Error('Close older DigiSkil tabs, then reload this page.'));
    });
    return dbPromise;
  }

  function requestResult(request) {
    return new Promise((resolve, reject) => {
      request.onsuccess = () => resolve(request.result);
      request.onerror = () => reject(request.error || new Error('Offline storage request failed.'));
    });
  }

  async function getCourse(moduleId) {
    const db = await openDb();
    const tx = db.transaction(COURSE_STORE, 'readonly');
    return requestResult(tx.objectStore(COURSE_STORE).get(Number(moduleId)));
  }

  async function saveCourse(record) {
    const db = await openDb();
    const tx = db.transaction(COURSE_STORE, 'readwrite');
    tx.objectStore(COURSE_STORE).put(record);
    return new Promise((resolve, reject) => {
      tx.oncomplete = () => resolve(record);
      tx.onerror = () => reject(tx.error || new Error('Could not save the course package.'));
      tx.onabort = () => reject(tx.error || new Error('Course package save was cancelled.'));
    });
  }

  async function listCourses() {
    const db = await openDb();
    const tx = db.transaction(COURSE_STORE, 'readonly');
    return requestResult(tx.objectStore(COURSE_STORE).getAll());
  }

  function makeUuid() {
    if (global.crypto && typeof global.crypto.randomUUID === 'function') return global.crypto.randomUUID();
    const bytes = new Uint8Array(16);
    global.crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
  }

  async function queueEvent(moduleId, type, payload) {
    const event = {
      syncUuid: makeUuid(),
      moduleId: Number(moduleId),
      type,
      payload,
      status: 'pending',
      createdAt: new Date().toISOString(),
      serverResult: null,
      lastError: ''
    };
    const db = await openDb();
    const tx = db.transaction(EVENT_STORE, 'readwrite');
    tx.objectStore(EVENT_STORE).put(event);
    await new Promise((resolve, reject) => {
      tx.oncomplete = resolve;
      tx.onerror = () => reject(tx.error || new Error('Could not save offline progress.'));
      tx.onabort = () => reject(tx.error || new Error('Could not save offline progress.'));
    });
    return event;
  }

  async function listEvents(moduleId) {
    const db = await openDb();
    const tx = db.transaction(EVENT_STORE, 'readonly');
    const index = tx.objectStore(EVENT_STORE).index('moduleId');
    return requestResult(index.getAll(Number(moduleId)));
  }

  async function updateEvent(syncUuid, changes) {
    const db = await openDb();
    return new Promise((resolve, reject) => {
      const tx = db.transaction(EVENT_STORE, 'readwrite');
      const store = tx.objectStore(EVENT_STORE);
      let updated = null;
      const get = store.get(syncUuid);
      get.onsuccess = () => {
        if (!get.result) return;
        updated = Object.assign(get.result, changes);
        store.put(updated);
      };
      tx.oncomplete = () => resolve(updated);
      tx.onerror = () => reject(tx.error || new Error('Could not update the saved result.'));
      tx.onabort = () => reject(tx.error || new Error('Could not update the saved result.'));
    });
  }

  async function syncModule(moduleId, onProgress) {
    const record = await getCourse(moduleId);
    if (!record || !record.course) throw new Error('This course is not saved on this device.');
    if (!global.navigator.onLine) return { synced: 0, pending: true, results: [] };
    const competencyOrder = new Map((record.course.competencies || []).map((competency, index) => [Number(competency.id), index]));
    const events = (await listEvents(moduleId)).filter(event => event.status !== 'synced').sort((a, b) => {
      const aLesson = a.type === 'lesson_completed' ? 0 : 1;
      const bLesson = b.type === 'lesson_completed' ? 0 : 1;
      if (aLesson !== bLesson) return aLesson - bLesson;
      if (a.type === 'quiz_submitted' && b.type === 'quiz_submitted') {
        const aOrder = competencyOrder.get(Number(a.payload && a.payload.competencyId)) ?? 999999;
        const bOrder = competencyOrder.get(Number(b.payload && b.payload.competencyId)) ?? 999999;
        if (aOrder !== bOrder) return aOrder - bOrder;
      }
      return String(a.createdAt).localeCompare(String(b.createdAt));
    });
    if (!events.length) return { synced: 0, pending: false, results: [] };

    const allResults = [];
    let synced = 0;
    for (let offset = 0; offset < events.length; offset += 50) {
      const batch = events.slice(offset, offset + 50);
      if (typeof onProgress === 'function') onProgress(`Sending saved work: ${Math.min(offset + batch.length, events.length)} of ${events.length}…`);
      const response = await fetch(record.course.syncUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': record.course.csrfToken || ''
        },
        body: JSON.stringify({ moduleId: Number(moduleId), events: batch.map(({ syncUuid, type, payload }) => ({ syncUuid, type, payload })) })
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok || !data.ok) throw new Error(data.error || `Sync failed (${response.status}).`);
      const resultById = new Map((data.results || []).map(result => [result.syncUuid, result]));
      allResults.push(...(data.results || []));
      for (const event of batch) {
        const result = resultById.get(event.syncUuid);
        if (result && result.ok) {
          await updateEvent(event.syncUuid, { status: 'synced', serverResult: result.result || null, lastError: '', syncedAt: new Date().toISOString() });
          synced++;
        } else if (result) {
          await updateEvent(event.syncUuid, { lastError: result.error || 'Could not sync this item.' });
        }
      }
    }
    record.course.lastSyncAt = new Date().toISOString();
    await saveCourse(record);
    const stillPending = (await listEvents(moduleId)).some(event => event.status !== 'synced');
    return { synced, pending: stillPending, results: allResults };
  }

  async function removeCourse(moduleId) {
    const record = await getCourse(moduleId);
    const db = await openDb();
    const tx = db.transaction(COURSE_STORE, 'readwrite');
    tx.objectStore(COURSE_STORE).delete(Number(moduleId));
    await new Promise((resolve, reject) => {
      tx.oncomplete = resolve;
      tx.onerror = () => reject(tx.error || new Error('Could not remove this course.'));
    });
    if (record && record.cacheName && 'caches' in global) await caches.delete(record.cacheName);
  }

  global.DigiSkilOffline = {
    openDb,
    getCourse,
    saveCourse,
    listCourses,
    queueEvent,
    listEvents,
    syncModule,
    removeCourse,
    uuid: makeUuid
  };
})(window);
