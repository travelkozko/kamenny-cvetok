// Публичная часть сайта «Каменный цветок».
// Данные загружаются с сервера из data/site.json.

let products = [];
let categories = {};
let contacts = {};
let currentPage = 'home';
let currentFilterCategory = 'all';
const quickFilters = { material: [], price: '' };
let searchQuery = '';
const calculatorData = { type: 'single', material: 'granite', services: [] };

// Примеры работ (до подключения управления портфолио в админке)
const portfolioItems = [
    { type: 'single',  title: 'Классическая стела с гравировкой', material: 'Карельский габбро-диабаз', location: 'Одиночное захоронение' },
    { type: 'double',  title: 'Семейный памятник с оградой',      material: 'Габбро-диабаз',            location: 'Двойной участок' },
    { type: 'complex', title: 'Мемориальный комплекс с плиткой',  material: 'Мансуровский гранит',      location: 'Комплексное благоустройство' }
];

// ---------- Утилиты ----------
const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

// Фирменная заглушка для карточек без фото: тёмный бордовый монолит с силуэтом стелы
const PLACEHOLDER = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 400 300'%3E%3Cdefs%3E%3CradialGradient id='g' cx='50%25' cy='40%25' r='65%25'%3E%3Cstop offset='0%25' stop-color='%234b111f'/%3E%3Cstop offset='100%25' stop-color='%2319060b'/%3E%3C/radialGradient%3E%3C/defs%3E%3Crect width='400' height='300' fill='url(%23g)'/%3E%3Cpath d='M168 232V104c0-18 14-34 32-38 18 4 32 20 32 38v128z' fill='%23290b13' stroke='%23dcc198' stroke-opacity='.35' stroke-width='1.5'/%3E%3Crect x='150' y='232' width='100' height='16' rx='2' fill='%232d0d16' stroke='%23dcc198' stroke-opacity='.35' stroke-width='1.5'/%3E%3C/svg%3E";

function imageUrl(src) {
    if (/^https?:\/\//i.test(src) || /^uploads\/[\w.\/-]+$/.test(src || '')) return src;
    return PLACEHOLDER;
}

function formatPrice(price) {
    const n = parseInt(String(price).replace(/\s/g, ''), 10);
    return isNaN(n) ? '' : n.toLocaleString('ru-RU');
}

function priceText(price) {
    if (!price) return 'Цена по запросу';
    const digits = String(price).replace(/\s/g, '');
    if (/^\d+$/.test(digits)) return `${formatPrice(digits)} ₽`;
    const m = digits.match(/^от(\d+)$/i);
    if (m) return `от ${formatPrice(m[1])} ₽`;
    return price;
}

function numericPrice(p) {
    const m = String(p.price || '').replace(/\s/g, '').match(/\d+/);
    return m ? parseInt(m[0], 10) : 0;
}

function formatPhoneNumber(phone) {
    if (!phone || phone.length !== 11) return phone ? '+' + phone : '';
    return `+${phone[0]} (${phone.slice(1, 4)}) ${phone.slice(4, 7)}-${phone.slice(7, 9)}-${phone.slice(9, 11)}`;
}

function messageLink(text) {
    if (contacts.whatsapp) return `https://wa.me/${contacts.whatsapp}?text=${encodeURIComponent(text)}`;
    if (contacts.telegram) return `https://t.me/${contacts.telegram}`;
    return contacts.phone ? `tel:+${contacts.phone}` : '#';
}

function setLink(id, href, visible = true) {
    const el = document.getElementById(id);
    if (!el) return;
    el.href = href;
    el.style.display = visible ? '' : 'none';
}

// ---------- Загрузка ----------
document.addEventListener('DOMContentLoaded', async () => {
    showPage('home', true);
    setTimeout(() => document.body.classList.add('hero-revealed'), 650);
    renderPortfolio();
    initHeaderScroll();
    initMonolithLight();
    updateCalculatorPrice();

    try {
        const res = await fetch('data/site.json?v=' + Date.now(), { cache: 'no-store' });
        if (!res.ok) throw new Error(res.status);
        const data = await res.json();
        products   = Array.isArray(data.products) ? data.products : [];
        categories = data.categories || {};
        contacts   = data.contacts || {};
    } catch (e) {
        console.warn('Каталог пока не загружен', e);
    }

    renderContactInfo();
    renderProducts();
    updateSidebarCategories();
    updateCalcLink();
});

// ---------- Сдержанный моушен ----------
function initHeaderScroll() {
    const header = document.getElementById('siteHeader');
    if (!header) return;
    const onScroll = () => header.classList.toggle('scrolled', window.scrollY > 24);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
}

function initMonolithLight() {
    const monolith = document.getElementById('heroMonolith');
    if (!monolith || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const leftFacets  = monolith.querySelectorAll('[data-facet="left"]');
    const rightFacets = monolith.querySelectorAll('[data-facet="right"]');

    monolith.addEventListener('pointermove', e => {
        const rect = monolith.getBoundingClientRect();
        const nx = (e.clientX - rect.left) / rect.width;
        const ny = (e.clientY - rect.top) / rect.height;
        monolith.style.setProperty('--mx', `${(nx * 100).toFixed(1)}%`);
        monolith.style.setProperty('--my', `${(ny * 100).toFixed(1)}%`);

        const shift = (nx - 0.5) * 0.14;
        leftFacets.forEach(p => { p.style.filter = `brightness(${(1 - shift).toFixed(3)})`; });
        rightFacets.forEach(p => { p.style.filter = `brightness(${(1 + shift).toFixed(3)})`; });
    });

    monolith.addEventListener('pointerleave', () => {
        monolith.style.setProperty('--mx', '50%');
        monolith.style.setProperty('--my', '42%');
        leftFacets.forEach(p => { p.style.filter = ''; });
        rightFacets.forEach(p => { p.style.filter = ''; });
    });
}

// ---------- Страницы ----------
function showPage(pageId, isInitialLoad = false) {
    currentPage = pageId;
    document.querySelectorAll('.page-section').forEach(s => {
        s.classList.remove('active', 'page-entering');
    });
    const target = document.getElementById(`${pageId}Page`);
    if (target) {
        target.classList.add('active');
        if (!isInitialLoad) {
            void target.offsetWidth;
            target.classList.add('page-entering');
        }
    }
    updateActiveNav();
    closeMobileMenu();
    if (!isInitialLoad) window.scrollTo({ top: 0, behavior: 'instant' });
}

function updateActiveNav() {
    const titles = { home: 'Главная', catalog: 'Каталог', portfolio: 'Наши работы', services: 'Услуги', about: 'О компании', contacts: 'Контакты' };
    document.querySelectorAll('.nav-link, .mobile-nav-link').forEach(link => {
        link.classList.toggle('active', link.textContent.trim() === titles[currentPage]);
    });
}

document.querySelectorAll('.logo').forEach(el => el.addEventListener('click', () => showPage('home')));

// ---------- Контакты ----------
function renderContactInfo() {
    if (contacts.company) {
        document.querySelectorAll('[data-company]').forEach(el => el.textContent = contacts.company);
    }
    const tel = contacts.phone ? `tel:+${contacts.phone}` : '#';
    const pretty = formatPhoneNumber(contacts.phone);
    ['headerPhone', 'contactsPhoneLink'].forEach(id => {
        const el = document.getElementById(id);
        if (el) { el.href = tel; el.textContent = pretty; }
    });
    ['floatingCallBtn', 'heroCallBtn', 'modalCallBtn'].forEach(id => setLink(id, tel, !!contacts.phone));

    const tg = contacts.telegram ? `https://t.me/${contacts.telegram}` : '#';
    const wa = contacts.whatsapp ? `https://wa.me/${contacts.whatsapp}` : '#';
    setLink('heroTelegramBtn', tg, !!contacts.telegram);
    setLink('contactsTelegramBtn', tg, !!contacts.telegram);
    setLink('heroWhatsappBtn', wa, !!contacts.whatsapp);
    setLink('contactsWhatsappBtn', wa, !!contacts.whatsapp);

    const show = (rowId, valueId, value, href) => {
        const row = document.getElementById(rowId);
        const el = document.getElementById(valueId);
        if (!row || !el) return;
        row.style.display = value ? '' : 'none';
        el.textContent = value || '';
        if (href) el.href = href;
    };
    show('contactsAddressRow', 'contactsAddress', contacts.address);
    show('contactsEmailRow', 'contactsEmail', contacts.email, contacts.email ? `mailto:${contacts.email}` : '#');
    show('contactsHoursRow', 'contactsHours', contacts.hours);

    const footerHours = document.getElementById('footerHours');
    if (footerHours && contacts.hours) footerHours.textContent = contacts.hours;
}

// ---------- Каталог ----------
function searchProducts() {
    searchQuery = document.getElementById('searchInput').value.toLowerCase();
    renderProducts();
}

function toggleQuickFilter(filter, btn) {
    btn.classList.toggle('active');
    if (filter === 'granite' || filter === 'marble') {
        const material = filter === 'granite' ? 'Гранит' : 'Мрамор';
        quickFilters.material = btn.classList.contains('active')
            ? [...quickFilters.material, material]
            : quickFilters.material.filter(m => m !== material);
    } else {
        document.querySelectorAll('#quickFilters .filter-btn').forEach(b => {
            if (b !== btn && b.textContent.includes('₽')) b.classList.remove('active');
        });
        quickFilters.price = btn.classList.contains('active') ? filter : '';
    }
    renderProducts();
}

function renderProducts() {
    const grid = document.getElementById('productsGrid');
    if (!grid) return;

    let list = products;
    if (currentFilterCategory !== 'all') list = list.filter(p => p.category === currentFilterCategory);
    if (searchQuery) {
        list = list.filter(p =>
            (p.name || '').toLowerCase().includes(searchQuery) ||
            (p.sku || '').toLowerCase().includes(searchQuery) ||
            (p.description || '').toLowerCase().includes(searchQuery));
    }
    if (quickFilters.material.length) {
        list = list.filter(p => quickFilters.material.some(m => (p.material || '').toLowerCase().includes(m.toLowerCase())));
    }
    if (quickFilters.price) {
        list = list.filter(p => {
            const n = numericPrice(p);
            if (quickFilters.price === 'price_low')  return n > 0 && n <= 30000;
            if (quickFilters.price === 'price_mid')  return n > 30000 && n <= 50000;
            if (quickFilters.price === 'price_high') return n > 50000;
            return true;
        });
    }

    grid.innerHTML = '';
    if (!list.length) {
        grid.innerHTML = `<div class="empty-state"><h3>Позиции не найдены</h3><p>${
            products.length ? 'Попробуйте изменить запрос или снять часть фильтров.' : 'Каталог наполняется — уточните наличие моделей по телефону.'}</p></div>`;
        return;
    }

    const frag = document.createDocumentFragment();
    list.forEach(product => {
        const card = document.createElement('article');
        card.className = 'product-card';
        card.tabIndex = 0;
        card.setAttribute('role', 'button');
        const open = () => openProductModal(product);
        card.addEventListener('click', open);
        card.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
        });
        card.innerHTML = `
            <div class="product-image"></div>
            <div class="product-info">
                <h3 class="product-name">${esc(product.name)}</h3>
                <p class="product-material">${esc(product.material || 'Материал уточняйте')} · ${esc(product.sku)}</p>
                <p class="product-price">${esc(priceText(product.price))}</p>
            </div>`;
        card.querySelector('.product-image').style.backgroundImage = `url(${JSON.stringify(imageUrl(product.image))})`;
        frag.appendChild(card);
    });
    grid.appendChild(frag);
}

function updateSidebarCategories() {
    const sidebar = document.getElementById('sidebarCategories');
    if (!sidebar) return;
    const item = (key, label, count) => `
        <li class="category-item">
            <span class="category-link ${currentFilterCategory === key ? 'active' : ''}" data-cat="${esc(key)}">
                <span>${esc(label)}</span><span class="category-count">${count}</span>
            </span>
        </li>`;
    let html = item('all', 'Все модели', products.length);
    Object.keys(categories).forEach(name => {
        const count = products.filter(p => p.category === name).length;
        if (count) html += item(name, name, count);
    });
    sidebar.innerHTML = html;
}

document.addEventListener('click', e => {
    const link = e.target.closest('#sidebarCategories [data-cat]');
    if (!link) return;
    currentFilterCategory = link.dataset.cat;
    renderProducts();
    updateSidebarCategories();
});

// ---------- Карточка товара ----------
function openProductModal(product) {
    document.getElementById('modalTitle').textContent = product.name;
    document.getElementById('modalSubtitle').textContent =
        [product.material, product.sku ? `Артикул ${product.sku}` : ''].filter(Boolean).join(' · ');
    document.getElementById('modalDescription').textContent = product.description || '';
    const img = document.getElementById('modalImage');
    img.src = imageUrl(product.image);
    img.alt = product.name;

    const specs = [
        ['Цена', priceText(product.price)],
        ['Материал', product.material],
        ['Размер', product.size],
        ['Комплектация', product.set_includes],
        ['Обработка', product.processing],
        ['Срок изготовления', product.production_time],
        ['Наличие', product.in_stock]
    ].filter(([, v]) => v);
    document.getElementById('modalSpecs').innerHTML = specs.map(([l, v]) =>
        `<div class="spec-item"><span class="spec-label">${esc(l)}</span><span class="spec-value">${esc(v)}</span></div>`).join('');

    setLink('modalAskBtn', messageLink(`Здравствуйте! Интересует ${product.name} (артикул ${product.sku}). Подскажите, пожалуйста, подробности.`));
    document.getElementById('productModal').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.remove('active');
    document.body.style.overflow = '';
}

document.getElementById('productModal').addEventListener('click', e => {
    if (e.target.id === 'productModal') closeModal('productModal');
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        closeModal('productModal');
        closeMobileMenu();
    }
});

// ---------- Работы ----------
function renderPortfolio(filter = 'all') {
    const grid = document.getElementById('portfolioGrid');
    if (!grid) return;
    const names = { single: 'Одиночный памятник', double: 'Двойной памятник', complex: 'Мемориальный комплекс' };
    const list = filter === 'all' ? portfolioItems : portfolioItems.filter(i => i.type === filter);
    grid.innerHTML = list.map(i => `
        <article class="portfolio-item">
            <div class="portfolio-image" style="background-image:url(&quot;${PLACEHOLDER}&quot;)"></div>
            <div class="portfolio-info">
                <div class="portfolio-type">${esc(names[i.type] || i.type)}</div>
                <h3 class="portfolio-title">${esc(i.title)}</h3>
                <p class="portfolio-details">${esc(i.material)} · ${esc(i.location)}</p>
            </div>
        </article>`).join('');
}

function filterPortfolio(filter) {
    const labels = { all: 'Все работы', single: 'Одиночные', double: 'Двойные', complex: 'Комплексы' };
    document.querySelectorAll('.portfolio-filters .filter-btn').forEach(btn =>
        btn.classList.toggle('active', btn.textContent.trim() === labels[filter]));
    renderPortfolio(filter);
}

// ---------- Калькулятор ----------
const CALC_LABELS = {
    type: { single: 'Одиночный', double: 'Двойной', complex: 'Мемориальный комплекс' },
    material: { granite: 'Гранит', marble: 'Мрамор' },
    services: { portrait: 'Портрет', engraving: 'Гравировка', flower: 'Цветник' }
};

function selectCalcOption(el, group) {
    document.querySelectorAll(`[data-${group}]`).forEach(x => x.classList.remove('selected'));
    el.classList.add('selected');
    calculatorData[group] = el.dataset[group];
    updateCalculatorPrice();
}

function toggleCalcOption(el) {
    el.classList.toggle('selected');
    const s = el.dataset.service;
    calculatorData.services = el.classList.contains('selected')
        ? [...calculatorData.services, s]
        : calculatorData.services.filter(x => x !== s);
    updateCalculatorPrice();
}

function updateCalculatorPrice() {
    let price = 25000;
    if (calculatorData.type === 'double') price = 45000;
    if (calculatorData.type === 'complex') price = 80000;
    if (calculatorData.material === 'marble') price *= 1.3;
    if (calculatorData.services.includes('portrait')) price += 8000;
    if (calculatorData.services.includes('engraving')) price += 5000;
    if (calculatorData.services.includes('flower')) price += 12000;

    const priceEl = document.getElementById('calcPrice');
    if (priceEl) priceEl.textContent = `от ${formatPrice(Math.round(price))} ₽`;

    const breakdown = document.getElementById('calcBreakdown');
    if (breakdown) {
        const extras = calculatorData.services.length
            ? calculatorData.services.map(s => CALC_LABELS.services[s]).join(', ')
            : 'Базовая комплектация';
        breakdown.innerHTML = `
            <li><span>Тип</span><strong>${esc(CALC_LABELS.type[calculatorData.type] || 'Одиночный')}</strong></li>
            <li><span>Материал</span><strong>${esc(CALC_LABELS.material[calculatorData.material] || 'Гранит')}</strong></li>
            <li><span>Дополнительно</span><strong>${esc(extras)}</strong></li>`;
    }

    updateCalcLink();
}

function updateCalcLink() {
    const parts = [
        calculatorData.type && `тип: ${CALC_LABELS.type[calculatorData.type].toLowerCase()}`,
        calculatorData.material && `материал: ${CALC_LABELS.material[calculatorData.material].toLowerCase()}`,
        calculatorData.services.length && `доп.: ${calculatorData.services.map(s => CALC_LABELS.services[s].toLowerCase()).join(', ')}`
    ].filter(Boolean);
    const text = 'Здравствуйте! Хочу рассчитать стоимость памятника' + (parts.length ? ` (${parts.join('; ')})` : '') + '.';
    setLink('calcAskBtn', messageLink(text));
}

// ---------- FAQ и мобильное меню ----------
function toggleFAQ(button) {
    const item = button.parentElement;
    const expanded = item.classList.toggle('active');
    button.setAttribute('aria-expanded', String(expanded));
}

function toggleMobileMenu() {
    const nav = document.querySelector('.mobile-nav');
    const overlay = document.querySelector('.mobile-nav-overlay');
    const open = nav.classList.toggle('active');
    overlay.classList.toggle('active', open);
    document.body.style.overflow = open ? 'hidden' : '';
}

function closeMobileMenu() {
    document.querySelector('.mobile-nav').classList.remove('active');
    document.querySelector('.mobile-nav-overlay').classList.remove('active');
    document.body.style.overflow = '';
}
