<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order Service</title>
    <style>
        :root { --bg:#0f172a; --card:#1e293b; --muted:#94a3b8; --line:#334155;
                --accent:#6366f1; --ok:#22c55e; --fail:#ef4444; --pending:#f59e0b; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: system-ui, sans-serif; background:var(--bg);
               color:#e2e8f0; line-height:1.5; }
        .wrap { max-width: 860px; margin: 0 auto; padding: 32px 20px 64px; }
        h1 { font-size: 1.5rem; margin: 0 0 4px; }
        .sub { color: var(--muted); margin: 0 0 28px; }
        .grid { display:grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 720px){ .grid { grid-template-columns: 1fr; } }
        .card { background:var(--card); border:1px solid var(--line); border-radius:12px;
                padding:20px; }
        .card h2 { font-size: 1rem; margin:0 0 14px; }
        label { display:block; font-size:.8rem; color:var(--muted); margin:10px 0 4px; }
        input { width:100%; padding:8px 10px; border-radius:8px; border:1px solid var(--line);
                background:#0b1220; color:#e2e8f0; font-size:.9rem; }
        table { width:100%; border-collapse: collapse; font-size:.88rem; }
        th, td { text-align:left; padding:8px 6px; border-bottom:1px solid var(--line); }
        th { color:var(--muted); font-weight:500; font-size:.75rem; text-transform:uppercase; }
        td.qty { width:84px; }
        td .stock0 { color: var(--fail); }
        .qtybox { width:70px; padding:6px 8px; }
        button { cursor:pointer; border:none; border-radius:8px; padding:10px 16px;
                 font-size:.9rem; font-weight:600; background:var(--accent); color:white; }
        button.ghost { background:transparent; border:1px solid var(--line); color:#e2e8f0;
                       padding:6px 12px; font-weight:500; font-size:.8rem; }
        button:disabled { opacity:.5; cursor:not-allowed; }
        .row { display:flex; gap:10px; align-items:center; }
        .row.between { justify-content: space-between; }
        .mt { margin-top:16px; }
        .badge { display:inline-block; padding:2px 10px; border-radius:999px; font-size:.78rem;
                 font-weight:600; }
        .badge.pending   { background:rgba(245,158,11,.15); color:var(--pending); }
        .badge.confirmed { background:rgba(34,197,94,.15);  color:var(--ok); }
        .badge.failed    { background:rgba(239,68,68,.15);  color:var(--fail); }
        .result { font-size:.9rem; }
        .result .line { display:flex; justify-content:space-between; padding:4px 0;
                        border-bottom:1px dashed var(--line); }
        .muted { color:var(--muted); }
        .err { color:var(--fail); font-size:.85rem; margin-top:10px; white-space:pre-wrap; }
        code { background:#0b1220; padding:1px 6px; border-radius:6px; font-size:.85rem; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Order Service</h1>
    <p class="sub">Минимальный фронт к API: создаёт заказ и показывает асинхронный переход
        <span class="badge pending">pending</span> →
        <span class="badge confirmed">confirmed</span> /
        <span class="badge failed">failed</span>.</p>

    <div class="grid">
        <!-- слева: создание заказа -->
        <div class="card">
            <div class="row between">
                <h2>Новый заказ</h2>
                <button class="ghost" id="reload">↻ каталог</button>
            </div>

            <label>Имя покупателя</label>
            <input id="name" value="Ada Lovelace">
            <label>Email</label>
            <input id="email" value="ada@example.com">

            <label class="mt">Товары (укажите количество)</label>
            <table>
                <thead><tr><th>Товар</th><th>Цена</th><th>Остаток</th><th>Кол-во</th></tr></thead>
                <tbody id="products"><tr><td colspan="4" class="muted">Загрузка…</td></tr></tbody>
            </table>

            <button class="mt" id="submit">Создать заказ</button>
            <div class="err" id="formError"></div>
        </div>

        <!-- справа: статус заказа -->
        <div class="card">
            <h2>Статус заказа</h2>
            <div class="row">
                <input id="lookupId" placeholder="ID заказа" style="max-width:140px">
                <button class="ghost" id="lookup">Найти</button>
            </div>
            <div id="result" class="result mt muted">Создайте заказ или найдите его по ID.</div>
        </div>
    </div>
</div>

<script>
const api = {
    products: () => fetch('/products', { headers: { Accept: 'application/json' } }).then(r => r.json()),
    create:   (body) => fetch('/orders', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                  body: JSON.stringify(body),
              }),
    get:      (id) => fetch('/orders/' + id, { headers: { Accept: 'application/json' } }),
};

const money = (v) => v == null ? '—' : Number(v).toFixed(2);
const $ = (id) => document.getElementById(id);
let pollTimer = null;

async function loadProducts() {
    const tbody = $('products');
    try {
        const items = await api.products();
        tbody.innerHTML = items.map(p => `
            <tr>
                <td>${p.name}<br><span class="muted">${p.sku}</span></td>
                <td>${money(p.price)}</td>
                <td class="${p.stock === 0 ? 'stock0' : ''}">${p.stock}</td>
                <td class="qty"><input class="qtybox" type="number" min="0" value="0"
                    data-id="${p.id}" max="${p.stock}"></td>
            </tr>`).join('');
    } catch (e) {
        tbody.innerHTML = '<tr><td colspan="4" class="err">Не удалось загрузить каталог</td></tr>';
    }
}

function renderOrder(o) {
    const items = o.items.map(i => `
        <div class="line"><span>#${i.product_id} × ${i.quantity}</span>
        <span>${money(i.unit_price)} → ${money(i.line_total)}</span></div>`).join('');
    $('result').classList.remove('muted');
    $('result').innerHTML = `
        <div class="row between">
            <span>Заказ <code>#${o.id}</code></span>
            <span class="badge ${o.status}">${o.status}</span>
        </div>
        <div class="mt">${items}</div>
        <div class="line mt"><strong>Итого</strong><strong>${money(o.total_amount)}</strong></div>
        ${o.failure_reason ? `<div class="err">${o.failure_reason}</div>` : ''}
        ${o.status === 'pending' ? '<div class="muted mt">⏳ обрабатывается воркером…</div>' : ''}`;
}

function poll(id) {
    clearInterval(pollTimer);
    pollTimer = setInterval(async () => {
        const r = await api.get(id);
        if (!r.ok) { clearInterval(pollTimer); return; }
        const o = await r.json();
        renderOrder(o);
        if (o.status !== 'pending') { clearInterval(pollTimer); loadProducts(); }
    }, 1200);
}

$('submit').addEventListener('click', async () => {
    $('formError').textContent = '';
    const items = [...document.querySelectorAll('.qtybox')]
        .map(i => ({ product_id: Number(i.dataset.id), quantity: Number(i.value) }))
        .filter(i => i.quantity > 0);

    const body = {
        customer: { name: $('name').value, email: $('email').value },
        items,
    };

    $('submit').disabled = true;
    try {
        const r = await api.create(body);
        const data = await r.json();
        if (r.status === 201) {
            $('lookupId').value = data.id;
            renderOrder(data);
            poll(data.id);
        } else if (r.status === 422) {
            const msgs = Object.values(data.errors || { _: [data.message] }).flat();
            $('formError').textContent = msgs.join('\n');
        } else {
            $('formError').textContent = data.message || ('Ошибка ' + r.status);
        }
    } catch (e) {
        $('formError').textContent = 'Сеть недоступна: ' + e.message;
    } finally {
        $('submit').disabled = false;
    }
});

$('lookup').addEventListener('click', async () => {
    const id = $('lookupId').value.trim();
    if (!id) return;
    const r = await api.get(id);
    if (r.status === 404) { $('result').classList.remove('muted'); $('result').innerHTML =
        '<span class="err">Заказ не найден</span>'; return; }
    const o = await r.json();
    renderOrder(o);
    if (o.status === 'pending') poll(id);
});

$('reload').addEventListener('click', loadProducts);
loadProducts();
</script>
</body>
</html>
