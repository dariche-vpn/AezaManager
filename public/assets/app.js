const english = document.documentElement.lang === 'en';
const theme = document.querySelector('#theme');
theme?.addEventListener('change', () => document.documentElement.dataset.theme = theme.value);

// Fallback for PHP installations without ext-intl.
if (document.querySelector('[data-timestamp]')) {
    const formatter = new Intl.DateTimeFormat(english ? 'en' : 'fa', {
        timeZone: 'Asia/Tehran', calendar: 'persian', year: 'numeric', month: '2-digit',
        day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    });
    for (const el of document.querySelectorAll('[data-timestamp]')) {
        const parts = formatter.formatToParts(Number(el.dataset.timestamp) * 1000);
        const {year, month, day, hour, minute} = Object.fromEntries(parts.map(p => [p.type,p.value]));
        el.textContent = [year,month,day].join('/') + ' • ' + hour + ':' + minute;
    }
}
const find = s => document.querySelector(s);
const paymentMethod = find('#method');
if (paymentMethod) {
    const showLimits = () => find('#range').textContent = paymentMethod.selectedOptions[0]?.dataset.range || '';
    paymentMethod.addEventListener('change', showLimits);
    showLimits();
}
const all = s => [...document.querySelectorAll(s)];
find('[data-eye]')?.addEventListener('click', () => {
    const input = find('#password');
    input.type = input.type === 'password' ? 'text' : 'password';
});
const dialog = find('dialog');
for (const button of all('[data-add],[data-edit]')) {
    button.onclick = () => {
        const { edit, label } = button.dataset;
        const form = dialog.querySelector('form');
        form.reset();
        form.elements.op.value = edit ? 'edit' : 'add';
        form.elements.account.value = edit || 0;
        form.elements.label.value = label || '';
        form.elements.key.required = !edit;
        form.elements.key.placeholder = edit ? (english ? 'Leave blank to keep the current key' : 'برای حفظ کلید قبلی خالی بگذارید') : '';
        dialog.querySelector('h2').textContent = english ? (edit ? 'Edit account' : 'Add account') : edit ? 'ویرایش حساب' : 'افزودن حساب';
        dialog.showModal();
        form.elements.label.focus();
    };
}
find('.close')?.addEventListener('click', () => dialog.close());
for (const form of all('form[data-confirm]')) {
    form.onsubmit = event => {
        if (form.dataset.sent || !confirm(form.dataset.confirm)) event.preventDefault();
        else form.dataset.sent = '1';
    };
}
function filter() {
    const q = find('#search').value.toLowerCase().trim();
    const owner = find('#owner').value;
    const status = find('#status').value;
    let visible = 0;
    for (const row of all('[data-owner]')) {
        row.hidden = (owner && owner !== row.dataset.owner)
            || (status === 'soon' ? row.dataset.soon !== '1' : status && status !== row.dataset.status)
            || !row.textContent.toLowerCase().includes(q);
        if (!row.hidden) visible++;
    }
    find('#none').hidden = visible > 0;
}
if (find('#search')) {
    for (const el of all('.filters input,.filters select')) el.oninput = filter;
    filter();
}
find('[data-sync]')?.addEventListener('click', async event => {
    const btn = event.currentTarget;
    btn.disabled = true;
    const queue = all('[data-id]');
    const total = queue.length;
    let done = 0, failed = 0;
    const progress = () => btn.textContent = (english ? 'Refreshing ' : 'به‌روزرسانی ') + done + ' / ' + total;
    progress();
    async function worker() {
        while (queue.length) {
            const body = new FormData(find('#syncForm'));
            body.set('account', queue.shift().dataset.id);
            body.set('async','1');
            try {
                const res = await fetch(location.href, {method:'POST', body});
                if (!(await res.json()).ok) failed++;
            } catch { failed++; }
            done++;
            progress();
        }
    }
    await Promise.all([worker(), worker(), worker()]);
    if (failed) alert((english ? 'Accounts that failed to refresh: ' : 'تعداد حساب‌های به‌روز نشده: ') + failed);
    location.reload();
});
