<?php
// Спільні функції: читання/запис контенту, екранування.

const DATA_DIR = __DIR__ . '/data';
const CONTENT_FILE = DATA_DIR . '/content.json';
// .php з exit на початку — файл не віддається навіть без .htaccess (nginx тощо).
const AUTH_FILE = DATA_DIR . '/auth.php';
const UPLOAD_DIR = __DIR__ . '/uploads';

function load_content(): array
{
    $json = @file_get_contents(CONTENT_FILE);
    $data = $json ? json_decode($json, true) : null;
    return is_array($data) ? $data : default_content();
}

function save_content(array $data): bool
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tmp = CONTENT_FILE . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) {
        return false;
    }
    return rename($tmp, CONTENT_FILE);
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

// Багаторядковий текст: абзаци з порожніх рядків, переноси рядків збережені.
function paragraphs(?string $s): string
{
    $out = '';
    foreach (preg_split('/\R{2,}/', trim((string) $s)) as $p) {
        if ($p !== '') {
            $out .= '<p>' . nl2br(e($p)) . '</p>';
        }
    }
    return $out;
}

function img_src(?string $path, string $fallback = ''): string
{
    $path = (string) $path;
    return e($path !== '' ? $path : $fallback);
}

function default_content(): array
{
    return [
        'site' => [
            'title' => 'Назва компанії',
            'tagline' => 'Короткий опис того, чим ви займаєтесь',
            'logo' => '',
        ],
        'hero' => [
            'heading' => 'Якісні послуги для вашого бізнесу',
            'text' => 'Розкажіть тут у двох-трьох реченнях, чому клієнтам варто обрати саме вас.',
            'button' => 'Зв\'язатися з нами',
            'image' => '',
        ],
        'about' => [
            'heading' => 'Про нас',
            'text' => "Тут розповідь про компанію: історія, досвід, цінності.\n\nЦей текст можна змінити в адмін-панелі.",
            'image' => '',
        ],
        'services' => [
            'heading' => 'Послуги',
            'items' => [
                ['title' => 'Послуга 1', 'text' => 'Короткий опис першої послуги.', 'image' => ''],
                ['title' => 'Послуга 2', 'text' => 'Короткий опис другої послуги.', 'image' => ''],
                ['title' => 'Послуга 3', 'text' => 'Короткий опис третьої послуги.', 'image' => ''],
            ],
        ],
        'gallery' => [
            'heading' => 'Наші роботи',
            'images' => [],
        ],
        'contact' => [
            'heading' => 'Контакти',
            'phone' => '+47 000 00 000',
            'email' => 'post@example.com',
            'address' => 'Адреса офісу',
            'hours' => 'Пн–Пт 09:00–17:00',
        ],
    ];
}

function load_auth(): ?array
{
    $raw = @file_get_contents(AUTH_FILE);
    if (!$raw) {
        return null;
    }
    $data = json_decode(substr($raw, strpos($raw, "\n") + 1), true);
    return is_array($data) && !empty($data['hash']) ? $data : null;
}

function save_auth(string $password): bool
{
    $json = json_encode(['hash' => password_hash($password, PASSWORD_DEFAULT)]);
    return file_put_contents(AUTH_FILE, "<?php exit; ?>\n" . $json, LOCK_EX) !== false;
}
