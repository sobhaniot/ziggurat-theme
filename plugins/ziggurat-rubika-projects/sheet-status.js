(function () {
  'use strict';
  const board = document.querySelector('[data-project-board]');
  const config = window.ziguratWorkflowProjects;
  const dialog = board?.querySelector('[data-project-handoff-dialog]');
  if (!board || !config || !dialog) return;
  const tones = {sent: 'ارسال موفق به همهٔ گیرنده‌ها', pending: 'در انتظار ارسال یا تلاش مجدد', error: 'ارسال متوقف شده؛ جزئیات را ببینید', neutral: 'بدون ارسال موفق برای همهٔ گیرنده‌ها'};
  const explanations = {
    sent: 'پیام‌رسان ارسال تصویر را پذیرفته است؛ این وضعیت به معنی خوانده‌شدن پیام نیست.',
    queued: 'در صف ارسال است و منتظر اجرای نوبت سرور است.',
    waiting_image: 'تصویر هنوز آماده نیست؛ پنل مدیریت را باز نگه دارید تا تصویر ساخته و ذخیره شود.',
    scheduling: 'درخواست در حال ثبت در صف است.', retrying: 'تلاش مجدد در صف قرار دارد.',
    never: 'برای این گیرنده هنوز سابقهٔ ارسال تصویر ثبت نشده است.',
    render_error: 'ساخت تصویر پس از تلاش‌های مجاز ناموفق بوده و ارسال متوقف شده است.',
    queue_error: 'ثبت درخواست در صف انجام نشده و ارسال متوقف شده است.',
    upload_error: 'بارگذاری تصویر در پیام‌رسان ناموفق بوده؛ ارسال متوقف شده و تلاش خودکار دیگری ثبت نشده است.',
    send_error: 'پیام‌رسان ارسال را تأیید نکرده و ارسال متوقف شده است.',
    destination_changed: 'گروه گیرنده تغییر کرده؛ درخواست قبلی متوقف شده است.',
    destination_unverified: 'گروه گیرنده تأیید نشده و ارسال متوقف شده است.',
    delivery_unknown: 'پاسخ قطعی دریافت نشده؛ پیش از ارسال دوباره، گروه را بررسی کنید تا پیام تکراری نرود.',
    configuration_error: 'توکن پیام‌رسان ثبت نشده است؛ تنظیمات بات را بررسی کنید.',
    stage_changed: 'مرحلهٔ کارت تغییر کرده و درخواست خودکار قبلی لغو شده است.',
    project_archived: 'کارت بایگانی شده و درخواست ارسال قبلی لغو شده است.',
    automatic_save_disabled: 'ذخیرهٔ کارت به‌تنهایی ارسال خودکار ایجاد نمی‌کند.'
  };
  const labels = {sent:'ارسال شد', queued:'در صف', waiting_image:'منتظر تصویر', scheduling:'در حال ثبت', retrying:'تلاش مجدد', never:'ارسال نشده', render_error:'خطای ساخت تصویر', queue_error:'خطای صف', upload_error:'خطای بارگذاری', send_error:'خطای ارسال', destination_changed:'گیرنده تغییر کرده', destination_unverified:'گروه تأیید نشد', delivery_unknown:'نتیجه نامشخص', configuration_error:'خطای تنظیمات', stage_changed:'درخواست لغو شد', project_archived:'بایگانی شده', automatic_save_disabled:'بدون ارسال خودکار'};
  const cache = new Map();
  let currentId = '', scheduled, poll, inFlight = false, rerun = false;
  const section = document.createElement('section');
  section.className = 'ziggurat-sheet-status'; section.hidden = true;
  section.setAttribute('aria-label', 'وضعیت ارسال برگه اجرا');
  const header = document.createElement('header');
  const title = document.createElement('h4'); title.textContent = 'وضعیت ارسال برگه اجرا';
  const refresh = document.createElement('button'); refresh.type = 'button'; refresh.textContent = 'بررسی وضعیت';
  header.append(title, refresh);
  const content = document.createElement('div'); content.setAttribute('role', 'status');
  section.append(header, content);
  dialog.querySelector('[data-handoff-preview]').before(section);
  function node(tag, text, cls) { const el = document.createElement(tag); el.textContent = text; if (cls) el.className = cls; return el; }
  function date(value) { return value ? new Date(value).toLocaleString('fa-IR', {timeZone:'Asia/Tehran', dateStyle:'short', timeStyle:'short'}) + ' تهران' : ''; }
  function renderPanel(report) {
    content.replaceChildren();
    if (!report.targets.length) { content.append(node('p', 'برای نصاب‌ها یا شرکت این کارت، گروه پیام‌رسان ثبت نشده است.')); return; }
    report.targets.forEach(target => {
      const row = node('article', '', 'ziggurat-sheet-status__recipient');
      row.append(node('strong', (target.type === 'company' ? 'شرکت: ' : 'نصاب: ') + target.name + ' · ' + (target.provider === 'bale' ? 'بله' : 'روبیکا')));
      row.append(node('span', labels[target.status] || 'وضعیت ثبت‌شده: ' + target.status, 'ziggurat-sheet-status__label'));
      row.append(node('p', explanations[target.status] || 'برای بررسی بیشتر، گزارش وضعیت بات را ببینید.'));
      if (target.error_code === 'SERVER_ERROR') row.append(node('p', 'پاسخ پیام‌رسان: خطای داخلی سرور (SERVER_ERROR).'));
      else if (target.error_code) row.append(node('p', 'کد پاسخ: ' + target.error_code));
      if (target.description) row.append(node('p', target.description));
      if (target.attempts_completed) row.append(node('small', 'تلاش‌های انجام‌شده: ' + target.attempts_completed.toLocaleString('fa-IR') + ' از ' + target.max_attempts.toLocaleString('fa-IR')));
      if (target.status === 'retrying') row.append(node('p', 'خطای موقت رخ داده است؛ سرور در نوبت بعدی دوباره تلاش می‌کند.'));
      if (target.status !== 'sent' && target.attempts_completed >= target.max_attempts && !target.next_attempt_at) row.append(node('p', 'همهٔ تلاش‌های خودکار انجام شده‌اند؛ برای ارسال دوباره از ارسال دستی استفاده کنید.'));
      if (target.updated_at) row.append(node('small', 'آخرین وضعیت: ' + date(target.updated_at)));
      if (target.next_attempt_at) row.append(node('small', 'نوبت بعدی: ' + date(target.next_attempt_at) + (target.attempt ? ' · تلاش ' + target.attempt.toLocaleString('fa-IR') : '')));
      content.append(row);
    });
  }
  function ids() { return [...new Set([...board.querySelectorAll('[data-project-card], [data-project-handoff-card]')].map(el => el.dataset.projectId).filter(Boolean))]; }
  function paint() {
    board.querySelectorAll('[data-project-card], [data-project-handoff-card]').forEach(card => {
      const report = cache.get(String(card.dataset.projectId));
      const button = card.querySelector('[data-project-handoff]');
      if (!button || !report) return;
      button.dataset.noticeTone = report.tone;
      button.title = 'برگه اجرا — ' + tones[report.tone];
      button.setAttribute('aria-label', button.title);
    });
  }
  async function load() {
    if (inFlight) { rerun = true; return; }
    const projectIds = ids(); if (currentId && !projectIds.includes(currentId)) projectIds.push(currentId);
    if (!projectIds.length) return;
    inFlight = true; refresh.disabled = true;
    try {
      const reports = [];
      for (let offset = 0; offset < projectIds.length; offset += 150) {
        const body = new URLSearchParams({action:'ziggurat_sheet_status', nonce:config.nonce});
        projectIds.slice(offset, offset + 150).forEach(id => body.append('project_ids[]', id));
        const response = await fetch(config.ajaxUrl, {method:'POST', credentials:'same-origin', body});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.data?.message || 'دریافت وضعیت ارسال انجام نشد.');
        reports.push(...result.data.projects);
      }
      reports.forEach(report => cache.set(String(report.id), report));
      paint();
      if (currentId && dialog.open) {
        const report = cache.get(currentId);
        if (report) renderPanel(report); else content.replaceChildren(node('p', 'گزارش این کارت در دسترس نیست.'));
      }
      clearTimeout(poll);
      // Delivery is asynchronous; poll only while a visible card has a pending notice.
      if (!document.hidden && reports.some(report => report.targets.some(target => ['queued', 'waiting_image', 'scheduling', 'retrying'].includes(target.status)))) poll = setTimeout(load, 10000);
    } catch (error) {
      if (currentId && dialog.open) content.replaceChildren(node('p', error.message, 'ziggurat-sheet-status__error'));
    } finally {
      inFlight = false; refresh.disabled = false;
      if (rerun) { rerun = false; schedule(); }
    }
  }
  function schedule() { clearTimeout(scheduled); scheduled = setTimeout(load, 300); }
  refresh.addEventListener('click', () => { content.replaceChildren(node('p', 'در حال بررسی وضعیت…')); load(); });
  board.addEventListener('click', event => {
    const trigger = event.target.closest('[data-project-handoff], [data-project-handoff-bulk]');
    if (!trigger) return;
    currentId = trigger.closest('[data-project-card], [data-project-handoff-card]')?.dataset.projectId || '';
    section.hidden = !currentId;
    if (currentId) {
      const report = cache.get(currentId);
      if (report) renderPanel(report); else content.replaceChildren(node('p', 'در حال دریافت وضعیت ارسال…'));
      load();
    }
  });
  dialog.addEventListener('close', () => { currentId = ''; section.hidden = true; });
  document.addEventListener('ziggurat:rubika-render', schedule);
  document.addEventListener('ziggurat:manual-notice-status', schedule);
  document.addEventListener('visibilitychange', () => { clearTimeout(poll); if (!document.hidden) schedule(); });
  new MutationObserver(changes => {
    if (changes.some(change => !section.contains(change.target) && change.target !== section)) schedule();
  }).observe(board.querySelector('[data-project-stages]') || board.querySelector('.manager-project-board') || board, {childList:true, subtree:true});
  schedule();
})();
