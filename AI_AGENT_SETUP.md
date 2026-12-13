# دليل إعداد وتشغيل AI Agent داخل Laravel Backend

تم دمج مساعد ذكاء اصطناعي عام (**Basic Read-Only AI Agent**) داخل المشروع باستخدام الحزمة الرسمية **`laravel/ai` (`^1.6`)** وباتباع بنية الـ Modular Monolith المعتمدة في النظام (`app/Modules/AI`).

---

## 1. المتطلبات والإعدادات الأساسية

- **PHP:** `^8.3` (يعمل حاليًا على `8.4.28`)
- **Laravel Framework:** `^12.0` (`12.63.0`)
- **الحزمة الرسمية:** `laravel/ai` (`v1.6.0`)
- **المزود الافتراضي:** `gemini`
- **النموذج الافتراضي:** `gemini-3.8-flash` (قابل للتغيير من الإعدادات؛ يدعم Function Calling والـ Streaming)

### متغيرات البيئة (`.env`)

أضف المتغيرات التالية في ملف `.env` (بدون وضع أي مفاتيح حقيقية في Git):

```env
AI_PROVIDER=gemini
AI_MODEL=gemini-3.8-flash
GEMINI_API_KEY=your-gemini-api-key-here

OPENAI_API_KEY=
ANTHROPIC_API_KEY=

AI_MAX_TOKENS=4096
AI_TEMPERATURE=0.3
AI_TIMEOUT=60
AI_MAX_STEPS=8
AI_MAX_CONTEXT_MESSAGES=40
AI_MAX_MESSAGE_LENGTH=4000
AI_RATE_LIMIT_PER_MINUTE=20
```

> للحصول على مفتاح Gemini API: https://aistudio.google.com/app/apikey

### ملاحظة حول النماذج وتغيير المزود

- تم التحقق من صلاحية الوصول للنموذج `gemini-3.8-flash` (يدعم Function Calling وStreaming عبر Gemini Interactions API).
- نموذج `gemini-4-neon` قد يُرجع `HTTP 429 (limit: 0 input tokens per minute)` على خطة Free Tier، ويمكن التبديل إليه أو إلى `gemini-4-hydrogen` / `openai` / `anthropic` مباشرة عبر `.env` (`AI_PROVIDER` و `AI_MODEL`) دون أي تعديل في الكود.

---

## 2. التثبيت وتشغيل قاعدة البيانات

عند سحب التغييرات على بيئة جديدة:

```bash
composer install
php artisan migrate
```

الجداول الخاصة بالمحادثات:
- `agent_conversations`: حفظ المحادثات (`id` UUIDv7، `participant_type`، `participant_id`، `title`، `provider`، `model`، `timestamps`)
- `agent_conversation_messages`: حفظ الرسائل (`id`، `conversation_id`، `role`، `content`، `steps`، `usage`، `meta`، `status`، `timestamps`)

---

## 3. المعمارية والملفات

```text
app/Modules/AI/
├── Application/
│   ├── Agents/GeneralAssistant.php
│   ├── DTOs/
│   │   ├── ChatRequestDTO.php
│   │   ├── ChatResponseDTO.php
│   │   └── CreateConversationDTO.php
│   ├── Prompts/
│   │   ├── general-assistant.php
│   │   └── GeneralAssistantPrompt.php
│   ├── Services/
│   │   ├── AgentService.php
│   │   ├── ContextService.php
│   │   ├── ConversationService.php
│   │   └── ProviderManager.php
│   └── Tools/
│       ├── AbstractReadOnlyTool.php
│       ├── GetCurrentUserTool.php
│       ├── SearchRecordsTool.php
│       ├── GetRecordDetailsTool.php
│       ├── GetStatisticsTool.php
│       ├── SearchDocumentsTool.php
│       └── SummarizeDataTool.php
├── Domain/
│   ├── Contracts/ConversationRepositoryInterface.php
│   └── Exceptions/
├── Infrastructure/
│   ├── Providers/AiModuleServiceProvider.php
│   └── Repositories/ConversationRepositoryImplementation.php
└── Presentation/API/
    ├── Controllers/
    ├── Requests/
    ├── Resources/
    └── Routes/v1.php
```

---

## 4. الأدوات المتاحة (Read-Only Tools)

جميع الأدوات للقراءة فقط ولا تنفذ أي أوامر SQL مباشرة أو عمليات تعديل/حذف، وتتحقق من صلاحيات `spatie/laravel-permission` وحراس الأقسام (`ArchiveFolderAccessGuard` و `UserDepartmentAccessGuard`):

| الأداة | الوصف | الصلاحية المطلوبة |
|---|---|---|
| `get_current_user` | بيانات المستخدم الحالي وأقسامه وأدواره وصلاحياته | متاحة لأي مستخدم مصادق ومفعل |
| `search_records` | البحث في `users`, `departments`, `roles`, `activity_logs`, `user_attachments`, `archive_folders`, `archive_files` | حسب الوحدة المطلوبة |
| `get_record_details` | عرض تفاصيل سجل محدد أو إعدادات الأمان | حسب الوحدة المطلوبة |
| `get_statistics` | إحصائيات النظام الشاملة أو الخاصة بوحدة محددة | صلاحيات الـ stats لكل وحدة |
| `search_documents` | البحث في ملفات الأرشيف ومرفقات المستخدمين وقراءة مقتطفات الملفات النصية بأمان | `archive.view` / `user-attachments.view` |
| `summarize_data` | تجميع ملخصات منظمة من قاعدة البيانات حسب الصلاحيات | حسب الموضوع والصلاحيات |

---

## 5. واجهات برمجة التطبيقات (API Endpoints)

جميع المسارات محمية بـ `auth:sanctum` و `user.active` و `password.changed`:

### 5.1 إرسال رسالة محادثة (JSON)
`POST /api/v1/agent/chat` (Rate Limit: `throttle:ai-chat`)

**الطلب:**
```json
{
  "conversation_id": null,
  "message": "اعرض لي ملخصًا عن بيانات النظام",
  "provider": "gemini",
  "model": "gemini-3.8-flash"
}
```

**الاستجابة:**
```json
{
  "success": true,
  "message": "تم استلام رد المساعد بنجاح.",
  "data": {
    "conversation_id": "019...",
    "message": {
      "id": "019...",
      "role": "assistant",
      "content": "...",
      "provider": "gemini",
      "model": "gemini-3.8-flash",
      "tool_calls": [],
      "usage": {
        "input_tokens": 120,
        "output_tokens": 45,
        "total_tokens": 165
      }
    }
  }
}
```

### 5.2 إرسال رسالة بالبث المباشر (SSE Streaming)
`POST /api/v1/agent/chat/stream`

الأحداث المرسلة (`text/event-stream`):
- `event: meta` -> `{"conversation_id":"...","provider":"gemini","model":"gemini-3.8-flash"}`
- `event: delta` -> `{"delta":"..."}`
- `event: tool_call` -> `{"tool_id":"...","tool_name":"...","arguments":{...}}`
- `event: tool_result` -> `{"tool_id":"...","tool_name":"...","successful":true}`
- `event: done` -> `{"conversation_id":"...","message_id":"...","content":"...","usage":{...}}`
- `event: error` -> `{"code":"...","message":"..."}`

> يدعم الـ Endpoint إيقاف الطلب من الواجهة الأمامية باستخدام `AbortController` عبر `fetch`، وعند انقطاع الاتصال يتوقف البث بأمان ولا يتم حفظ رسالة ناقصة على أنها مكتملة.

### 5.3 إدارة المحادثات والإعدادات
- `GET /api/v1/agent/conversations?per_page=15` — جلب محادثات المستخدم الحالي فقط
- `POST /api/v1/agent/conversations` — إنشاء محادثة جديدة (`title`, `provider`, `model`)
- `GET /api/v1/agent/conversations/{conversation}?limit=100` — جلب تفاصيل ورسائل المحادثة للمالك فقط
- `DELETE /api/v1/agent/conversations/{conversation}` — حذف محادثة ورسائلها للمالك فقط
- `GET /api/v1/agent/settings` — جلب الإعدادات العامة المتاحة للمساعد بدون أي مفاتيح سرية

---

## 6. الاختبارات والتحقق

لتشغيل اختبارات وحدة الذكاء الاصطناعي فقط (تستخدم Mock/Fake دون استهلاك رصيد API):

```bash
php artisan test tests/Feature/AI tests/Unit/AI
```

لتشغيل كامل اختبارات النظام:

```bash
php artisan test
```

### ملاحظة بيئة Windows / Laragon (SSL CA)
في حال ظهر خطأ `cURL error 60: unable to get local issuer certificate` عند الاتصال بـ Google API من بيئة محلية على Windows، تأكد من ضبط `curl.cainfo` و `openssl.cafile` في ملف `php.ini` ليشير إلى ملف `cacert.pem` محدث.
