<?php
require __DIR__ . '/lib.php';
$c = load_content();
$s = $c['site'];
$placeholder = 'assets/placeholder.svg';
?>
<!DOCTYPE html>
<html lang="uk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($s['title']) ?></title>
<meta name="description" content="<?= e($s['tagline']) ?>">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>

<header class="topbar">
  <div class="wrap topbar-inner">
    <a href="#" class="brand">
      <?php if (!empty($s['logo'])): ?><img src="<?= e($s['logo']) ?>" alt="" class="logo"><?php endif; ?>
      <span><?= e($s['title']) ?></span>
    </a>
    <nav>
      <a href="#about"><?= e($c['about']['heading']) ?></a>
      <a href="#services"><?= e($c['services']['heading']) ?></a>
      <?php if (!empty($c['gallery']['images'])): ?><a href="#gallery"><?= e($c['gallery']['heading']) ?></a><?php endif; ?>
      <a href="#contact"><?= e($c['contact']['heading']) ?></a>
    </nav>
  </div>
</header>

<section class="hero">
  <div class="wrap hero-inner">
    <div>
      <p class="eyebrow"><?= e($s['tagline']) ?></p>
      <h1><?= e($c['hero']['heading']) ?></h1>
      <?= paragraphs($c['hero']['text']) ?>
      <?php if (!empty($c['hero']['button'])): ?><a class="btn" href="#contact"><?= e($c['hero']['button']) ?></a><?php endif; ?>
    </div>
    <img class="hero-img" src="<?= img_src($c['hero']['image'], $placeholder) ?>" alt="">
  </div>
</section>

<section id="about" class="section">
  <div class="wrap two-col">
    <img src="<?= img_src($c['about']['image'], $placeholder) ?>" alt="" class="rounded">
    <div>
      <h2><?= e($c['about']['heading']) ?></h2>
      <?= paragraphs($c['about']['text']) ?>
    </div>
  </div>
</section>

<section id="services" class="section alt">
  <div class="wrap">
    <h2><?= e($c['services']['heading']) ?></h2>
    <div class="cards">
      <?php foreach ($c['services']['items'] as $item): ?>
      <article class="card">
        <?php if (!empty($item['image'])): ?><img src="<?= e($item['image']) ?>" alt=""><?php endif; ?>
        <h3><?= e($item['title']) ?></h3>
        <?= paragraphs($item['text']) ?>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if (!empty($c['gallery']['images'])): ?>
<section id="gallery" class="section">
  <div class="wrap">
    <h2><?= e($c['gallery']['heading']) ?></h2>
    <div class="gallery">
      <?php foreach ($c['gallery']['images'] as $g): ?>
      <a href="<?= e($g) ?>" target="_blank" rel="noopener"><img src="<?= e($g) ?>" alt="" loading="lazy"></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section id="contact" class="section alt">
  <div class="wrap">
    <h2><?= e($c['contact']['heading']) ?></h2>
    <ul class="contacts">
      <?php if ($c['contact']['phone']): ?><li><strong>Телефон</strong><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $c['contact']['phone'])) ?>"><?= e($c['contact']['phone']) ?></a></li><?php endif; ?>
      <?php if ($c['contact']['email']): ?><li><strong>E-mail</strong><a href="mailto:<?= e($c['contact']['email']) ?>"><?= e($c['contact']['email']) ?></a></li><?php endif; ?>
      <?php if ($c['contact']['address']): ?><li><strong>Адреса</strong><span><?= e($c['contact']['address']) ?></span></li><?php endif; ?>
      <?php if ($c['contact']['hours']): ?><li><strong>Графік</strong><span><?= e($c['contact']['hours']) ?></span></li><?php endif; ?>
    </ul>
  </div>
</section>

<footer class="footer">
  <div class="wrap">© <?= date('Y') ?> <?= e($s['title']) ?></div>
</footer>

</body>
</html>
