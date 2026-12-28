<?php
// ===== COPY THIS FILE TO config.php AND EDIT IT =====
// Never commit config.php. Keep real passwords, tokens and customer data private.
const SHOP = 'Demo Fashion Shop';
const CURRENCY = 'GH₵';
const WHATSAPP = '233XXXXXXXXX';          // country code, no + and no leading 0; leave empty to hide WhatsApp
// --- Database ---
const DB_HOST = 'localhost';
const DB_NAME = 'shop';
const DB_USER = 'root';
const DB_PASS = '';
// --- Optional email notifications ---
const GMAIL = 'yourname@gmail.com';
const GMAIL_APP_PASSWORD = '';            // 16-character Google app password; safer to set in admin → Shop settings
const MAIL_TO = '';                       // optional; defaults to GMAIL
const MIGRATE_KEY = '';                   // leave empty unless you need browser migration
// =======================================

$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
} catch (Throwable $e) {
    http_response_code(500);
    exit('Database connection failed.');
}
$db->set_charset('utf8mb4');

if (empty($_SESSION['t'])) $_SESSION['t'] = bin2hex(random_bytes(16));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['t'], (string)($_POST['t'] ?? ''))) {
    http_response_code(419);
    exit('Page expired. Go back, refresh and try again.');
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function token() { return '<input type="hidden" name="t" value="' . e($_SESSION['t']) . '">'; }

function bind_types(array $params) {
    $types = '';
    foreach ($params as $v) $types .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's');
    return $types;
}

function q($sql, $p = []) {
    global $db;
    $s = $db->prepare($sql);
    if ($p) $s->bind_param(bind_types($p), ...$p);
    $s->execute();
    return $s->get_result();
}

function run($sql, $p = []) {
    global $db;
    $s = $db->prepare($sql);
    if ($p) $s->bind_param(bind_types($p), ...$p);
    $s->execute();
    return $s;
}

function insert_id() { global $db; return (int)$db->insert_id; }
function money($n) { return CURRENCY . number_format((float)$n, 2); }

function ensure_settings_table() {
    static $done = false;
    if ($done) return;
    $done = true;
    run('CREATE TABLE IF NOT EXISTS settings (setting_key VARCHAR(80) PRIMARY KEY, setting_value TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}

function setting($key, $default = null) {
    global $settings_cache;
    if ($settings_cache === null) {
        $settings_cache = [];
        foreach (q('SELECT setting_key, setting_value FROM settings') as $r) $settings_cache[$r['setting_key']] = $r['setting_value'];
    }
    return array_key_exists($key, $settings_cache) ? $settings_cache[$key] : $default;
}

function set_setting($key, $value) {
    global $settings_cache;
    run('INSERT INTO settings(setting_key, setting_value) VALUES(?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$key, (string)$value]);
    if ($settings_cache !== null) $settings_cache[$key] = (string)$value;
}

function shop_name() { $v = setting('shop_name', ''); return $v !== '' ? $v : SHOP; }
function whatsapp_number() { return setting('whatsapp', WHATSAPP); }
function gmail_address() { return setting('gmail', GMAIL); }
function gmail_app_password() { return setting('gmail_app_password', GMAIL_APP_PASSWORD); }
function mail_to() { $v = setting('mail_to', ''); return $v !== '' ? $v : gmail_address(); }

function normalize_whatsapp($raw) {
    $s = trim((string)$raw);
    $s = str_replace([' ', '-', '(', ')'], '', $s);
    if (str_starts_with($s, '+')) $s = substr($s, 1);
    if (str_starts_with($s, '00')) $s = substr($s, 2);
    $digits = preg_replace('/\D/', '', $s);
    if (str_starts_with($digits, '0')) $digits = '233' . substr($digits, 1);
    elseif (strlen($digits) === 9) $digits = '233' . $digits;
    return $digits;
}

function img_url($path) {
    $path = (string)$path;
    if ($path === '') return $path;
    $local = __DIR__ . '/' . ltrim($path, '/');
    return is_file($local) ? $path . '?v=' . filemtime($local) : $path;
}

function file_in_use($path) {
    $path = (string)$path;
    if ($path === '' || !str_starts_with($path, 'uploads/')) return true;
    if (q('SELECT id FROM item_photos WHERE file_path = ? LIMIT 1', [$path])->fetch_assoc()) return true;
    if (q('SELECT id FROM categories WHERE image = ? LIMIT 1', [$path])->fetch_assoc()) return true;
    if (setting('hero_image', '') === $path) return true;
    return false;
}

function delete_file_if_unused($path) {
    $path = (string)$path;
    if (str_starts_with($path, 'uploads/') && !file_in_use($path)) @unlink(__DIR__ . '/' . ltrim($path, '/'));
}

function product_photo(array $pc) {
    $photo = (string)($pc['photo_path'] ?? '');
    if ($photo !== '' && !str_contains($photo, 'placeholder.svg')) return img_url($photo);
    $slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($pc['category_slug'] ?? '')));
    $file = 'assets/img/placeholder-' . $slug . '.svg';
    return img_url(is_file(__DIR__ . '/' . $file) ? $file : 'assets/img/placeholder.svg');
}

function slugify($value) {
    $slug = strtolower(trim((string)$value));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'item';
}

function unique_slug($base, $table = 'items', $excludeId = 0) {
    global $db;
    $slug = slugify($base);
    $candidate = $slug;
    $n = 1;
    while (true) {
        $s = $db->prepare("SELECT id FROM `{$table}` WHERE slug = ? AND id <> ? LIMIT 1");
        $s->bind_param('si', $candidate, $excludeId);
        $s->execute();
        if (!$s->get_result()->fetch_row()) return $candidate;
        $candidate = $slug . '-' . (++$n);
    }
}

function head($title) {
    $bagCount = array_sum(array_map('intval', (array)($_SESSION['bag'] ?? [])));
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title>'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@400;500;600&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="style.css"></head><body>'
        . '<header class="site"><div class="wrap head-row"><a class="brand" href="index.php">' . e(shop_name()) . '</a>'
        . '<nav><a href="index.php">Home</a><a href="shop.php">Shop</a><a href="bag.php">Bag' . ($bagCount ? ' <span class="bag-count">' . $bagCount . '</span>' : '') . '</a></nav></div></header><main class="wrap">';
}

function foot($whatsapp = true) {
    echo '</main><footer class="site-foot"><div class="wrap foot-grid"><div><b>' . e(shop_name()) . '</b><p>Wigs, fashion, beauty &amp; essentials.</p></div><div class="foot-links"><a href="shop.php">Shop</a><a href="bag.php">Bag</a><a href="index.php#categories">Categories</a></div></div><div class="wrap foot-note">© ' . date('Y') . ' ' . e(shop_name()) . '</div></footer>';
    if ($whatsapp && whatsapp_ready()) {
        echo '<a class="wa-float" href="' . e(whatsapp_link('Hello! I would like to ask about your products.')) . '" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2C6.48 2 2 6.48 2 12c0 1.77.46 3.45 1.28 4.9L2 22l5.25-1.38A9.96 9.96 0 0 0 12 22c5.52 0 10-4.48 10-10S17.52 2 12 2zm0 18c-1.85 0-3.55-.63-4.9-1.69l-.35-.26-3.1.82.82-3.03-.23-.36A7.96 7.96 0 0 1 4 12c0-4.41 3.59-8 8-8s8 3.59 8 8-3.59 8-8 8zm4.5-6.5c-.25-.12-1.47-.72-1.69-.81-.23-.08-.39-.12-.56.12-.16.25-.64.81-.78.97-.14.17-.29.19-.54.06-.25-.12-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.02-.38.11-.51.11-.11.25-.29.37-.43.12-.14.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.12-.56-1.34-.76-1.84-.2-.48-.4-.42-.56-.43h-.48c-.17 0-.43.06-.66.31-.23.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.12.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.67-1.18.21-.58.21-1.07.15-1.18-.06-.1-.23-.16-.48-.28z"/></svg><span>WhatsApp</span></a>';
    }
    echo '<script>document.documentElement.classList.add("js");const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add("in");io.unobserve(e.target)}}),{threshold:.12});document.querySelectorAll(".hero,.section,.cat-card,.card,.box,.admin-row").forEach(el=>{el.classList.add("reveal");io.observe(el)});</script></body></html>';
}

function save_image_upload(array $file) {
    if (empty($file['name'])) return null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed. Try a smaller image.');
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) throw new RuntimeException('Photo is too large. Use an image under 5 MB.');
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Invalid upload.');
    $info = @getimagesize($file['tmp_name']);
    if (!$info || empty($info['mime'])) throw new RuntimeException('That file is not a valid image.');
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime']] ?? '';
    if ($ext === '') throw new RuntimeException('Use JPG, PNG or WEBP only.');
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/uploads/' . $name)) throw new RuntimeException('Could not save the photo.');
    return 'uploads/' . $name;
}

function send_mail($subject, $body) {
    $from = gmail_address();
    $pass = gmail_app_password();
    if ($from === '' || $pass === '') return false;
    $to = mail_to();
    $subject = str_replace(["\r", "\n"], ' ', $subject);
    $f = @stream_socket_client('tcp://smtp.gmail.com:587', $n, $m, 10);
    if (!$f) return false;
    stream_set_timeout($f, 10);
    $read = function () use ($f) {
        do { $l = fgets($f, 600); } while ($l !== false && isset($l[3]) && $l[3] === '-');
        return (string)$l;
    };
    $cmd = function ($c) use ($f, $read) { fwrite($f, $c . "\r\n"); return $read(); };
    $ok = false;
    try {
        $read();
        $cmd('EHLO shop');
        $cmd('STARTTLS');
        if (!@stream_socket_enable_crypto($f, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return false;
        $cmd('EHLO shop');
        $cmd('AUTH LOGIN');
        $cmd(base64_encode($from));
        if (!str_starts_with($cmd(base64_encode(str_replace(' ', '', $pass))), '235')) return false;
        if (!str_starts_with($cmd('MAIL FROM:<' . $from . '>'), '250')) return false;
        if (!str_starts_with($cmd('RCPT TO:<' . $to . '>'), '250')) return false;
        if (!str_starts_with($cmd('DATA'), '354')) return false;
        $headers = 'From: <' . $from . ">\r\nTo: <{$to}>\r\nSubject: {$subject}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $ok = str_starts_with($cmd($headers . chunk_split(base64_encode($body)) . "\r\n."), '250');
        $cmd('QUIT');
    } finally {
        fclose($f);
    }
    return $ok;
}

function whatsapp_ready() {
    $raw = trim((string)whatsapp_number());
    $number = preg_replace('/\D/', '', $raw);
    return strlen($number) >= 8 && !str_contains(strtoupper($raw), 'X');
}

function whatsapp_link($text) {
    if (!whatsapp_ready()) return '#';
    $number = preg_replace('/\D/', '', (string)whatsapp_number());
    return 'https://wa.me/' . $number . '?text=' . rawurlencode($text);
}

ensure_settings_table();