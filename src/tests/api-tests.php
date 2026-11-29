<?php
// tests/api-tests.php — автоматические тесты API (комплексная проверка серверной части).
//
// Запуск (сервер должен быть запущен: php -S localhost:8000 -t public):
//     php tests/api-tests.php
//     php tests/api-tests.php http://localhost:8000     # другой адрес сервера
//
// Тест — это запрос и проверка ответа. Каждая проверка печатает PASS (прошла) или FAIL (не прошла) и пояснение.
// В начале база данных возвращается к исходному состоянию (bin/reset-db.php), поэтому тесты можно запускать сколько угодно раз.
// Код завершения 0 — все проверки прошли, 1 — есть ошибки (удобно для автоматического запуска).

declare(strict_types=1);

$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$root = dirname(__DIR__);

// ---------------------------------------------------------------------
// Инструменты теста (ГОТОВО)
// ---------------------------------------------------------------------

// Отправляет запрос. Возвращает ['status' => 200, 'headers' => [...], 'json' => [...], 'body' => '...'].
function call(string $method, string $path, ?array $body = null, ?string $token = null, ?string $rawBody = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $content = $rawBody ?? ($body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : null);
    if ($content !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    $context = stream_context_create(['http' => [
        'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $content ?? '',
        'ignore_errors' => true,                           // коды 4xx и 5xx — это тоже ответ, а не сбой
        'timeout' => 10,
    ]]);
    $text = @file_get_contents($base . $path, false, $context);
    if ($text === false) {
        fwrite(STDERR, "Не удалось подключиться к $base. Запущен ли сервер (php -S localhost:8000 -t public)?\n");
        exit(2);
    }
    $status = 0;
    $responseHeaders = [];
    foreach ($http_response_header as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $responseHeaders[strtolower(trim($name))] = trim($value);
        }
    }
    return ['status' => $status, 'headers' => $responseHeaders, 'json' => json_decode($text, true), 'body' => $text];
}

// Входит в систему и возвращает токен.
function login(string $email, string $password = '123456'): string
{
    $r = call('POST', '/api/auth/login', ['email' => $email, 'password' => $password]);
    return $r['json']['token'] ?? '';
}

$passed = 0;
$failed = 0;

// Одна проверка: $ok — условие, $name — что проверяем, $details — что получили (печатается при ошибке).
function check(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  \033[32mPASS\033[0m  $name\n";
    } else {
        $failed++;
        echo "  \033[31mFAIL\033[0m  $name" . ($details !== '' ? "  ($details)" : '') . "\n";
    }
}

// Проверка кода ответа: expectStatus('POST /api/tasks без токена', 401, $response)
function expectStatus(string $name, int $expected, array $r): void
{
    check($name . ' → ' . $expected, $r['status'] === $expected, 'получен код ' . $r['status']);
}

function section(string $title): void
{
    echo "\n$title\n";
}

// Список записей из ответа. Если сервер ответил ошибкой (объект {"error": ...}), вернёт пустой массив,
// чтобы тест просто не прошёл, а не завершился аварийно.
function rows(array $r): array
{
    return is_array($r['json']) && array_is_list($r['json']) ? $r['json'] : [];
}

// Возвращаем исходные данные в базе (вывод скрипта не нужен: в Windows он уходит в NUL, в Linux и macOS — в /dev/null)
$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/reset-db.php') . ' > ' . $devNull, $resetStatus);
if ($resetStatus !== 0) {
    exit($resetStatus);
}

$manager = login('ivanov@example.com');
$employee = login('smirnova@example.com');

section('1. Вход и защита API');
$r = call('POST', '/api/auth/login', ['email' => 'ivanov@example.com', 'password' => '123456']);
expectStatus('вход менеджера', 200, $r);
check('случайный токен состоит из 64 hex-символов', ctype_xdigit($manager) && strlen($manager) === 64);
check('новый вход выдаёт другой токен', ($r['json']['token'] ?? $manager) !== $manager);
check('указан срок действия токена', strtotime($r['json']['expires_at'] ?? '') > time());
check('роль офис-менеджера', ($r['json']['user']['role'] ?? null) === 'manager');
check('хеш в ответе отсутствует', !str_contains($r['body'], 'password_hash'));
$r = call('GET', '/api/auth/me', null, $employee);
expectStatus('проверка сессии сотрудника', 200, $r);
check('роль и номер сотрудника', ($r['json']['role'] ?? null) === 'employee' && ($r['json']['employee_id'] ?? null) === 2);
check('me без хеша пароля', !str_contains($r['body'], 'password_hash'));
expectStatus('неверный пароль', 401, call('POST', '/api/auth/login', ['email' => 'ivanov@example.com', 'password' => '000000']));
expectStatus('неизвестная почта', 401, call('POST', '/api/auth/login', ['email' => 'unknown@example.com', 'password' => '123456']));
expectStatus('пустые данные входа', 422, call('POST', '/api/auth/login', [] , null, '{}'));
foreach (['bookings', 'employees', 'workspaces'] as $resource) {
    expectStatus("список $resource без токена", 401, call('GET', "/api/$resource"));
}
expectStatus('невалидный токен', 401, call('GET', '/api/bookings', null, 'bad'));
expectStatus('выход сотрудника по временному токену', 204, call('POST', '/api/auth/logout', null, $temp = login('smirnova@example.com')));
expectStatus('отозванный токен', 401, call('GET', '/api/auth/me', null, $temp));

section('2. Поиск, фильтры и чтение');
$r = call('GET', '/api/bookings', null, $manager);
expectStatus('список бронирований', 200, $r);
check('семь исходных бронирований', count(rows($r)) === 7);
check('в выдаче названия места и имя сотрудника', isset($r['json'][0]['workspace'], $r['json'][0]['employee']));
$r = call('GET', '/api/bookings?status=confirmed', null, $employee);
expectStatus('фильтр по статусу', 200, $r);
check('три подтверждённые брони', array_column(rows($r), 'status') === array_fill(0, 3, 'confirmed'));
$r = call('GET', '/api/bookings?sort=date', null, $manager);
$dates = array_column(rows($r), 'booking_date');
$sorted = $dates;
sort($sorted);
check('сортировка по дате', count($dates) === 7 && $dates === $sorted);
$r = call('GET', '/api/bookings?q=' . rawurlencode('алтай'), null, $manager);
check('поиск по месту без учёта регистра', $r['status'] === 200 && count(rows($r)) === 3);
$r = call('GET', '/api/bookings?q=' . rawurlencode("О'Коннор"), null, $manager);
check('апостроф обрабатывается как часть поискового текста', $r['status'] === 200 && rows($r) === []);
$r = call('GET', '/api/bookings?date=2026-10-01&workspace_id=1&employee_id=1', null, $manager);
check('одновременный фильтр по дате, месту и сотруднику', array_column(rows($r), 'id') === [1]);
expectStatus('бронь по номеру', 200, call('GET', '/api/bookings/1', null, $manager));
expectStatus('несуществующая бронь', 404, call('GET', '/api/bookings/999999', null, $manager));
expectStatus('несуществующий маршрут', 404, call('GET', '/api/missing', null, $manager));
$r = call('DELETE', '/api/bookings', null, $manager);
expectStatus('метод не предусмотрен маршрутом', 405, $r);
check('405 возвращает Allow', str_contains($r['headers']['allow'] ?? '', 'GET'));
check('у рабочего места есть три брони', count(rows(call('GET', '/api/workspaces/1/bookings', null, $manager))) === 3);
check('у сотрудника есть две брони', count(rows(call('GET', '/api/employees/1/bookings', null, $manager))) === 2);
check('фильтр отдела', array_column(rows(call('GET', '/api/employees?department=it', null, $manager)), 'id') === [1, 3]);
expectStatus('некорректный фильтр даты', 422, call('GET', '/api/bookings?date=2026-02-30', null, $manager));

section('3. Создание, изменение и удаление');
$data = ['workspace_id' => 5, 'employee_id' => 2, 'booking_date' => '2027-12-04', 'time_slot' => 'morning'];
$r = call('POST', '/api/bookings', $data, $manager);
expectStatus('создание брони', 201, $r);
$id = $r['json']['id'] ?? 0;
check('сервер выдал номер брони', is_int($id) && $id > 7);
check('201 возвращает Location', ($r['headers']['location'] ?? '') === "/api/bookings/$id");
check('дата и слот в согласованном формате', ($r['json']['booking_date'] ?? '') === $data['booking_date'] && ($r['json']['time_slot'] ?? '') === 'morning');
check('новая бронь первая по умолчанию', (rows(call('GET', '/api/bookings', null, $manager))[0]['id'] ?? null) === $id);
expectStatus('пересекающаяся бронь', 409, call('POST', '/api/bookings', array_replace($data, ['time_slot' => 'full_day']), $manager));
expectStatus('две половины дня независимы', 201, $other = call('POST', '/api/bookings', array_replace($data, ['time_slot' => 'afternoon']), $manager));
$r = call('PATCH', "/api/bookings/$id", ['status' => 'confirmed'], $manager);
expectStatus('подтверждение брони', 200, $r);
check('PATCH сохраняет другие поля', ($r['json']['status'] ?? '') === 'confirmed' && ($r['json']['employee_id'] ?? null) === 2);
expectStatus('PUT изменяет дату', 200, call('PUT', "/api/bookings/$id", ['booking_date' => '2027-12-05'], $manager));
expectStatus('сотруднику нельзя удалять бронь', 403, call('DELETE', "/api/bookings/$id", null, $employee));
expectStatus('сотрудник может отменить свою бронь', 200, call('PATCH', "/api/bookings/$id", ['status' => 'cancelled'], $employee));
expectStatus('после отмены слот освобождён', 201, $replacement = call('POST', '/api/bookings', array_replace($data, ['booking_date' => '2027-12-05']), $manager));
expectStatus('сотруднику нельзя менять чужую бронь', 403, call('PATCH', '/api/bookings/1', ['status' => 'cancelled'], $employee));
expectStatus('сотруднику нельзя назначить другого сотрудника', 403, call('POST', '/api/bookings', array_replace($data, ['employee_id' => 1]), $employee));
$r = call('POST', '/api/bookings', ['workspace_id' => 5, 'booking_date' => '2027-12-08'], $employee);
expectStatus('сотрудник бронирует для себя', 201, $r);
check('сотрудник подставлен из токена', ($r['json']['employee_id'] ?? null) === 2);
$r = call('POST', '/api/bookings', ['workspace_id' => 5], $manager);
expectStatus('отсутствующая дата', 422, $r);
check('422 содержит описание поля', isset($r['json']['errors']['booking_date']));
expectStatus('тело JSON должно быть объектом', 400, call('POST', '/api/bookings', null, $manager, '["bad"]'));
expectStatus('ссылка на отсутствующее место', 409, call('POST', '/api/bookings', array_replace($data, ['workspace_id' => 999999]), $manager));
$r = call('DELETE', "/api/bookings/$id", null, $manager);
expectStatus('менеджер удаляет бронь', 204, $r);
check('тело ответа 204 пустое', $r['body'] === '');
expectStatus('после удаления запись недоступна', 404, call('GET', "/api/bookings/$id", null, $manager));
expectStatus('повторное удаление', 404, call('DELETE', "/api/bookings/$id", null, $manager));

section('4. Управление местами и сотрудниками');
foreach ([
    'workspaces' => [['title' => 'Тестовое место', 'location' => '1 этаж'], ['description' => 'Описание']],
    'employees' => [['name' => 'Тестовый сотрудник', 'email' => 'test@example.com', 'department' => 'it'], ['department' => 'sales']],
] as $resource => [$body, $patch]) {
    expectStatus("$resource: сотруднику запрещено создание", 403, call('POST', "/api/$resource", $body, $employee));
    $r = call('POST', "/api/$resource", $body, $manager);
    expectStatus("$resource: менеджер создаёт запись", 201, $r);
    $path = "/api/$resource/" . ($r['json']['id'] ?? 0);
    expectStatus("$resource: чтение записи", 200, call('GET', $path, null, $manager));
    expectStatus("$resource: менеджер изменяет запись", 200, call('PATCH', $path, $patch, $manager));
    expectStatus("$resource: менеджер удаляет запись", 204, call('DELETE', $path, null, $manager));
}
expectStatus('нельзя удалить сотрудника с бронями', 409, call('DELETE', '/api/employees/1', null, $manager));
expectStatus('нельзя удалить место с бронями', 409, call('DELETE', '/api/workspaces/1', null, $manager));
expectStatus('повторный email', 409, call('POST', '/api/employees', ['name' => 'Копия записи', 'email' => 'ivanov@example.com', 'department' => 'it'], $manager));

section('5. Хранение данных авторизации');
define('BASE_PATH', $root);
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$pdo = App\Core\Database::connection();
$hashes = $pdo->query('SELECT password_hash FROM users')->fetchAll(PDO::FETCH_COLUMN);
check('в users только хеши учебных паролей', count($hashes) >= 2
    && count(array_filter($hashes, fn ($hash) => $hash !== '123456' && password_verify('123456', $hash))) === count($hashes));
$hash = hash('sha256', $manager);
$stored = $pdo->prepare('SELECT count(*) FROM auth_tokens WHERE token_hash = :hash');
$stored->execute(['hash' => $hash]);
check('токен хранится только в виде SHA-256', (int) $stored->fetchColumn() === 1 && $manager !== $hash);
$expire = $pdo->prepare("UPDATE auth_tokens SET expires_at = now() - interval '1 second' WHERE token_hash = :hash");
$expire->execute(['hash' => $hash]);
expectStatus('токен с истёкшим сроком', 401, call('GET', '/api/auth/me', null, $manager));

section('Итог');
echo "PASS: $passed | FAIL: $failed\n";
exit($failed === 0 ? 0 : 1);
