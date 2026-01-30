<?php
header("Content-Type: application/json; charset=UTF-8");

function load_env($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (!strpos($line, '=')) continue;
        list($k, $v) = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if ($k && getenv($k) === false) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }
}
load_env(__DIR__ . "/.env");

$act = isset($_GET["act"]) ? $_GET["act"] : "";
$input = $_POST;

function envv($k, $d = "") {
    $v = getenv($k);
    return $v !== false ? $v : $d;
}

function json_out($arr, $code = 200) {
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $host = envv("AUTH_DB_HOST");
    $port = envv("AUTH_DB_PORT", "3306");
    $name = envv("AUTH_DB_NAME");
    $user = envv("AUTH_DB_USER");
    $pass = envv("AUTH_DB_PASS");
    if (!$host || !$name || !$user || !$pass) {
        throw new Exception("数据库配置缺失");
    }
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    return $pdo;
}

function rand_code() {
    return strval(rand(100000, 999999));
}

function hash_pwd($pwd, $salt) {
    return hash("sha256", $pwd . $salt);
}

function token_gen($uid) {
    $raw = $uid . "|" . bin2hex(random_bytes(16)) . "|" . time();
    return base64_encode($raw);
}

function token_parse($token) {
    $raw = base64_decode($token);
    if (!$raw) return null;
    $parts = explode("|", $raw);
    if (count($parts) < 3) return null;
    return ["uid" => intval($parts[0]), "ts" => intval($parts[2])];
}

function curl_get($url) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    $resp = curl_exec($ch);
    if ($resp === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception("短信请求失败: {$err}");
    }
    curl_close($ch);
    return $resp;
}

function sms_send($phone, $code) {
    $accessKeyId = envv("ALI_SMS_KEY");
    $accessKeySecret = envv("ALI_SMS_SECRET");
    $signName = envv("ALI_SMS_SIGN");
    $templateCode = envv("ALI_SMS_TEMPLATE");
    if (!$accessKeyId || !$accessKeySecret || !$signName || !$templateCode) {
        throw new Exception("短信配置缺失");
    }
    $params = [
        "Action" => "SendSms",
        "RegionId" => "cn-hangzhou",
        "PhoneNumbers" => $phone,
        "SignName" => $signName,
        "TemplateCode" => $templateCode,
        "TemplateParam" => json_encode(["code" => $code], JSON_UNESCAPED_UNICODE),
        "AccessKeyId" => $accessKeyId,
        "SignatureMethod" => "HMAC-SHA1",
        "SignatureNonce" => bin2hex(random_bytes(8)),
        "SignatureVersion" => "1.0",
        "Timestamp" => gmdate("Y-m-d\TH:i:s\Z"),
        "Format" => "JSON",
        "Version" => "2017-05-25"
    ];
    ksort($params);
    $qs = "";
    foreach ($params as $k => $v) {
        $qs .= "&" . rawurlencode($k) . "=" . rawurlencode($v);
    }
    $stringToSign = "GET&%2F&" . rawurlencode(substr($qs, 1));
    $sign = base64_encode(hash_hmac("sha1", $stringToSign, $accessKeySecret . "&", true));
    $url = "https://dysmsapi.aliyuncs.com/?" . substr($qs, 1) . "&Signature=" . rawurlencode($sign);
    $resp = curl_get($url);
    $data = json_decode($resp, true);
    if (!$data || $data["Code"] !== "OK") {
        throw new Exception($data && isset($data["Message"]) ? $data["Message"] : "短信发送失败");
    }
}

try {
    if ($act === "sms_send") {
        $phone = trim($input["phone"] ?? "");
        if (!$phone) json_out(["code" => -1, "msg" => "手机号不能为空"]);
        $pdo = db();
        $code = rand_code();
        $stmt = $pdo->prepare("INSERT INTO pay_sms_code (phone, code, expire_at, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE), NOW())");
        $stmt->execute([$phone, $code]);
        sms_send($phone, $code);
        json_out(["code" => 0, "msg" => "ok"]);
    }

    if ($act === "register") {
        $phone = trim($input["phone"] ?? "");
        $code = trim($input["code"] ?? "");
        $password = trim($input["password"] ?? "");
        if (!$phone || !$code || !$password) json_out(["code" => -1, "msg" => "参数不完整"]);
        $pdo = db();
        $stmt = $pdo->prepare("SELECT code FROM pay_sms_code WHERE phone=? AND expire_at>NOW() ORDER BY id DESC LIMIT 1");
        $stmt->execute([$phone]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row["code"] !== $code) json_out(["code" => -1, "msg" => "验证码错误"]);
        $stmt = $pdo->prepare("SELECT id FROM pay_user WHERE phone=? LIMIT 1");
        $stmt->execute([$phone]);
        if ($stmt->fetch()) json_out(["code" => -1, "msg" => "账号已存在"]);
        $salt = bin2hex(random_bytes(8));
        $hash = hash_pwd($password, $salt);
        $stmt = $pdo->prepare("INSERT INTO pay_user (phone, password_hash, password_salt, status) VALUES (?, ?, ?, 1)");
        $stmt->execute([$phone, $hash, $salt]);
        $uid = $pdo->lastInsertId();
        $token = token_gen($uid);
        json_out(["code" => 0, "token" => $token, "expires_in" => 604800]);
    }

    if ($act === "login") {
        $account = trim($input["account"] ?? "");
        $password = trim($input["password"] ?? "");
        if (!$account || !$password) json_out(["code" => -1, "msg" => "参数不完整"]);
        $pdo = db();
        $stmt = $pdo->prepare("SELECT id, password_hash, password_salt, status FROM pay_user WHERE phone=? LIMIT 1");
        $stmt->execute([$account]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(["code" => -1, "msg" => "账号不存在"]);
        if (intval($row["status"]) !== 1) json_out(["code" => -1, "msg" => "账号已禁用"]);
        $hash = hash_pwd($password, $row["password_salt"]);
        if ($hash !== $row["password_hash"]) json_out(["code" => -1, "msg" => "密码错误"]);
        $token = token_gen($row["id"]);
        json_out(["code" => 0, "token" => $token, "expires_in" => 604800]);
    }

    if ($act === "session") {
        $auth = $_SERVER["HTTP_AUTHORIZATION"] ?? "";
        if (stripos($auth, "Bearer ") !== 0) json_out(["code" => -1, "msg" => "未授权"]);
        $token = trim(substr($auth, 7));
        $info = token_parse($token);
        if (!$info) json_out(["code" => -1, "msg" => "无效令牌"]);
        json_out(["code" => 0, "expires_in" => 604800]);
    }

    if ($act === "merchant_save") {
        $auth = $_SERVER["HTTP_AUTHORIZATION"] ?? "";
        if (stripos($auth, "Bearer ") !== 0) json_out(["code" => -1, "msg" => "未授权"]);
        $token = trim(substr($auth, 7));
        $info = token_parse($token);
        if (!$info) json_out(["code" => -1, "msg" => "无效令牌"]);

        $pid = trim($input["pid"] ?? "");
        $platform = trim($input["platform_public_key"] ?? "");
        $private = trim($input["merchant_private_key"] ?? "");
        if (!$pid || !$platform || !$private) json_out(["code" => -1, "msg" => "参数不完整"]);

        $secret = envv("AUTH_ENC_KEY");
        if (!$secret) json_out(["code" => -1, "msg" => "加密密钥未配置"]);

        $iv = substr(hash("sha256", $secret), 0, 16);
        $enc = base64_encode(openssl_encrypt($private, "AES-256-CBC", $secret, OPENSSL_RAW_DATA, $iv));

        $pdo = db();
        $userId = intval($info["uid"]);

        $stmt = $pdo->prepare("SELECT id FROM pay_merchant_config WHERE user_id=? LIMIT 1");
        $stmt->execute([$userId]);
        if ($stmt->fetch()) {
            $stmt = $pdo->prepare("UPDATE pay_merchant_config SET pid=?, platform_public_key=?, merchant_private_key_enc=? WHERE user_id=?");
            $stmt->execute([$pid, $platform, $enc, $userId]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO pay_merchant_config (user_id, pid, platform_public_key, merchant_private_key_enc) VALUES (?, ?, ?, ?)");
            $stmt->execute([$userId, $pid, $platform, $enc]);
        }
        json_out(["code" => 0, "msg" => "保存成功"]);
    }

    if ($act === "merchant_config") {
        $auth = $_SERVER["HTTP_AUTHORIZATION"] ?? "";
        if (stripos($auth, "Bearer ") !== 0) json_out(["code" => -1, "msg" => "未授权"]);
        $token = trim(substr($auth, 7));
        $info = token_parse($token);
        if (!$info) json_out(["code" => -1, "msg" => "无效令牌"]);

        $secret = envv("AUTH_ENC_KEY");
        if (!$secret) json_out(["code" => -1, "msg" => "加密密钥未配置"]);
        $iv = substr(hash("sha256", $secret), 0, 16);

        $pdo = db();
        $userId = intval($info["uid"]);
        $stmt = $pdo->prepare("SELECT pid, platform_public_key, merchant_private_key_enc FROM pay_merchant_config WHERE user_id=? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(["code" => -1, "msg" => "未找到配置"]);

        $private = openssl_decrypt(base64_decode($row["merchant_private_key_enc"]), "AES-256-CBC", $secret, OPENSSL_RAW_DATA, $iv);
        json_out([
            "code" => 0,
            "pid" => $row["pid"],
            "platform_public_key" => $row["platform_public_key"],
            "merchant_private_key" => $private
        ]);
    }

    json_out(["code" => -1, "msg" => "接口方法不存在"]);
} catch (Exception $e) {
    json_out(["code" => -1, "msg" => $e->getMessage()]);
}