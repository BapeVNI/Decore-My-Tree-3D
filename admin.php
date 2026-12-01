<?php
require_once __DIR__ . '/config.php';

$errorMsg = '';
$flashMsg = '';

// Đăng xuất
if (isset($_GET['logout'])) {
    unset($_SESSION['is_tree_admin']);
    header('Location: admin.php');
    exit;
}

// Xử lý đăng nhập
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $pass = (string)($_POST['password'] ?? '');
    if ($pass !== '' && hash_equals($ADMIN_PASSWORD, $pass)) {
        session_regenerate_id(true);
        $_SESSION['is_tree_admin'] = true;
        header('Location: admin.php');
        exit;
    } else {
        usleep(350000);
        $errorMsg = 'Mật khẩu chủ cây không chính xác!';
    }
}

// Xử lý thao tác quản trị (Đổi tên cây / Xóa thiệp)
if (is_admin() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $store  = load_store($DATA_FILE, $DEFAULT_TREE_TITLE);

    if ($action === 'rename') {
        $newTitle = trim(strip_tags((string)($_POST['tree_title'] ?? '')));
        if ($newTitle !== '') {
            $store['tree_title'] = mb_substr($newTitle, 0, 50);
            save_store($DATA_FILE, $store);
            $flashMsg = 'Đã cập nhật tên cây thông!';
        }
    } elseif ($action === 'delete') {
        $delId = (string)($_POST['id'] ?? '');
        $store['wishes'] = array_values(array_filter(
            $store['wishes'],
            fn($w) => ($w['id'] ?? '') !== $delId
        ));
        save_store($DATA_FILE, $store);
        $flashMsg = 'Đã xóa tấm thiệp khỏi cây.';
    }
}

$store = load_store($DATA_FILE, $DEFAULT_TREE_TITLE);

$ornamentMeta = [
    'ball_red'  => ['🔴', 'Châu Đỏ'],
    'ball_gold' => ['🟡', 'Châu Vàng'],
    'ball_ice'  => ['🔵', 'Châu Băng'],
    'candy'     => ['🍬', 'Kẹo Gậy'],
    'bell'      => ['🔔', 'Chuông Vàng'],
    'star'      => ['⭐', 'Sao Pha Lê'],
    'gift'      => ['🎁', 'Hộp Quà'],
    'heart'     => ['❤️', 'Trái Tim'],
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Hộp Thiệp Giáng Sinh — Chủ Cây</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body>

<?php if (!is_admin()): ?>
  <!-- Màn hình đăng nhập Chủ cây -->
  <div class="login-wrapper">
    <div class="login-card glass-strong">
      <h1 class="modal-title" style="margin-bottom:8px;">Mở khóa Hộp Thiệp 🔑</h1>
      <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:16px; line-height:1.5;">
        Trang này dành riêng cho chủ nhân cây thông để mở đọc tất cả tấm thiệp được gửi đến.
      </p>

      <?php if ($errorMsg !== ''): ?>
        <div class="error-banner"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form method="POST" action="admin.php">
        <input type="hidden" name="action" value="login">
        <label class="field-label" for="password">Mật khẩu quản trị</label>
        <input class="glass-input" id="password" name="password" type="password" placeholder="Nhập mật khẩu..." required autofocus>
        <button class="btn-submit" type="submit">Mở hộp thiệp ✨</button>
      </form>

      <div style="margin-top:16px; text-align:center;">
        <a href="index.php" style="font-size:0.82rem; color:var(--text-muted); text-decoration:none;">← Quay lại cây thông 3D</a>
      </div>
    </div>
  </div>

<?php else: ?>
  <!-- Giao diện đọc toàn bộ thiệp của Chủ cây -->
  <?php $wishes = array_reverse($store['wishes']); ?>
  <div class="admin-wrapper">
    <div class="admin-header glass-strong">
      <div>
        <h1>📬 Hộp Thiệp Giáng Sinh (<?= count($wishes) ?>)</h1>
        <div class="admin-sub">Chỉ mình bạn có quyền xem nội dung các tấm thiệp này</div>
      </div>
      <div class="admin-nav-btns">
        <a class="pill-btn" href="index.php">🎄 Xem cây 3D</a>
        <a class="pill-btn danger" href="admin.php?logout=1">Đăng xuất</a>
      </div>
    </div>

    <?php if ($flashMsg !== ''): ?>
      <div class="privacy-note" style="margin-bottom:16px;">
        <span>✅</span>
        <span><?= htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    <?php endif; ?>

    <!-- Đổi tên cây & Tìm kiếm -->
    <div class="toolbar-card glass">
      <form method="POST" action="admin.php" class="rename-row">
        <input type="hidden" name="action" value="rename">
        <input class="glass-input" type="text" name="tree_title" maxlength="50" value="<?= htmlspecialchars($store['tree_title'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Tên cây thông...">
        <button class="pill-btn" type="submit" style="white-space:nowrap;">💾 Lưu tên</button>
      </form>
      <input class="glass-input" id="search-input" type="text" style="margin-bottom:0;" placeholder="🔍 Tìm theo tên người gửi hoặc lời chúc...">
    </div>

    <?php if (empty($wishes)): ?>
      <div class="glass" style="border-radius:22px; padding:36px 20px; text-align:center; color:var(--text-muted);">
        Chưa có tấm thiệp nào được treo lên cây. Hãy chia sẻ trang <strong>index.php</strong> cho bạn bè nhé!
      </div>
    <?php else: ?>
      <div class="cards-grid" id="cards-grid">
        <?php foreach ($wishes as $w):
          $meta   = $ornamentMeta[$w['type'] ?? 'ball_red'] ?? ['🎄', 'Đồ trang trí'];
          $sender = htmlspecialchars($w['sender'] ?? 'Người giấu tên', ENT_QUOTES, 'UTF-8');
          $msg    = htmlspecialchars($w['message'] ?? '', ENT_QUOTES, 'UTF-8');
          $time   = htmlspecialchars($w['created_at'] ?? '', ENT_QUOTES, 'UTF-8');
          $id     = htmlspecialchars($w['id'] ?? '', ENT_QUOTES, 'UTF-8');
        ?>
          <div class="wish-card glass-strong" data-search="<?= mb_strtolower($sender . ' ' . $msg) ?>">
            <div>
              <div class="wish-card-top" style="margin-bottom:10px;">
                <span class="wish-sender"><?= $meta[0] ?> <?= $sender ?></span>
                <span class="wish-time"><?= $time ?></span>
              </div>
              <div class="wish-body"><?= $msg ?></div>
            </div>

            <div class="wish-card-footer">
              <span>Vật trang trí: <?= $meta[1] ?></span>
              <form method="POST" action="admin.php" onsubmit="return confirm('Xóa tấm thiệp này khỏi cây thông?');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" class="pill-btn danger" style="padding:5px 11px; font-size:0.75rem;">🗑️ Xóa</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <script>
    const searchInput = document.getElementById('search-input');
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        const q = searchInput.value.toLowerCase().trim();
        document.querySelectorAll('.wish-card').forEach(card => {
          const hay = card.getAttribute('data-search') || '';
          card.style.display = hay.includes(q) ? 'flex' : 'none';
        });
      });
    }
  </script>
<?php endif; ?>

</body>
</html>
