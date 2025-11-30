<?php
header("Content-Type: application/json");

$allowed_origin = "https://pawbuddy-home.vercel.app"; // no trailing slash
if (isset($_SERVER["HTTP_ORIGIN"]) && $_SERVER["HTTP_ORIGIN"] === $allowed_origin) {
  header("Access-Control-Allow-Origin: " . $allowed_origin);
}
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
  http_response_code(204);
  exit;
}

$user_otp = $_POST["Otp"] ?? "";
$referenceNo = $_POST["referenceNo"] ?? "";

// Basic validation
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

// TODO: put real values (better via env vars on Render)
$applicationId = "";
$password = "";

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
curl_setopt($ch, CURLOPT_HTTPHEADER, [
  "Content-Type: application/json",
  "Content-Length: " . strlen($requestJson),
]);

$responseJson = curl_exec($ch);

if ($responseJson === false) {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => curl_error($ch)]);
  curl_close($ch);
  exit;
}

curl_close($ch);

$response = json_decode($responseJson, true);
if (!is_array($response)) {
  http_response_code(500);
  echo json_encode(["ok" => false, "error" => "Invalid JSON from BDApps", "raw" => $responseJson]);
  exit;
}

echo json_encode([
  "ok" => true,
  "subscriptionStatus" => $response["subscriptionStatus"] ?? null,
  "subscriberId" => $response["subscriberId"] ?? null,
  "statusCode" => $response["statusCode"] ?? null,
  "statusDetail" => $response["statusDetail"] ?? null,
]);
