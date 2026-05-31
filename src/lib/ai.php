<?php
require_once __DIR__ . '/../../config/config.php';

/**
 * Send request to Groq API
 */
function groqRequest(string $prompt, int $maxTokens = 1000, bool $requireJson = false): string {

    // Clean markdown wrappers
    $cleanPrompt = str_replace(["```json", "```"], "", $prompt);
    $cleanPrompt = trim($cleanPrompt);

    $payloadData = [
        'model'       => 'llama-3.3-70b-versatile', // Upgraded to the 70B parameter model
        'max_tokens'  => $maxTokens,
        'messages'    => [
            [
                'role'    => 'user',
                'content' => $cleanPrompt
            ]
        ],
        'temperature' => 0.1 // Kept at 0.1 for high determinism and exact adherence to rules
    ];

    // Force JSON response if needed
    if ($requireJson) {
        $payloadData['response_format'] = [
            'type' => 'json_object'
        ];
    }

    $payload = json_encode(
        $payloadData,
        JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($payload === false) {
        throw new Exception("JSON Encode Failure: " . json_last_error_msg());
    }

    $ch = curl_init('https://api.groq.com/openai/v1/chat/completions');

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . trim(GROQ_API_KEY),
        ],
    ]);

    $response = curl_exec($ch);

    if ($response === false) {
        throw new Exception("Curl Error: " . curl_error($ch));
    }

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($httpCode !== 200) {
        throw new Exception("Groq API error: HTTP $httpCode — $response");
    }

    $data = json_decode($response, true);

    return trim($data['choices'][0]['message']['content'] ?? '');
}

/**
 * Clean JSON response text
 */
function cleanJsonText(string $text): string {
    $text = preg_replace('/```json|```/', '', $text);
    return trim($text);
}

/**
 * Match student search against surrendered items
 */
function aiMatchItems(string $studentDesc, array $items): array {

    if (empty($items)) {
        return [];
    }

    $itemList = '';

    foreach ($items as $item) {
        $cleanCat  = str_replace(["\n", "\r"], ' ', $item['category']);
        $cleanDesc = str_replace(["\n", "\r"], ' ', $item['description']);

        $itemList .=
            "[ID:{$item['id']}] " .
            "Category: {$cleanCat} | " .
            "Description: {$cleanDesc} | " .
            "Location: {$item['location_found']}\n";
    }

    $prompt = "
You are an AI assistant for a school's lost and found office.
Compare the student's description against the database items.

Student description:
{$studentDesc}

Items:
{$itemList}

Return valid JSON ONLY using this format:
{
  \"matches\": [
    {
      \"item_id\": \"1\",
      \"score\": 0.95,
      \"reason\": \"Very similar description.\"
    }
  ]
}

Rules:
- Include ONLY relevant matches
- Score must be between 0 and 1
- Minimum score: 0.25
- Maximum 5 results
- Sort highest score first
";

    try {
        $text = cleanJsonText(
            groqRequest($prompt, 1500, true)
        );
        $data = json_decode($text, true);
        return $data['matches'] ?? [];
    } catch (Exception $e) {
        error_log("AI Match Error: " . $e->getMessage());
        return [];
    }
}

/**
 * Generate AI tags
 */
function aiGenerateTags(string $category, string $description): string {

    $prompt = "
Generate 5-8 short searchable tags for this lost item.
Return ONLY a comma-separated list.

Category:
{$category}

Description:
{$description}

Example:
black, backpack, nike, zipper, water bottle
";

    try {
        return trim(
            groqRequest($prompt, 200, false)
        );
    } catch (Exception $e) {
        error_log("AI Tags Error: " . $e->getMessage());
        return 'lost, item';
    }
}

/**
 * Generate ownership verification question
 */
/**
 * Generate ownership verification question
 */
function aiGenerateQuestion(array $item): string {

    $hidden = strtolower(trim($item['hidden_identifier'] ?? ''));

    // No hidden details configured
    if (empty($hidden)) {
        return "What specific hidden details can you provide about this item?";
    }

    /**
     * SMART DETERMINISTIC REGEX RULES
     * Instantly bypasses the API endpoint to guarantee 100% precision for generic text styles
     */

    // 1. Name detection
    if (preg_match('/named?\s+([a-z ]+)/i', $hidden) || str_contains($hidden, 'written name')) {
        return "What name is written on the item?";
    }

    // 2. Cash / Currency detection (Fixes "1000 peso" issue)
    if (str_contains($hidden, 'peso') || str_contains($hidden, 'php') || str_contains($hidden, 'cash') || str_contains($hidden, 'money')) {
        return "What specific amount of cash or currency bills are inside the item?";
    }

    // 3. ID number / serial detection / numeric identifier strings
    // Added a negative lookahead/condition so it doesn't match if currency is involved
    if (preg_match('/\b\d{3,}\b/', $hidden) || str_contains($hidden, 'serial') || str_contains($hidden, 'number')) {
        return "What serial number, identification code, or specific number is on the item?";
    }

    // 4. Contents detection
    if (str_contains($hidden, 'contains') || str_contains($hidden, 'inside')) {
        return "What items were inside the lost item?";
    }

    // 5. Appearance details
    if (str_contains($hidden, 'sticker') || str_contains($hidden, 'keychain') || str_contains($hidden, 'engraving')) {
        return "What unique custom appearance detail, sticker, or keychain attachment does the item have?";
    }

    /**
     * AI FALLBACK (Llama 3.3 70B Model Context)
     */
    $prompt = "
You are an AI assistant helping a school's lost and found office verify item ownership.
Your task is to generate ONE short question that asks the claimant to identify the secret tracking detail.

CRITICAL RULES:
1. NEVER mention or guess what the outer object is (e.g., Do NOT say 'hoodie', 'jacket', 'wallet', 'bag').
2. Do NOT say 'Is the item a...'.
3. Formulate the question so it only references the HIDDEN IDENTIFIER itself.
4. Keep the question under 15 words.
5. Return ONLY the clear question string. No introduction.

Hidden Tracking Detail to ask about:
\"{$hidden}\"

Good Example Responses:
- \"What specific serial number or unique digits are marked on the item?\"
- \"What unique initials or text engraving is featured on the item?\"
- \"What exact secondary item or color detail is hidden inside?\"
";

    try {
        $question = trim(groqRequest($prompt, 100, false));

        // Security sanity filtering check
        $blockedWords = [
            'favorite teacher', 'freshman year', 'auditorium', 
            'best friend', 'mother', 'father', 'blue hoodie'
        ];

        foreach ($blockedWords as $bad) {
            if (stripos($question, $bad) !== false) {
                return "What specific number, engraving, or hidden marking is on the item?";
            }
        }

        // Fallback protection if formatting parameters fail
        if (strlen($question) < 10 || preg_match('/(is the item|are you a|hoodie|wallet|bag)/i', $question)) {
            return "What specific identification number or marking does this item have?";
        }

        return $question;

    } catch (Exception $e) {
        error_log("AI Question Error: " . $e->getMessage());
        return "Can you describe specific hidden details or unique codes on the item?";
    }
}

/**
 * Evaluate ownership answer
 */
function aiEvaluateAnswer(array $item, string $question, string $answer): array {

    $hiddenId = trim($item['hidden_identifier'] ?? '');

    if (empty($hiddenId)) {
        return [
            'confidence' => 'low',
            'reason'     => 'No hidden identifier exists for verification.'
        ];
    }

    $prompt = "
You are helping staff verify ownership claims.
Compare the student's answer with the hidden identifier.

Hidden identifier:
{$hiddenId}

Question:
{$question}

Student answer:
{$answer}

Return ONLY valid JSON:
{
  \"confidence\": \"high\",
  \"reason\": \"The answer correctly matches the hidden identifier.\"
}

Confidence values:
- high
- medium
- low

Rules:
- high = clear match
- medium = partial match
- low = incorrect or unrelated
";

    try {
        $text = cleanJsonText(
            groqRequest($prompt, 400, true)
        );

        $data = json_decode($text, true);

        if (!is_array($data)) {
            return [
                'confidence' => 'low',
                'reason'     => 'Unable to evaluate answer safely.'
            ];
        }

        return [
            'confidence' => $data['confidence'] ?? 'low',
            'reason'     => $data['reason'] ?? 'No reason provided.'
        ];

    } catch (Exception $e) {
        error_log("AI Evaluate Error: " . $e->getMessage());
        return [
            'confidence' => 'low',
            'reason'     => 'Evaluation service temporarily unavailable.'
        ];
    }
}