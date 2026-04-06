<?php
// api/submit-review.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

// Ensure user is logged in
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'You must be logged in to leave a review.']);
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

// Get data from frontend
$productId = $_POST['product_id'] ?? 0;
$rating = (int)($_POST['rating'] ?? 5);
$comment = trim($_POST['comment'] ?? '');

if (!$productId || empty($comment)) {
    echo json_encode(['success' => false, 'message' => 'Product ID and comment are required.']);
    exit;
}

// ─────────────────────────────────────────────────────────────────
// AI VERIFICATION: Ask Gemini if the review is real or fake
// ─────────────────────────────────────────────────────────────────
$apiKey = GEMINI_API_KEY;
$apiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . $apiKey;

$moderatorPrompt = "You are an AI Trust & Safety Moderator for an e-commerce platform. 
Analyze this user review for authenticity. Flag it as fake if it contains:
- Keyboard mashing (e.g., 'asdfghjkl')
- Pure bot spam or malicious links
- Completely irrelevant nonsense that doesn't sound like a human shopping
- Extreme genericness used by paid review bots (e.g., 'Very good nice item buy now')

Return a strict JSON object with two keys:
1. 'is_fake' (boolean: true if it looks like spam/bot, false if it looks like a real human)
2. 'reason' (a short 1-sentence explanation of your verdict)

Review Text: \"$comment\"";

$aiData = [
    'contents' => [
        ['role' => 'user', 'parts' => [['text' => $moderatorPrompt]]]
    ],
    'generationConfig' => [
        'temperature' => 0.1, // Keep it highly logical and strict
        'responseMimeType' => 'application/json'
    ]
];

$ch = curl_init($apiUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode($aiData),
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false
]);

$response = json_decode(curl_exec($ch), true);
curl_close($ch);

// Default to showing the review if the AI API fails (fail-safe)
$isFake = false;
$aiReason = 'API check failed';

if (!isset($response['error']) && isset($response['candidates'][0]['content']['parts'][0]['text'])) {
    $rawJson = $response['candidates'][0]['content']['parts'][0]['text'];
    $verdict = json_decode(trim($rawJson), true);

    if ($verdict) {
        $isFake = $verdict['is_fake'] === true;
        $aiReason = $verdict['reason'] ?? 'Analyzed by AI';
    }
}

// Convert boolean to tinyint for the database (1 = hidden, 0 = visible)
$isHidden = $isFake ? 1 : 0;

// ─────────────────────────────────────────────────────────────────
// DATABASE INSERTION
// ─────────────────────────────────────────────────────────────────
try {
    $stmt = $db->prepare("
        INSERT INTO reviews (product_id, user_id, rating, comment, is_hidden, created_at) 
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([$productId, $userId, $rating, $comment, $isHidden]);

    // Respond to the frontend
    echo json_encode([
        'success' => true,
        'message' => $isFake ? 'Review submitted and flagged for moderation.' : 'Review published successfully!',
        'debug_ai_verdict' => $isFake ? 'Fake' : 'Genuine',
        'debug_ai_reason' => $aiReason
    ]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
