<?php
// 1. Set your credentials
$username = "sandbox";
$apiKey   = "atsk_9124257ad957c810e5589868f7e38bb2316136805ac111c5e2afabe1e5b6dbd5da9bf546"; // Ensure it starts with atsk_

// 2. Set the recipient and message
$to       = "+254700112233"; // Ensure this matches your simulator EXACTLY
$message  = "Hello from EcoMart! Your test payment of KES 5,000 was successful.";

// 3. The Africa's Talking Sandbox API Endpoint
$url = "https://api.sandbox.africastalking.com/version1/messaging";

// 4. Prepare the data payload
$data = array(
    'username' => $username,
    'to'       => $to,
    'message'  => $message
);

// 5. Initialize cURL and send the request
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

// THE FIX: Added the Content-Type header below
curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    'apiKey: ' . $apiKey,
    'Accept: application/json',
    'Content-Type: application/x-www-form-urlencoded'
));

// Disable SSL verification for local XAMPP testing (temporary fix for Windows)
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$response = curl_exec($ch);
$error = curl_error($ch);
curl_close($ch);

// 6. Print the result to your browser
if ($error) {
    echo "<h3>cURL Error:</h3> <p>" . $error . "</p>";
} else {
    echo "<h3>API Response:</h3>";
    echo "<pre>" . $response . "</pre>";
}
