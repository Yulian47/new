<?php
require dirname(__DIR__) . '/lib.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$auth = load_auth();
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$error = null;

function redirect_self(?string $msg = null): never
{
    if ($msg) {
        $_SESSION['flash'] = $msg;
    }
    header('Location: ./');
    exit;
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Сесія застаріла. Оновіть сторінку й спробуйте ще раз.');
    }
}

// Приймає завантажений файл, повертає шлях відносно кореня сайту або null.
function store_upload(array $f, ?string &$err): ?string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'Не вдалося завантажити «' . $f['name'] . '» (можливо, файл завеликий).';
        return null;
    }
    if ($f['size'] > 10 * 1024 * 1024) {
        $err = 'Файл «' . $f['name'] . '» більший за 10 МБ.';
        return null;
    }
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime])) {
        $err = 'Файл «' . $f['name'] . '» не є картинкою (JPG, PNG, WEBP, GIF).';
        return null;
    }
    $name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        $err = 'Не вдалося зберегти файл на сервері (перевірте права на папку uploads).';
        return null;
    }
    return 'uploads/' . $name;
}

function delete_upload(?string $path): void
{
    if ($path && str_starts_with($path, 'uploads/')) {
        $full = UPLOAD_DIR . '/' . basename($path);
        if (is_file($full)) {
            @unlink($full);
        }
    }
}

// Заміна однієї картинки: нове завантаження або видалення.
function handle_image(string $key, ?string $current, array &$errors): string
{
    if (!empty($_POST['remove'][$key])) {
        delete_upload($current);
        $current = '';
    }
    $f = upload_field($key);
    if ($f) {
        $err = null;
        $new = store_upload($f, $err);
        if ($err) {
            $errors[] = $err;
        }
        if ($new) {
            delete_upload($current);
            $current = $new;
        }
    }
    return (string) $current;
}

function upload_field(string $key): ?array
{
    $u = $_FILES['img'] ?? null;
    if (!$u || !isset($u['name'][$key])) {
        return null;
    }
    return ['name' => $u['name'][$key], 'tmp_name' => $u['tmp_name'][$key], 'error' => $u['error'][$key], 'size' => $u['size'][$key]];
}

function post_str(array $src, string $k): string
{
    return trim((string) ($src[$k] ?? ''));
}

// ---------- Дії ----------

$action = $_POST['action'] ?? '';

if ($action === 'setup' && !$auth) {
    check_csrf();
    $p = (string) ($_POST['password'] ?? '');
    if (mb_strlen($p) < 8) {
        $error = 'Пароль має бути щонайменше 8 символів.';
    } elseif ($p !== ($_POST['password2'] ?? '')) {
        $error = 'Паролі не збігаються.';
    } else {
        save_auth($p);
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        redirect_self('Пароль створено. Ласкаво просимо!');
    }
}

if ($action === 'login' && $auth) {
    check_csrf();
    if (password_verify((string) ($_POST['password'] ?? ''), $auth['hash'])) {
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        redirect_self();
    }
    sleep(1);
    $error = 'Невірний пароль.';
}

if ($action === 'logout') {
    check_csrf();
    $_SESSION = [];
    session_destroy();
    header('Location: ./');
    exit;
}

$logged = !empty($_SESSION['ok']) && $auth;

if ($logged && $action === 'password') {
    check_csrf();
    $p = (string) ($_POST['new_password'] ?? '');
    if (!password_verify((string) ($_POST['old_password'] ?? ''), $auth['hash'])) {
        $error = 'Поточний пароль невірний.';
    } elseif (mb_strlen($p) < 8) {
        $error = 'Новий пароль має бути щонайменше 8 символів.';
    } else {
        save_auth($p);
        redirect_self('Пароль змінено.');
    }
}

if ($logged && $action === 'save') {
    check_csrf();
    $old = load_content();
    $c = $old;
    $errors = [];
    $P = $_POST;

    $c['site']['title'] = post_str($P['site'] ?? [], 'title');
    $c['site']['tagline'] = post_str($P['site'] ?? [], 'tagline');
    $c['site']['logo'] = handle_image('logo', $old['site']['logo'] ?? '', $errors);

    foreach (['heading', 'text', 'button'] as $k) {
        $c['hero'][$k] = post_str($P['hero'] ?? [], $k);
    }
    $c['hero']['image'] = handle_image('hero', $old['hero']['image'] ?? '', $errors);

    foreach (['heading', 'text'] as $k) {
        $c['about'][$k] = post_str($P['about'] ?? [], $k);
    }
    $c['about']['image'] = handle_image('about', $old['about']['image'] ?? '', $errors);

    $c['services']['heading'] = post_str($P['services'] ?? [], 'heading');
    $items = [];
    foreach (($P['items'] ?? []) as $i => $it) {
        $id = preg_replace('/[^a-z0-9_]/i', '', (string) $i);
        $currentImg = $it['image'] ?? '';
        if (!str_starts_with((string) $currentImg, 'uploads/')) {
            $currentImg = '';
        }
        if (!empty($it['delete'])) {
            delete_upload($currentImg);
            continue;
        }
        $title = post_str($it, 'title');
        $text = post_str($it, 'text');
        $img = handle_image('item_' . $id, $currentImg, $errors);
        if ($title === '' && $text === '' && $img === '') {
            continue;
        }
        $items[] = ['title' => $title, 'text' => $text, 'image' => $img];
    }
    $c['services']['items'] = $items;

    $c['gallery']['heading'] = post_str($P['gallery'] ?? [], 'heading');
    $gallery = [];
    foreach (($old['gallery']['images'] ?? []) as $g) {
        if (in_array($g, $P['gallery_remove'] ?? [], true)) {
            delete_upload($g);
        } else {
            $gallery[] = $g;
        }
    }
    $nf = $_FILES['gallery_new'] ?? null;
    if ($nf && is_array($nf['name'])) {
        foreach ($nf['name'] as $i => $n) {
            $err = null;
            $path = store_upload(['name' => $n, 'tmp_name' => $nf['tmp_name'][$i], 'error' => $nf['error'][$i], 'size' => $nf['size'][$i]], $err);
            if ($err) {
                $errors[] = $err;
            }
            if ($path) {
                $gallery[] = $path;
            }
        }
    }
    $c['gallery']['images'] = $gallery;

    foreach (['heading', 'phone', 'email', 'address', 'hours'] as $k) {
        $c['contact'][$k] = post_str($P['contact'] ?? [], $k);
    }

    if (!save_content($c)) {
        $errors[] = 'Не вдалося записати зміни (перевірте права на папку data).';
    }
    redirect_self($errors ? 'Збережено з помилками: ' . implode(' ', $errors) : 'Зміни збережено. Сайт оновлено.');
}

$c = load_content();
$csrf = e($_SESSION['csrf']);

// ---------- Розмітка ----------

function img_field(string $key, string $label, ?string $current): string
{
    $preview = $current ? '<img src="../' . e($current) . '" alt="">' : '<div class="noimg">немає картинки</div>';
    $remove = $current ? '<label class="check"><input type="checkbox" name="remove[' . e($key) . ']" value="1"> видалити</label>' : '';
    return '<div class="imgfield"><span class="lbl">' . e($label) . '</span>' . $preview .
        '<input type="file" name="img[' . e($key) . ']" accept="image/*">' . $remove . '</div>';
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Редагування сайту</title>
<link rel="stylesheet" href="admin.css">
</head>
<body>

<?php if (!$auth): ?>
  <form method="post" class="box narrow">
    <h1>Створіть пароль адміністратора</h1>
    <p class="muted">Це перший вхід. Пароль знадобиться, щоб редагувати сайт.</p>
    <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="setup">
    <label>Пароль<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label>Повторіть пароль<input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
    <button>Створити</button>
  </form>

<?php elseif (!$logged): ?>
  <form method="post" class="box narrow">
    <h1>Вхід</h1>
    <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="login">
    <label>Пароль<input type="password" name="password" required autofocus autocomplete="current-password"></label>
    <button>Увійти</button>
  </form>

<?php else: ?>
  <header class="bar">
    <strong>Редагування сайту</strong>
    <div>
      <a href="../" target="_blank">Переглянути сайт ↗</a>
      <form method="post" class="inline">
        <input type="hidden" name="csrf" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="logout">
        <button class="link">Вийти</button>
      </form>
    </div>
  </header>

  <main class="main">
    <?php if ($flash): ?><div class="alert <?= str_contains($flash, 'помилк') ? 'err' : 'ok' ?>"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" id="editor">
      <input type="hidden" name="csrf" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="save">

      <section class="box">
        <h2>Загальне</h2>
        <label>Назва сайту / компанії<input name="site[title]" value="<?= e($c['site']['title']) ?>"></label>
        <label>Підзаголовок<input name="site[tagline]" value="<?= e($c['site']['tagline']) ?>"></label>
        <?= img_field('logo', 'Логотип', $c['site']['logo'] ?? '') ?>
      </section>

      <section class="box">
        <h2>Головний блок</h2>
        <label>Заголовок<input name="hero[heading]" value="<?= e($c['hero']['heading']) ?>"></label>
        <label>Текст<textarea name="hero[text]" rows="3"><?= e($c['hero']['text']) ?></textarea></label>
        <label>Текст кнопки (порожньо — без кнопки)<input name="hero[button]" value="<?= e($c['hero']['button']) ?>"></label>
        <?= img_field('hero', 'Головна картинка', $c['hero']['image'] ?? '') ?>
      </section>

      <section class="box">
        <h2>Про нас</h2>
        <label>Заголовок<input name="about[heading]" value="<?= e($c['about']['heading']) ?>"></label>
        <label>Текст <span class="muted">(порожній рядок = новий абзац)</span><textarea name="about[text]" rows="7"><?= e($c['about']['text']) ?></textarea></label>
        <?= img_field('about', 'Картинка', $c['about']['image'] ?? '') ?>
      </section>

      <section class="box">
        <h2>Послуги</h2>
        <label>Заголовок розділу<input name="services[heading]" value="<?= e($c['services']['heading']) ?>"></label>
        <div id="items">
          <?php foreach ($c['services']['items'] as $i => $it): ?>
          <fieldset class="item">
            <legend>Послуга <?= $i + 1 ?></legend>
            <input type="hidden" name="items[<?= $i ?>][image]" value="<?= e($it['image'] ?? '') ?>">
            <label>Назва<input name="items[<?= $i ?>][title]" value="<?= e($it['title']) ?>"></label>
            <label>Опис<textarea name="items[<?= $i ?>][text]" rows="3"><?= e($it['text']) ?></textarea></label>
            <?= img_field('item_' . $i, 'Картинка (необов\'язково)', $it['image'] ?? '') ?>
            <label class="check danger"><input type="checkbox" name="items[<?= $i ?>][delete]" value="1"> видалити цю послугу</label>
          </fieldset>
          <?php endforeach; ?>
        </div>
        <button type="button" class="secondary" id="add-item">+ Додати послугу</button>
        <template id="item-tpl">
          <fieldset class="item">
            <legend>Нова послуга</legend>
            <label>Назва<input name="items[__ID__][title]"></label>
            <label>Опис<textarea name="items[__ID__][text]" rows="3"></textarea></label>
            <div class="imgfield"><span class="lbl">Картинка (необов'язково)</span><input type="file" name="img[item___ID__]" accept="image/*"></div>
          </fieldset>
        </template>
      </section>

      <section class="box">
        <h2>Галерея</h2>
        <label>Заголовок розділу<input name="gallery[heading]" value="<?= e($c['gallery']['heading']) ?>"></label>
        <div class="thumbs">
          <?php foreach ($c['gallery']['images'] as $g): ?>
          <label class="thumb"><img src="../<?= e($g) ?>" alt=""><span><input type="checkbox" name="gallery_remove[]" value="<?= e($g) ?>"> видалити</span></label>
          <?php endforeach; ?>
          <?php if (!$c['gallery']['images']): ?><p class="muted">Поки немає фото. Без фото розділ не показується на сайті.</p><?php endif; ?>
        </div>
        <label>Додати фото (можна кілька одразу)<input type="file" name="gallery_new[]" accept="image/*" multiple></label>
      </section>

      <section class="box">
        <h2>Контакти</h2>
        <label>Заголовок<input name="contact[heading]" value="<?= e($c['contact']['heading']) ?>"></label>
        <label>Телефон<input name="contact[phone]" value="<?= e($c['contact']['phone']) ?>"></label>
        <label>E-mail<input name="contact[email]" type="email" value="<?= e($c['contact']['email']) ?>"></label>
        <label>Адреса<input name="contact[address]" value="<?= e($c['contact']['address']) ?>"></label>
        <label>Графік роботи<input name="contact[hours]" value="<?= e($c['contact']['hours']) ?>"></label>
      </section>

      <div class="savebar"><button>Зберегти зміни</button></div>
    </form>

    <form method="post" class="box">
      <h2>Змінити пароль</h2>
      <input type="hidden" name="csrf" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="password">
      <label>Поточний пароль<input type="password" name="old_password" required autocomplete="current-password"></label>
      <label>Новий пароль<input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
      <button class="secondary">Змінити пароль</button>
    </form>
  </main>

  <script>
    let n = 0;
    document.getElementById('add-item').addEventListener('click', () => {
      const id = 'new' + (n++);
      const html = document.getElementById('item-tpl').innerHTML.replaceAll('__ID__', id);
      document.getElementById('items').insertAdjacentHTML('beforeend', html);
    });
    // Прев'ю картинки одразу після вибору файлу.
    document.addEventListener('change', (ev) => {
      const input = ev.target;
      if (input.type !== 'file' || input.multiple || !input.files[0]) return;
      const box = input.closest('.imgfield');
      let img = box.querySelector('img');
      if (!img) {
        img = document.createElement('img');
        const ph = box.querySelector('.noimg');
        ph ? ph.replaceWith(img) : input.before(img);
      }
      img.src = URL.createObjectURL(input.files[0]);
    });
  </script>
<?php endif; ?>

</body>
</html>
