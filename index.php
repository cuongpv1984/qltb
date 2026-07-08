<?php
declare(strict_types=1);
session_start();

$configPath = __DIR__ . '/config.php';
if (!file_exists($configPath)) $configPath = __DIR__ . '/config.example.php';
$config = require $configPath;

function pdo_conn(array $config): PDO {
    $d = $config['db'];
    $dsn = "mysql:host={$d['host']};port={$d['port']};dbname={$d['database']};charset={$d['charset']}";
    return new PDO($dsn, $d['username'], $d['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money($v): string { return number_format((float)$v, 0, ',', '.') . ' đ'; }
function go($page, $msg = ''): void { header('Location: ?page=' . urlencode($page) . ($msg ? '&message=' . urlencode($msg) : '')); exit; }
function nav($page, $target): string { return $page === $target ? 'active' : ''; }
function is_logged_in(): bool { return !empty($_SESSION['user']); }
function current_user_name(): string { return $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? ''; }
function badge($s): string {
    $c = 'badge';
    if ($s === 'Đang sử dụng') $c .= ' ok';
    if ($s === 'Đang sửa chữa') $c .= ' fix';
    if ($s === 'Thanh lý') $c .= ' off';
    return '<span class="' . $c . '">' . h($s) . '</span>';
}
function qr_url(array $config, array $d): string {
    return rtrim($config['app']['base_url'], '/') . '/?page=device_public&code=' . urlencode($d['asset_code']);
}
function ensure_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(80) NOT NULL UNIQUE,
        full_name VARCHAR(150) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO users (username, full_name, password_hash) VALUES (?, ?, ?)');
        $stmt->execute(['admin', 'Quản trị viên', password_hash('admin123', PASSWORD_DEFAULT)]);
    }
}
function load_device_by_code(PDO $pdo, string $code): ?array {
    $stmt = $pdo->prepare('SELECT d.*, r.name room_name, r.code room_code, c.name category_name FROM devices d JOIN rooms r ON r.id=d.room_id JOIN categories c ON c.id=d.category_id WHERE d.asset_code = ? LIMIT 1');
    $stmt->execute([$code]);
    $device = $stmt->fetch();
    return $device ?: null;
}
function select_opts(array $rows, $selected, string $name, string $placeholder, bool $required=false): string {
    $html = '<select class="searchable-select" name="'.h($name).'"'.($required?' required':'').'>';
    if ($placeholder !== '') $html .= '<option value="">'.h($placeholder).'</option>';
    foreach ($rows as $r) $html .= '<option value="'.(int)$r['id'].'"'.((int)$r['id']===(int)$selected?' selected':'').'>'.h($r['name']).'</option>';
    return $html.'</select>';
}
function select_status(array $statuses, string $selected, string $name, string $placeholder=''): string {
    $html = '<select name="'.h($name).'">';
    if ($placeholder !== '') $html .= '<option value="">'.h($placeholder).'</option>';
    foreach ($statuses as $s) $html .= '<option value="'.h($s).'"'.($s===$selected?' selected':'').'>'.h($s).'</option>';
    return $html.'</select>';
}
function device_table(array $devices): void {
    if (!$devices) { echo '<div class="empty">Chưa có thiết bị nào.</div>'; return; }
    echo '<table><thead><tr><th>Mã</th><th>Thiết bị</th><th>Loại</th><th>Phòng/Khoa</th><th>Tình trạng</th><th class="money">Giá trị</th><th class="nowrap">Thao tác</th></tr></thead><tbody>';
    foreach ($devices as $d) {
        echo '<tr>';
        echo '<td><strong>'.h($d['asset_code']).'</strong><br><span class="muted">'.h($d['serial_number']).'</span></td>';
        echo '<td>'.h($d['name']).'<br><span class="muted">'.h($d['manufacturer']).'</span></td>';
        echo '<td>'.h($d['category_name']).'</td><td>'.h($d['room_name']).'</td><td>'.badge($d['status']).'</td><td class="money">'.money($d['price']).'</td>';
        echo '<td><div class="table-actions"><a class="btn small" href="?page=device_form&id='.(int)$d['id'].'">Sửa</a><a class="btn small" href="?page=device_public&code='.urlencode($d['asset_code']).'" target="_blank">Xem QR</a><form method="post" onsubmit="return confirm(&quot;Xóa thiết bị này?&quot;)"><input type="hidden" name="action" value="delete_device"><input type="hidden" name="id" value="'.(int)$d['id'].'"><button class="btn small danger" type="submit">Xóa</button></form></div></td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
}
function report_table(array $rows): string {
    if (!$rows) return '<div class="empty">Chưa có dữ liệu báo cáo.</div>';
    $html = '<table><thead><tr><th>Nhóm</th><th>Số thiết bị</th><th class="money">Tổng giá trị</th></tr></thead><tbody>';
    foreach ($rows as $r) $html .= '<tr><td>'.h($r['label']).'</td><td>'.(int)$r['total'].'</td><td class="money">'.money($r['value'] ?? 0).'</td></tr>';
    return $html.'</tbody></table>';
}

$pdo = pdo_conn($config);
ensure_schema($pdo);
$page = $_GET['page'] ?? 'dashboard';
$message = $_GET['message'] ?? '';
$error = '';
$statuses = ['Đang sử dụng','Dự phòng','Đang sửa chữa','Thanh lý'];

if ($page === 'logout') {
    session_destroy();
    go('login', 'Đã đăng xuất.');
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a = $_POST['action'] ?? '';
        if ($a === 'login') {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1');
            $stmt->execute([trim($_POST['username'] ?? '')]);
            $user = $stmt->fetch();
            if ($user && password_verify((string)($_POST['password'] ?? ''), $user['password_hash'])) {
                $_SESSION['user'] = ['id' => (int)$user['id'], 'username' => $user['username'], 'full_name' => $user['full_name']];
                go('dashboard');
            }
            $error = 'Tên đăng nhập hoặc mật khẩu không đúng.';
            $page = 'login';
        } elseif (!is_logged_in()) {
            go('login');
        } elseif ($a === 'save_room') {
            $id=(int)($_POST['id']??0); $data=[trim($_POST['name']??''), trim($_POST['code']??''), trim($_POST['note']??'')];
            $id ? $pdo->prepare('UPDATE rooms SET name=?, code=?, note=? WHERE id=?')->execute([...$data,$id]) : $pdo->prepare('INSERT INTO rooms(name,code,note) VALUES(?,?,?)')->execute($data); go('rooms','Đã lưu phòng/khoa.');
        } elseif ($a === 'save_category') {
            $id=(int)($_POST['id']??0); $data=[trim($_POST['name']??''), trim($_POST['note']??'')];
            $id ? $pdo->prepare('UPDATE categories SET name=?, note=? WHERE id=?')->execute([...$data,$id]) : $pdo->prepare('INSERT INTO categories(name,note) VALUES(?,?)')->execute($data); go('categories','Đã lưu loại thiết bị.');
        } elseif ($a === 'save_device') {
            $id=(int)($_POST['id']??0);
            $data=[trim($_POST['asset_code']??''),trim($_POST['name']??''),(int)$_POST['category_id'],(int)$_POST['room_id'],trim($_POST['serial_number']??''),trim($_POST['manufacturer']??''),($_POST['purchase_date']?:null),($_POST['warranty_until']?:null),(float)($_POST['price']??0),$_POST['status']??'Đang sử dụng',trim($_POST['note']??'')];
            $sql = $id ? 'UPDATE devices SET asset_code=?,name=?,category_id=?,room_id=?,serial_number=?,manufacturer=?,purchase_date=?,warranty_until=?,price=?,status=?,note=? WHERE id=?' : 'INSERT INTO devices(asset_code,name,category_id,room_id,serial_number,manufacturer,purchase_date,warranty_until,price,status,note) VALUES(?,?,?,?,?,?,?,?,?,?,?)';
            $pdo->prepare($sql)->execute($id ? [...$data,$id] : $data); go('devices','Đã lưu thiết bị.');
        } elseif ($a === 'save_user') {
            $id=(int)($_POST['id']??0);
            $username=trim($_POST['username']??''); $fullName=trim($_POST['full_name']??''); $password=(string)($_POST['password']??''); $active=isset($_POST['is_active']) ? 1 : 0;
            if ($id) {
                if ($password !== '') {
                    $pdo->prepare('UPDATE users SET username=?, full_name=?, password_hash=?, is_active=? WHERE id=?')->execute([$username,$fullName,password_hash($password,PASSWORD_DEFAULT),$active,$id]);
                } else {
                    $pdo->prepare('UPDATE users SET username=?, full_name=?, is_active=? WHERE id=?')->execute([$username,$fullName,$active,$id]);
                }
            } else {
                if ($password === '') throw new RuntimeException('Vui lòng nhập mật khẩu cho user mới.');
                $pdo->prepare('INSERT INTO users(username,full_name,password_hash,is_active) VALUES(?,?,?,?)')->execute([$username,$fullName,password_hash($password,PASSWORD_DEFAULT),$active]);
            }
            go('users','Đã lưu người dùng.');
        } elseif ($a === 'delete_device') { $pdo->prepare('DELETE FROM devices WHERE id=?')->execute([(int)$_POST['id']]); go('devices','Đã xóa thiết bị.');
        } elseif ($a === 'delete_room') { $pdo->prepare('DELETE FROM rooms WHERE id=?')->execute([(int)$_POST['id']]); go('rooms','Đã xóa phòng/khoa.');
        } elseif ($a === 'delete_category') { $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([(int)$_POST['id']]); go('categories','Đã xóa loại thiết bị.');
        } elseif ($a === 'delete_user') {
            $id=(int)$_POST['id'];
            if ($id === (int)($_SESSION['user']['id'] ?? 0)) throw new RuntimeException('Không thể xóa chính tài khoản đang đăng nhập.');
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]); go('users','Đã xóa người dùng.');
        }
    }
} catch (Throwable $e) { $message = 'Không thực hiện được: ' . $e->getMessage(); }

$publicPages = ['login', 'device_public'];
if (!is_logged_in() && !in_array($page, $publicPages, true)) go('login');
$rooms = is_logged_in() ? $pdo->query('SELECT * FROM rooms ORDER BY name')->fetchAll() : [];
$categories = is_logged_in() ? $pdo->query('SELECT * FROM categories ORDER BY name')->fetchAll() : [];
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($config['app']['name']) ?></title>
    <link rel="stylesheet" href="public/assets/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body>
<?php if ($page === 'login'): ?>
<div class="login-wrap">
    <form class="login-box" method="post">
        <input type="hidden" name="action" value="login">
        <div class="brand login-brand"><div class="brand-mark">BV</div><div><strong>Quản lý thiết bị</strong><span>Đăng nhập hệ thống</span></div></div>
        <?php if ($message): ?><div class="alert"><?= h($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert danger-alert"><?= h($error) ?></div><?php endif; ?>
        <label>Tên đăng nhập</label><input name="username" required autofocus>
        <label>Mật khẩu</label><input type="password" name="password" required>
        <button class="btn primary login-btn" type="submit">Đăng nhập</button>
        <p class="muted login-note">Tài khoản mặc định lần đầu: admin / admin123</p>
    </form>
</div>
<?php elseif ($page === 'device_public'):
    $code = trim($_GET['code'] ?? '');
    $device = $code !== '' ? load_device_by_code($pdo, $code) : null;
?>
<div class="public-detail">
    <section class="panel detail-card">
        <div class="panel-head"><h1>Thông tin thiết bị</h1></div>
        <div class="panel-body">
            <?php if (!$device): ?>
                <div class="empty">Không tìm thấy thiết bị theo mã QR.</div>
            <?php else: ?>
                <div class="detail-title"><strong><?= h($device['asset_code']) ?></strong><h2><?= h($device['name']) ?></h2><?= badge($device['status']) ?></div>
                <div class="detail-grid">
                    <div><span>Loại thiết bị</span><strong><?= h($device['category_name']) ?></strong></div>
                    <div><span>Phòng/Khoa</span><strong><?= h($device['room_name']) ?> (<?= h($device['room_code']) ?>)</strong></div>
                    <div><span>Số serial</span><strong><?= h($device['serial_number']) ?></strong></div>
                    <div><span>Hãng sản xuất</span><strong><?= h($device['manufacturer']) ?></strong></div>
                    <div><span>Ngày mua</span><strong><?= h($device['purchase_date']) ?></strong></div>
                    <div><span>Bảo hành đến</span><strong><?= h($device['warranty_until']) ?></strong></div>
                    <div><span>Giá trị</span><strong><?= money($device['price']) ?></strong></div>
                    <div><span>Ghi chú</span><strong><?= h($device['note']) ?></strong></div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php else: ?>
<div class="layout">
    <aside class="sidebar">
        <div class="brand"><div class="brand-mark">BV</div><div><strong>Quản lý thiết bị</strong><span><?= h(current_user_name()) ?></span></div></div>
        <nav class="nav">
            <a class="<?= nav($page,'dashboard') ?>" href="?page=dashboard">Tổng quan</a>
            <a class="<?= nav($page,'devices') ?>" href="?page=devices">Thiết bị</a>
            <a class="<?= nav($page,'rooms') ?>" href="?page=rooms">Phòng/Khoa</a>
            <a class="<?= nav($page,'categories') ?>" href="?page=categories">Loại thiết bị</a>
            <a class="<?= nav($page,'reports') ?>" href="?page=reports">Báo cáo thống kê</a>
            <a class="<?= nav($page,'print_qr') ?>" href="?page=print_qr">In mã QR</a>
            <a class="<?= nav($page,'notifications') ?>" href="?page=notifications">Thông báo bảo hành</a>
            <a class="<?= nav($page,'users') ?>" href="?page=users">Người dùng</a>
            <a href="?page=logout">Đăng xuất</a>
        </nav>
    </aside>
    <main class="main">
        <?php if($message): ?><div class="alert"><?= h($message) ?></div><?php endif; ?>
        <?php if ($page === 'dashboard'):
            $totalDevices=(int)$pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn();
            $totalRooms=(int)$pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
            $totalCategories=(int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
            $warrantySoon=$pdo->query('SELECT d.*,r.name room_name,c.name category_name, DATEDIFF(d.warranty_until, CURDATE()) days_left FROM devices d JOIN rooms r ON r.id=d.room_id JOIN categories c ON c.id=d.category_id WHERE d.warranty_until IS NOT NULL AND d.warranty_until BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY d.warranty_until ASC')->fetchAll();
            $latest=$pdo->query('SELECT d.*,r.name room_name,c.name category_name FROM devices d JOIN rooms r ON r.id=d.room_id JOIN categories c ON c.id=d.category_id ORDER BY d.updated_at DESC LIMIT 8')->fetchAll();
        ?>
        <div class="topbar"><div><h1>Tổng quan thiết bị</h1><p class="subtitle">Theo dõi nhanh tài sản, phòng/khoa, loại thiết bị và tài khoản quản trị.</p></div><div class="actions"><a class="btn primary" href="?page=device_form">+ Thêm thiết bị</a><a class="btn" href="?page=reports">Xem báo cáo</a></div></div>
        <section class="stats"><div class="stat"><span>Tổng thiết bị</span><strong><?= $totalDevices ?></strong></div><div class="stat"><span>Phòng/Khoa</span><strong><?= $totalRooms ?></strong></div><div class="stat"><span>Loại thiết bị</span><strong><?= $totalCategories ?></strong></div><div class="stat"><span>Sắp hết bảo hành</span><strong><?= count($warrantySoon) ?></strong></div></section>
        <section class="panel"><div class="panel-head"><h2>Thiết bị sắp hết hạn bảo hành trong 30 ngày</h2><a class="btn small" href="?page=notifications">Xem tất cả</a></div><div class="panel-body"><?php device_table($warrantySoon); ?></div></section>
        <section class="panel"><div class="panel-head"><h2>Thiết bị mới cập nhật</h2></div><div class="panel-body"><?php device_table($latest); ?></div></section>
        <?php elseif ($page === 'devices'):
            $search=trim($_GET['search']??''); $roomId=(int)($_GET['room_id']??0); $catId=(int)($_GET['category_id']??0); $st=$_GET['status']??''; $where=[]; $params=[];
            if($search!==''){$where[]='(d.asset_code LIKE ? OR d.name LIKE ? OR d.serial_number LIKE ?)'; array_push($params,"%$search%","%$search%","%$search%");}
            if($roomId){$where[]='d.room_id=?';$params[]=$roomId;} if($catId){$where[]='d.category_id=?';$params[]=$catId;} if($st!==''){$where[]='d.status=?';$params[]=$st;}
            $sql='SELECT d.*,r.name room_name,c.name category_name FROM devices d JOIN rooms r ON r.id=d.room_id JOIN categories c ON c.id=d.category_id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY d.updated_at DESC';
            $stmt=$pdo->prepare($sql); $stmt->execute($params); $devices=$stmt->fetchAll();
        ?>
        <div class="topbar"><div><h1>Danh sách thiết bị</h1><p class="subtitle">Tìm kiếm, lọc, cập nhật và xem trang QR công khai.</p></div><a class="btn primary" href="?page=device_form">+ Thêm thiết bị</a></div>
        <section class="panel no-print"><div class="panel-body"><form class="filters" method="get"><input type="hidden" name="page" value="devices"><div><label>Tìm kiếm</label><input name="search" value="<?= h($search) ?>" placeholder="Mã, tên thiết bị, số serial"></div><div><label>Phòng/Khoa</label><?= select_opts($rooms,$roomId,'room_id','Tất cả') ?></div><div><label>Loại</label><?= select_opts($categories,$catId,'category_id','Tất cả') ?></div><div><label>Tình trạng</label><?= select_status($statuses,$st,'status','Tất cả') ?></div><button class="btn primary">Lọc</button></form></div></section>
        <section class="panel"><div class="panel-body"><?php device_table($devices); ?></div></section>
        <?php elseif ($page === 'device_form'):
            $id=(int)($_GET['id']??0); $d=['id'=>0,'asset_code'=>'','name'=>'','category_id'=>0,'room_id'=>0,'serial_number'=>'','manufacturer'=>'','purchase_date'=>'','warranty_until'=>'','price'=>0,'status'=>'Đang sử dụng','note'=>''];
            if($id){$stmt=$pdo->prepare('SELECT * FROM devices WHERE id=?');$stmt->execute([$id]);$d=$stmt->fetch() ?: $d;}
        ?>
        <div class="topbar"><div><h1><?= $id?'Sửa thiết bị':'Thêm thiết bị' ?></h1><p class="subtitle">Nhập thông tin tài sản và vị trí sử dụng.</p></div></div>
        <section class="panel"><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="action" value="save_device"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><div><label>Mã thiết bị</label><input name="asset_code" required value="<?= h($d['asset_code']) ?>"></div><div><label>Tên thiết bị</label><input name="name" required value="<?= h($d['name']) ?>"></div><div><label>Loại thiết bị</label><?= select_opts($categories,$d['category_id'],'category_id','Chọn loại',true) ?></div><div><label>Phòng/Khoa</label><?= select_opts($rooms,$d['room_id'],'room_id','Chọn phòng/khoa',true) ?></div><div><label>Số serial</label><input name="serial_number" value="<?= h($d['serial_number']) ?>"></div><div><label>Hãng sản xuất</label><input name="manufacturer" value="<?= h($d['manufacturer']) ?>"></div><div><label>Ngày mua</label><input type="date" name="purchase_date" value="<?= h($d['purchase_date']) ?>"></div><div><label>Bảo hành đến</label><input type="date" name="warranty_until" value="<?= h($d['warranty_until']) ?>"></div><div><label>Giá trị</label><input type="number" min="0" step="1000" name="price" value="<?= h($d['price']) ?>"></div><div><label>Tình trạng</label><?= select_status($statuses,$d['status'],'status') ?></div><div class="field full"><label>Ghi chú</label><textarea name="note"><?= h($d['note']) ?></textarea></div><div class="field full actions"><button class="btn primary">Lưu thiết bị</button><a class="btn" href="?page=devices">Quay lại</a></div></form></div></section>
        <?php elseif ($page === 'rooms' || $page === 'categories'):
            $isRoom=$page==='rooms'; $items=$isRoom?$rooms:$categories; $title=$isRoom?'Phòng/Khoa':'Loại thiết bị'; $save=$isRoom?'save_room':'save_category'; $del=$isRoom?'delete_room':'delete_category'; $editId=(int)($_GET['id']??0); $e=['id'=>0,'name'=>'','code'=>'','note'=>'']; foreach($items as $it){if((int)$it['id']===$editId)$e=$it;}
        ?>
        <div class="topbar"><div><h1><?= h($title) ?></h1><p class="subtitle">Quản lý danh mục dùng khi nhập thiết bị.</p></div></div><section class="panel"><div class="panel-head"><h2><?= $editId?'Cập nhật':'Thêm mới' ?></h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="action" value="<?= h($save) ?>"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><div><label>Tên</label><input name="name" required value="<?= h($e['name']) ?>"></div><?php if($isRoom): ?><div><label>Mã phòng/khoa</label><input name="code" required value="<?= h($e['code']) ?>"></div><?php endif; ?><div class="field full"><label>Ghi chú</label><textarea name="note"><?= h($e['note']) ?></textarea></div><div class="field full actions"><button class="btn primary">Lưu</button><a class="btn" href="?page=<?= h($page) ?>">Làm mới</a></div></form></div></section><section class="panel"><div class="panel-head"><h2>Danh sách</h2></div><div class="panel-body"><table><thead><tr><th>Tên</th><?php if($isRoom): ?><th>Mã</th><?php endif; ?><th>Ghi chú</th><th>Thao tác</th></tr></thead><tbody><?php foreach($items as $it): ?><tr><td><strong><?= h($it['name']) ?></strong></td><?php if($isRoom): ?><td><?= h($it['code']) ?></td><?php endif; ?><td><?= h($it['note']) ?></td><td><div class="table-actions"><a class="btn small" href="?page=<?= h($page) ?>&id=<?= (int)$it['id'] ?>">Sửa</a><form method="post" onsubmit="return confirm(&quot;Xóa mục này? Nếu đang có thiết bị sử dụng, hệ thống sẽ không cho xóa.&quot;)"><input type="hidden" name="action" value="<?= h($del) ?>"><input type="hidden" name="id" value="<?= (int)$it['id'] ?>"><button class="btn small danger">Xóa</button></form></div></td></tr><?php endforeach; ?></tbody></table></div></section>
        <?php elseif ($page === 'users'):
            $editId=(int)($_GET['id']??0); $u=['id'=>0,'username'=>'','full_name'=>'','is_active'=>1]; if($editId){$stmt=$pdo->prepare('SELECT id,username,full_name,is_active FROM users WHERE id=?');$stmt->execute([$editId]);$u=$stmt->fetch() ?: $u;} $users=$pdo->query('SELECT id,username,full_name,is_active,created_at FROM users ORDER BY username')->fetchAll();
        ?>
        <div class="topbar"><div><h1>Người dùng</h1><p class="subtitle">Tạo tài khoản đăng nhập khu vực admin.</p></div></div><section class="panel"><div class="panel-head"><h2><?= $editId?'Cập nhật user':'Thêm user' ?></h2></div><div class="panel-body"><form method="post" class="form-grid"><input type="hidden" name="action" value="save_user"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><div><label>Tên đăng nhập</label><input name="username" required value="<?= h($u['username']) ?>"></div><div><label>Họ tên</label><input name="full_name" required value="<?= h($u['full_name']) ?>"></div><div><label>Mật khẩu <?= $editId?'mới':'' ?></label><input type="password" name="password" <?= $editId?'':'required' ?>></div><div><label>Trạng thái</label><label class="checkline"><input type="checkbox" name="is_active" value="1" <?= (int)$u['is_active']===1?'checked':'' ?>> Được phép đăng nhập</label></div><div class="field full actions"><button class="btn primary">Lưu người dùng</button><a class="btn" href="?page=users">Làm mới</a></div></form></div></section><section class="panel"><div class="panel-head"><h2>Danh sách người dùng</h2></div><div class="panel-body"><table><thead><tr><th>Tên đăng nhập</th><th>Họ tên</th><th>Trạng thái</th><th>Ngày tạo</th><th>Thao tác</th></tr></thead><tbody><?php foreach($users as $item): ?><tr><td><strong><?= h($item['username']) ?></strong></td><td><?= h($item['full_name']) ?></td><td><?= (int)$item['is_active']===1 ? '<span class="badge ok">Hoạt động</span>' : '<span class="badge off">Khóa</span>' ?></td><td><?= h($item['created_at']) ?></td><td><div class="table-actions"><a class="btn small" href="?page=users&id=<?= (int)$item['id'] ?>">Sửa</a><form method="post" onsubmit="return confirm(&quot;Xóa người dùng này?&quot;)"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><button class="btn small danger">Xóa</button></form></div></td></tr><?php endforeach; ?></tbody></table></div></section>
        <?php elseif ($page === 'notifications'):
            $warrantyDevices=$pdo->query('SELECT d.*,r.name room_name,c.name category_name, DATEDIFF(d.warranty_until, CURDATE()) days_left FROM devices d JOIN rooms r ON r.id=d.room_id JOIN categories c ON c.id=d.category_id WHERE d.warranty_until IS NOT NULL AND d.warranty_until BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY d.warranty_until ASC')->fetchAll();
        ?>
        <div class="topbar"><div><h1>Thông báo bảo hành</h1><p class="subtitle">Danh sách thiết bị sẽ hết hạn bảo hành trong vòng 30 ngày tới.</p></div></div>
        <section class="panel"><div class="panel-head"><h2>Thiết bị cần theo dõi</h2></div><div class="panel-body"><?php if(!$warrantyDevices): ?><div class="empty">Không có thiết bị nào sắp hết hạn bảo hành trong 30 ngày.</div><?php else: ?><table><thead><tr><th>Mã</th><th>Thiết bị</th><th>Loại</th><th>Phòng/Khoa</th><th>Bảo hành đến</th><th>Còn lại</th><th>Thao tác</th></tr></thead><tbody><?php foreach($warrantyDevices as $d): ?><tr><td><strong><?= h($d['asset_code']) ?></strong></td><td><?= h($d['name']) ?><br><span class="muted"><?= h($d['manufacturer']) ?></span></td><td><?= h($d['category_name']) ?></td><td><?= h($d['room_name']) ?></td><td><?= h($d['warranty_until']) ?></td><td><span class="badge fix"><?= (int)$d['days_left'] ?> ngày</span></td><td><a class="btn small" href="?page=device_form&id=<?= (int)$d['id'] ?>">Sửa</a></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></section>
        <?php elseif ($page === 'reports'):
            $byRoom=$pdo->query('SELECT r.name label,COUNT(d.id) total,COALESCE(SUM(d.price),0) value FROM rooms r LEFT JOIN devices d ON d.room_id=r.id GROUP BY r.id ORDER BY total DESC')->fetchAll();
            $byCat=$pdo->query('SELECT c.name label,COUNT(d.id) total,COALESCE(SUM(d.price),0) value FROM categories c LEFT JOIN devices d ON d.category_id=c.id GROUP BY c.id ORDER BY total DESC')->fetchAll();
            $byStatus=$pdo->query('SELECT status label,COUNT(*) total FROM devices GROUP BY status ORDER BY total DESC')->fetchAll();
        ?>
        <div class="topbar"><div><h1>Báo cáo thống kê</h1><p class="subtitle">Thống kê thiết bị theo từng phòng/khoa, từng loại và tình trạng sử dụng.</p></div><button class="btn no-print" onclick="window.print()">In báo cáo</button></div><section class="charts"><div class="panel chart-box"><div class="panel-head"><h2>Số thiết bị theo phòng/khoa</h2></div><div class="panel-body"><canvas id="chartRoom"></canvas></div></div><div class="panel chart-box"><div class="panel-head"><h2>Số thiết bị theo loại</h2></div><div class="panel-body"><canvas id="chartCategory"></canvas></div></div><div class="panel chart-box"><div class="panel-head"><h2>Tình trạng thiết bị</h2></div><div class="panel-body"><canvas id="chartStatus"></canvas></div></div><div class="panel chart-box"><div class="panel-head"><h2>Giá trị theo phòng/khoa</h2></div><div class="panel-body"><canvas id="chartValue"></canvas></div></div></section><section class="panel"><div class="panel-head"><h2>Bảng thống kê theo phòng/khoa</h2></div><div class="panel-body"><?= report_table($byRoom) ?></div></section><section class="panel"><div class="panel-head"><h2>Bảng thống kê theo loại thiết bị</h2></div><div class="panel-body"><?= report_table($byCat) ?></div></section><script>document.addEventListener('DOMContentLoaded',function(){makeChart('chartRoom',<?= json_encode(array_column($byRoom,'label')) ?>,<?= json_encode(array_map('intval',array_column($byRoom,'total'))) ?>,'Thiết bị');makeChart('chartCategory',<?= json_encode(array_column($byCat,'label')) ?>,<?= json_encode(array_map('intval',array_column($byCat,'total'))) ?>,'Thiết bị');makeChart('chartStatus',<?= json_encode(array_column($byStatus,'label')) ?>,<?= json_encode(array_map('intval',array_column($byStatus,'total'))) ?>,'Tình trạng','doughnut');makeChart('chartValue',<?= json_encode(array_column($byRoom,'label')) ?>,<?= json_encode(array_map('floatval',array_column($byRoom,'value'))) ?>,'Giá trị');});</script>
        <?php elseif ($page === 'print_qr'):
            $devices=$pdo->query('SELECT d.*,r.name room_name,c.name category_name FROM devices d JOIN rooms r ON r.id=d.room_id JOIN categories c ON c.id=d.category_id ORDER BY d.asset_code')->fetchAll();
        ?>
        <div class="topbar"><div><h1>In mã QR thiết bị</h1><p class="subtitle">Mỗi mã QR mở trang chi tiết công khai, không cần đăng nhập admin.</p></div><button class="btn primary no-print" onclick="window.print()">In tem QR</button></div><section class="panel"><div class="panel-body"><div class="qr-sheet"><?php foreach($devices as $d): ?><div class="qr-label"><div class="qr-code" data-qr="<?= h(qr_url($config,$d)) ?>"></div><div class="qr-info"><strong><?= h($d['asset_code']) ?></strong><span><?= h($d['name']) ?></span><span><?= h($d['room_name']) ?> · <?= h($d['category_name']) ?></span></div></div><?php endforeach; ?></div></div></section>
        <?php else: ?><div class="empty">Không tìm thấy trang.</div><?php endif; ?>
    </main>
</div>
<?php endif; ?>
<script src="public/assets/app.js"></script>
</body>
</html>
