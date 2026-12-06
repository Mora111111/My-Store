<?php
class AiController {
    
    public function handleComment(): void {
        header('Content-Type: application/json; charset=utf-8');
        $lang = $_SESSION['lang'] ?? 'ar';
        
        if (!$this->allow('comments')) {
            return;
        }
        
        $comment = $this->requestText('comment', true);
        if ($comment === '') {
            $this->sendError('ai_comment_required', 400);
            return;
        }
        if (!$this->isGeminiConfigured()) {
            $this->sendError('ai_not_configured', 503);
            return;
        }

        $system_instruction = "أنت ممثل خدمة عملاء محترف ولبق. سأعطيك تعليقاً كتبه أحد العملاء على منتج.
مهمتك: كتابة رد احترافي ومناسب على هذا التعليق نيابة عن إدارة المتجر.
- إذا كان التعليق إيجابياً (مدح): اشكره بحرارة ورحب به.
- إذا كان سلبياً أو شكوى: اعتذر بلباقة شديدة، وأظهر تعاطفك، وقدم حلاً أو وعداً بحل المشكلة وتواصل الدعم الفني معه.
- إذا كان استفساراً عاماً: قدم رداً ترحيبياً يوضح أننا في خدمته دائماً.

يجب أن يكون ردك عبارة عن كود JSON نقي فقط، بدون أي نصوص إضافية، وبدون علامات الماركداون.
مثال للرد المطلوب:
{\"reply\": \"أهلاً شكراً جزيلاً لثقتك في منتجاتنا، ونتمنى لك تجربة تسوق مميزة دائماً.\"}";

        $system_instruction .= $this->catalogContext((new Category())->getActive(), $lang);
        if ($lang === 'en') {
            $system_instruction .= "\nCRITICAL: You MUST respond strictly in English.";
        } else {
            $system_instruction .= "\nCRITICAL: You MUST respond strictly in Arabic.";
        }
        
        $payload = [
            "contents" => [
                [
                    "parts" => [
                        ["text" => "تعليق العميل هو: " . $comment]
                    ]
                ]
            ],
            "systemInstruction" => [
                "parts" => [
                    ["text" => $system_instruction]
                ]
            ],
            "generationConfig" => [
                "responseMimeType" => "application/json"
            ]
        ];
        
        $this->callGeminiApi($payload);
    }

    public function generateProduct(): void {
        header('Content-Type: application/json; charset=utf-8');
        $lang = $_SESSION['lang'] ?? 'ar';
        
        if (!$this->allow('products')) {
            return;
        }
        
        $prompt = $this->requestText('prompt');
        if ($prompt === '') {
            $this->sendError('ai_prompt_required', 400);
            return;
        }
        if (!$this->isGeminiConfigured()) {
            $this->sendError('ai_not_configured', 503);
            return;
        }

        $categoryModel = new Category();
        $categories = array_slice($categoryModel->getActive(), 0, 100);
        if (!$categories) {
            $this->sendError('category_ai_no_active', 422);
            return;
        }

        $system_instruction = "أنت مساعد ذكي ومسوق محترف لمدير المتجر. سأعطيك وصفاً مختصراً لمنتج.
مهمتك هي استخراج وتوليد البيانات التالية، ويجب أن تكون كلها في كائن JSON واحد:
1. title: اسم جذاب واحترافي للمنتج باللغة العربية.
2. title_en: اسم جذاب واحترافي للمنتج باللغة الإنجليزية.
3. price: سعر تقديري للمنتج بعملة المتجر، كرقم فقط.
4. category_class: اختر القسم الأنسب من بيانات المتجر واستخدم قيمة slug لذلك القسم كما هي.
5. description: وصف تسويقي تفصيلي وجذاب جداً للمنتج باللغة العربية. اذكر مميزاته ولماذا يجب على العميل شراءه.
6. description_en: وصف تسويقي تفصيلي وجذاب جداً للمنتج باللغة الإنجليزية.
*هام جداً في الوصفين*: استخدم علامات HTML البسيطة لتنسيق الوصف (مثل استخدام <p> للفقرات، <ul> و <li> للقوائم النقطية للمميزات، و <strong> للكلمات المهمة).

يجب أن يكون الرد كائن JSON واحدًا فقط.";
        $system_instruction .= $this->catalogContext($categories, $lang);

        $payload = [
            "contents" => [
                [
                    "parts" => [
                        ["text" => "وصف المنتج الذي أدخله المدير هو: " . $prompt]
                    ]
                ]
            ],
            "systemInstruction" => [
                "parts" => [
                    ["text" => $system_instruction]
                ]
            ],
            "generationConfig" => [
                "responseMimeType" => "application/json",
                "responseSchema" => [
                    "type" => "OBJECT",
                    "properties" => [
                        "title" => ["type" => "STRING"],
                        "title_en" => ["type" => "STRING"],
                        "price" => ["type" => "NUMBER"],
                        "category_class" => [
                            "type" => "STRING",
                            "enum" => array_column($categories, 'slug')
                        ],
                        "description" => ["type" => "STRING"],
                        "description_en" => ["type" => "STRING"]
                    ],
                    "required" => ["title", "title_en", "price", "category_class", "description", "description_en"]
                ]
            ]
        ];
        
        $this->callGeminiApi($payload, static fn(array $result): ?array => self::productDraft($result, $categories));
    }

    public function generateMessageReply(): void {
        header('Content-Type: application/json; charset=utf-8');
        $lang = $_SESSION['lang'] ?? 'ar';
        
        if (!$this->allow('messages')) {
            return;
        }
        
        $prompt = $this->requestText('prompt', true);
        if ($prompt === '') {
            $this->sendError('ai_message_required', 400);
            return;
        }
        if (!$this->isGeminiConfigured()) {
            $this->sendError('ai_not_configured', 503);
            return;
        }

        $system_instruction = "أنت مدير خدمة عملاء محترف. سأعطيك رسالة أو استفسارًا من عميل.
مهمتك: صياغة رد احترافي، لبق، ومناسب لحل المشكلة أو الإجابة على الاستفسار. 
يجب أن يكون ردك عبارة عن كود JSON نقي فقط هكذا:
{\"reply\": \"نص الرد الاحترافي هنا\"}";
        $system_instruction .= $this->catalogContext((new Category())->getActive(), $lang);

        if ($lang === 'en') {
            $system_instruction .= "\nCRITICAL: You MUST respond strictly in English.";
        } else {
            $system_instruction .= "\nCRITICAL: You MUST respond strictly in Arabic.";
        }
        
        $payload = [
            "contents" => [
                [
                    "parts" => [
                        ["text" => $prompt]
                    ]
                ]
            ],
            "systemInstruction" => [
                "parts" => [
                    ["text" => $system_instruction]
                ]
            ],
            "generationConfig" => [
                "responseMimeType" => "application/json"
            ]
        ];
        
        $this->callGeminiApi($payload);
    }

    public function handleChatbot(): void {
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->allow()) {
            return;
        }
        $lang = $_SESSION['lang'] ?? 'ar';
        
        $prompt = $this->requestText('prompt');
        if ($prompt === '') {
            $this->sendError('ai_prompt_required', 400);
            return;
        }

        $jsonPath = ROOT_DIR . '/chatbot_data.json';
        if (!file_exists($jsonPath)) {
            $this->sendError('ai_chat_unavailable', 503);
            return;
        }

        $data = json_decode(file_get_contents($jsonPath), true);
        $intents = $data['intents'] ?? [];
        if (!$intents) {
            $this->sendError('ai_chat_unavailable', 503);
            return;
        }
        if (!$this->reserveQuota('chat', AI_DAILY_CHAT_LIMIT)) {
            return;
        }

        $lowerPrompt = mb_strtolower($prompt, 'UTF-8');
        
        $bestMatch = null;
        $productIntent = null;
        $maxMatches = 0;

        foreach ($intents as $intent) {
            if ($intent['tag'] === 'products') {
                $productIntent = $intent;
            }
            $matches = 0;
            foreach ($intent['keywords'] as $keyword) {
                $isEnglishKeyword = preg_match('/^[a-z0-9 -]+$/iD', $keyword) === 1;
                $found = $isEnglishKeyword
                    ? self::containsKeyword($prompt, $keyword)
                    : mb_strpos($lowerPrompt, mb_strtolower($keyword, 'UTF-8')) !== false;
                if ($found) {
                    $matches++;
                }
            }
            if ($matches > $maxMatches) {
                $maxMatches = $matches;
                $bestMatch = $intent['response'];
            }
        }

        if ($productIntent !== null && ($bestMatch === null || $bestMatch === $productIntent['response'])) {
            try {
                $categories = (new Category())->getActive();
            } catch (PDOException $e) {
                error_log('Chatbot categories unavailable: ' . $e->getMessage());
                $categories = [];
            }
            $categoryNames = array_map(static fn(array $category): string => Category::getLocalizedName($category, $lang), $categories);
            foreach ($categories as $category) {
                foreach ([$category['name_ar'], $category['name_en'], $category['slug']] as $name) {
                    if (self::containsKeyword($prompt, $name)) {
                        $bestMatch = $productIntent['response'];
                        break 2;
                    }
                }
            }

            if ($bestMatch === $productIntent['response']) {
                $summary = implode($lang === 'en' ? ', ' : '، ', $categoryNames);
                $bestMatch = $summary === '' ? $productIntent['response'] : strtr(lang('category_chatbot_catalog'), [
                    ':shop' => Setting::getStoreName($lang),
                    ':categories' => $summary,
                ]);
            }
        }

        if ($bestMatch) {
            echo json_encode(['reply' => $bestMatch]);
        } else {
            echo json_encode(['reply' => ($lang === 'en' ? 'Sorry, your message needs more detail, the support team will review it and respond soon.' : 'عذراً، رسالتك تحتاج إلى تفصيل أكثر، سيقوم الدعم الفني بمراجعتها والرد عليك فوراً.')]);
        }
    }

    private static function containsKeyword(string $message, string $keyword): bool {
        return preg_match('/(?<![\p{L}\p{N}])(?:ال)?' . preg_quote($keyword, '/') . '(?![\p{L}\p{N}])/iu', $message) === 1;
    }

    private function catalogContext(array $categories, string $lang): string {
        $categories = array_slice($categories, 0, 100);
        $catalog = array_map(static fn(array $category): array => array_intersect_key($category, array_flip(['slug', 'name_ar', 'name_en'])), $categories);
        return "\nهذه بيانات المتجر للتعريف والتصنيف فقط: " . json_encode([
            'store' => Setting::getStoreName($lang),
            'currency' => Setting::getCurrency($lang),
            'categories' => $catalog,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function requestText(string $key, bool $redact = false): string {
        $value = $_POST[$key] ?? null;
        if ($value === null) {
            $body = file_get_contents('php://input', false, null, 0, 32769);
            if (!is_string($body) || strlen($body) > 32768) {
                return '';
            }
            $data = json_decode($body, true, 8);
            $value = $data[$key] ?? null;
        }
        if (!is_string($value) || strlen($value) > 16000 || !preg_match('//u', $value) || mb_strlen($value) > 4000) {
            return '';
        }

        return trim($redact ? (preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}|(?:\+?[0-9][0-9 ()-]{7,}[0-9])|https?:\/\/[^\s<>]+/iu', '[redacted]', $value) ?? '') : $value);
    }

    private static function draftText(mixed $value, int $limit): ?string {
        if (!is_string($value) || strlen($value) > $limit * 4 || !preg_match('//u', $value)
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) {
            return null;
        }
        $text = trim(strip_tags($value));
        return $text !== '' && mb_strlen($text) <= $limit ? $text : null;
    }

    public static function productDraft(array $result, array $categories): ?array {
        $draft = [];
        foreach (['title' => 255, 'title_en' => 255, 'description' => 6000, 'description_en' => 6000] as $field => $limit) {
            $value = self::draftText($result[$field] ?? null, $limit);
            if ($value === null) {
                return null;
            }
            $draft[$field] = $value;
        }
        $category = $result['category_class'] ?? null;
        $price = $result['price'] ?? null;
        if (!is_string($category) || !in_array($category, array_column($categories, 'slug'), true)
            || (!is_int($price) && !is_float($price)) || !is_finite((float)$price)
            || $price < 0 || $price > Money::CATALOG_MAX / 100) {
            return null;
        }
        return $draft + ['price' => round($price, 2), 'category_class' => $category];
    }

    private function isGeminiConfigured(): bool {
        return preg_match('/^[^\x00-\x20\x7f]+$/D', GEMINI_API_KEY) === 1 && function_exists('curl_init');
    }

    private function allow(?string $module = null): bool {
        if (!Setting::isFeatureEnabled('ai_tools')) {
            $this->sendError('plan_feature_unavailable', 403);
            return false;
        }
        if ($module !== null) {
            if (!Session::get('user_id') || Session::get('user_role') !== 'admin') {
                $this->sendError('ai_unauthorized', 403);
                return false;
            }
            AdminAccess::require($module, true);
        }
        return true;
    }

    private function sendError(string $key, int $status): void {
        http_response_code($status);
        echo json_encode(['error' => lang($key)], JSON_UNESCAPED_UNICODE);
    }

    private function reserveQuota(string $scope, int $limit): bool {
        try {
            $actor = $scope === 'admin' ? (string)Session::get('user_id') : (string)Session::analyticsKey();
            if ($actor === '' || !SecurityBudget::consume('ai-' . $scope, $actor, $scope === 'admin' ? 20 : 30, 3600)
                || !SecurityBudget::consume('ai-source-' . $scope, RequestContext::clientIp(), 100, 3600)) {
                $this->sendError($scope === 'admin' ? 'ai_admin_quota_exceeded' : 'ai_chat_quota_exceeded', 429);
                return false;
            }
            if ((new AiUsage())->consume($scope, $limit)) {
                return true;
            }
        } catch (Throwable $e) {
            error_log('AI quota check failed');
            $this->sendError('ai_quota_unavailable', 503);
            return false;
        }

        $this->sendError($scope === 'admin' ? 'ai_admin_quota_exceeded' : 'ai_chat_quota_exceeded', 429);
        return false;
    }

    private function callGeminiApi(array $payload, ?callable $mapResponse = null): void {
        $payload['generationConfig']['maxOutputTokens'] = 4096;
        if ($mapResponse === null) {
            $payload['generationConfig']['responseSchema'] = [
                'type' => 'OBJECT', 'properties' => ['reply' => ['type' => 'STRING']], 'required' => ['reply'],
            ];
        }
        $request = json_encode($payload);
        if ($request === false) {
            $this->sendError('ai_prompt_required', 400);
            return;
        }

        $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent');
        if ($ch === false) {
            $this->sendError('ai_service_failed', 502);
            return;
        }
        $configured = curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_POSTFIELDS => $request,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . GEMINI_API_KEY],
        ]);
        if (!$configured) {
            curl_close($ch);
            $this->sendError('ai_service_failed', 502);
            return;
        }

        if (!$this->reserveQuota('admin', AI_MONTHLY_ADMIN_LIMIT)) {
            curl_close($ch);
            return;
        }

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($response) || $status !== 200) {
            $this->sendError('ai_service_failed', 502);
            return;
        }

        $data = json_decode($response, true);
        $generated = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
        $result = is_string($generated) ? json_decode(trim(str_replace(['```json', '```'], '', $generated)), true) : null;
        if (!is_array($result)) {
            $this->sendError('ai_service_failed', 502);
            return;
        }

        $reply = $mapResponse === null ? self::draftText($result['reply'] ?? null, 3000) : null;
        $draft = $mapResponse === null ? ($reply === null ? null : ['reply' => $reply]) : $mapResponse($result);
        if ($draft === null) {
            $this->sendError('ai_service_failed', 502);
            return;
        }
        echo json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    }
}
