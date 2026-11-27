<?php
// Общие функции сайта. Папка private закрыта от посетителей (.htaccess).
if (!defined('SITE_ROOT')) { http_response_code(404); exit; }

define('DATA_FILE',     SITE_ROOT . '/data/site.json');      // публичные данные: каталог, контакты
define('ADMIN_FILE',    SITE_ROOT . '/private/admin.php');   // хэш пароля
define('ATTEMPTS_FILE', SITE_ROOT . '/private/attempts.php');// неудачные попытки входа

define('MAX_ATTEMPTS', 5);        // попыток до блокировки
define('LOCK_MINUTES', 15);       // на сколько блокировать
define('MAX_PRODUCTS', 5000);

// ---------- Файлы ----------

// Атомарная запись: пишем во временный файл и переименовываем,
// чтобы при сбое не остался «полусохранённый» каталог.
function write_file_atomic(string $path, string $content): void {
    $tmp = $path . '.tmp' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $content, LOCK_EX) === false) {
        throw new RuntimeException('Не удалось записать файл');
    }
    if (!rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException('Не удалось сохранить файл');
    }
}

// Секретные файлы начинаются с PHP-заглушки: даже если .htaccess
// не сработает, при открытии в браузере файл ничего не покажет.
const SECRET_GUARD = "<?php http_response_code(404); exit; ?>\n";

function secret_read(string $path, $default) {
    if (!is_file($path)) return $default;
    $raw = file_get_contents($path);
    $json = substr($raw, strlen(SECRET_GUARD));
    $data = json_decode($json, true);
    return is_array($data) ? $data : $default;
}

function secret_write(string $path, array $data): void {
    write_file_atomic($path, SECRET_GUARD . json_encode($data, JSON_UNESCAPED_UNICODE));
}

function default_site_data(): array {
    return [
        'contacts' => [
            'company'  => 'Каменный цветок',
            'phone'    => '73433221100',
            'telegram' => '',
            'whatsapp' => '',
            'email'    => '',
            'address'  => '',
            'hours'    => 'Пн–Пт: 09:00–19:00, Сб: 09:00–16:00, Вс: выходной',
        ],
        'categories' => [
            'Одиночные' => [],
            'Двойные'   => [],
            'Мемориальные комплексы' => [],
            'Атрибуты'  => ['Вазы и лампады', 'Надгробные плиты', 'Ограждения'],
        ],
        'products' => [],
        'updated'  => date('c'),
    ];
}

function site_read(): array {
    if (!is_file(DATA_FILE)) return default_site_data();
    $data = json_decode(file_get_contents(DATA_FILE), true);
    return is_array($data) ? $data + default_site_data() : default_site_data();
}

function site_write(array $data): void {
    $data['updated'] = date('c');
    write_file_atomic(DATA_FILE, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

// ---------- Очистка данных ----------

function clean_str($v, int $max = 300): string {
    $s = is_scalar($v) ? trim((string)$v) : '';
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    return mb_substr($s, 0, $max);
}

function clean_digits($v): string {
    return substr(preg_replace('/\D/', '', (string)$v), 0, 15);
}

// Картинка: только внешняя ссылка http(s) или файл из папки uploads.
function clean_image($v): string {
    $s = clean_str($v, 500);
    if (preg_match('~^https?://[^\s"\'<>]+$~i', $s)) return $s;
    if (preg_match('~^uploads/[A-Za-z0-9._/-]+$~', $s) && strpos($s, '..') === false) return $s;
    return '';
}

const PRODUCT_FIELDS = [
    'sku' => 60, 'name' => 200, 'category' => 100, 'subcategory' => 100,
    'material' => 150, 'size' => 150, 'price' => 60, 'description' => 3000,
    'in_stock' => 30, 'production_time' => 100, 'set_includes' => 300, 'processing' => 100,
];

function clean_product(array $p): ?array {
    $out = [];
    foreach (PRODUCT_FIELDS as $f => $max) $out[$f] = clean_str($p[$f] ?? '', $max);
    $out['image'] = clean_image($p['image'] ?? '');
    if ($out['sku'] === '' || $out['name'] === '') return null;
    return $out;
}

// ---------- Сессия и вход ----------

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('adm_sess');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => $https,
        'httponly' => true, 'samesite' => 'Strict',
    ]);
    session_start();
    // Выход по бездействию через 2 часа
    if (!empty($_SESSION['last']) && time() - $_SESSION['last'] > 7200) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last'] = time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function is_logged_in(): bool {
    return !empty($_SESSION['admin']);
}

function admin_exists(): bool {
    return !empty(secret_read(ADMIN_FILE, [])['hash']);
}

function set_password(string $password): void {
    secret_write(ADMIN_FILE, ['hash' => password_hash($password, PASSWORD_DEFAULT)]);
}

function check_password(string $password): bool {
    $hash = secret_read(ADMIN_FILE, [])['hash'] ?? '';
    return $hash !== '' && password_verify($password, $hash);
}

function password_problem(string $p): ?string {
    if (mb_strlen($p) < 10) return 'Пароль должен быть не короче 10 символов';
    if (!preg_match('/\d/', $p) || !preg_match('/\p{L}/u', $p)) return 'В пароле нужны и буквы, и цифры';
    return null;
}

// Ограничение попыток входа по IP
function client_ip(): string {
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

function lock_seconds_left(): int {
    $all = secret_read(ATTEMPTS_FILE, []);
    $rec = $all[client_ip()] ?? null;
    if (!$rec || ($rec['count'] ?? 0) < MAX_ATTEMPTS) return 0;
    return max(0, ($rec['time'] + LOCK_MINUTES * 60) - time());
}

function register_failed_login(): void {
    $all = secret_read(ATTEMPTS_FILE, []);
    $now = time();
    // Чистим старые записи
    foreach ($all as $ip => $r) if ($now - ($r['time'] ?? 0) > LOCK_MINUTES * 60) unset($all[$ip]);
    $ip = client_ip();
    $all[$ip] = ['count' => ($all[$ip]['count'] ?? 0) + 1, 'time' => $now];
    secret_write(ATTEMPTS_FILE, $all);
}

function clear_failed_logins(): void {
    $all = secret_read(ATTEMPTS_FILE, []);
    unset($all[client_ip()]);
    secret_write(ATTEMPTS_FILE, $all);
}

function check_csrf(?string $token): bool {
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

function h($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
