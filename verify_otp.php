<?php
header("Content-Type: application/json");

// ---- CORS (use env, consistent with send) ----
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

$user_otp = $input["Otp"] ?? "";          // keep key as "Otp" (matches your React)
$referenceNo = $input["referenceNo"] ?? "";

$otpDigits = preg_replace("/\D/", "", $user_otp);
if (strlen($otpDigits) < 4) {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "Invalid OTP"]);
  exit;
}
if (trim($referenceNo) === "") {
  http_response_code(400);
  echo json_encode(["ok" => false, "error" => "Missing referenceNo"]);
  exit;
}

// ---- Secrets from env ----
$applicationId = getenv("BDAPPS_APP_ID") ?: "";
$password = getenv("BDAPPS_PASSWORD") ?: "";

if ($applicationId === "" || $password === "") {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "Server not configured: missing BDAPPS_APP_ID/BDAPPS_PASSWORD"]);
  exit;
}

$requestData = [
  "applicationId" => $applicationId,
  "password" => $password,
  "referenceNo" => $referenceNo,
  "otp" => $otpDigits,
];

$requestJson = json_encode($requestData);

$url = "https://developer.bdapps.com/subscription/otp/verify";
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

$statusCode = $response["statusCode"] ?? null;
$statusDetail = $response["statusDetail"] ?? null;
$subscriptionStatus = $response["subscriptionStatus"] ?? null;

// If BDApps doesn't return subscriptionStatus, treat as failure
if ($subscriptionStatus === null) {
  http_response_code(400);
  echo json_encode([
    "ok" => false,
    "statusCode" => $statusCode,
    "statusDetail" => $statusDetail,
  ]);
  exit;
}

echo json_encode([
  "ok" => true,
  "subscriptionStatus" => $subscriptionStatus,
  "subscriberId" => $response["subscriberId"] ?? null,
  "statusCode" => $statusCode,
  "statusDetail" => $statusDetail,
]);
