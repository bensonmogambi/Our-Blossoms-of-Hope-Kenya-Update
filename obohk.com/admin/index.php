<?php
/**
 * Gallery admin - Our Blossoms of Hope Kenya
 * Upload, edit, reorder and delete the photos shown in the website's Portfolio.
 */

declare(strict_types=1);
require __DIR__ . '/lib.php';

start_session();

/* ------------------------------------------------------------------ */
/* Handle form posts                                                   */
/* ------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // When a post is bigger than the server's post_max_size, PHP drops it entirely.
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('error', 'That upload was too large for the server (limit: ' . ini_get('post_max_size') . '). Try fewer photos at a time.');
        redirect();
    }
    check_csrf();
    $action = post('action');

    try {
        switch ($action) {

            case 'setup':
                if (is_set_up()) {
                    redirect();
                }
                $user = clean_text(post('username'), 50);
                $pass = post('password');
                if ($user === '') {
                    flash('error', 'Please choose a username.');
                } elseif ($problem = password_problem($pass)) {
                    flash('error', $problem);
                } elseif ($pass !== (post('password2'))) {
                    flash('error', 'The two passwords do not match.');
                } else {
                    set_credentials($user, $pass);
                    session_regenerate_id(true);
                    $_SESSION['user'] = $user;
                    flash('success', 'Admin account created. Welcome!');
                }
                redirect();

            case 'login':
                if ($wait = login_locked_for()) {
                    flash('error', 'Too many failed attempts. Try again in ' . ceil($wait / 60) . ' minutes.');
                    redirect();
                }
                $user = post('username');
                if (verify_credentials($user, post('password'))) {
                    clear_login_failures();
                    session_regenerate_id(true);
                    $_SESSION['user'] = $user;
                    redirect();
                }
                record_login_failure();
                flash('error', 'Wrong username or password.');
                redirect();

            case 'logout':
                $_SESSION = [];
                session_regenerate_id(true);
                redirect();
        }

        // Everything below needs a logged-in admin.
        require_login();
        $gallery = gallery_load();
        $cats = $gallery['categories'];

        switch ($action) {

            case 'upload':
                $category = post('category');
                if (!isset($cats[$category])) {
                    throw new RuntimeException('Please choose a category.');
                }
                $title = clean_text(post('title'), 80);
                $files = $_FILES['photos'] ?? null;
                if (!$files || !is_array($files['name'])) {
                    throw new RuntimeException('Please choose at least one photo.');
                }
                $added = 0;
                $new = [];
                foreach ($files['name'] as $i => $origName) {
                    $one = [
                        'name' => $origName, 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i],
                        'error' => $files['error'][$i], 'size' => $files['size'][$i],
                    ];
                    if ($one['error'] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    try {
                        $src = save_uploaded_image($one);
                        $t = $title !== '' ? $title : $cats[$category];
                        $new[] = [
                            'id'       => bin2hex(random_bytes(6)),
                            'src'      => $src,
                            'title'    => $t,
                            'category' => $category,
                            'alt'      => $t . ' - Our Blossoms of Hope Kenya',
                            'added'    => date('Y-m-d'),
                        ];
                        $added++;
                    } catch (RuntimeException $ex) {
                        flash('error', '"' . clean_text((string) $origName, 60) . '" was not added: ' . $ex->getMessage() . '.');
                    }
                }
                if ($added) {
                    // newest photos first
                    $gallery['items'] = array_merge($new, $gallery['items']);
                    gallery_save($gallery);
                    flash('success', $added === 1 ? 'Photo added to the gallery.' : "$added photos added to the gallery.");
                } elseif (!take_flashes_peek()) {
                    flash('error', 'Please choose at least one photo.');
                }
                redirect();

            case 'update':
                $id = post('id');
                foreach ($gallery['items'] as &$item) {
                    if ($item['id'] === $id) {
                        $title = clean_text(post('title'), 80);
                        $category = post('category');
                        if ($title === '') {
                            throw new RuntimeException('The title cannot be empty.');
                        }
                        if (!isset($cats[$category])) {
                            throw new RuntimeException('Please choose a category.');
                        }
                        $item['title'] = $title;
                        $item['category'] = $category;
                        $item['alt'] = clean_text(post('alt'), 150) ?: $title;
                        gallery_save($gallery);
                        flash('success', 'Saved "' . $title . '".');
                        redirect('index.php#p-' . rawurlencode($id));
                    }
                }
                unset($item);
                throw new RuntimeException('That photo no longer exists.');

            case 'move':
                $id = post('id');
                $dir = (post('dir')) === 'up' ? -1 : 1;
                $ids = array_column($gallery['items'], 'id');
                $i = array_search($id, $ids, true);
                $j = $i === false ? -1 : $i + $dir;
                if ($i !== false && $j >= 0 && $j < count($ids)) {
                    [$gallery['items'][$i], $gallery['items'][$j]] = [$gallery['items'][$j], $gallery['items'][$i]];
                    gallery_save($gallery);
                }
                redirect('index.php#p-' . rawurlencode($id));

            case 'delete':
                $id = post('id');
                foreach ($gallery['items'] as $k => $item) {
                    if ($item['id'] === $id) {
                        array_splice($gallery['items'], $k, 1);
                        gallery_save($gallery);
                        delete_uploaded_file($item['src']);
                        flash('success', 'Deleted "' . $item['title'] . '".');
                        redirect();
                    }
                }
                throw new RuntimeException('That photo no longer exists.');

            case 'password':
                $auth = storage_read(AUTH_FILE);
                if (!verify_credentials((string) $auth['user'], post('current'))) {
                    throw new RuntimeException('Your current password is wrong.');
                }
                $pass = post('password');
                if ($problem = password_problem($pass)) {
                    throw new RuntimeException($problem);
                }
                if ($pass !== (post('password2'))) {
                    throw new RuntimeException('The two new passwords do not match.');
                }
                set_credentials((string) $auth['user'], $pass);
                session_regenerate_id(true);
                flash('success', 'Password changed.');
                redirect();
        }
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
        redirect();
    }
    redirect();
}

function take_flashes_peek(): bool
{
    return !empty($_SESSION['flash']);
}

/* ------------------------------------------------------------------ */
/* Pages                                                               */
/* ------------------------------------------------------------------ */

$view = !is_set_up() ? 'setup' : (is_logged_in() ? 'dashboard' : 'login');
$flashes = take_flashes();
$token = csrf_token();
$gallery = $view === 'dashboard' ? gallery_load() : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Gallery Admin | Our Blossoms of Hope Kenya</title>
  <link rel="icon" href="../assets/img/icon/favicon-32.png" type="image/png">
  <link rel="stylesheet" href="admin.css">
</head>
<body class="<?= e($view) ?>">

<header class="topbar">
  <a class="brand" href="../" title="View the website">
    <img src="../assets/img/icon/logo-128.png" alt="" width="40" height="40">
    <span>Gallery Admin</span>
  </a>
  <?php if ($view === 'dashboard'): ?>
    <nav>
      <a href="../#portfolio" target="_blank" rel="noopener">View site &#8599;</a>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e($token) ?>">
        <button name="action" value="logout" class="link">Log out</button>
      </form>
    </nav>
  <?php endif; ?>
</header>

<main>
  <?php foreach ($flashes as [$type, $msg]): ?>
    <div class="flash <?= e($type) ?>" role="alert"><?= e($msg) ?></div>
  <?php endforeach; ?>

<?php if ($view === 'setup'): ?>

  <section class="card narrow">
    <h1>Create the admin account</h1>
    <p class="muted">This only appears once. Choose the username and password you'll use to manage the gallery.</p>
    <form method="post" class="stack">
      <input type="hidden" name="csrf" value="<?= e($token) ?>">
      <label>Username <input name="username" required maxlength="50" autocomplete="username"></label>
      <label>Password <small>(at least 10 characters)</small>
        <input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
      <label>Repeat password <input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
      <button name="action" value="setup" class="primary">Create account</button>
    </form>
  </section>

<?php elseif ($view === 'login'): ?>

  <section class="card narrow">
    <h1>Log in</h1>
    <form method="post" class="stack">
      <input type="hidden" name="csrf" value="<?= e($token) ?>">
      <label>Username <input name="username" required autocomplete="username" autofocus></label>
      <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
      <button name="action" value="login" class="primary">Log in</button>
    </form>
  </section>

<?php else: $cats = $gallery['categories']; $items = $gallery['items']; ?>

  <section class="card">
    <h1>Add photos</h1>
    <form method="post" enctype="multipart/form-data" class="upload-form" id="upload-form">
      <input type="hidden" name="csrf" value="<?= e($token) ?>">
      <label class="drop" id="drop">
        <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required id="photos">
        <span class="drop-text"><strong>Choose photos</strong> or drag them here<br><small>JPG, PNG or WEBP, up to <?= MAX_UPLOAD_BYTES / 1024 / 1024 ?> MB each. You can pick several at once.</small></span>
        <span class="previews" id="previews"></span>
      </label>
      <div class="row">
        <label>Title <small>(optional)</small>
          <input name="title" maxlength="80" placeholder="e.g. Inter-school finals 2026"></label>
        <label>Category
          <select name="category" required>
            <?php foreach ($cats as $key => $label): ?>
              <option value="<?= e($key) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
          </select></label>
        <button name="action" value="upload" class="primary" id="upload-btn">Upload</button>
      </div>
      <p class="muted small">Photos are resized automatically and their hidden location (GPS) data is removed before they go online.</p>
    </form>
  </section>

  <section class="card">
    <h2>Gallery <span class="count"><?= count($items) ?> photos</span></h2>
    <p class="muted small">Photos show on the website in this order. Use the arrows to move them.</p>

    <?php if (!$items): ?>
      <p class="empty">No photos yet. Add some above.</p>
    <?php endif; ?>

    <ul class="items">
      <?php foreach ($items as $n => $item): $id = e($item['id']); ?>
        <li class="item" id="p-<?= $id ?>">
          <a href="../<?= e($item['src']) ?>" target="_blank" rel="noopener" class="thumb">
            <img src="../<?= e($item['src']) ?>" alt="" loading="lazy">
          </a>
          <form method="post" class="edit">
            <input type="hidden" name="csrf" value="<?= e($token) ?>">
            <input type="hidden" name="id" value="<?= $id ?>">
            <label>Title <input name="title" value="<?= e($item['title']) ?>" maxlength="80" required></label>
            <label>Category
              <select name="category">
                <?php foreach ($cats as $key => $label): ?>
                  <option value="<?= e($key) ?>" <?= $item['category'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select></label>
            <label class="wide">Description for Google &amp; screen readers
              <input name="alt" value="<?= e($item['alt'] ?? '') ?>" maxlength="150"></label>
            <div class="actions">
              <button name="action" value="update" class="primary small-btn">Save</button>
              <button name="action" value="move" class="small-btn" <?= $n === 0 ? 'disabled' : '' ?> onclick="this.form.dir.value='up'" title="Move up">&uarr;</button>
              <button name="action" value="move" class="small-btn" <?= $n === count($items) - 1 ? 'disabled' : '' ?> onclick="this.form.dir.value='down'" title="Move down">&darr;</button>
              <input type="hidden" name="dir" value="">
              <button name="action" value="delete" class="danger small-btn" formnovalidate
                onclick="return confirm('Delete this photo from the gallery? This cannot be undone.')">Delete</button>
            </div>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <details class="card">
    <summary>Change password</summary>
    <form method="post" class="stack narrow-form">
      <input type="hidden" name="csrf" value="<?= e($token) ?>">
      <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
      <label>New password <small>(at least 10 characters)</small>
        <input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
      <label>Repeat new password <input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
      <button name="action" value="password" class="primary">Change password</button>
    </form>
  </details>

<?php endif; ?>
</main>

<script src="admin.js"></script>
</body>
</html>
