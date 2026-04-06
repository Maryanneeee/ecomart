<?php
// api/chat-assistant.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/bootstrap.php';

$db = getDB();
// Use the Gemini API key from app.php
$apiKey = GEMINI_API_KEY;
$apiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . $apiKey;

$userMessage = $_POST['message'] ?? '';

if (empty($userMessage)) {
    echo json_encode(['success' => true, 'reply' => 'System Check: The backend received an empty message.']);
    exit;
}

// STEP 1: NLP Intent Extraction (Translating Mood to Physical Items)
// ─────────────────────────────────────────────────────────────────
$extractionPrompt = "You are an e-commerce search translator. Translate the user's mood or intent into a SINGLE tangible physical item they might be looking for. 
For example:
- 'productive workspace' -> 'keyboard' or 'stand' or 'laptop'
- 'adventurous' -> 'bag' or 'bottle' or 'solar'
- 'rainy wedding' -> 'coat' or 'suit'

Return a JSON object with: 
1. 'keyword' (a single physical product noun)
2. 'max_price' (integer, look for budget mentions. If none, return 999999)
User Message: \"$userMessage\"";

$extData = [
    'contents' => [
        ['role' => 'user', 'parts' => [['text' => $extractionPrompt]]]
    ],
    'generationConfig' => [
        'temperature' => 0.1,
        'responseMimeType' => 'application/json'
    ]
];

$ch = curl_init($apiUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode($extData),
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false
]);

$extResponse = json_decode(curl_exec($ch), true);

if (isset($extResponse['error'])) {
    echo json_encode(['success' => true, 'reply' => 'Gemini API Error (Step 1): ' . $extResponse['error']['message']]);
    exit;
}

$rawJson = $extResponse['candidates'][0]['content']['parts'][0]['text'] ?? '{"keyword":"","max_price":999999}';
$intent = json_decode(trim($rawJson), true) ?: ['keyword' => '', 'max_price' => 999999];

// ─────────────────────────────────────────────────────────────────
// STEP 2: The Dynamic SQL Query (With Randomization & IDs)
// ─────────────────────────────────────────────────────────────────
$sql = "SELECT id, name, price, description, eco_score FROM products WHERE status = 'active' AND price <= ?";
$params = [$intent['max_price']];
$keyword = $intent['keyword'] ?? '';

if (!empty($keyword)) {
    $sql .= " AND (name LIKE ? OR description LIKE ?)";
    $params[] = '%' . $keyword . '%';
    $params[] = '%' . $keyword . '%';
}
// NEW: Shuffle the results so the user gets variety every time!
$sql .= " ORDER BY RAND() LIMIT 5";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($products)) {
    $fallbackStmt = $db->query("SELECT id, name, price, description, eco_score FROM products WHERE status = 'active' ORDER BY RAND() LIMIT 3");
    $products = $fallbackStmt->fetchAll(PDO::FETCH_ASSOC);
    $catalogContext = "DATABASE RESULTS: No exact matches found for '{$keyword}'. Apologize and suggest these alternative REAL items instead:\n";
} else {
    $catalogContext = "DATABASE RESULTS: Here are the items that match their intent:\n";
}

// NEW: Pass the actual URL link to the AI
// NEW: Pass the actual URL link to the AI
$appUrl = APP_URL ?? 'http://localhost/ecomart';
foreach ($products as $p) {
    $link = $appUrl . "/pages/product.php?id=" . $p['id'];
    $catalogContext .= "- {$p['name']}: KSh {$p['price']} (Eco-score: {$p['eco_score']}/100). Details: {$p['description']}. Link: {$link}\n";
}
// ─────────────────────────────────────────────────────────────────
// STEP 3: The Empathetic Response (Strict Rules for Links & Language)
// ─────────────────────────────────────────────────────────────────
$systemPrompt = "You are an empathetic, highly intelligent shopping assistant for EcoMart in Kenya. 
Follow these CRITICAL RULES:
1. LANGUAGE: Mirror the user's language. If they speak English, reply ONLY in English. If they use Swahili or Sheng, you may respond in kind. Do not force local slang on international users.
2. LINKS: Whenever you recommend a product from the database, you MUST include an HTML link so the user can click it. Format it exactly like this: <br><a href='THE_LINK_PROVIDED' target='_blank' style='color:#2E8B57; font-weight:bold; text-decoration:underline;'>View Product</a>
3. PRICING: State the exact price listed in the database. Do NOT offer discounts, price cuts, or negotiate unless explicitly told to do so by a promo campaign.
4. INVENTORY: ONLY recommend products explicitly listed below in the 'DATABASE RESULTS'. Do not invent items.

" . $catalogContext;

$chatData = [
    'systemInstruction' => [
        'parts' => [['text' => $systemPrompt]]
    ],
    'contents' => [
        ['role' => 'user', 'parts' => [['text' => $userMessage]]]
    ],
    'generationConfig' => [
        'temperature' => 0.5 // Balanced for creativity and strict rule-following
    ]
];

curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($chatData));
$finalResponse = json_decode(curl_exec($ch), true);
curl_close($ch);

if (isset($finalResponse['error'])) {
    $aiReply = "Gemini API Error (Step 3): " . $finalResponse['error']['message'];
} else {
    $aiReply = $finalResponse['candidates'][0]['content']['parts'][0]['text'] ?? 'I am having trouble connecting to my brain right now!';
}

echo json_encode(['success' => true, 'reply' => $aiReply, 'debug_intent' => $intent]);
