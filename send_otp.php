<?php
header("Content-Type: application/json");

// ---- CORS (use env) ----
$allowed_origin = getenv("ALLOWED_ORIGIN") ?: "https://pawbuddy-home.vercel.app"; // no trailing slash
if (isset($_SERVER["HTTP_ORIGIN"]) && $_SERVER["HTTP_ORIGIN"] === $allowed_origin) {
  header("Access-Control-Allow-Origin: " . $allowed_origin);
}
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Preflight
if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
  http_response_code(204);
  exit;
}

// ---- Read input (JSON or form) ----
$input = [];
$contentType = $_SERVER["CONTENT_TYPE"] ?? "";
if (stripos($contentType, "application/json") !== false) {
  $raw = file_get_contents("php://input");
  $decoded = json_decode($raw, true);
  if (is_array($decoded)) $input = $decoded;
} else {
  $input = $_POST;
}

$user_mobile = $input["user_mobile"] ?? "";
$digits = preg_replace("/\D/", "", $user_mobile);

if (strlen($digits) !== 11 || substr($digits, 0, 2) !== "01") {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "Invalid BD mobile number"]);
  exit;
}

$subscriberId = "tel:88" . $digits;

// ---- Secrets from env ----
$applicationId = getenv("BDAPPS_APP_ID") ?: "";
$password = getenv("BDAPPS_PASSWORD") ?: "";

if ($applicationId === "" || $password === "") {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "Server not configured: missing BDAPPS_APP_ID/BDAPPS_PASSWORD"]);
  exit;
}

// Optional (still ok to hardcode, but env is cleaner)
$appHash = getenv("BDAPPS_APP_HASH") ?: "App Name";
$appCode = getenv("BDAPPS_APP_CODE") ?: "https://play.google.com/store/apps/details?id=lk.dialog.megarunlor";

$requestData = [
  "applicationId" => $applicationId,
  "password" => $password,
  "subscriberId" => $subscriberId,
  "applicationHash" => $appHash,
  "applicationMetaData" => [
    "client" => "MOBILEAPP",
    "device" => "Samsung S10",
    "os" => "android 8",
    "appCode" => $appCode,
  ],
];

$requestJson = json_encode($requestData);

$url = "https://developer.bdapps.com/subscription/otp/request";
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $requestJson);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_TIMEOUT, 20);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
  "Content-Type: application/json",
  "Content-Length: " . strlen($requestJson),
]);

$responseJson = curl_exec($ch);
if ($responseJson === false) {
  http_response_code(502);
  echo json_encode(["ok" => false, "error" => curl_error($ch)]);
  curl_close($ch);
  exit;
}
curl_close($ch);

$response = json_decode($responseJson, true);
if (!is_array($response)) {
  http_response_code(502);
  echo json_encode(["ok" => false, "error" => "Invalid JSON from BDApps", "raw" => $responseJson]);
  exit;
}

$referenceNo = $response["referenceNo"] ?? null;
$statusCode = $response["statusCode"] ?? null;
$statusDetail = $response["statusDetail"] ?? null;

// ✅ If no referenceNo, treat as failure (auth failure etc.)
if (!$referenceNo) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "referenceNo" => null,
    "statusCode" => $statusCode,
    "statusDetail" => $statusDetail,
  ]);
  exit;
}

echo json_encode([
  "ok" => true,
  "referenceNo" => $referenceNo,
  "statusCode" => $statusCode,
  "statusDetail" => $statusDetail,
]);
