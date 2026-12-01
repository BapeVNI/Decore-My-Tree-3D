<?php
require_once __DIR__ . '/config.php';

// API thêm thiệp mới (không bao giờ trả về nội dung lời chúc)
if (isset($_GET['api']) && $_GET['api'] === 'add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $now   = time();

    if (isset($_SESSION['last_wish_at']) && ($now - (int)$_SESSION['last_wish_at']) < 8) {
        json_response(['ok' => false, 'error' => 'Bạn gửi hơi nhanh, vui lòng đợi vài giây nhé!'], 429);
    }

    $allowedTypes = ['ball_red', 'ball_gold', 'ball_ice', 'candy', 'bell', 'star', 'gift', 'heart'];
    $type    = in_array($input['type'] ?? '', $allowedTypes, true) ? $input['type'] : 'ball_red';
    $sender  = trim(strip_tags((string)($input['sender'] ?? '')));
    $message = trim(strip_tags((string)($input['message'] ?? '')));

    if ($sender === '') {
        $sender = 'Người giấu tên';
    }
    $sender  = mb_substr($sender, 0, 40);
    $message = mb_substr($message, 0, 1000);

    if ($message === '') {
        json_response(['ok' => false, 'error' => 'Vui lòng nhập nội dung thiệp chúc!'], 400);
    }

    $posIn = $input['pos'] ?? [];
    $x = max(-2.5, min(2.5, (float)($posIn['x'] ?? 0)));
    $y = max(0.8,  min(5.6, (float)($posIn['y'] ?? 2.8)));
    $z = max(-2.5, min(2.5, (float)($posIn['z'] ?? 1.2)));

    $store = load_store($DATA_FILE, $DEFAULT_TREE_TITLE);
    $newWish = [
        'id'         => bin2hex(random_bytes(6)),
        'type'       => $type,
        'sender'     => $sender,
        'message'    => $message,
        'pos'        => ['x' => round($x, 3), 'y' => round($y, 3), 'z' => round($z, 3)],
        'created_at' => date('d/m/Y H:i'),
    ];

    $store['wishes'][] = $newWish;
    if (!save_store($DATA_FILE, $store)) {
        json_response(['ok' => false, 'error' => 'Không thể lưu thiệp trên máy chủ.'], 500);
    }

    $_SESSION['last_wish_at'] = $now;

    json_response([
        'ok' => true,
        'ornament' => [
            'id'         => $newWish['id'],
            'type'       => $newWish['type'],
            'sender'     => $newWish['sender'],
            'pos'        => $newWish['pos'],
            'created_at' => $newWish['created_at'],
        ]
    ]);
}

// Dữ liệu hiển thị cây (chỉ lấy vị trí, kiểu vật trang trí và tên người gửi)
$store = load_store($DATA_FILE, $DEFAULT_TREE_TITLE);
$publicOrnaments = array_map(fn($w) => [
    'id'         => $w['id'],
    'type'       => $w['type'],
    'sender'     => $w['sender'],
    'pos'        => $w['pos'],
    'created_at' => $w['created_at'],
], $store['wishes']);

$bootstrapData = [
    'tree_title' => $store['tree_title'],
    'ornaments'  => $publicOrnaments,
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title><?= htmlspecialchars($store['tree_title'], ENT_QUOTES, 'UTF-8') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/three@0.128.0/examples/js/controls/OrbitControls.js"></script>
</head>
<body class="tree-page">

<div id="canvas-container"></div>

<!-- Tiêu đề cây thông -->
<div class="top-bar">
  <div class="title-pill glass">
    <span class="tree-name" id="tree-title-display"></span>
    <span class="wish-counter" id="wish-count-badge">0 thiệp</span>
  </div>
</div>

<!-- Nút ghi thiệp duy nhất cho khách -->
<div class="bottom-dock">
  <div class="hint-chip glass">
    Chạm vào cây để chọn chỗ treo thiệp • Nội dung chỉ Thanh Lộc được
  </div>
  <button class="primary-cta" id="btn-open-compose">
    ✉️ Ghi thiệp treo lên cây
  </button>
</div>

<div class="toast glass-strong" id="toast"></div>

<!-- Modal 1: Ghi thiệp & chọn đồ trang trí -->
<div class="overlay" id="modal-compose">
  <div class="modal-card glass-strong">
    <div class="modal-header">
      <div class="modal-title">Ghi thiệp Giáng Sinh 🎄</div>
      <button class="close-btn" data-close="modal-compose">&times;</button>
    </div>

    <label class="field-label">1. Chọn vật trang trí đi kèm thiệp</label>
    <div class="ornament-grid" id="ornament-picker"></div>

    <label class="field-label" for="input-sender">2. Tên hoặc biệt danh của bạn</label>
    <input class="glass-input" id="input-sender" type="text" maxlength="40" placeholder="VD: An Hoàng, Người bí ẩn...">

    <label class="field-label" for="input-message">3. Nội dung tấm thiệp</label>
    <textarea class="glass-textarea" id="input-message" maxlength="1000" placeholder="Viết lời chúc của bạn vào tấm thiệp này..."></textarea>

    <div class="privacy-note">
      <span></span>
      <span>Thiệp sẽ được treo lên cây. <strong>Chỉ Thanh Lộc</strong> mới đọc được nội dung.</span>
    </div>

    <button class="btn-submit" id="btn-submit-wish">Treo thiệp lên cây ✨</button>
  </div>
</div>

<!-- Modal 2: Khi khách chạm vào thiệp đã treo trên cây -->
<div class="overlay" id="modal-sealed">
  <div class="modal-card glass-strong">
    <div class="modal-header">
      <div class="modal-title" id="sealed-ornament-title">Thiệp Giáng Sinh</div>
      <button class="close-btn" data-close="modal-sealed">&times;</button>
    </div>
    <div style="display:flex; justify-content:space-between; font-size:0.82rem; color:var(--text-muted);">
      <span>Người gửi: <strong id="sealed-sender" style="color:#fde68a"></strong></span>
      <span id="sealed-time"></span>
    </div>
    <div class="sealed-box">
      <div class="sealed-icon"></div>
      <div class="sealed-title">Bạn không thể đọc.</div>
      <div class="sealed-desc">
        Nội dung lời chúc bên trong chỉ dành riêng cho Thanh Lộc.
      </div>
    </div>
  </div>
</div>

<script>
const BOOTSTRAP = <?= json_encode($bootstrapData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;

const ORNAMENT_TYPES = [
  { id: 'ball_red',  name: 'Châu Đỏ',     emoji: '🔴' },
  { id: 'ball_gold', name: 'Châu Vàng',   emoji: '🟡' },
  { id: 'ball_ice',  name: 'Châu Băng',   emoji: '🔵' },
  { id: 'candy',     name: 'Kẹo Gậy',     emoji: '🍬' },
  { id: 'bell',      name: 'Chuông Vàng', emoji: '🔔' },
  { id: 'star',      name: 'Sao Pha Lê',  emoji: '⭐' },
  { id: 'gift',      name: 'Hộp Quà',     emoji: '🎁' },
  { id: 'heart',     name: 'Trái Tim',    emoji: '❤️' },
];

const state = {
  treeTitle: BOOTSTRAP.tree_title || 'Cây Thông Giáng Sinh 🎄',
  ornaments: Array.isArray(BOOTSTRAP.ornaments) ? BOOTSTRAP.ornaments : [],
  selectedType: 'ball_red',
  pendingPos: null,
};

function showToast(msg) {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(el._t);
  el._t = setTimeout(() => el.classList.remove('show'), 3200);
}

function openModal(id) {
  document.getElementById(id).classList.add('open');
}

function closeModal(id) {
  document.getElementById(id).classList.remove('open');
}

document.querySelectorAll('[data-close]').forEach(btn => {
  btn.addEventListener('click', () => closeModal(btn.dataset.close));
});

document.querySelectorAll('.overlay').forEach(ov => {
  ov.addEventListener('click', e => {
    if (e.target === ov) ov.classList.remove('open');
  });
});

function updateHeaderUI() {
  document.getElementById('tree-title-display').textContent = state.treeTitle;
  document.getElementById('wish-count-badge').textContent = `${state.ornaments.length} thiệp`;
}

function initPicker() {
  const grid = document.getElementById('ornament-picker');
  grid.innerHTML = ORNAMENT_TYPES.map(o => `
    <div class="ornament-option ${o.id === state.selectedType ? 'selected' : ''}" data-type="${o.id}">
      <span class="emoji">${o.emoji}</span>
      <span class="label">${o.name}</span>
    </div>
  `).join('');

  grid.querySelectorAll('.ornament-option').forEach(el => {
    el.addEventListener('click', () => {
      state.selectedType = el.dataset.type;
      grid.querySelectorAll('.ornament-option').forEach(x => x.classList.remove('selected'));
      el.classList.add('selected');
    });
  });
}

// ==========================================
// MÔ HÌNH CÂY THÔNG NOEL 3D (THREE.JS)
// ==========================================
const container = document.getElementById('canvas-container');
const scene = new THREE.Scene();
scene.fog = new THREE.FogExp2(0x091124, 0.032);

const camera = new THREE.PerspectiveCamera(45, window.innerWidth / window.innerHeight, 0.1, 100);
camera.position.set(0, 3.6, 9.6);

const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
renderer.setSize(window.innerWidth, window.innerHeight);
renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.15;
container.appendChild(renderer.domElement);

const controls = new THREE.OrbitControls(camera, renderer.domElement);
controls.enableDamping = true;
controls.dampingFactor = 0.06;
controls.target.set(0, 3.0, 0);
controls.minDistance = 4.5;
controls.maxDistance = 15.5;
controls.maxPolarAngle = Math.PI * 0.54;
controls.autoRotate = true;
controls.autoRotateSpeed = 0.55;

// Ánh sáng
scene.add(new THREE.AmbientLight(0x93c5fd, 0.55));

const moonLight = new THREE.DirectionalLight(0xe0f2fe, 1.1);
moonLight.position.set(6, 11, 7);
moonLight.castShadow = true;
moonLight.shadow.mapSize.width = 1024;
moonLight.shadow.mapSize.height = 1024;
scene.add(moonLight);

const starLight = new THREE.PointLight(0xfbbf24, 1.8, 12);
starLight.position.set(0, 6.3, 0);
scene.add(starLight);

const warmFill = new THREE.PointLight(0xf97316, 0.8, 10);
warmFill.position.set(-3, 2.2, 3.5);
scene.add(warmFill);

// Mặt đất phủ tuyết & Mặt trăng
const ground = new THREE.Mesh(
  new THREE.CylinderGeometry(8.5, 9.5, 0.8, 48),
  new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.85, metalness: 0.05 })
);
ground.position.y = -0.4;
ground.receiveShadow = true;
scene.add(ground);

const moonMesh = new THREE.Mesh(
  new THREE.SphereGeometry(1.1, 24, 24),
  new THREE.MeshBasicMaterial({ color: 0xfef9c3 })
);
moonMesh.position.set(-7.5, 9.5, -16);
scene.add(moonMesh);

const treeGroup = new THREE.Group();
scene.add(treeGroup);

// Thân cây
const trunk = new THREE.Mesh(
  new THREE.CylinderGeometry(0.32, 0.48, 1.4, 16),
  new THREE.MeshStandardMaterial({ color: 0x451a03, roughness: 0.9 })
);
trunk.position.y = 0.6;
trunk.castShadow = true;
treeGroup.add(trunk);

// Tán lá thông nhiều tầng
const foliageMeshes = [];
const tiers = [
  { y: 1.75, r: 2.35, h: 1.95 },
  { y: 2.65, r: 1.95, h: 1.80 },
  { y: 3.50, r: 1.55, h: 1.65 },
  { y: 4.30, r: 1.15, h: 1.45 },
  { y: 5.05, r: 0.78, h: 1.25 },
  { y: 5.65, r: 0.42, h: 0.95 },
];

const pineMat = new THREE.MeshStandardMaterial({
  color: 0x065f46,
  roughness: 0.72,
  metalness: 0.06,
  flatShading: true
});

const snowCapMat = new THREE.MeshStandardMaterial({
  color: 0xf8fafc,
  roughness: 0.6,
  metalness: 0.05
});

tiers.forEach((t, idx) => {
  const coneGeo = new THREE.ConeGeometry(t.r, t.h, 24, 3);
  const pos = coneGeo.attributes.position;
  for (let i = 0; i < pos.count; i++) {
    const vy = pos.getY(i);
    if (vy < t.h * 0.35) {
      const angle = Math.atan2(pos.getZ(i), pos.getX(i));
      const wave = 1 + 0.07 * Math.sin(angle * 8 + idx);
      pos.setX(i, pos.getX(i) * wave);
      pos.setZ(i, pos.getZ(i) * wave);
    }
  }
  coneGeo.computeVertexNormals();

  const cone = new THREE.Mesh(coneGeo, pineMat);
  cone.position.y = t.y;
  cone.castShadow = true;
  cone.receiveShadow = true;
  treeGroup.add(cone);
  foliageMeshes.push(cone);

  const snowCone = new THREE.Mesh(
    new THREE.ConeGeometry(t.r * 0.42, t.h * 0.36, 18),
    snowCapMat
  );
  snowCone.position.y = t.y + t.h * 0.33;
  treeGroup.add(snowCone);
});

// Ngôi sao vàng trên đỉnh
const starShape = new THREE.Shape();
for (let i = 0; i < 10; i++) {
  const r = i % 2 === 0 ? 0.45 : 0.19;
  const a = (i * Math.PI) / 5 - Math.PI / 2;
  const x = Math.cos(a) * r;
  const y = Math.sin(a) * r;
  if (i === 0) starShape.moveTo(x, y);
  else starShape.lineTo(x, y);
}
starShape.closePath();

const topStar = new THREE.Mesh(
  new THREE.ExtrudeGeometry(starShape, { depth: 0.12, bevelEnabled: true, bevelThickness: 0.04, bevelSize: 0.03 }),
  new THREE.MeshStandardMaterial({
    color: 0xfbbf24,
    emissive: 0xf59e0b,
    emissiveIntensity: 0.65,
    roughness: 0.25,
    metalness: 0.85
  })
);
topStar.position.set(0, 6.28, -0.06);
treeGroup.add(topStar);

// Hộp quà quanh gốc cây
const giftConfigs = [
  { x: -1.35, z: 1.15, w: 0.72, h: 0.58, d: 0.72, box: 0xdc2626, rib: 0xfbbf24, rot: 0.3 },
  { x:  1.45, z: 0.95, w: 0.65, h: 0.75, d: 0.65, box: 0x0284c7, rib: 0xf8fafc, rot: -0.4 },
  { x: -0.65, z: 1.65, w: 0.55, h: 0.45, d: 0.55, box: 0xd97706, rib: 0x991b1b, rot: 0.7 },
  { x:  0.85, z: 1.55, w: 0.60, h: 0.50, d: 0.52, box: 0x059669, rib: 0xfef08a, rot: -0.2 },
];

giftConfigs.forEach(g => {
  const grp = new THREE.Group();
  const box = new THREE.Mesh(
    new THREE.BoxGeometry(g.w, g.h, g.d),
    new THREE.MeshStandardMaterial({ color: g.box, roughness: 0.4 })
  );
  box.castShadow = true;
  grp.add(box);

  const ribMat = new THREE.MeshStandardMaterial({ color: g.rib, metalness: 0.4, roughness: 0.3 });
  grp.add(
    new THREE.Mesh(new THREE.BoxGeometry(g.w + 0.02, g.h + 0.02, g.d * 0.18), ribMat),
    new THREE.Mesh(new THREE.BoxGeometry(g.w * 0.18, g.h + 0.02, g.d + 0.02), ribMat)
  );
  grp.position.set(g.x, g.h / 2, g.z);
  grp.rotation.y = g.rot;
  treeGroup.add(grp);
});

// Dây đèn vàng ấm quấn quanh cây
const fairyLights = [];
const lightCount = 68;
const lightGeo = new THREE.SphereGeometry(0.055, 10, 10);

for (let i = 0; i < lightCount; i++) {
  const t = i / lightCount;
  const y = 1.05 + t * 4.85;
  const radius = (1 - t * 0.84) * 2.25;
  const angle = t * Math.PI * 11;

  const bulb = new THREE.Mesh(lightGeo, new THREE.MeshBasicMaterial({ color: 0xfef08a }));
  bulb.position.set(Math.cos(angle) * radius, y, Math.sin(angle) * radius);
  bulb.userData.phase = i * 0.55;
  treeGroup.add(bulb);
  fairyLights.push(bulb);
}

// Tuyết rơi
const snowCount = 520;
const snowGeo = new THREE.BufferGeometry();
const snowPositions = new Float32Array(snowCount * 3);
const snowSpeeds = new Float32Array(snowCount);

for (let i = 0; i < snowCount; i++) {
  snowPositions[i * 3]     = (Math.random() - 0.5) * 24;
  snowPositions[i * 3 + 1] = Math.random() * 14;
  snowPositions[i * 3 + 2] = (Math.random() - 0.5) * 24;
  snowSpeeds[i] = 0.012 + Math.random() * 0.022;
}
snowGeo.setAttribute('position', new THREE.BufferAttribute(snowPositions, 3));
scene.add(new THREE.Points(
  snowGeo,
  new THREE.PointsMaterial({ color: 0xffffff, size: 0.09, transparent: true, opacity: 0.85 })
));

// ==========================================
// DỰNG ĐỒ TRANG TRÍ & THIỆP TRÊN CÂY
// ==========================================
const ornamentMeshes = new Map();
const clickableOrnaments = [];

function createOrnamentMesh(item) {
  const group = new THREE.Group();
  const type = item.type;

  const cap = new THREE.Mesh(
    new THREE.CylinderGeometry(0.035, 0.045, 0.07, 10),
    new THREE.MeshStandardMaterial({ color: 0xfbbf24, metalness: 0.85, roughness: 0.2 })
  );
  cap.position.y = 0.16;
  group.add(cap);

  let body;
  if (type === 'ball_red' || type === 'ball_gold' || type === 'ball_ice') {
    const colorMap = { ball_red: 0xdc2626, ball_gold: 0xf59e0b, ball_ice: 0x38bdf8 };
    body = new THREE.Mesh(
      new THREE.SphereGeometry(0.165, 20, 20),
      new THREE.MeshStandardMaterial({
        color: colorMap[type],
        metalness: type === 'ball_gold' ? 0.85 : 0.45,
        roughness: 0.18
      })
    );
  } else if (type === 'candy') {
    const curve = new THREE.CatmullRomCurve3([
      new THREE.Vector3(0, -0.16, 0),
      new THREE.Vector3(0, 0.08, 0),
      new THREE.Vector3(0.06, 0.15, 0),
      new THREE.Vector3(0.12, 0.09, 0),
    ]);
    body = new THREE.Mesh(
      new THREE.TubeGeometry(curve, 16, 0.038, 10, false),
      new THREE.MeshStandardMaterial({ color: 0xf43f5e, roughness: 0.25 })
    );
  } else if (type === 'bell') {
    body = new THREE.Mesh(
      new THREE.ConeGeometry(0.15, 0.24, 18),
      new THREE.MeshStandardMaterial({ color: 0xfbbf24, metalness: 0.88, roughness: 0.22 })
    );
  } else if (type === 'star') {
    body = new THREE.Mesh(
      new THREE.OctahedronGeometry(0.17, 0),
      new THREE.MeshStandardMaterial({
        color: 0xfef08a,
        emissive: 0xf59e0b,
        emissiveIntensity: 0.35,
        metalness: 0.7,
        roughness: 0.2
      })
    );
  } else if (type === 'gift') {
    body = new THREE.Mesh(
      new THREE.BoxGeometry(0.24, 0.24, 0.24),
      new THREE.MeshStandardMaterial({ color: 0x10b981, roughness: 0.35 })
    );
  } else {
    const hs = new THREE.Shape();
    hs.moveTo(0, -0.12);
    hs.bezierCurveTo(-0.16, 0.02, -0.16, 0.16, 0, 0.08);
    hs.bezierCurveTo(0.16, 0.16, 0.16, 0.02, 0, -0.12);
    body = new THREE.Mesh(
      new THREE.ExtrudeGeometry(hs, { depth: 0.08, bevelEnabled: true, bevelSize: 0.02, bevelThickness: 0.02 }),
      new THREE.MeshStandardMaterial({ color: 0xf43f5e, metalness: 0.3, roughness: 0.22 })
    );
    body.position.z = -0.04;
  }

  body.castShadow = true;
  group.add(body);

  const hitMesh = new THREE.Mesh(
    new THREE.SphereGeometry(0.28, 8, 8),
    new THREE.MeshBasicMaterial({ visible: false })
  );
  hitMesh.userData.ornamentId = item.id;
  group.add(hitMesh);
  clickableOrnaments.push(hitMesh);

  group.position.set(item.pos.x, item.pos.y, item.pos.z);
  group.userData.swayPhase = Math.random() * Math.PI * 2;
  treeGroup.add(group);
  ornamentMeshes.set(item.id, group);
}

function renderAllOrnaments() {
  state.ornaments.forEach(item => {
    if (!ornamentMeshes.has(item.id)) {
      createOrnamentMesh(item);
    }
  });
  updateHeaderUI();
}

const markerMesh = new THREE.Mesh(
  new THREE.RingGeometry(0.14, 0.21, 24),
  new THREE.MeshBasicMaterial({ color: 0xfbbf24, side: THREE.DoubleSide, transparent: true, opacity: 0.9 })
);
markerMesh.visible = false;
scene.add(markerMesh);

function generateSmartTreePosition() {
  for (let attempt = 0; attempt < 40; attempt++) {
    const t = 0.12 + Math.random() * 0.74;
    const y = 1.25 + t * 4.25;
    const radius = (1 - t * 0.83) * 2.15;
    const angle = Math.random() * Math.PI * 2;
    const pos = {
      x: Number((Math.cos(angle) * radius).toFixed(3)),
      y: Number(y.toFixed(3)),
      z: Number((Math.sin(angle) * radius).toFixed(3)),
    };
    const tooClose = state.ornaments.some(o =>
      Math.hypot(o.pos.x - pos.x, o.pos.y - pos.y, o.pos.z - pos.z) < 0.42
    );
    if (!tooClose) return pos;
  }
  const angle = Math.random() * Math.PI * 2;
  return { x: Number((Math.cos(angle) * 1.3).toFixed(3)), y: 2.8, z: Number((Math.sin(angle) * 1.3).toFixed(3)) };
}

// ==========================================
// CHẠM VÀO CÂY ĐỂ TREO THIỆP
// ==========================================
const raycaster = new THREE.Raycaster();
const pointer = new THREE.Vector2();
let downPos = { x: 0, y: 0 };

renderer.domElement.addEventListener('pointerdown', e => {
  downPos = { x: e.clientX, y: e.clientY };
  controls.autoRotate = false;
});

renderer.domElement.addEventListener('pointerup', e => {
  if (Math.hypot(e.clientX - downPos.x, e.clientY - downPos.y) > 7) return;

  const rect = renderer.domElement.getBoundingClientRect();
  pointer.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
  pointer.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
  raycaster.setFromCamera(pointer, camera);

  // Chạm vào thiệp đang treo -> chỉ báo niêm phong
  const hitOrnaments = raycaster.intersectObjects(clickableOrnaments, false);
  if (hitOrnaments.length > 0) {
    const id = hitOrnaments[0].object.userData.ornamentId;
    const item = state.ornaments.find(o => o.id === id);
    if (item) {
      const meta = ORNAMENT_TYPES.find(t => t.id === item.type) || ORNAMENT_TYPES[0];
      document.getElementById('sealed-ornament-title').textContent = `${meta.emoji} ${meta.name}`;
      document.getElementById('sealed-sender').textContent = item.sender;
      document.getElementById('sealed-time').textContent = item.created_at;
      openModal('modal-sealed');
      return;
    }
  }

  // Chạm vào tán cây -> chọn vị trí treo thiệp mới
  const hitTree = raycaster.intersectObjects(foliageMeshes, false);
  if (hitTree.length > 0) {
    const pt = hitTree[0].point;
    const normal = hitTree[0].face.normal.clone().transformDirection(hitTree[0].object.matrixWorld);
    const placePos = pt.clone().addScaledVector(normal, 0.12);

    state.pendingPos = {
      x: Number(placePos.x.toFixed(3)),
      y: Number(Math.max(0.9, Math.min(5.5, placePos.y)).toFixed(3)),
      z: Number(placePos.z.toFixed(3)),
    };

    markerMesh.position.copy(placePos);
    markerMesh.lookAt(placePos.clone().add(normal));
    markerMesh.visible = true;
    openModal('modal-compose');
  }
});

document.getElementById('btn-open-compose').addEventListener('click', () => {
  state.pendingPos = generateSmartTreePosition();
  markerMesh.visible = false;
  openModal('modal-compose');
});

document.getElementById('btn-submit-wish').addEventListener('click', async () => {
  const btn = document.getElementById('btn-submit-wish');
  const sender  = document.getElementById('input-sender').value.trim();
  const message = document.getElementById('input-message').value.trim();

  if (!message) {
    showToast('Vui lòng viết lời chúc vào thiệp nhé!');
    return;
  }

  btn.disabled = true;
  btn.textContent = 'Đang treo thiệp...';

  try {
    const pos = state.pendingPos || generateSmartTreePosition();
    const res = await fetch('?api=add', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ type: state.selectedType, sender, message, pos })
    });
    const data = await res.json();
    if (!data.ok) {
      showToast(data.error || 'Có lỗi xảy ra!');
      return;
    }

    state.ornaments.push(data.ornament);
    renderAllOrnaments();
    markerMesh.visible = false;
    state.pendingPos = null;
    document.getElementById('input-message').value = '';
    closeModal('modal-compose');
    showToast('🎄 Đã treo tấm thiệp của bạn lên cây thông!');
  } catch (err) {
    showToast('Lỗi kết nối máy chủ.');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Treo thiệp lên cây ✨';
  }
});

// Vòng lặp Render 3D
const clock = new THREE.Clock();
function animate() {
  requestAnimationFrame(animate);
  const t = clock.getElapsedTime();

  topStar.rotation.y = Math.sin(t * 0.8) * 0.35;
  starLight.intensity = 1.6 + Math.sin(t * 3) * 0.3;

  fairyLights.forEach(b => {
    b.scale.setScalar(0.85 + 0.35 * Math.sin(t * 3.5 + b.userData.phase));
  });

  ornamentMeshes.forEach(mesh => {
    mesh.rotation.z = Math.sin(t * 1.8 + mesh.userData.swayPhase) * 0.06;
    mesh.rotation.x = Math.cos(t * 1.4 + mesh.userData.swayPhase) * 0.04;
  });

  const posArr = snowGeo.attributes.position.array;
  for (let i = 0; i < snowCount; i++) {
    posArr[i * 3 + 1] -= snowSpeeds[i];
    posArr[i * 3]     += Math.sin(t + i) * 0.003;
    if (posArr[i * 3 + 1] < 0) posArr[i * 3 + 1] = 14;
  }
  snowGeo.attributes.position.needsUpdate = true;

  controls.update();
  renderer.render(scene, camera);
}

window.addEventListener('resize', () => {
  camera.aspect = window.innerWidth / window.innerHeight;
  camera.updateProjectionMatrix();
  renderer.setSize(window.innerWidth, window.innerHeight);
});

initPicker();
renderAllOrnaments();
animate();
</script>
</body>
</html>
