function makeChart(id, labels, values, title, type = 'bar') {
    const el = document.getElementById(id);
    if (!el || typeof Chart === 'undefined') return;
    new Chart(el, {
        type,
        data: { labels, datasets: [{ label: title, data: values, borderWidth: 2, borderColor: '#0f766e', backgroundColor: ['#0f766e', '#2563eb', '#b45309', '#7c3aed', '#15803d', '#dc2626', '#0891b2'] }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: type !== 'bar' } }, scales: type === 'bar' ? { y: { beginAtZero: true, ticks: { precision: 0 } } } : {} }
    });
}
function renderQrCodes() {
    if (typeof QRCode === 'undefined') return;
    document.querySelectorAll('[data-qr]').forEach((el) => {
        el.innerHTML = '';
        new QRCode(el, { text: el.getAttribute('data-qr'), width: 148, height: 148, colorDark: '#111827', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M });
    });
}
document.addEventListener('DOMContentLoaded', renderQrCodes);

function enhanceSearchableSelects() {
    document.querySelectorAll('select.searchable-select').forEach((select) => {
        if (select.dataset.enhanced === '1') return;
        select.dataset.enhanced = '1';
        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'select-search';
        search.placeholder = 'G\u00f5 \u0111\u1ec3 t\u00ecm nhanh...';
        select.parentNode.insertBefore(search, select);
        const allOptions = Array.from(select.options).map((option) => ({ value: option.value, text: option.textContent, selected: option.selected }));
        search.addEventListener('input', () => {
            const keyword = search.value.trim().toLowerCase();
            const current = select.value;
            select.innerHTML = '';
            allOptions.forEach((item) => {
                if (!keyword || item.text.toLowerCase().includes(keyword)) {
                    const option = new Option(item.text, item.value, false, item.value === current);
                    select.add(option);
                }
            });
        });
    });
}

document.addEventListener('DOMContentLoaded', enhanceSearchableSelects);