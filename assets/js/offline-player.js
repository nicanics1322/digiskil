(function () {
  'use strict';

  const app = document.getElementById('offlineCourseApp');
  const connectionLabel = document.getElementById('connectionLabel');
  const params = new URLSearchParams(location.search);
  const moduleId = Number(params.get('course') || 0);
  let record = null;
  let syncBusy = false;

  const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
  const assetUrl = url => (record && record.course.assetMap && record.course.assetMap[url]) || url;

  function setConnection() {
    const online = navigator.onLine;
    document.body.classList.toggle('is-online', online);
    if (connectionLabel) connectionLabel.textContent = online ? 'Internet connected' : 'Offline — saved work stays on this device';
    const dot = document.querySelector('.connection-dot');
    if (dot) dot.classList.toggle('online', online);
  }

  function markdownToSafeHtml(raw) {
    const lines = String(raw || '').replace(/\[ACTIVITY: SOCIAL_MEDIA_ACCOUNT_ORDER\]/g, '').split(/\r?\n/);
    const output = [];
    let list = '';
    const inline = text => esc(text).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/`([^`]+)`/g, '<code>$1</code>');
    function closeList() { if (list) { output.push(list === 'ol' ? '</ol>' : '</ul>'); list = ''; } }
    for (const line of lines) {
      const trimmed = line.trim();
      if (!trimmed) { closeList(); continue; }
      const heading = trimmed.match(/^(#{1,4})\s+(.+)$/);
      const bullet = trimmed.match(/^[-*•]\s+(.+)$/);
      const numbered = trimmed.match(/^\d+[.)]\s+(.+)$/);
      if (heading) { closeList(); const level = Math.min(4, heading[1].length + 1); output.push(`<h${level}>${inline(heading[2])}</h${level}>`); }
      else if (bullet || numbered) {
        const kind = numbered ? 'ol' : 'ul';
        if (list !== kind) { closeList(); output.push(`<${kind}>`); list = kind; }
        output.push(`<li>${inline((bullet || numbered)[1])}</li>`);
      } else { closeList(); output.push(`<p>${inline(trimmed)}</p>`); }
    }
    closeList();
    return output.join('');
  }

  function showFatal(message) {
    app.innerHTML = `<section class="offline-empty"><h1>Course unavailable on this device</h1><p>${esc(message)}</p><p>When you are online, open My Courses, request or download the approved course, and then reopen this page.</p><a class="offline-secondary-button" href="learner/modules.php">Go to My Courses (online)</a></section>`;
  }

  function allLessonsComplete(competency) {
    return competency.lessons.length > 0 && competency.lessons.every(lesson => record.course.completedLessonIds.includes(Number(lesson.id)));
  }

  function renderActivityMarker(lesson) {
    if (!String(lesson.body || '').includes('[ACTIVITY: SOCIAL_MEDIA_ACCOUNT_ORDER]')) return '';
    const steps = [
      { id: 4, text: 'Create a password' },
      { id: 1, text: 'Open Facebook' },
      { id: 5, text: 'Verify the account' },
      { id: 3, text: 'Enter your personal information' },
      { id: 2, text: 'Tap “Create New Account”' }
    ];
    return `<div class="offline-quick-check" data-order-activity="${lesson.id}"><h4>Interactive activity: Put the steps in the correct order</h4><p>Put the steps for creating an account in order. Choose the correct number for each step.</p><ol class="offline-activity-order">${steps.map(step => `<li data-step="${step.id}">${esc(step.text)} <label class="offline-muted">Order <select aria-label="Order for ${esc(step.text)}"><option value="">Choose</option>${[1,2,3,4,5].map(n => `<option value="${n}">${n}</option>`).join('')}</select></label></li>`).join('')}</ol><button class="offline-secondary-button" type="button" data-check-order="${lesson.id}">Check order</button><p class="offline-feedback" data-order-feedback="${lesson.id}" aria-live="polite"></p></div>`;
  }

  function renderPractice(lesson) {
    if (!lesson.practiceQuestions || !lesson.practiceQuestions.length) return '';
    return `<section class="offline-quick-check" data-practice="${lesson.id}"><h4>Practice / Quick Check</h4><p>Answer each question correctly before marking the lesson complete.</p>${lesson.practiceQuestions.map((question, index) => `<div class="offline-question" data-practice-question="${question.id}"><p>${index + 1}. ${esc(question.text)}</p>${question.options.map(option => `<label class="offline-answer"><input type="radio" name="practice-${question.id}" value="${option.id}" data-correct="${option.correct ? '1' : '0'}"><span>${esc(option.text)}</span></label>`).join('')}</div>`).join('')}<button class="offline-secondary-button" type="button" data-check-practice="${lesson.id}">Check answers</button><p class="offline-feedback" data-practice-feedback="${lesson.id}" aria-live="polite"></p></section>`;
  }

  function renderVideos(lesson) {
    const videos = lesson.videos || [];
    if (!videos.length) return '<div class="offline-callout">This lesson has no video file in the saved course. Connect to the internet and download an updated course package.</div>';
    return `<div class="offline-video-list"><h4>Video tutorial</h4>${videos.map((video, index) => `<div class="offline-video-item"><h4>${esc(video.title || video.filename || `Video ${index + 1}`)}</h4><video controls playsinline preload="metadata" data-offline-video="${lesson.id}" data-video-index="${index}" src="${esc(assetUrl(video.url))}"></video><p class="offline-muted">Saved on this device. You can replay this video while offline.</p></div>`).join('')}</div>`;
  }

  function renderMaterials(lesson) {
    const materials = lesson.materials || [];
    const visible = materials.filter(material => material.type === 'file' ? material.url && !['video/mp4','video/webm'].includes(material.mime) : true);
    if (!visible.length) return '';
    const items = visible.map(material => {
      if (material.onlineOnly) return `<div class="offline-material-entry"><strong>${esc(material.title)}</strong>${material.description ? `<p>${esc(material.description)}</p>` : ''}<p class="offline-muted">This external link requires an internet connection and is not part of the offline download.</p></div>`;
      const url = assetUrl(material.url);
      if (!url) return '';
      if (material.mime && material.mime.startsWith('image/')) return `<div class="offline-material-entry"><strong>${esc(material.title)}</strong><p>${esc(material.description || '')}</p><img src="${esc(url)}" alt="${esc(material.title)}"></div>`;
      if (material.mime === 'application/pdf') return `<div class="offline-material-entry"><strong>${esc(material.title)}</strong><p>${esc(material.description || '')}</p><iframe title="${esc(material.title)}" src="${esc(url)}" width="100%" height="480"></iframe><a href="${esc(url)}" download="${esc(material.filename)}">Download PDF</a></div>`;
      return `<div class="offline-material-entry"><a href="${esc(url)}" download="${esc(material.filename)}">${esc(material.title || material.filename || 'Download material')}</a>${material.description ? `<p>${esc(material.description)}</p>` : ''}</div>`;
    }).join('');
    return `<section class="offline-material-list"><h4>Lesson materials</h4>${items}</section>`;
  }

  function renderMainMedia(lesson) {
    if (lesson.contentType === 'pdf' && lesson.mediaUrl && lesson.mediaType === 'application/pdf') {
      return `<section class="offline-material-list"><h4>Lesson document</h4><iframe title="Lesson PDF" src="${esc(assetUrl(lesson.mediaUrl))}" width="100%" height="520"></iframe><a href="${esc(assetUrl(lesson.mediaUrl))}" download>Download PDF</a></section>`;
    }
    if (lesson.mediaUrl && lesson.mediaType && lesson.mediaType.startsWith('image/')) {
      return `<section class="offline-material-list"><h4>Lesson visual</h4><img src="${esc(assetUrl(lesson.mediaUrl))}" alt="Visual for ${esc(lesson.title)}"></section>`;
    }
    if (lesson.contentType === 'interactive' && lesson.mediaUrl) {
      return '<div class="offline-callout">This interactive page is not bundled for offline use. Ask your facilitator to add a local offline activity before downloading this course.</div>';
    }
    return '';
  }

  function renderLessonContent(competency, lesson, index) {
    const completed = record.course.completedLessonIds.includes(Number(lesson.id));
    const practiceDone = !(lesson.practiceQuestions && lesson.practiceQuestions.length);
    const videos = lesson.videos || [];
    const marker = String(lesson.body || '').includes('[ACTIVITY: SOCIAL_MEDIA_ACCOUNT_ORDER]');
    const requiresRead = videos.length === 0;
    const escapedId = Number(lesson.id);
    return `<article class="offline-lesson-card" data-active-lesson="${escapedId}">
      <div class="offline-lesson-heading"><span class="offline-badge ${completed ? '' : 'pending'}">${completed ? 'Completed' : 'Not completed'}</span><h3>${esc(lesson.title)}</h3></div>
      ${lesson.description ? `<p>${esc(lesson.description)}</p>` : ''}
      ${renderMainMedia(lesson)}
      <div class="offline-lesson-text">${markdownToSafeHtml(lesson.body)}</div>
      ${renderVideos(lesson)}
      ${renderMaterials(lesson)}
      ${marker ? renderActivityMarker(lesson) : ''}
      ${renderPractice(lesson)}
      ${requiresRead ? `<label class="offline-answer"><input type="checkbox" data-read-confirm="${escapedId}"><span>I reviewed the lesson content.</span></label>` : ''}
      <button type="button" class="offline-primary-button" data-complete-lesson="${escapedId}" ${completed ? 'disabled' : ''}>${completed ? 'Lesson complete' : 'Mark lesson complete'}</button>
      <p class="offline-muted">To complete this lesson, finish the video, check the activity (if shown), and answer all practice questions correctly.</p>
    </article>`;
  }

  function renderAssessment(competency) {
    const assessment = competency.assessment;
    if (!assessment) return '<p class="offline-callout">No assessment is available in the saved course.</p>';
    if (!allLessonsComplete(competency)) return '<p class="offline-callout">Complete all lessons in this skill before taking its competency check.</p>';
    if (assessment.questions.length === 0) return '<p class="offline-callout">This assessment has no questions in the saved course.</p>';
    return `<form class="offline-assessment" data-assessment="${assessment.id}" data-competency="${competency.id}">
      <h3>${esc(assessment.title)}</h3>
      ${assessment.instructions ? `<p>${esc(assessment.instructions)}</p>` : ''}
      <p class="offline-muted">Passing score: ${assessment.passingScore}% · ${assessment.questions.length} questions</p>
      ${assessment.questions.map((question, index) => `<div class="offline-question"><p>${index + 1}. ${esc(question.text)}</p>${question.options.map(option => `<label class="offline-answer"><input type="radio" name="assessment-${assessment.id}-${question.id}" value="${option.id}" required><span>${esc(option.text)}</span></label>`).join('')}</div>`).join('')}
      <button type="submit" class="offline-primary-button">Save assessment for later sync</button>
      <p class="offline-muted">Your answers are saved on this device and graded securely after you reconnect. The result and any certificate remain pending until sync succeeds.</p>
      <div class="offline-attempt-feedback" aria-live="polite"></div>
    </form>`;
  }

  function renderCompetency(competency) {
    const lessons = competency.lessons || [];
    const lessonNav = lessons.map((lesson, index) => `<button type="button" data-open-lesson="${lesson.id}" class="${record.course.completedLessonIds.includes(Number(lesson.id)) ? 'is-complete' : ''}" aria-current="${index === 0 ? 'true' : 'false'}">${esc(lesson.title)}</button>`).join('');
    const firstLesson = lessons[0];
    const firstPanel = firstLesson ? renderLessonContent(competency, firstLesson, 0) : '<p class="offline-empty">No lessons are included in this skill.</p>';
    return `<details class="offline-competency" open data-competency="${competency.id}">
      <summary><span>${esc(competency.title)}</span><span class="offline-muted">${lessons.length} lesson${lessons.length === 1 ? '' : 's'}</span></summary>
      <div class="offline-competency-body">
        <nav class="offline-lesson-nav" aria-label="Lessons in ${esc(competency.title)}">${lessonNav}</nav>
        <div class="offline-lesson-view" data-lesson-view="${competency.id}">${firstPanel}</div>
      </div>
      <div class="offline-assessment-area" data-assessment-area="${competency.id}">${renderAssessment(competency)}</div>
    </details>`;
  }

  function renderApp() {
    const course = record.course;
    app.innerHTML = `<section class="offline-course-hero">${course.imageUrl ? `<img class="offline-course-image" src="${esc(assetUrl(course.imageUrl))}" alt="">` : ''}<h1>${esc(course.title)}</h1><p>${esc(course.description || 'Saved course package — available on this device without an internet connection.')}</p><p class="offline-muted">Saved ${esc(new Date(record.savedAt || course.savedAt || course.downloadedAt).toLocaleString())} · Version ${esc(String(course.version || '').slice(0, 12))}</p></section>
      <div class="offline-toolbar"><button type="button" id="syncOfflineWork" class="offline-primary-button">Sync saved work</button><a href="learner/modules.php">My Courses (online)</a><span id="offlineSyncStatus" class="offline-sync-status" aria-live="polite"></span></div>
      <div id="offlineSyncResults" aria-live="polite"></div>
      ${(course.competencies || []).map(renderCompetency).join('') || '<div class="offline-empty">This course package has no competencies yet.</div>'}`;
    bindLessonControls();
    bindAssessmentForms();
    bindSyncButton();
    updateCompletionStates();
  }

  function findLesson(lessonId) {
    for (const competency of record.course.competencies || []) {
      const lesson = competency.lessons.find(item => Number(item.id) === Number(lessonId));
      if (lesson) return { competency, lesson };
    }
    return null;
  }

  function openLesson(competency, lesson) {
    const view = app.querySelector(`[data-lesson-view="${competency.id}"]`);
    if (!view) return;
    view.innerHTML = renderLessonContent(competency, lesson, 0);
    app.querySelectorAll(`[data-competency="${competency.id}"] .offline-lesson-nav button`).forEach(button => {
      button.setAttribute('aria-current', Number(button.dataset.openLesson) === Number(lesson.id) ? 'true' : 'false');
    });
    bindLessonControls(view);
  }

  function bindLessonControls(scope) {
    const root = scope || app;
    root.querySelectorAll('[data-open-lesson]').forEach(button => {
      if (button.dataset.bound) return;
      button.dataset.bound = '1';
      button.addEventListener('click', () => {
        const found = findLesson(button.dataset.openLesson);
        if (found) openLesson(found.competency, found.lesson);
      });
    });

    root.querySelectorAll('[data-check-practice]').forEach(button => {
      button.addEventListener('click', () => {
        const lessonId = Number(button.dataset.checkPractice);
        const found = findLesson(lessonId);
        if (!found) return;
        const feedback = root.querySelector(`[data-practice-feedback="${lessonId}"]`);
        const questions = found.lesson.practiceQuestions || [];
        const correct = questions.filter(question => {
          const selected = root.querySelector(`input[name="practice-${question.id}"]:checked`);
          return selected && selected.dataset.correct === '1';
        }).length;
        const complete = correct === questions.length;
        if (feedback) feedback.textContent = complete ? 'All correct! You can complete the lesson.' : `You got ${correct} of ${questions.length} correct. Review and try again.`;
        const card = root.querySelector(`[data-active-lesson="${lessonId}"]`);
        if (card) card.dataset.practiceDone = complete ? '1' : '0';
      });
    });

    root.querySelectorAll('[data-check-order]').forEach(button => {
      button.addEventListener('click', () => {
        const lessonId = Number(button.dataset.checkOrder);
        const list = root.querySelector(`[data-order-activity="${lessonId}"]`);
        const items = list ? Array.from(list.querySelectorAll('li')) : [];
        const correct = items.length === 5 && items.every(item => Number(item.querySelector('select').value) === Number(item.dataset.step));
        const feedback = root.querySelector(`[data-order-feedback="${lessonId}"]`);
        if (feedback) feedback.textContent = correct ? 'Correct order!' : 'Try again and check the order of the steps.';
        if (list) list.dataset.activityDone = correct ? '1' : '0';
      });
    });

    root.querySelectorAll('video[data-offline-video]').forEach(video => {
      video.addEventListener('error', () => {
        const note = document.createElement('p');
        note.className = 'offline-callout';
        note.textContent = 'This video file could not be played. Reconnect and update the downloaded course.';
        video.closest('.offline-video-item').appendChild(note);
      }, { once: true });
      video.addEventListener('ended', () => { video.dataset.watched = '1'; }, { once: true });
    });

    root.querySelectorAll('[data-complete-lesson]').forEach(button => {
      if (button.dataset.bound) return;
      button.dataset.bound = '1';
      button.addEventListener('click', async () => {
        const lessonId = Number(button.dataset.completeLesson);
        const found = findLesson(lessonId);
        if (!found) return;
        const card = button.closest('[data-active-lesson]');
        const videos = Array.from(card.querySelectorAll('video[data-offline-video]'));
        const videosDone = videos.length === 0 || videos.every(video => video.dataset.watched === '1');
        const practice = found.lesson.practiceQuestions || [];
        const practiceDone = practice.length === 0 || card.dataset.practiceDone === '1';
        const activity = card.querySelector('[data-order-activity]');
        const activityDone = !activity || activity.dataset.activityDone === '1';
        const readDone = !card.querySelector(`[data-read-confirm="${lessonId}"]`) || card.querySelector(`[data-read-confirm="${lessonId}"]`).checked;
        if (!videosDone || !practiceDone || !activityDone || !readDone) {
          const hint = card.querySelector('.offline-muted:last-of-type');
          if (hint) hint.textContent = 'Finish the video, complete any activity, answer every practice question correctly, and confirm you reviewed the lesson.';
          return;
        }
        if (record.course.completedLessonIds.includes(lessonId)) return;
        button.disabled = true;
        try {
          await DigiSkilOffline.queueEvent(moduleId, 'lesson_completed', { lessonId });
          record.course.completedLessonIds.push(lessonId);
          await DigiSkilOffline.saveCourse(record);
          updateCompletionStates();
          openLesson(found.competency, found.lesson);
          const status = document.getElementById('offlineSyncStatus');
          if (status) status.textContent = 'Lesson completion saved on this device.';
          if (navigator.onLine) syncWork();
        } catch (error) {
          button.disabled = false;
          alert(error.message || 'Could not save lesson progress on this device.');
        }
      });
    });
  }

  function updateCompletionStates() {
    for (const competency of record.course.competencies || []) {
      app.querySelectorAll(`[data-competency="${competency.id}"] .offline-lesson-nav button`).forEach(button => {
        const done = record.course.completedLessonIds.includes(Number(button.dataset.openLesson));
        button.classList.toggle('is-complete', done);
      });
      const area = app.querySelector(`[data-assessment-area="${competency.id}"]`);
      if (area) area.innerHTML = renderAssessment(competency);
    }
    bindAssessmentForms();
  }

  function bindAssessmentForms() {
    app.querySelectorAll('form[data-assessment]').forEach(form => {
      if (form.dataset.bound) return;
      form.dataset.bound = '1';
      form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const assessmentId = Number(form.dataset.assessment);
        const competencyId = Number(form.dataset.competency);
        const competency = record.course.competencies.find(item => Number(item.id) === competencyId);
        const assessment = competency && competency.assessment;
        if (!assessment) return;
        const answers = {};
        for (const question of assessment.questions) {
          const selected = form.querySelector(`input[name="assessment-${assessmentId}-${question.id}"]:checked`);
          if (selected) answers[String(question.id)] = Number(selected.value);
        }
        const submit = form.querySelector('button[type="submit"]');
        const feedback = form.querySelector('.offline-attempt-feedback');
        submit.disabled = true;
        try {
          await DigiSkilOffline.queueEvent(moduleId, 'quiz_submitted', { assessmentId, competencyId, answers });
          feedback.textContent = 'Saved on this device. Your answers will be graded when you reconnect.';
          submit.textContent = 'Assessment saved';
          if (navigator.onLine) await syncWork();
        } catch (error) {
          submit.disabled = false;
          feedback.textContent = error.message || 'Could not save the assessment on this device.';
        }
      });
    });
  }

  function renderSyncResults(results) {
    const target = document.getElementById('offlineSyncResults');
    if (!target) return;
    const items = results || [];
    const blocks = [];
    for (const item of items.filter(entry => !entry.ok && entry.error)) {
      blocks.push(`<div class="offline-callout">Sync note: ${esc(item.error)}</div>`);
    }
    for (const item of items.filter(entry => entry.ok && entry.result && entry.result.type === 'quiz_submitted')) {
      blocks.push(`<div class="offline-callout">${esc(item.result.title)}: ${item.result.score}% — ${item.result.passed ? 'Passed' : 'Not passed yet'}.${item.result.courseCertificateCode ? ` Course certificate: ${esc(item.result.courseCertificateCode)}.` : ''}</div>`);
    }
    if (blocks.length) target.innerHTML = blocks.join('');
  }

  async function syncWork() {
    if (syncBusy || !record || !navigator.onLine) return;
    syncBusy = true;
    const status = document.getElementById('offlineSyncStatus');
    const button = document.getElementById('syncOfflineWork');
    if (button) button.disabled = true;
    try {
      const result = await DigiSkilOffline.syncModule(moduleId, text => { if (status) status.textContent = text; });
      if (status) status.textContent = result.pending ? 'Some items are still waiting. Keep the course open and try again.' : (result.synced ? `${result.synced} saved item${result.synced === 1 ? '' : 's'} synchronized.` : 'Everything is synchronized.');
      renderSyncResults(result.results);
    } catch (error) {
      if (status) status.textContent = error.message || 'Could not sync. Your saved work remains on this device.';
    } finally {
      syncBusy = false;
      if (button) button.disabled = false;
    }
  }

  function bindSyncButton() {
    const button = document.getElementById('syncOfflineWork');
    if (button) button.addEventListener('click', syncWork);
  }

  async function showLibrary() {
    try {
      const courses = await DigiSkilOffline.listCourses();
      if (!courses.length) {
        app.innerHTML = `<section class="offline-empty"><h1>No courses saved yet</h1><p>Connect to the internet, sign in, and download an Admin-approved course from My Courses. After that, your course will appear here for offline use.</p><a class="offline-secondary-button" href="learner/modules.php">Go to My Courses</a></section>`;
        return;
      }
      app.innerHTML = `<section class="offline-course-hero"><h1>Your saved courses</h1><p>Open a course to continue learning. Saved progress and quiz answers stay on this device until you synchronize while online.</p></section><div class="offline-library-list">${courses.map(item => `<article class="offline-library-card"><div><h2>${esc(item.course.title)}</h2><p>${esc(item.course.description || 'Saved for offline learning')}</p><p class="offline-muted">Saved ${esc(new Date(item.savedAt || item.course.savedAt || item.course.downloadedAt).toLocaleString())}</p></div><div class="offline-library-actions"><a class="offline-primary-button" href="offline.html?course=${Number(item.moduleId)}">Open course</a><button type="button" class="offline-secondary-button" data-library-sync="${Number(item.moduleId)}" ${navigator.onLine ? '' : 'disabled'}>Sync saved work</button><span class="offline-muted" data-library-status="${Number(item.moduleId)}"></span></div></article>`).join('')}</div><p class="offline-muted"><a href="learner/modules.php">My Courses (online)</a></p>`;
      for (const item of courses) {
        const pending = (await DigiSkilOffline.listEvents(item.moduleId)).filter(event => event.status !== 'synced').length;
        const status = app.querySelector(`[data-library-status="${Number(item.moduleId)}"]`);
        if (status) status.textContent = pending ? `${pending} item${pending === 1 ? '' : 's'} waiting to sync` : 'No saved work waiting';
      }
      app.querySelectorAll('[data-library-sync]').forEach(button => button.addEventListener('click', async () => {
        const id = Number(button.dataset.librarySync);
        const status = app.querySelector(`[data-library-status="${id}"]`);
        button.disabled = true;
        if (status) status.textContent = 'Syncing…';
        try {
          const result = await DigiSkilOffline.syncModule(id);
          if (status) status.textContent = result.pending ? 'Some work is still waiting to sync.' : (result.synced ? `${result.synced} item(s) synchronized.` : 'Everything is synchronized.');
        } catch (error) {
          if (status) status.textContent = error.message || 'Could not sync; saved work is still on this device.';
        } finally {
          button.disabled = !navigator.onLine;
        }
      }));
    } catch (error) {
      showFatal(error.message || 'Offline course storage could not be opened.');
    }
  }

  async function init() {
    setConnection();
    globalThis.addEventListener('online', () => { setConnection(); syncWork(); });
    globalThis.addEventListener('offline', setConnection);
    if (!moduleId) return showLibrary();
    try {
      record = await DigiSkilOffline.getCourse(moduleId);
      if (!record || !record.course) return showFatal('This course has not been downloaded to this browser.');
      renderApp();
      const events = await DigiSkilOffline.listEvents(moduleId);
      const pending = events.filter(event => event.status !== 'synced').length;
      const status = document.getElementById('offlineSyncStatus');
      if (status) status.textContent = pending ? `${pending} saved item${pending === 1 ? '' : 's'} waiting to sync.` : 'No unsynchronized work.';
      const previousResults = events.filter(event => event.status === 'synced' && event.serverResult && event.serverResult.type === 'quiz_submitted').map(event => ({ ok: true, result: event.serverResult }));
      renderSyncResults(previousResults.map(item => ({ ...item, syncUuid: 'saved' })));
      if (navigator.onLine && pending) syncWork();
    } catch (error) {
      showFatal(error.message || 'Offline course storage could not be opened.');
    }
  }

  init();
})();