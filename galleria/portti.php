<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/layout.php';
start_session();
lang();
header('X-Robots-Tag: noindex, nofollow');

// paluuosoite: vain sallitut parametrit
$r = '';
if (isset($_REQUEST['r']) && is_string($_REQUEST['r'])) {
    parse_str($_REQUEST['r'], $rq);
    $rq = array_intersect_key(is_array($rq) ? $rq : [], array_flip(['a', 'p']));
    $rq = array_filter($rq, 'is_string');
    $r = http_build_query($rq);
}
$target = 'index.php' . ($r !== '' ? '?' . $r : '');

if (isset($_GET['ulos'])) {
    unset($_SESSION['gallery_ok']);
    session_regenerate_id(true);
    header('Location: portti.php');
    exit;
}
if (gallery_unlocked()) {
    header('Location: ' . $target);
    exit;
}

$error = '';
$left = lock_seconds_left('gallery');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($left > 0) {
        $error = t('locked', (int) ceil($left / 60));
    } elseif (!csrf_check($_POST['csrf'] ?? null)) {
        $error = t('expired');
    } elseif (!empty($_POST['website'])) {               // hunajapurkki
        lock_register_fail('gallery');
        $error = t('wrong');
    } else {
        $hash = auth_get()['gallery_hash'] ?? '';
        $pw = (string) ($_POST['pw'] ?? '');
        if ($hash !== '' && password_verify($pw, $hash)) {
            lock_reset('gallery');
            session_regenerate_id(true);
            $_SESSION['gallery_ok'] = hash_tag($hash);
            header('Location: ' . $target);
            exit;
        }
        lock_register_fail('gallery');
        $left = lock_seconds_left('gallery');
        $error = $left > 0 ? t('locked', (int) ceil($left / 60)) : t('wrong');
    }
}

page_head(t('gate_title'));
?>
<main class="gate">
  <form method="post" class="gate-box" autocomplete="off">
    <h1><?= h(t('gate_title')) ?></h1>
    <p><?= h(t('gate_text')) ?></p>
    <?php if ($error): ?><p class="err" role="alert"><?= h($error) ?></p><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="r" value="<?= h($r) ?>">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label class="fld"><span><?= h(t('password')) ?></span>
      <input type="password" name="pw" required autofocus autocomplete="current-password"></label>
    <button type="submit"><?= h(t('signin')) ?></button>
  </form>
</main>
<?php
page_foot();
