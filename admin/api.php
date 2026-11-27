<?php
// API админки: принимает JSON-запросы только от вошедшего администратора.
define('SITE_ROOT', dirname(__DIR__));
require SITE_ROOT . '/private/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(['ok' => false, 'error' => 'Метод не поддерживается'], 405);

start_session();
if (!is_logged_in()) reply(['ok' => false, 'error' => 'Нужно войти заново', 'relogin' => true], 401);

$req = json_decode(file_get_contents('php://input'), true);
if (!is_array($req)) reply(['ok' => false, 'error' => 'Неверный запрос'], 400);
if (!check_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) reply(['ok' => false, 'error' => 'Сессия устарела, обновите страницу'], 403);

$action = $req['action'] ?? '';

try {
    switch ($action) {

        case 'load':
            reply(['ok' => true, 'data' => site_read()]);

        case 'save_contacts': {
            $c = $req['contacts'] ?? [];
            $data = site_read();
            $data['contacts'] = [
                'company'  => clean_str($c['company'] ?? '', 100),
                'phone'    => clean_digits($c['phone'] ?? ''),
                'telegram' => preg_replace('/[^A-Za-z0-9_]/', '', ltrim(clean_str($c['telegram'] ?? '', 64), '@')),
                'whatsapp' => clean_digits($c['whatsapp'] ?? ''),
                'email'    => filter_var(clean_str($c['email'] ?? '', 120), FILTER_VALIDATE_EMAIL) ?: '',
                'address'  => clean_str($c['address'] ?? '', 300),
                'hours'    => clean_str($c['hours'] ?? '', 300),
            ];
            site_write($data);
            reply(['ok' => true, 'data' => $data]);
        }

        case 'save_categories': {
            $in = $req['categories'] ?? [];
            if (!is_array($in)) reply(['ok' => false, 'error' => 'Неверные категории'], 400);
            $cats = [];
            foreach ($in as $name => $subs) {
                $name = clean_str($name, 100);
                if ($name === '' || count($cats) >= 100) continue;
                $list = [];
                foreach ((array)$subs as $s) {
                    $s = clean_str($s, 100);
                    if ($s !== '' && !in_array($s, $list, true) && count($list) < 100) $list[] = $s;
                }
                $cats[$name] = $list;
            }
            $data = site_read();
            $data['categories'] = $cats;
            site_write($data);
            reply(['ok' => true, 'data' => $data]);
        }

        // Импорт: обновляем товар по артикулу, новые добавляем. Дублей не бывает.
        case 'import_products': {
            $rows = $req['products'] ?? [];
            if (!is_array($rows)) reply(['ok' => false, 'error' => 'Нет товаров'], 400);
            $data = site_read();
            $index = [];
            foreach ($data['products'] as $i => $p) $index[mb_strtolower($p['sku'])] = $i;

            $added = 0; $updated = 0; $skipped = [];
            foreach ($rows as $n => $row) {
                $p = is_array($row) ? clean_product($row) : null;
                if (!$p) { $skipped[] = $n + 2; continue; } // +2: номер строки в Excel с учётом заголовка
                $key = mb_strtolower($p['sku']);
                if (isset($index[$key])) {
                    $old = $data['products'][$index[$key]];
                    // Пустая ячейка не стирает то, что уже было (например, фото)
                    foreach ($p as $f => $v) if ($v === '') $p[$f] = $old[$f] ?? '';
                    $p['sku'] = $old['sku']; // сохраняем написание артикула
                    $data['products'][$index[$key]] = $p;
                    $updated++;
                } else {
                    if (count($data['products']) >= MAX_PRODUCTS) { $skipped[] = $n + 2; continue; }
                    $data['products'][] = $p;
                    $index[$key] = count($data['products']) - 1;
                    $added++;
                }
                // Новая категория из файла появится в списке автоматически
                if ($p['category'] !== '' && !isset($data['categories'][$p['category']])) {
                    $data['categories'][$p['category']] = [];
                }
                if ($p['category'] !== '' && $p['subcategory'] !== ''
                    && !in_array($p['subcategory'], $data['categories'][$p['category']], true)) {
                    $data['categories'][$p['category']][] = $p['subcategory'];
                }
            }
            site_write($data);
            reply(['ok' => true, 'data' => $data, 'added' => $added, 'updated' => $updated, 'skipped' => $skipped]);
        }

        case 'save_product': {
            $p = clean_product((array)($req['product'] ?? []));
            if (!$p) reply(['ok' => false, 'error' => 'Заполните артикул и название'], 400);
            $orig = mb_strtolower(clean_str($req['original_sku'] ?? '', 60));
            $data = site_read();
            $pos = null;
            foreach ($data['products'] as $i => $x) {
                $k = mb_strtolower($x['sku']);
                if ($orig !== '' && $k === $orig) $pos = $i;
                elseif ($k === mb_strtolower($p['sku']) && $orig !== $k) {
                    reply(['ok' => false, 'error' => 'Товар с таким артикулом уже есть'], 400);
                }
            }
            if ($pos === null) $data['products'][] = $p; else $data['products'][$pos] = $p;
            site_write($data);
            reply(['ok' => true, 'data' => $data]);
        }

        case 'delete_products': {
            $skus = array_map(fn($s) => mb_strtolower(clean_str($s, 60)), (array)($req['skus'] ?? []));
            $data = site_read();
            $before = count($data['products']);
            $data['products'] = array_values(array_filter(
                $data['products'], fn($p) => !in_array(mb_strtolower($p['sku']), $skus, true)
            ));
            site_write($data);
            reply(['ok' => true, 'data' => $data, 'deleted' => $before - count($data['products'])]);
        }

        case 'change_password': {
            if (!check_password((string)($req['current'] ?? ''))) reply(['ok' => false, 'error' => 'Текущий пароль неверный'], 400);
            $new = (string)($req['new'] ?? '');
            if ($err = password_problem($new)) reply(['ok' => false, 'error' => $err], 400);
            set_password($new);
            session_regenerate_id(true);
            reply(['ok' => true]);
        }

        default:
            reply(['ok' => false, 'error' => 'Неизвестное действие'], 400);
    }
} catch (Throwable $e) {
    error_log('admin api: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Ошибка сервера при сохранении. Проверьте права на папку data.'], 500);
}
