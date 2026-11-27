<?php
define('SITE_ROOT', dirname(__DIR__));
require SITE_ROOT . '/private/lib.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
start_session();

$error = '';
$mode = admin_exists() ? 'login' : 'setup';

if (($_GET['logout'] ?? '') === '1' && check_csrf($_GET['t'] ?? null)) {
    $_SESSION = [];
    session_regenerate_id(true);
    header('Location: ./');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf($_POST['csrf'] ?? null)) {
        $error = 'Страница устарела, попробуйте ещё раз';
    } elseif ($mode === 'setup') {
        $p1 = (string)($_POST['password'] ?? '');
        $p2 = (string)($_POST['password2'] ?? '');
        if ($p1 !== $p2) $error = 'Пароли не совпадают';
        elseif ($e = password_problem($p1)) $error = $e;
        else {
            set_password($p1);
            if (!is_file(DATA_FILE)) site_write(default_site_data());
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            header('Location: ./');
            exit;
        }
    } else {
        $left = lock_seconds_left();
        if ($left > 0) {
            $error = 'Слишком много попыток. Подождите ' . ceil($left / 60) . ' мин.';
        } elseif (check_password((string)($_POST['password'] ?? ''))) {
            clear_failed_logins();
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            header('Location: ./');
            exit;
        } else {
            register_failed_login();
            usleep(700000); // замедляем подбор
            $error = 'Неверный пароль';
        }
    }
}

$csrf = $_SESSION['csrf'];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Управление сайтом</title>
<style>
:root{--bg:#1a1a1a;--panel:#242424;--panel2:#2d2d2d;--gold:#d4af37;--text:#fff;--muted:#a8a8a8;--line:rgba(255,255,255,.1);--ok:#10b981;--err:#ef4444}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.5;font-size:16px}
a{color:var(--gold)}
.login-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px}
.card{background:var(--panel);border:1px solid var(--line);border-radius:16px;padding:28px;width:100%;max-width:420px}
.card h1{font-size:22px;font-weight:500;margin-bottom:6px}
.card p.hint{color:var(--muted);font-size:14px;margin-bottom:20px}
label{display:block;font-size:14px;color:var(--muted);margin:14px 0 6px}
input,select,textarea{width:100%;padding:11px 14px;background:rgba(0,0,0,.35);border:1px solid var(--line);border-radius:10px;color:var(--text);font:inherit}
input:focus,select:focus,textarea:focus{outline:none;border-color:var(--gold)}
textarea{min-height:90px;resize:vertical}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:11px 20px;border-radius:999px;border:1px solid transparent;font:inherit;font-weight:500;cursor:pointer;background:var(--gold);color:#1a1a1a;text-decoration:none}
.btn:hover{filter:brightness(1.08)}
.btn.ghost{background:transparent;color:var(--text);border-color:var(--line)}
.btn.danger{background:transparent;color:var(--err);border-color:var(--err)}
.btn.small{padding:7px 14px;font-size:14px}
.btn.block{width:100%;margin-top:20px}
.error{background:rgba(239,68,68,.12);border:1px solid var(--err);color:#fca5a5;padding:10px 14px;border-radius:10px;margin-top:14px;font-size:14px}
/* Панель */
.top{position:sticky;top:0;z-index:5;background:rgba(26,26,26,.95);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
.top-in{max-width:1100px;margin:0 auto;padding:12px 16px;display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.top h1{font-size:18px;font-weight:500;flex:1}
.tabs{max-width:1100px;margin:0 auto;padding:0 16px;display:flex;gap:6px;overflow-x:auto}
.tab{padding:10px 14px;color:var(--muted);cursor:pointer;border-bottom:2px solid transparent;white-space:nowrap;background:none;border-top:0;border-left:0;border-right:0;font:inherit}
.tab.active{color:var(--text);border-bottom-color:var(--gold)}
main{max-width:1100px;margin:0 auto;padding:20px 16px 60px}
.section{display:none}.section.active{display:block}
.box{background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:20px;margin-bottom:18px}
.box h2{font-size:18px;font-weight:500;margin-bottom:4px}
.box .sub{color:var(--muted);font-size:14px;margin-bottom:12px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:0 16px}
.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:14px}
.drop{border:2px dashed var(--line);border-radius:12px;padding:28px 16px;text-align:center;cursor:pointer;color:var(--muted)}
.drop.over,.drop:hover{border-color:var(--gold);color:var(--text)}
.drop strong{display:block;color:var(--text);font-size:17px;margin-bottom:4px}
.log{margin-top:12px;font-size:14px}
.log .good{color:#6ee7b7}.log .bad{color:#fca5a5}
.plist{margin-top:12px;border:1px solid var(--line);border-radius:12px;overflow:hidden}
.pitem{display:flex;align-items:center;gap:12px;padding:10px 12px;border-bottom:1px solid var(--line)}
.pitem:last-child{border-bottom:0}
.pitem .thumb{width:48px;height:48px;border-radius:8px;background:#333 center/cover no-repeat;flex:0 0 48px}
.pitem .info{flex:1;min-width:0}
.pitem .info b{display:block;font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pitem .info span{color:var(--muted);font-size:13px}
.pitem input[type=checkbox]{width:18px;height:18px;flex:0 0 18px}
.cat{border:1px solid var(--line);border-radius:12px;padding:12px;margin-top:10px}
.cat-head{display:flex;align-items:center;gap:8px}
.cat-head b{flex:1;color:var(--gold);font-weight:500}
.chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.chip{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.06);border-radius:999px;padding:4px 6px 4px 12px;font-size:14px}
.chip button{background:none;border:0;color:var(--muted);cursor:pointer;font-size:14px;padding:2px 6px}
.x{background:none;border:0;color:var(--muted);cursor:pointer;font-size:18px;padding:4px 8px}
.muted{color:var(--muted);font-size:14px}
.toast{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);padding:12px 20px;border-radius:10px;color:#fff;display:none;z-index:50;max-width:90vw}
.modal{position:fixed;inset:0;background:rgba(0,0,0,.75);display:none;align-items:flex-start;justify-content:center;padding:24px 16px;overflow-y:auto;z-index:20}
.modal.open{display:flex}
.modal .card{max-width:760px}
@media(max-width:600px){.box{padding:16px}.top h1{font-size:16px}}
</style>
</head>
<body>

<?php if (!is_logged_in()): ?>
<div class="login-wrap">
  <form class="card" method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <?php if ($mode === 'setup'): ?>
      <h1>Первый запуск</h1>
      <p class="hint">Придумайте пароль администратора. Не короче 10 символов, с буквами и цифрами.</p>
      <label for="p1">Пароль</label>
      <input id="p1" type="password" name="password" required minlength="10" autocomplete="new-password">
      <label for="p2">Повторите пароль</label>
      <input id="p2" type="password" name="password2" required minlength="10" autocomplete="new-password">
      <button class="btn block" type="submit">Создать и войти</button>
    <?php else: ?>
      <h1>Вход в управление</h1>
      <p class="hint">Введите пароль администратора</p>
      <label for="p">Пароль</label>
      <input id="p" type="password" name="password" required autofocus autocomplete="current-password">
      <button class="btn block" type="submit">Войти</button>
    <?php endif; ?>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
  </form>
</div>

<?php else: ?>
<header class="top">
  <div class="top-in">
    <h1>Управление сайтом</h1>
    <a class="btn ghost small" href="../" target="_blank" rel="noopener">Открыть сайт ↗</a>
    <a class="btn ghost small" href="?logout=1&t=<?= h($csrf) ?>">Выйти</a>
  </div>
  <nav class="tabs">
    <button class="tab active" data-tab="products">Товары</button>
    <button class="tab" data-tab="categories">Категории</button>
    <button class="tab" data-tab="contacts">Контакты</button>
    <button class="tab" data-tab="security">Пароль</button>
  </nav>
</header>

<main>
  <!-- ТОВАРЫ -->
  <section class="section active" id="tab-products">
    <div class="box">
      <h2>Загрузить прайс из Excel</h2>
      <p class="sub">Товары обновляются по артикулу: изменённые цены перезапишутся, новые товары добавятся, дублей не будет. Пустые ячейки ничего не стирают.</p>
      <div class="drop" id="drop">
        <strong>Перетащите сюда Excel или CSV</strong>
        или нажмите, чтобы выбрать файл
        <input type="file" id="file" accept=".xlsx,.xls,.csv" hidden>
      </div>
      <div class="row">
        <button class="btn ghost small" id="btnTemplate">Скачать шаблон Excel</button>
        <button class="btn ghost small" id="btnExport">Скачать текущий прайс</button>
      </div>
      <div class="log" id="importLog"></div>
    </div>

    <div class="box">
      <div class="row" style="margin-top:0;justify-content:space-between">
        <div><h2>Товары на сайте</h2><p class="sub" id="pcount" style="margin:0"></p></div>
        <button class="btn small" id="btnAdd">+ Добавить товар</button>
      </div>
      <div class="row">
        <input id="psearch" placeholder="Поиск по названию или артикулу" style="flex:1;min-width:200px">
        <select id="pcat" style="width:auto;min-width:180px"></select>
      </div>
      <div class="row">
        <label style="margin:0;display:flex;gap:8px;align-items:center;color:var(--text)"><input type="checkbox" id="checkAll" style="width:18px;height:18px"> Выбрать все</label>
        <button class="btn danger small" id="btnDelete">Удалить выбранные</button>
      </div>
      <div class="plist" id="plist"></div>
    </div>
  </section>

  <!-- КАТЕГОРИИ -->
  <section class="section" id="tab-categories">
    <div class="box">
      <h2>Категории каталога</h2>
      <p class="sub">Категории из загруженного Excel добавляются сами. Здесь можно добавить или удалить вручную.</p>
      <div class="row" style="margin-top:0">
        <input id="newCat" placeholder="Новая категория" style="flex:1;min-width:200px">
        <button class="btn small" id="btnAddCat">Добавить</button>
      </div>
      <div id="catList"></div>
    </div>
  </section>

  <!-- КОНТАКТЫ -->
  <section class="section" id="tab-contacts">
    <form class="box" id="contactsForm">
      <h2>Контакты компании</h2>
      <p class="sub">Появятся в шапке, на странице «Контакты» и в кнопках связи.</p>
      <div class="grid">
        <div><label>Название компании</label><input name="company"></div>
        <div><label>Телефон (только цифры, с 7)</label><input name="phone" inputmode="numeric" placeholder="79123456789"></div>
        <div><label>WhatsApp (только цифры, с 7)</label><input name="whatsapp" inputmode="numeric" placeholder="79123456789"></div>
        <div><label>Telegram (имя без @)</label><input name="telegram" placeholder="username"></div>
        <div><label>Email</label><input name="email" type="email"></div>
        <div><label>Адрес</label><input name="address"></div>
      </div>
      <label>Режим работы</label><input name="hours">
      <div class="row"><button class="btn" type="submit">Сохранить контакты</button></div>
    </form>
  </section>

  <!-- ПАРОЛЬ -->
  <section class="section" id="tab-security">
    <form class="box" id="passForm" style="max-width:480px">
      <h2>Смена пароля</h2>
      <label>Текущий пароль</label><input type="password" name="current" required autocomplete="current-password">
      <label>Новый пароль</label><input type="password" name="new" required minlength="10" autocomplete="new-password">
      <label>Повторите новый пароль</label><input type="password" name="new2" required minlength="10" autocomplete="new-password">
      <p class="muted" style="margin-top:8px">Не короче 10 символов, с буквами и цифрами.</p>
      <div class="row"><button class="btn" type="submit">Сменить пароль</button></div>
    </form>
  </section>
</main>

<!-- Окно товара -->
<div class="modal" id="pmodal">
  <form class="card" id="pform">
    <div class="row" style="margin:0 0 6px;justify-content:space-between"><h1 id="pmodalTitle">Товар</h1><button type="button" class="x" data-close>✕</button></div>
    <div class="grid">
      <div><label>Артикул *</label><input name="sku" required></div>
      <div><label>Название *</label><input name="name" required></div>
      <div><label>Категория</label><select name="category"></select></div>
      <div><label>Подкатегория</label><select name="subcategory"></select></div>
      <div><label>Материал</label><input name="material" placeholder="Габбро-диабаз"></div>
      <div><label>Размер</label><input name="size" placeholder="100×50×8 см"></div>
      <div><label>Цена</label><input name="price" placeholder="35000 / от 25000 / По запросу"></div>
      <div><label>Наличие</label><select name="in_stock"><option>Да</option><option>Нет</option><option>Уточнить</option></select></div>
      <div><label>Срок изготовления</label><input name="production_time" placeholder="14-21 день"></div>
      <div><label>Комплектация</label><input name="set_includes" placeholder="Стела, тумба, цветник"></div>
      <div><label>Обработка</label><input name="processing" placeholder="Полированная"></div>
      <div><label>Ссылка на фото</label><input name="image" placeholder="https://… (загрузка файлов — на следующем этапе)"></div>
    </div>
    <label>Описание</label><textarea name="description"></textarea>
    <div class="row"><button class="btn" type="submit">Сохранить</button><button type="button" class="btn ghost" data-close>Отмена</button></div>
  </form>
</div>

<div class="toast" id="toast"></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
const CSRF = <?= json_encode($csrf) ?>;
let DATA = {contacts:{}, categories:{}, products:[]};
let editingSku = '';

// ---------- Утилиты ----------
const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

function toast(msg, ok = true) {
  const t = $('#toast');
  t.textContent = msg;
  t.style.background = ok ? 'var(--ok)' : 'var(--err)';
  t.style.display = 'block';
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => t.style.display = 'none', 3500);
}

async function api(action, payload = {}) {
  const res = await fetch('api.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json', 'X-CSRF-Token': CSRF},
    body: JSON.stringify({action, ...payload}),
    credentials: 'same-origin'
  });
  let out;
  try { out = await res.json(); } catch { out = {ok:false, error:'Сервер вернул неожиданный ответ'}; }
  if (out.relogin) { alert('Сессия закончилась, войдите снова'); location.reload(); }
  if (!out.ok) throw new Error(out.error || 'Ошибка');
  if (out.data) DATA = out.data;
  return out;
}

// ---------- Вкладки ----------
document.querySelectorAll('.tab').forEach(b => b.addEventListener('click', () => {
  document.querySelectorAll('.tab').forEach(x => x.classList.toggle('active', x === b));
  document.querySelectorAll('.section').forEach(s => s.classList.toggle('active', s.id === 'tab-' + b.dataset.tab));
}));

// ---------- Товары ----------
function renderProducts() {
  const q = $('#psearch').value.trim().toLowerCase();
  const cat = $('#pcat').value;
  const list = DATA.products.filter(p =>
    (!cat || p.category === cat) &&
    (!q || p.name.toLowerCase().includes(q) || p.sku.toLowerCase().includes(q)));
  $('#pcount').textContent = `Всего: ${DATA.products.length}` + (list.length !== DATA.products.length ? `, показано: ${list.length}` : '');
  $('#checkAll').checked = false;
  if (!list.length) {
    $('#plist').innerHTML = `<div class="pitem muted">${DATA.products.length ? 'Ничего не найдено' : 'Товаров пока нет. Загрузите Excel или добавьте вручную.'}</div>`;
    return;
  }
  $('#plist').innerHTML = list.map(p => `
    <div class="pitem">
      <input type="checkbox" value="${esc(p.sku)}">
      <div class="thumb" ${p.image ? `style="background-image:url(${esc(JSON.stringify(p.image))})"` : ''}></div>
      <div class="info"><b>${esc(p.name)}</b><span>${esc(p.sku)} · ${esc(p.category || 'без категории')} · ${esc(p.price || 'цена не указана')}</span></div>
      <button class="btn ghost small" data-edit="${esc(p.sku)}">Изменить</button>
    </div>`).join('');
}

function renderCatSelect() {
  const sel = $('#pcat'), cur = sel.value;
  sel.innerHTML = '<option value="">Все категории</option>' +
    Object.keys(DATA.categories).map(c => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
  sel.value = cur;
}

$('#psearch').addEventListener('input', renderProducts);
$('#pcat').addEventListener('change', renderProducts);
$('#checkAll').addEventListener('change', e =>
  document.querySelectorAll('#plist input[type=checkbox]').forEach(c => c.checked = e.target.checked));

$('#btnDelete').addEventListener('click', async () => {
  const skus = [...document.querySelectorAll('#plist input:checked')].map(c => c.value);
  if (!skus.length) return toast('Ничего не выбрано', false);
  if (!confirm(`Удалить ${skus.length} шт.? Это нельзя отменить.`)) return;
  try { const r = await api('delete_products', {skus}); renderAll(); toast(`Удалено: ${r.deleted}`); }
  catch (e) { toast(e.message, false); }
});

$('#plist').addEventListener('click', e => {
  const b = e.target.closest('[data-edit]');
  if (b) openProduct(DATA.products.find(p => p.sku === b.dataset.edit));
});

// Окно товара
const pform = $('#pform');
function fillSubs(cat, value = '') {
  const subs = DATA.categories[cat] || [];
  pform.subcategory.innerHTML = '<option value="">—</option>' + subs.map(s => `<option>${esc(s)}</option>`).join('');
  pform.subcategory.value = value;
}
function openProduct(p) {
  editingSku = p ? p.sku : '';
  $('#pmodalTitle').textContent = p ? 'Изменить товар' : 'Новый товар';
  pform.reset();
  pform.category.innerHTML = '<option value="">—</option>' + Object.keys(DATA.categories).map(c => `<option>${esc(c)}</option>`).join('');
  if (p) for (const k in p) if (pform[k] && k !== 'subcategory') pform[k].value = p[k];
  fillSubs(pform.category.value, p ? p.subcategory : '');
  $('#pmodal').classList.add('open');
}
pform.category.addEventListener('change', () => fillSubs(pform.category.value));
$('#btnAdd').addEventListener('click', () => openProduct(null));
document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => $('#pmodal').classList.remove('open')));
pform.addEventListener('submit', async e => {
  e.preventDefault();
  const product = Object.fromEntries(new FormData(pform));
  try {
    await api('save_product', {product, original_sku: editingSku});
    $('#pmodal').classList.remove('open');
    renderAll();
    toast('Товар сохранён');
  } catch (err) { toast(err.message, false); }
});

// ---------- Импорт Excel / CSV ----------
const HEADERS = {
  sku: ['sku','артикул','код','article'],
  name: ['name','название','наименование','title','название товара'],
  category: ['category','категория'],
  subcategory: ['subcategory','подкатегория'],
  material: ['material','материал'],
  size: ['size','размер','размеры'],
  price: ['price','цена','стоимость','цена продажи'],
  description: ['description','описание','короткое описание товара'],
  image: ['image','image_url','изображение','фото','картинка','изображения товара'],
  in_stock: ['in_stock','наличие','в наличии','stock'],
  production_time: ['production_time','срок','срок изготовления'],
  set_includes: ['set_includes','комплектация','комплект'],
  processing: ['processing','обработка']
};
const COLUMNS = ['Артикул','Название','Категория','Подкатегория','Материал','Размер','Цена','Описание','Фото','Наличие','Срок изготовления','Комплектация','Обработка'];
const FIELDS  = ['sku','name','category','subcategory','material','size','price','description','image','in_stock','production_time','set_includes','processing'];

function mapRows(rows) {
  if (!rows.length) return [];
  const map = {};
  rows[0].forEach((h, i) => {
    const key = String(h ?? '').trim().toLowerCase();
    for (const [f, names] of Object.entries(HEADERS)) if (names.includes(key)) { map[f] = i; break; }
  });
  if (map.sku === undefined || map.name === undefined) throw new Error('В файле нет колонок «Артикул» и «Название»');
  return rows.slice(1)
    .filter(r => r.some(v => String(v ?? '').trim() !== ''))
    .map(r => {
      const p = {};
      for (const [f, i] of Object.entries(map)) p[f] = String(r[i] ?? '').trim();
      if (p.price) p.price = p.price.replace(/\.0+$/, '').replace(/^0$/, 'По запросу');
      return p;
    });
}

async function importFile(file) {
  const log = $('#importLog');
  log.innerHTML = 'Читаю файл…';
  try {
    const buf = await file.arrayBuffer();
    // SheetJS читает и Excel, и CSV (кавычки, переносы строк внутри ячеек)
    const wb = XLSX.read(buf, {type: 'array', codepage: 65001});
    const rows = XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]], {header: 1, raw: false, defval: ''});
    const products = mapRows(rows);
    if (!products.length) throw new Error('В файле нет строк с товарами');
    const r = await api('import_products', {products});
    log.innerHTML = `<div class="good">Готово: добавлено ${r.added}, обновлено ${r.updated}.</div>` +
      (r.skipped.length ? `<div class="bad">Пропущены строки без артикула или названия: ${r.skipped.slice(0, 30).join(', ')}${r.skipped.length > 30 ? '…' : ''}</div>` : '');
    renderAll();
  } catch (e) {
    log.innerHTML = `<div class="bad">${esc(e.message)}</div>`;
  }
}

const drop = $('#drop'), fileInput = $('#file');
drop.addEventListener('click', () => fileInput.click());
drop.addEventListener('dragover', e => { e.preventDefault(); drop.classList.add('over'); });
drop.addEventListener('dragleave', () => drop.classList.remove('over'));
drop.addEventListener('drop', e => { e.preventDefault(); drop.classList.remove('over'); if (e.dataTransfer.files[0]) importFile(e.dataTransfer.files[0]); });
fileInput.addEventListener('change', () => { if (fileInput.files[0]) importFile(fileInput.files[0]); fileInput.value = ''; });

function downloadXlsx(rows, name) {
  const ws = XLSX.utils.aoa_to_sheet(rows);
  ws['!cols'] = COLUMNS.map((c, i) => ({wch: i === 7 ? 50 : 18}));
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Товары');
  XLSX.writeFile(wb, name);
}
$('#btnTemplate').addEventListener('click', () => downloadXlsx([COLUMNS,
  ['ГФБ93','Памятник классический ГФБ93','Одиночные','','Габбро-диабаз','100×50×8 см','35000','Классический вертикальный памятник','','Да','14-21 день','Стела, тумба, цветник','Полированная'],
  ['ВГ-20','Ваза гранитная','Атрибуты','Вазы и лампады','Гранит','⌀20×25 см','8500','Круглая ваза для цветов','','Да','В наличии','Ваза','Полированная']
], 'шаблон_товаров.xlsx'));
$('#btnExport').addEventListener('click', () => {
  if (!DATA.products.length) return toast('Товаров пока нет', false);
  downloadXlsx([COLUMNS, ...DATA.products.map(p => FIELDS.map(f => p[f] || ''))],
    `прайс_${new Date().toISOString().slice(0, 10)}.xlsx`);
});

// ---------- Категории ----------
function renderCategories() {
  const cats = DATA.categories;
  $('#catList').innerHTML = Object.keys(cats).map(c => {
    const n = DATA.products.filter(p => p.category === c).length;
    return `<div class="cat" data-cat="${esc(c)}">
      <div class="cat-head"><b>${esc(c)}</b><span class="muted">${n} тов.</span><button class="x" data-delcat title="Удалить категорию">🗑</button></div>
      <div class="chips">${cats[c].map(s => `<span class="chip">${esc(s)}<button data-delsub="${esc(s)}" title="Удалить">✕</button></span>`).join('')}</div>
      <div class="row" style="margin-top:8px"><input placeholder="Новая подкатегория" style="flex:1;min-width:160px"><button class="btn ghost small" data-addsub>+ Подкатегория</button></div>
    </div>`;
  }).join('') || '<p class="muted" style="margin-top:10px">Категорий пока нет</p>';
}

async function saveCats(cats, msg) {
  try { await api('save_categories', {categories: cats}); renderAll(); toast(msg); }
  catch (e) { toast(e.message, false); }
}
$('#btnAddCat').addEventListener('click', () => {
  const name = $('#newCat').value.trim();
  if (!name) return;
  if (DATA.categories[name]) return toast('Такая категория уже есть', false);
  saveCats({...DATA.categories, [name]: []}, 'Категория добавлена');
  $('#newCat').value = '';
});
$('#catList').addEventListener('click', e => {
  const box = e.target.closest('.cat'); if (!box) return;
  const cat = box.dataset.cat, cats = structuredClone(DATA.categories);
  if (e.target.closest('[data-delcat]')) {
    const n = DATA.products.filter(p => p.category === cat).length;
    if (!confirm(n ? `В категории ${n} товаров. Товары останутся, но будут без категории. Удалить?` : 'Удалить категорию?')) return;
    delete cats[cat]; saveCats(cats, 'Категория удалена');
  } else if (e.target.closest('[data-delsub]')) {
    const s = e.target.closest('[data-delsub]').dataset.delsub;
    cats[cat] = cats[cat].filter(x => x !== s); saveCats(cats, 'Подкатегория удалена');
  } else if (e.target.closest('[data-addsub]')) {
    const v = box.querySelector('input').value.trim();
    if (!v || cats[cat].includes(v)) return;
    cats[cat].push(v); saveCats(cats, 'Подкатегория добавлена');
  }
});

// ---------- Контакты ----------
const cform = $('#contactsForm');
function renderContacts() { for (const k in DATA.contacts) if (cform[k]) cform[k].value = DATA.contacts[k] || ''; }
cform.addEventListener('submit', async e => {
  e.preventDefault();
  try { await api('save_contacts', {contacts: Object.fromEntries(new FormData(cform))}); renderContacts(); toast('Контакты сохранены'); }
  catch (err) { toast(err.message, false); }
});

// ---------- Пароль ----------
$('#passForm').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  if (f.new.value !== f.new2.value) return toast('Новые пароли не совпадают', false);
  try { await api('change_password', {current: f.current.value, new: f.new.value}); f.reset(); toast('Пароль изменён'); }
  catch (err) { toast(err.message, false); }
});

// ---------- Старт ----------
function renderAll() { renderCatSelect(); renderProducts(); renderCategories(); renderContacts(); }
api('load').then(renderAll).catch(e => toast(e.message, false));
</script>
<?php endif; ?>
</body>
</html>
