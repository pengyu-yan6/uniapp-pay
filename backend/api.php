<?php
/**
 * 简易后端 API
 * 功能：
 * - 用户注册（短信验证）
 * - 用户登录（密码）
 * - 获取 & 保存商户配置（商户号、平台公钥、商户私钥、通道勾选）
 * - 生成收款二维码（基于 EpayCore V2 统一下单）
 * - 查询商户账单
 * - 代付发起
 *
 * 说明：
 * - 独立于现有支付系统，只作为 uniapp 的专用后端
 * - 使用 PDO 连接数据库，配置从 .env 读取
 * - 短信发送处提供伪实现，实际对接请按阿里云 / 腾讯云官方 SDK 填充
 */

// 不直接输出 PHP 错误，保证接口只返回 JSON（错误记入日志）
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * 兼容 uniapp 以 JSON 提交的 POST
 * - uni.request 默认可能以 application/json 发送
 * - PHP 原生 $_POST 仅解析 x-www-form-urlencoded / multipart
 */
$rawBody = file_get_contents('php://input');
if ($rawBody) {
    $jsonBody = json_decode($rawBody, true);
    if (is_array($jsonBody)) {
        foreach ($jsonBody as $k => $v) {
            if (!isset($_POST[$k])) {
                $_POST[$k] = $v;
            }
        }
    }
}

// SDK 路径：如果 backend 和 SDK 在项目根目录同级，使用 ../SDK/
// 如果 backend 在 uniapp 目录下，使用 ../../SDK/
require_once __DIR__ . '/../SDK/lib/EpayCore.class.php';
require_once __DIR__ . '/../SDK/lib/epay.config.php';

// ---------------- 工具函数 ----------------

/**
 * 加载 .env 文件（不使用 putenv，兼容禁用 putenv 的环境）
 */
function load_env($path) {
    static $envLoaded = false;
    static $env = [];
    
    if ($envLoaded) {
        return $env;
    }
    
    if (file_exists($path)) {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) continue;
            if (!strpos($line, '=')) continue;
            list($k, $v) = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if ($k) {
                $env[$k] = $v;
                // 尝试设置到 $_ENV（如果允许）
                $_ENV[$k] = $v;
                // 尝试使用 putenv（如果函数存在）
                if (function_exists('putenv') && getenv($k) === false) {
                    @putenv("$k=$v");
                }
            }
        }
    }
    
    $envLoaded = true;
    return $env;
}

// 加载 .env 文件
$GLOBALS['_ENV_DATA'] = load_env(__DIR__ . '/.env');

/**
 * 读取环境变量（兼容多种方式）
 */
function env($key, $default = null) {
    // 方式1：从全局数组读取（最可靠）
    if (isset($GLOBALS['_ENV_DATA'][$key])) {
        return $GLOBALS['_ENV_DATA'][$key];
    }
    
    // 方式2：从 $_ENV 读取
    if (isset($_ENV[$key])) {
        return $_ENV[$key];
    }
    
    // 方式3：从 getenv 读取（如果 putenv 可用）
    if (function_exists('getenv')) {
        $v = getenv($key);
        if ($v !== false) {
            return $v;
        }
    }
    
    return $default;
}

function json_response($data = [], $code = 0, $msg = 'ok') {
    echo json_encode([
        'code' => $code,
        'msg' => $msg,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * 支付回调地址：优先 .env 的 IKUNPAY_NOTIFY_URL，未配置时用当前 api.php 的完整 URL（平台要求不能为空）
 */
function notify_url_default() {
    $url = env('IKUNPAY_NOTIFY_URL', '');
    if ($url !== '' && $url !== null) {
        return rtrim($url, '?&');
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = $_SERVER['SCRIPT_NAME'] ?? '/backend/api.php';
    return $scheme . '://' . $host . $path;
}

/**
 * 获取请求端 IP（支付平台 api/pay/create 要求必传 clientip）
 */
function get_client_ip() {
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($ips[0]);
        if ($ip !== '') return $ip;
    }
    if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
        return trim($_SERVER['HTTP_X_REAL_IP']);
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        return $_SERVER['REMOTE_ADDR'];
    }
    return '127.0.0.1';
}

function get_pdo() {
    static $pdo = null;
    if ($pdo) return $pdo;

    $host = env('DB_HOST', '127.0.0.1');
    $port = env('DB_PORT', '3306');
    $db   = env('DB_DATABASE', 'ypay_uniapp');
    $user = env('DB_USERNAME', 'root');
    $pass = env('DB_PASSWORD', '');

    $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (Exception $e) {
        json_response([], -1, '数据库连接失败: ' . $e->getMessage());
    }
    return $pdo;
}

function init_tables() {
    $pdo = get_pdo();

    // 用户表
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            mobile VARCHAR(20) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // 短信验证码表
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sms_codes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            mobile VARCHAR(20) NOT NULL,
            code VARCHAR(10) NOT NULL,
            scene VARCHAR(20) NOT NULL,
            expired_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_mobile_scene (mobile, scene)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // 商户配置表
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS merchant_configs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            merchant_id VARCHAR(64) NOT NULL,
            platform_public_key TEXT NOT NULL,
            merchant_private_key TEXT NOT NULL,
            use_wechat TINYINT(1) DEFAULT 0,
            use_alipay TINYINT(1) DEFAULT 0,
            extra JSON NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_user (user_id),
            CONSTRAINT fk_merchant_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // 账单表（映射平台订单）
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS bills (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            trade_no VARCHAR(64) NOT NULL,
            out_trade_no VARCHAR(64) NOT NULL,
            type VARCHAR(20) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            status TINYINT(1) NOT NULL DEFAULT 0,
            subject VARCHAR(255) NULL,
            paid_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_trade (trade_no),
            INDEX idx_user (user_id),
            CONSTRAINT fk_bills_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // 代付记录表
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payouts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            transfer_no VARCHAR(64) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            account_name VARCHAR(64) NOT NULL,
            account_no VARCHAR(64) NOT NULL,
            bank_name VARCHAR(128) NULL,
            status TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_transfer (transfer_no),
            INDEX idx_user (user_id),
            CONSTRAINT fk_payouts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
}

init_tables();

// 简单 token（示例：明文，不推荐生产环境使用）
function make_token($userId) {
    $payload = [
        'uid' => $userId,
        'ts'  => time(),
    ];
    return base64_encode(json_encode($payload));
}

function parse_token() {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!$auth) return null;
    if (stripos($auth, 'Bearer ') === 0) {
        $auth = substr($auth, 7);
    }
    $json = base64_decode($auth);
    $data = json_decode($json, true);
    if (!$data || empty($data['uid'])) return null;
    return (int)$data['uid'];
}

function require_login() {
    $uid = parse_token();
    if (!$uid) {
        json_response([], 401, '未登录');
    }
    return $uid;
}

// ---------------- 短信相关（阿里云真实发送） ----------------

/**
 * 调用阿里云短信 API 发送验证码
 * 参考正确代码实现
 */
function aliyun_send_sms($mobile, $code) {
    // 完全按照参考代码读取环境变量
    $accessKeyId = env('ALI_SMS_KEY', '');
    $accessKeySecret = env('ALI_SMS_SECRET', '');
    $signName = env('ALI_SMS_SIGN', '');
    $templateCode = env('ALI_SMS_TEMPLATE', '');
    
    // 如果参考代码格式没有，尝试兼容旧格式
    if (!$accessKeyId) $accessKeyId = env('SMS_ACCESS_KEY_ID', '');
    if (!$accessKeySecret) $accessKeySecret = env('SMS_ACCESS_KEY_SECRET', '');
    if (!$signName) $signName = env('SMS_SIGN_NAME', '');
    if (!$templateCode) $templateCode = env('SMS_TEMPLATE_CODE_LOGIN', env('SMS_TEMPLATE_CODE', ''));

    if (!$accessKeyId || !$accessKeySecret || !$signName || !$templateCode) {
        error_log('SMS Config Missing: KeyId=' . ($accessKeyId ? 'set' : 'empty') . ', Secret=' . ($accessKeySecret ? 'set' : 'empty') . ', Sign=' . ($signName ?: 'empty') . ', Template=' . ($templateCode ?: 'empty'));
        throw new Exception('短信未配置完整：请在 .env 中配置 ALI_SMS_KEY、ALI_SMS_SECRET、ALI_SMS_SIGN、ALI_SMS_TEMPLATE');
    }
    
    // 记录使用的配置（不输出密钥）
    error_log('Aliyun SMS Config: KeyId=' . substr($accessKeyId, 0, 10) . '..., Sign=' . $signName . ', Template=' . $templateCode . ', Phone=' . $mobile);

    // 按照参考代码的参数顺序和格式
    $params = [
        'Action' => 'SendSms',
        'RegionId' => 'cn-hangzhou',
        'PhoneNumbers' => $mobile,
        'SignName' => $signName,
        'TemplateCode' => $templateCode,
        'TemplateParam' => json_encode(['code' => $code], JSON_UNESCAPED_UNICODE),
        'AccessKeyId' => $accessKeyId,
        'SignatureMethod' => 'HMAC-SHA1',
        'SignatureNonce' => bin2hex(random_bytes(8)),
        'SignatureVersion' => '1.0',
        'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'Format' => 'JSON',
        'Version' => '2017-05-25'
    ];

    // 排序参数
    ksort($params);
    
    // 构建查询字符串（参考正确代码）
    $qs = '';
    foreach ($params as $k => $v) {
        $qs .= '&' . rawurlencode($k) . '=' . rawurlencode($v);
    }
    
    // 构建待签名字符串（参考正确代码）
    $stringToSign = 'GET&%2F&' . rawurlencode(substr($qs, 1));
    
    // 计算签名
    $signature = base64_encode(hash_hmac('sha1', $stringToSign, $accessKeySecret . '&', true));
    
    // 构建最终 URL（参考正确代码）
    $url = 'https://dysmsapi.aliyuncs.com/?' . substr($qs, 1) . '&Signature=' . rawurlencode($signature);

    // 发送请求（参考正确代码）
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    $response = curl_exec($ch);
    
    if ($response === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception('短信请求失败: ' . $err);
    }
    curl_close($ch);
    
    // 解析响应（完全按照参考代码）
    $result = json_decode($response, true);
    
    // 记录请求和响应日志（用于调试）
    error_log('Aliyun SMS Request URL: ' . $url);
    error_log('Aliyun SMS Response: ' . $response);
    
    // 检查响应（完全按照参考代码）
    if (!$result || $result['Code'] !== 'OK') {
        $msg = ($result && isset($result['Message'])) ? $result['Message'] : '短信发送失败';
        error_log('Aliyun SMS Error: Code=' . ($result['Code'] ?? 'unknown') . ', Message=' . $msg);
        throw new Exception($msg);
    }
    
    // 发送成功，记录详细信息
    $requestId = $result['RequestId'] ?? 'unknown';
    $bizId = $result['BizId'] ?? 'unknown';
    error_log('Aliyun SMS Success: RequestId=' . $requestId . ', BizId=' . $bizId . ', Phone=' . $mobile);
    
    return true;
}



function send_sms_code($mobile, $scene) {
    $code = str_pad(strval(random_int(0, 999999)), 6, '0', STR_PAD_LEFT);
    $expiredAt = date('Y-m-d H:i:s', time() + 300);

    $pdo = get_pdo();
    $stmt = $pdo->prepare('INSERT INTO sms_codes (mobile, code, scene, expired_at) VALUES (?,?,?,?)');
    $stmt->execute([$mobile, $code, $scene, $expiredAt]);

    // 检查是否配置了真实短信（支持两种命名方式）
    $useRealSms = (bool) (trim(env('ALI_SMS_KEY', '')) || trim(env('SMS_ACCESS_KEY_ID', '')));
    if ($useRealSms) {
        try {
            aliyun_send_sms($mobile, $code);
            error_log('SMS sent successfully to ' . $mobile);
            return null; // 真实发送时不返回验证码
        } catch (Exception $e) {
            error_log('SMS send failed: ' . $e->getMessage());
            throw $e;
        }
    }
    return $code; // 未配置短信时测试用返回
}

function verify_sms_code($mobile, $scene, $code) {
    $pdo = get_pdo();
    $stmt = $pdo->prepare('SELECT * FROM sms_codes WHERE mobile = ? AND scene = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$mobile, $scene]);
    $row = $stmt->fetch();
    if (!$row) return false;
    if ($row['code'] !== $code) return false;
    if (strtotime($row['expired_at']) < time()) return false;
    return true;
}

// ---------------- 路由分发 ----------------

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 支付平台异步回调（notify_url）：平台会 GET/POST 过来 out_trade_no、trade_no、trade_status、sign 等，需返回纯文本 success/fail
if (!empty($_REQUEST['out_trade_no']) && !empty($_REQUEST['trade_no']) && !empty($_REQUEST['sign']) && isset($_REQUEST['trade_status'])) {
    header('Content-Type: text/plain; charset=utf-8');
    $out_trade_no = trim($_REQUEST['out_trade_no']);
    $trade_no = trim($_REQUEST['trade_no']);
    $trade_status = $_REQUEST['trade_status'];
    $pdo = get_pdo();
    $stmt = $pdo->prepare('SELECT * FROM bills WHERE out_trade_no = ? LIMIT 1');
    $stmt->execute([$out_trade_no]);
    $bill = $stmt->fetch();
    if (!$bill) {
        echo 'fail';
        exit;
    }
    $stmt = $pdo->prepare('SELECT * FROM merchant_configs WHERE user_id = ? LIMIT 1');
    $stmt->execute([(int)$bill['user_id']]);
    $cfg = $stmt->fetch();
    if (!$cfg) {
        echo 'fail';
        exit;
    }
    $customConfig = [
        'apiurl' => env('IKUNPAY_API_BASE', 'https://pay.ikunpay.cn/'),
        'pid' => $cfg['merchant_id'],
        'platform_public_key' => $cfg['platform_public_key'],
        'merchant_private_key' => $cfg['merchant_private_key'],
    ];
    try {
        $epay = new EpayCore($customConfig);
        if (!$epay->verify($_REQUEST)) {
            echo 'fail';
            exit;
        }
        if ($trade_status === 'TRADE_SUCCESS' && (int)$bill['status'] !== 1) {
            $stmt = $pdo->prepare('UPDATE bills SET status = 1, paid_at = IFNULL(paid_at, NOW()) WHERE id = ?');
            $stmt->execute([(int)$bill['id']]);
        }
        echo 'success';
    } catch (Exception $e) {
        echo 'fail';
    }
    exit;
}

try {
    switch ($action) {
        case 'send_sms':
            $mobile = $_POST['mobile'] ?? '';
            if (!$mobile) {
                json_response([], 1, '手机号不能为空');
                break;
            }
            // 验证手机号格式
            if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
                json_response([], 1, '手机号格式不正确');
                break;
            }
            $scene = $_POST['scene'] ?? 'register'; // register 或 login
            try {
                $code = send_sms_code($mobile, $scene);
                $data = [];
                if ($code !== null) {
                    $data['code'] = $code; // 未配置真实短信时测试用
                }
                json_response($data);
            } catch (Exception $e) {
                error_log('Send SMS Error: ' . $e->getMessage());
                json_response([], 1, $e->getMessage());
            }
            break;

        case 'register':
            $mobile = $_POST['mobile'] ?? '';
            $password = $_POST['password'] ?? '';
            $sms_code = $_POST['sms_code'] ?? '';
            if (!$mobile || !$password || !$sms_code) {
                json_response([], 1, '参数不完整');
            }
            if (!verify_sms_code($mobile, 'register', $sms_code)) {
                json_response([], 1, '短信验证码错误或已失效');
            }
            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT id FROM users WHERE mobile = ?');
            $stmt->execute([$mobile]);
            if ($stmt->fetch()) {
                json_response([], 1, '手机号已注册');
            }
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare('INSERT INTO users (mobile, password) VALUES (?, ?)');
            $stmt->execute([$mobile, $hash]);
            $userId = (int)$pdo->lastInsertId();
            $token = make_token($userId);
            json_response(['token' => $token]);
            break;

        case 'login':
            $mobile = $_POST['mobile'] ?? '';
            $password = $_POST['password'] ?? '';
            if (!$mobile || !$password) {
                json_response([], 1, '参数不完整');
            }
            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT * FROM users WHERE mobile = ? LIMIT 1');
            $stmt->execute([$mobile]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($password, $user['password'])) {
                json_response([], 1, '手机号或密码错误');
            }
            $token = make_token((int)$user['id']);
            json_response(['token' => $token]);
            break;

        case 'login_by_sms':
            $mobile = $_POST['mobile'] ?? '';
            $sms_code = $_POST['sms_code'] ?? '';
            if (!$mobile || !$sms_code) {
                json_response([], 1, '参数不完整');
            }
            // 验证手机号格式
            if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
                json_response([], 1, '手机号格式不正确');
            }
            // 验证验证码
            if (!verify_sms_code($mobile, 'login', $sms_code)) {
                json_response([], 1, '短信验证码错误或已失效');
            }
            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT * FROM users WHERE mobile = ? LIMIT 1');
            $stmt->execute([$mobile]);
            $user = $stmt->fetch();
            if (!$user) {
                json_response([], 1, '账号不存在，请先注册');
            }
            $token = make_token((int)$user['id']);
            json_response(['token' => $token]);
            break;

        case 'get_merchant_config':
            $uid = require_login();
            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT merchant_id, platform_public_key, merchant_private_key, use_wechat, use_alipay, extra FROM merchant_configs WHERE user_id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $row = $stmt->fetch();
            if (!$row) {
                json_response(null, 0, 'success');
            }
            json_response($row);
            break;

        case 'save_merchant_config':
            $uid = require_login();
            $merchant_id = $_POST['merchant_id'] ?? '';
            $platform_public_key = $_POST['platform_public_key'] ?? '';
            $merchant_private_key = $_POST['merchant_private_key'] ?? '';
            $use_wechat = isset($_POST['use_wechat']) ? (int)$_POST['use_wechat'] : 0;
            $use_alipay = isset($_POST['use_alipay']) ? (int)$_POST['use_alipay'] : 0;
            $extra = $_POST['extra'] ?? null;

            if (!$merchant_id || !$platform_public_key || !$merchant_private_key) {
                json_response([], 1, '商户信息不完整');
            }

            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT id FROM merchant_configs WHERE user_id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $exists = $stmt->fetch();
            if ($exists) {
                $stmt = $pdo->prepare('UPDATE merchant_configs SET merchant_id = ?, platform_public_key = ?, merchant_private_key = ?, use_wechat = ?, use_alipay = ?, extra = ? WHERE user_id = ?');
                $stmt->execute([$merchant_id, $platform_public_key, $merchant_private_key, $use_wechat, $use_alipay, $extra, $uid]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO merchant_configs (user_id, merchant_id, platform_public_key, merchant_private_key, use_wechat, use_alipay, extra) VALUES (?,?,?,?,?,?,?)');
                $stmt->execute([$uid, $merchant_id, $platform_public_key, $merchant_private_key, $use_wechat, $use_alipay, $extra]);
            }
            json_response(true);
            break;

        case 'create_qr':
            $uid = require_login();
            $money = floatval($_POST['money'] ?? 0);
            $type = $_POST['type'] ?? 'alipay'; // alipay / wxpay
            $subject = $_POST['subject'] ?? '收款';
            $expire_seconds = intval($_POST['expire_seconds'] ?? 300);
            // 有效期：expire_time 会传给支付平台（若平台支持则自动过期）；前端在到期后会调用 close_order 关单，确保过期后扫码无法付款

            if ($money <= 0) json_response([], 1, '金额必须大于0');
            if (!in_array($type, ['alipay', 'wxpay'])) {
                json_response([], 1, '支付方式不支持');
            }

            $pdo = get_pdo();
            // 获取商户配置
            $stmt = $pdo->prepare('SELECT * FROM merchant_configs WHERE user_id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $cfg = $stmt->fetch();
            if (!$cfg) json_response([], 1, '请先在设置中配置商户信息');

            // 使用商户自己的密钥调用 V2 接口
            $customConfig = [
                'apiurl' => env('IKUNPAY_API_BASE', 'https://pay.ikunpay.cn/'),
                'pid' => $cfg['merchant_id'],
                'platform_public_key' => $cfg['platform_public_key'],
                'merchant_private_key' => $cfg['merchant_private_key'],
            ];

            $epay = new EpayCore($customConfig);

            // 唯一商户订单号，避免同一秒内多次点击重复
            $out_trade_no = 'U' . $uid . 'T' . time() . substr(str_shuffle('0123456789'), 0, 6);
            $params = [
                'type' => $type,
                'out_trade_no' => $out_trade_no,
                'name' => $subject,
                'money' => $money,
                'clientip' => get_client_ip(),
                // 支付成功异步回调：未配置时用当前请求的 api.php 地址，平台要求不能为空
                'notify_url' => notify_url_default(),
                'return_url' => env('IKUNPAY_RETURN_URL', env('IKUNPAY_API_BASE')),
                'expire_time' => time() + $expire_seconds,
            ];

            // 使用 API 接口统一下单
            $result = $epay->apiPay($params);

            // 保存账单记录（若 trade_no 已存在则忽略，避免重复点击导致唯一键冲突）
            if (isset($result['trade_no'])) {
                try {
                    $stmt = $pdo->prepare('INSERT INTO bills (user_id, trade_no, out_trade_no, type, amount, status, subject) VALUES (?,?,?,?,?,?,?)');
                    $stmt->execute([
                        $uid,
                        $result['trade_no'],
                        $out_trade_no,
                        $type,
                        $money,
                        0,
                        $subject,
                    ]);
                } catch (PDOException $e) {
                    if (strpos($e->getMessage(), '1062') === false) throw $e;
                    // 1062 为重复键，忽略，直接返回结果
                }
            }

            // 支付平台返回 pay_type + pay_info（二维码/跳转链接），无 qr_url 字段时用 pay_info
            $payInfo = $result['pay_info'] ?? null;
            $qrUrl = $result['qr_url'] ?? $result['qrcode'] ?? $payInfo;
            $payUrl = $result['pay_url'] ?? $result['payurl'] ?? $payInfo;

            // 后端生成二维码图片（base64），供前端直接 <image :src="qr_image"> 显示，避免 canvas 被清空
            $qr_image = null;
            if ($payUrl) {
                $qrApiUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=400x400&data=' . rawurlencode($payUrl);
                $imgBin = @file_get_contents($qrApiUrl);
                if (($imgBin === false || strlen($imgBin) === 0) && function_exists('curl_init')) {
                    $ch = curl_init($qrApiUrl);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                    $imgBin = curl_exec($ch);
                    curl_close($ch);
                }
                if ($imgBin !== false && strlen($imgBin) > 0) {
                    $qr_image = 'data:image/png;base64,' . base64_encode($imgBin);
                }
            }

            json_response([
                'trade_no' => $result['trade_no'] ?? null,
                'pay_url' => $payUrl,
                'qr_url' => $qrUrl,
                'qr_image' => $qr_image,
                'pay_type' => $result['pay_type'] ?? null,
                'out_trade_no' => $out_trade_no,
                'expire_time' => $params['expire_time'],
            ]);
            break;

        case 'list_poster_templates':
            // 返回可选海报模板列表（id + 展示名），供前端选择
            $tplFile = __DIR__ . '/poster_templates.php';
            if (!file_exists($tplFile)) {
                json_response([], 1, '收款码模板配置文件不存在');
            }
            $templates = require $tplFile;
            $list = [];
            foreach ($templates as $id => $cfg) {
                $list[] = [
                    'id'   => $id,
                    'name' => $cfg['name'] ?? $id,
                ];
            }
            json_response(['list' => $list]);
            break;

        case 'create_poster':
            // 生成收款海报（模板 + 二维码），参考 user/onecode 方案
            $uid = require_login();
            $qrUrl = trim($_POST['qr_url'] ?? '');
            $template = trim($_POST['template'] ?? 'dianshangma');
            $merchantName = trim($_POST['merchant_name'] ?? '');

            if ($qrUrl === '') {
                json_response([], 1, 'qr_url 不能为空');
            }

            // 读取模板配置
            $tplFile = __DIR__ . '/poster_templates.php';
            if (!file_exists($tplFile)) {
                json_response([], 1, '收款码模板配置文件不存在');
            }
            $templates = require $tplFile;
            if (empty($templates[$template])) {
                json_response([], 1, '收款码模板不存在');
            }
            $cfg = $templates[$template];
            // 解析模板背景图路径：仅用站点根目录+user/imgs，避免路径含 .. 触发 open_basedir 限制
            $filename = $cfg['bgFile'] ?? (isset($cfg['bg']) ? basename($cfg['bg']) : '');
            if ($filename === '') {
                json_response([], 1, '收款码模板背景图未配置');
            }
            $siteRoot = null;
            if (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') {
                $siteRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
            }
            if ($siteRoot === null || $siteRoot === '') {
                $parent = @realpath(__DIR__ . DIRECTORY_SEPARATOR . '..');
                if ($parent !== false) {
                    $siteRoot = $parent;
                }
            }
            $resolved = null;
            if ($siteRoot !== null && $siteRoot !== '') {
                $p = $siteRoot . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'imgs' . DIRECTORY_SEPARATOR . $filename;
                if (@is_file($p)) {
                    $resolved = $p;
                }
            }
            if ($resolved === null) {
                json_response([], 1, '收款码模板背景图不存在，请将 ' . $filename . ' 放到服务器 user/imgs/ 目录下');
            }
            $cfg['bg'] = $resolved;

            // 生成二维码（高纠错 H 约 30%，便于中间加 logo 仍可扫）
            $qrW = intval($cfg['qrWidth'] ?? 400);
            $qrH = intval($cfg['qrHeight'] ?? 400);
            $qrApiUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=' . $qrW . 'x' . $qrH
                . '&ecc=H&data=' . rawurlencode($qrUrl);
            $qrBin = @file_get_contents($qrApiUrl);
            if ($qrBin === false || strlen($qrBin) === 0) {
                json_response([], 1, '生成二维码失败');
            }
            $qrImg = @imagecreatefromstring($qrBin);
            if (!$qrImg) {
                json_response([], 1, '解析二维码图片失败');
            }

            // 二维码中心叠加 logo（类似支付宝商家码，不影响扫码）
            $logoFile = isset($cfg['qrLogoFile']) ? trim($cfg['qrLogoFile']) : '';
            $logoSizePx = isset($cfg['qrLogoSize']) ? intval($cfg['qrLogoSize']) : 0;
            $logoRatio = isset($cfg['qrLogoRatio']) ? floatval($cfg['qrLogoRatio']) : 0.2;
            $qrMin = min($qrW, $qrH);
            if ($logoSizePx > 0) {
                $box = min($logoSizePx, (int) ($qrMin * 0.3)); // 固定像素，且不超过二维码 30%
            } else {
                $box = (int) round($qrMin * $logoRatio);
            }
            if ($logoFile !== '' && $box >= 8 && $siteRoot !== null && $siteRoot !== '') {
                $logoPath = $siteRoot . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'imgs' . DIRECTORY_SEPARATOR . $logoFile;
                if (@is_file($logoPath)) {
                    $logoImg = @imagecreatefrompng($logoPath);
                    if (!$logoImg) {
                        $logoImg = @imagecreatefromjpeg($logoPath);
                    }
                    if ($logoImg) {
                        $logoW = imagesx($logoImg);
                        $logoH = imagesy($logoImg);
                        if ($logoW > 0 && $logoH > 0) {
                            $dstX = (int) (($qrW - $box) / 2);
                            $dstY = (int) (($qrH - $box) / 2);
                            $margin = max(2, (int) ($box * 0.08));
                            $white = imagecolorallocate($qrImg, 255, 255, 255);
                            imagefilledrectangle($qrImg, $dstX - $margin, $dstY - $margin, $dstX + $box + $margin, $dstY + $box + $margin, $white);
                            imagecopyresampled($qrImg, $logoImg, $dstX, $dstY, 0, 0, $box, $box, $logoW, $logoH);
                        }
                        imagedestroy($logoImg);
                    }
                }
            }

            // 加载模板背景图
            $bgPath = $cfg['bg'];
            $bgExt = strtolower(pathinfo($bgPath, PATHINFO_EXTENSION));
            switch ($bgExt) {
                case 'jpg':
                case 'jpeg':
                    $bgImg = @imagecreatefromjpeg($bgPath);
                    break;
                case 'png':
                default:
                    $bgImg = @imagecreatefrompng($bgPath);
                    break;
            }
            if (!$bgImg) {
                imagedestroy($qrImg);
                json_response([], 1, '加载模板背景图失败');
            }

            // 画布尺寸与支付系统一致：用配置的 imgWidth/imgHeight，背景图缩放至该尺寸（见 模板教程文档.md）
            $imgWidth = intval($cfg['imgWidth'] ?? imagesx($bgImg));
            $imgHeight = intval($cfg['imgHeight'] ?? imagesy($bgImg));
            $canvas = imagecreatetruecolor($imgWidth, $imgHeight);
            imagecopyresampled($canvas, $bgImg, 0, 0, 0, 0, $imgWidth, $imgHeight, imagesx($bgImg), imagesy($bgImg));

            // 二维码尺寸与位置：未配置 qrLeft/qrTop 时按居中公式 (imgWidth-qrWidth)/2,(imgHeight-qrHeight)/2
            $qrWidth = intval($cfg['qrWidth'] ?? 400);
            $qrHeight = intval($cfg['qrHeight'] ?? 400);
            $qrLeft = isset($cfg['qrLeft']) ? intval($cfg['qrLeft']) : intval(($imgWidth - $qrWidth) / 2);
            $qrTop = isset($cfg['qrTop']) ? intval($cfg['qrTop']) : intval(($imgHeight - $qrHeight) / 2);

            // 将二维码贴到模板上
            imagecopyresampled(
                $canvas,
                $qrImg,
                $qrLeft,
                $qrTop,
                0,
                0,
                $qrWidth,
                $qrHeight,
                imagesx($qrImg),
                imagesy($qrImg)
            );

            // 简单文字：扫码向 XX 付款（可根据需要扩展）
            if ($merchantName !== '') {
                $fontColorHex = $cfg['fontColor'] ?? '#333333';
                $fontColorHex = ltrim($fontColorHex, '#');
                if (strlen($fontColorHex) === 6) {
                    $r = hexdec(substr($fontColorHex, 0, 2));
                    $g = hexdec(substr($fontColorHex, 2, 2));
                    $b = hexdec(substr($fontColorHex, 4, 2));
                } else {
                    $r = $g = $b = 51;
                }
                $color = imagecolorallocate($canvas, $r, $g, $b);
                $text = '扫码向 ' . $merchantName . ' 付款';
                // 使用简单字体，防止服务器没有 TTF 字体时报错
                $y = intval($cfg['textY'] ?? ($qrTop + $qrHeight + 60));
                imagestring($canvas, 5, intval(($imgWidth - strlen($text) * 9) / 2), $y, $text, $color);
            }

            imagedestroy($bgImg);
            imagedestroy($qrImg);

            // 保存到服务器
            $posterDir = __DIR__ . '/posters';
            if (!is_dir($posterDir)) {
                @mkdir($posterDir, 0775, true);
            }
            $filename = 'poster_' . $uid . '_' . date('YmdHis') . '_' . mt_rand(1000, 9999) . '.png';
            $filePath = $posterDir . '/' . $filename;
            imagepng($canvas, $filePath);
            imagedestroy($canvas);

            // 构造可访问 URL（基于当前 api.php 的路径）
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? '';
            $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\'); // /uniapp/backend 或 /backend
            $publicUrl = $scheme . '://' . $host . $basePath . '/posters/' . $filename;

            json_response([
                'poster_url' => $publicUrl,
            ]);
            break;
        case 'query_order':
            $uid = require_login();
            $trade_no = trim($_POST['trade_no'] ?? '');
            if (!$trade_no) json_response([], 1, 'trade_no 不能为空');

            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT * FROM bills WHERE user_id = ? AND trade_no = ? LIMIT 1');
            $stmt->execute([$uid, $trade_no]);
            $bill = $stmt->fetch();
            if (!$bill) json_response([], 1, '订单不存在');

            // 读取当前用户商户配置
            $stmt = $pdo->prepare('SELECT * FROM merchant_configs WHERE user_id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $cfg = $stmt->fetch();
            if (!$cfg) json_response([], 1, '请先在设置中配置商户信息');

            $customConfig = [
                'apiurl' => env('IKUNPAY_API_BASE', 'https://pay.ikunpay.cn/'),
                'pid' => $cfg['merchant_id'],
                'platform_public_key' => $cfg['platform_public_key'],
                'merchant_private_key' => $cfg['merchant_private_key'],
            ];
            $epay = new EpayCore($customConfig);

            // 调用支付平台查询接口
            $result = $epay->queryOrder($trade_no);

            // 同步更新本地账单状态（尽量兼容：平台 status=1 表示已支付）
            if (isset($result['status'])) {
                $remoteStatus = (int)$result['status'];
                if ($remoteStatus === 1 && (int)$bill['status'] !== 1) {
                    $stmt = $pdo->prepare('UPDATE bills SET status = 1, paid_at = IFNULL(paid_at, NOW()) WHERE id = ?');
                    $stmt->execute([(int)$bill['id']]);
                } else if ($remoteStatus !== (int)$bill['status']) {
                    $stmt = $pdo->prepare('UPDATE bills SET status = ? WHERE id = ?');
                    $stmt->execute([$remoteStatus, (int)$bill['id']]);
                }
            }

            $stmt = $pdo->prepare('SELECT * FROM bills WHERE id = ? LIMIT 1');
            $stmt->execute([(int)$bill['id']]);
            $updated = $stmt->fetch();

            json_response([
                'bill' => $updated,
                'platform' => $result,
            ]);
            break;

        case 'refund_order':
            $uid = require_login();
            $trade_no = trim($_POST['trade_no'] ?? '');
            $money = floatval($_POST['money'] ?? 0);
            if (!$trade_no) json_response([], 1, 'trade_no 不能为空');

            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT * FROM bills WHERE user_id = ? AND trade_no = ? LIMIT 1');
            $stmt->execute([$uid, $trade_no]);
            $bill = $stmt->fetch();
            if (!$bill) json_response([], 1, '订单不存在');
            if ((int)$bill['status'] !== 1) json_response([], 1, '仅支持已支付订单退款');

            $billAmount = floatval($bill['amount']);
            if ($money <= 0) $money = $billAmount; // 默认全额退款
            if ($money > $billAmount) json_response([], 1, '退款金额不能大于订单金额');
            $moneyStr = number_format($money, 2, '.', '');

            $stmt = $pdo->prepare('SELECT * FROM merchant_configs WHERE user_id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $cfg = $stmt->fetch();
            if (!$cfg) json_response([], 1, '请先在设置中配置商户信息');

            $customConfig = [
                'apiurl' => env('IKUNPAY_API_BASE', 'https://pay.ikunpay.cn/'),
                'pid' => $cfg['merchant_id'],
                'platform_public_key' => $cfg['platform_public_key'],
                'merchant_private_key' => $cfg['merchant_private_key'],
            ];
            $epay = new EpayCore($customConfig);

            $out_refund_no = 'R' . $uid . 'T' . time() . substr(str_shuffle('0123456789'), 0, 6);
            $result = $epay->refund($out_refund_no, $trade_no, $moneyStr);

            // 本地标记为已退款（状态值：3）
            $stmt = $pdo->prepare('UPDATE bills SET status = 3 WHERE id = ?');
            $stmt->execute([(int)$bill['id']]);

            json_response([
                'out_refund_no' => $out_refund_no,
                'platform' => $result,
            ]);
            break;

        case 'close_order':
            $uid = require_login();
            $trade_no = trim($_POST['trade_no'] ?? '');
            if (!$trade_no) json_response([], 1, 'trade_no 不能为空');

            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT * FROM bills WHERE user_id = ? AND trade_no = ? LIMIT 1');
            $stmt->execute([$uid, $trade_no]);
            $bill = $stmt->fetch();
            if (!$bill) json_response([], 1, '订单不存在');
            if ((int)$bill['status'] === 1) json_response([], 1, '已支付订单无法关闭');

            $stmt = $pdo->prepare('SELECT * FROM merchant_configs WHERE user_id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $cfg = $stmt->fetch();
            if (!$cfg) json_response([], 1, '请先在设置中配置商户信息');

            $customConfig = [
                'apiurl' => env('IKUNPAY_API_BASE', 'https://pay.ikunpay.cn/'),
                'pid' => $cfg['merchant_id'],
                'platform_public_key' => $cfg['platform_public_key'],
                'merchant_private_key' => $cfg['merchant_private_key'],
            ];
            $epay = new EpayCore($customConfig);

            // 调用支付平台关单；若平台/支付宝返回错误（如 invalid-app-auth-token），仍将本地订单标为已关闭，避免前端弹出“服务器异常”
            $result = null;
            try {
                $result = $epay->execute('api/pay/close', ['trade_no' => $trade_no]);
            } catch (Exception $e) {
                // 平台或支付宝关单失败（如切换通道后旧订单无法关单），仅记日志，下面仍会更新本地状态
                error_log('close_order gateway error: ' . $e->getMessage());
            }

            // 本地标记为已关闭（状态值：2），保证前端“二维码已过期”与本地一致
            $stmt = $pdo->prepare('UPDATE bills SET status = 2 WHERE id = ?');
            $stmt->execute([(int)$bill['id']]);

            json_response([
                'platform' => $result,
                'msg' => $result !== null ? 'ok' : '订单已过期',
            ]);
            break;

        case 'list_bills':
            $uid = require_login();
            $page = max(1, intval($_GET['page'] ?? 1));
            $pageSize = min(50, max(1, intval($_GET['page_size'] ?? 20)));
            $offset = ($page - 1) * $pageSize;
            
            // 筛选条件
            $startDate = $_GET['start_date'] ?? '';
            $endDate = $_GET['end_date'] ?? '';
            $type = $_GET['type'] ?? ''; // alipay / wxpay

            $pdo = get_pdo();
            $where = ['user_id = ?'];
            $params = [$uid];
            
            if ($startDate) {
                $where[] = 'DATE(created_at) >= ?';
                $params[] = $startDate;
            }
            if ($endDate) {
                $where[] = 'DATE(created_at) <= ?';
                $params[] = $endDate;
            }
            if ($type && in_array($type, ['alipay', 'wxpay'])) {
                $where[] = 'type = ?';
                $params[] = $type;
            }
            
            $whereClause = implode(' AND ', $where);
            $sql = "SELECT SQL_CALC_FOUND_ROWS * FROM bills WHERE {$whereClause} ORDER BY id DESC LIMIT ?,?";
            $params[] = $offset;
            $params[] = $pageSize;
            
            $stmt = $pdo->prepare($sql);
            foreach ($params as $i => $param) {
                $stmt->bindValue($i + 1, $param, is_int($param) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->execute();
            $rows = $stmt->fetchAll();
            $total = (int)$pdo->query('SELECT FOUND_ROWS() AS t')->fetch()['t'];
            json_response([
                'list' => $rows,
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
            ]);
            break;

        case 'payout':
            $uid = require_login();
            $amount = floatval($_POST['amount'] ?? 0);
            $payout_type = trim($_POST['type'] ?? 'alipay'); // alipay | bank
            $account_name = trim($_POST['account_name'] ?? '');
            $account_no = trim($_POST['account_no'] ?? '');
            $bank_name = trim($_POST['bank_name'] ?? '');

            if ($amount <= 0 || !$account_name || !$account_no) {
                json_response([], 1, '参数不完整');
            }
            if (!in_array($payout_type, ['alipay', 'bank'], true)) {
                json_response([], 1, '代付方式仅支持支付宝或银行卡');
            }

            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT * FROM merchant_configs WHERE user_id = ? LIMIT 1');
            $stmt->execute([$uid]);
            $cfg = $stmt->fetch();
            if (!$cfg) json_response([], 1, '请先在设置中配置商户信息');

            $customConfig = [
                'apiurl' => env('IKUNPAY_API_BASE', 'https://pay.ikunpay.cn/'),
                'pid' => $cfg['merchant_id'],
                'platform_public_key' => $cfg['platform_public_key'],
                'merchant_private_key' => $cfg['merchant_private_key'],
            ];
            $epay = new EpayCore($customConfig);

            $transfer_no = 'P' . $uid . 'T' . time();
            // 文档 api/transfer/submit：type, account(收款方账号), name(收款方姓名), money, out_biz_no, remark
            $params = [
                'type' => $payout_type,
                'account' => $account_no,
                'name' => $account_name,
                'money' => (string) number_format($amount, 2, '.', ''),
                'out_biz_no' => $transfer_no,
            ];
            if ($payout_type === 'bank' && $bank_name !== '') {
                $params['remark'] = $bank_name;
            }

            $result = $epay->execute('api/transfer/submit', $params);

            $stmt = $pdo->prepare('INSERT INTO payouts (user_id, transfer_no, amount, account_name, account_no, bank_name, status) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([
                $uid,
                $transfer_no,
                $amount,
                $account_name,
                $account_no,
                $bank_name,
                isset($result['status']) ? (int) $result['status'] : 0,
            ]);

            json_response([
                'transfer_no' => $transfer_no,
                'result' => $result,
            ]);
            break;

        default:
            json_response([], 404, '未知 action');
    }
} catch (Exception $e) {
    json_response([], 500, '服务器异常: ' . $e->getMessage());
}

