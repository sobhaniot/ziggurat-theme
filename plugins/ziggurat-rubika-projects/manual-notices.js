(function () {
  'use strict';
  const board = document.querySelector('[data-project-board]');
  const config = window.ziguratWorkflowProjects;
  if (!board || !config) return;
  const dialog = document.createElement('dialog');
  dialog.className = 'ziggurat-manual-dialog';
  dialog.setAttribute('aria-label', 'ارسال دستی پروژه');
  dialog.innerHTML = '<header><h3>ارسال دستی پروژه</h3><button type="button" data-close aria-label="بستن">×</button></header><p data-title></p><p>آخرین اطلاعات ذخیره‌شدهٔ کارت ارسال می‌شود. تغییرات ویرایش را ابتدا ذخیره کنید.</p><div class="ziggurat-manual-tools"><button type="button" data-select="installer">همهٔ نصاب‌ها</button><button type="button" data-select="company">همهٔ شرکت‌ها</button><button type="button" data-select="all">همهٔ گیرنده‌ها</button><button type="button" data-select="none">لغو انتخاب</button></div><div data-targets></div><label data-repeat hidden><input type="checkbox"> ارسال دوباره برای گیرنده‌ای که پیام ارسال‌شده یا در صف دارد را تأیید می‌کنم.</label><p role="status" data-status></p><footer><button type="button" data-send>ارسال به انتخاب‌شده‌ها</button><button type="button" data-refresh>بررسی وضعیت</button></footer>';
  document.body.appendChild(dialog);
  const labels = {retrying:'در انتظار تلاش مجدد', sent:'ارسال شد', queued:'در صف', waiting_image:'منتظر ساخت تصویر', scheduling:'در حال ثبت', never:'سابقه‌ای ثبت نشده', render_error:'خطای ساخت تصویر', queue_error:'خطای صف', send_error:'خطای ارسال', upload_error:'خطای بارگذاری', destination_changed:'گیرنده تغییر کرده', destination_unverified:'گروه تأیید نشد', delivery_unknown:'نتیجه نامشخص', configuration_error:'خطای تنظیمات'};
  let projectId, targets = [], busy = false, requestId = '', selectedSignature = '';
  const status = dialog.querySelector('[data-status]');
  const repeat = dialog.querySelector('[data-repeat]');
  const send = dialog.querySelector('[data-send]');
  async function call(mode, selected) {
    const body = new URLSearchParams({action:'ziggurat_manual_notice', nonce:config.nonce, project_id:projectId, mode});
    if (selected) {
      selected.forEach(key => body.append('targets[]', key));
      body.set('request_id', requestId);
      body.set('confirm_repeat', repeat.querySelector('input').checked ? '1' : '');
    }
    const response = await fetch(config.ajaxUrl, {method:'POST', credentials:'same-origin', body});
    const result = await response.json();
    if (!response.ok || !result.success) throw new Error(result.data?.message || 'بررسی یا ارسال انجام نشد.');
    return result.data;
  }
  function selection() {return [...dialog.querySelectorAll('[data-target]:checked')].map(input => input.value);}
  function updateRepeat() {
    const keys = selection();
    repeat.hidden = !targets.some(t => keys.includes(t.key) && ['sent','queued','waiting_image','scheduling','retrying'].includes(t.status));
    send.disabled = busy || !keys.length;
  }
  function render(data) {
    document.dispatchEvent(new CustomEvent('ziggurat:manual-notice-status', {detail: projectId}));
    dialog.querySelector('[data-title]').textContent = data.title;
    const selected = selection();
    targets = data.targets;
    const container = dialog.querySelector('[data-targets]');
    container.replaceChildren();
    targets.forEach(t => {
      const row = document.createElement('label');
      const input = document.createElement('input');
      input.type = 'checkbox'; input.value = t.key; input.dataset.target = ''; input.disabled = !t.ready;
      input.checked = selected.includes(t.key);
      row.append(input, document.createTextNode((t.type === 'company' ? 'شرکت ' : 'نصاب ') + t.name + ' — ' + (t.provider === 'bale' ? 'بله' : 'روبیکا') + ' — ' + (labels[t.status] || t.status) + (t.ready ? '' : ' (توکن ثبت نشده)')));
      container.appendChild(row);
    });
    if (!targets.length) container.textContent = 'برای نصاب‌ها یا شرکت این کارت گروهی ثبت نشده است.';
    updateRepeat();
  }
  async function refresh() {
    const button = dialog.querySelector('[data-refresh]');
    if (button.disabled) return false;
    button.disabled = true;
    button.textContent = 'در حال بررسی…';
    status.classList.remove('is-error');
    status.textContent = 'در حال دریافت آخرین وضعیت از سرور…';
    try {
      const data = await call('list');
      render(data);
      const counts = {};
      targets.forEach(target => {
        const label = labels[target.status] || target.status;
        counts[label] = (counts[label] || 0) + 1;
      });
      const summary = Object.entries(counts).map(([label, count]) => count.toLocaleString('fa-IR') + ' ' + label).join('، ');
      status.textContent = 'وضعیت در ساعت ' + new Date().toLocaleTimeString('fa-IR', {timeZone:'Asia/Tehran'}) + ' تهران به‌روز شد.' + (summary ? ' ' + summary : '');
      return true;
    } catch (error) {
      status.textContent = error.message;
      status.classList.add('is-error');
      return false;
    } finally {
      button.disabled = false;
      button.textContent = 'بررسی وضعیت';
    }
  }
  dialog.querySelector('[data-close]').onclick = () => {if (!busy) dialog.close();};
  dialog.addEventListener('cancel', event => {if (busy) event.preventDefault();});
  dialog.addEventListener('close', () => {document.documentElement.classList.remove('ziggurat-manual-open');});
  dialog.querySelector('[data-refresh]').onclick = refresh;
  dialog.addEventListener('change', updateRepeat);
  dialog.querySelectorAll('[data-select]').forEach(button => {
    button.onclick = () => {
      dialog.querySelectorAll('[data-target]').forEach(input => {
        const target = targets.find(t => t.key === input.value);
        input.checked = !input.disabled && (button.dataset.select === 'all' || target.type === button.dataset.select);
      });
      updateRepeat();
    };
  });
  send.onclick = async () => {
    const selected = selection();
    if (!selected.length || busy) return;
    if (!repeat.hidden && !repeat.querySelector('input').checked) {
      status.textContent = 'برای ارسال مجدد، گزینهٔ تأیید را علامت بزنید.'; status.classList.add('is-error'); repeat.querySelector('input').focus(); return;
    }
    const signature = [...selected].sort().join(',');
    if (!requestId || signature !== selectedSignature) {requestId = crypto.randomUUID(); selectedSignature = signature;}
    busy = true; updateRepeat(); status.classList.remove('is-error'); status.textContent = 'ثبت درخواست ارسال…';
    try {
      render(await call('send', selected));
      requestId = ''; selectedSignature = '';
      status.textContent = 'درخواست در صف ثبت شد؛ تصویر در حال آماده‌سازی است.';
      if (window.zigguratPrepareRubikaRender) await window.zigguratPrepareRubikaRender(projectId);
      await refresh();
    } catch (error) {status.textContent = error.message; status.classList.add('is-error');}
    finally {busy = false; updateRepeat();}
  };
  function addButtons() {
    const form = board.querySelector('[data-project-form]');
    if (form && !form.querySelector('[data-manual-notice]')) {
      const button = document.createElement('button');
      button.type = 'button'; button.textContent = 'ارسال دستی'; button.dataset.manualNotice = '';
      button.setAttribute('aria-label', 'ارسال دستی به نصاب و شرکت');
      const actions = form.querySelector('.manager-project-form__footer-actions');
      (actions || form.querySelector('footer') || form).appendChild(button);
      form.classList.add('has-manual-notices');
    }
  }
  board.addEventListener('click', async event => {
    const button = event.target.closest('[data-manual-notice]');
    if (!button) return;
    event.preventDefault(); event.stopPropagation();
    projectId = button.closest('[data-project-card]')?.dataset.projectId || board.querySelector('[data-project-form] [name="project_id"]')?.value;
    if (!projectId) return;
    status.textContent = 'در حال دریافت گیرنده‌ها…'; status.classList.remove('is-error');
    targets = []; dialog.querySelector('[data-targets]').replaceChildren(); repeat.querySelector('input').checked = false;
    requestId = ''; selectedSignature = ''; send.disabled = true;
    dialog.showModal(); document.documentElement.classList.add('ziggurat-manual-open'); await refresh();
  });
  addButtons();
  new MutationObserver(addButtons).observe(board, {childList:true, subtree:true});
})();
