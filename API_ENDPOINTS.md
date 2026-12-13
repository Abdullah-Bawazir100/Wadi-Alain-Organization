# AI Agent — API Endpoints (v1)

> **Module:** `AI Agent` (`7` Endpoints)  
> **Base URL Variable:** `{{base_url}}` (e.g. `http://127.0.0.1:8000`)

---

## Variables

| Variable | Example Value | Description |
|---|---|---|
| `base_url` | `http://127.0.0.1:8000` | Application base URL (without trailing slash) |
| `token` | `1\|xxxxxxxx...` | Sanctum Bearer Token from `POST /api/v1/auth/login` |
| `conversation_id` | `019...` | AI conversation UUIDv7 |

## Default Headers

| Header | Value | Notes |
|---|---|---|
| `Accept` | `application/json` | Use `text/event-stream` on `/api/v1/agent/chat/stream` |
| `Authorization` | `Bearer {{token}}` | Required on all AI Agent endpoints |
| `Content-Type` | `application/json` | Required on `POST` requests |

---

## 1. Chat With AI Agent (JSON)
`POST {{base_url}}/api/v1/agent/chat`

- **Auth:** `Bearer {{token}}` (`auth:sanctum`, `user.active`, `password.changed`, `throttle:ai-chat`)
- **Body (`application/json`):**

| Field | Type | Required | Rules / Notes |
|---|---|---|---|
| `message` | string | Yes | `min:1`, `max:4000` (configurable via `AI_MAX_MESSAGE_LENGTH`) |
| `conversation_id` | string | No | Nullable UUIDv7 (`max:36`); omit or set `null` to start a new conversation |
| `provider` | string | No | `gemini`, `openai`, `anthropic` |
| `model` | string | No | Optional model override (e.g. `gemini-3.8-flash`) |

```bash
curl --request POST "{{base_url}}/api/v1/agent/chat" \
  --header "Accept: application/json" \
  --header "Authorization: Bearer {{token}}" \
  --header "Content-Type: application/json" \
  --data '{
    "conversation_id": null,
    "message": "اعرض لي ملخصًا عن بيانات النظام",
    "provider": "gemini",
    "model": "gemini-3.8-flash"
  }'
```

**Sample Response (`200 OK`):**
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

---

## 2. Chat With AI Agent (SSE Streaming)
`POST {{base_url}}/api/v1/agent/chat/stream`

- **Auth:** `Bearer {{token}}` (`auth:sanctum`, `user.active`, `password.changed`, `throttle:ai-chat`)
- **Response Content-Type:** `text/event-stream; charset=UTF-8`
- **SSE Events:** `meta`, `delta`, `tool_call`, `tool_result`, `done`, `error`
- **Body (`application/json`):**

| Field | Type | Required | Rules / Notes |
|---|---|---|---|
| `message` | string | Yes | `min:1`, `max:4000` |
| `conversation_id` | string | No | Nullable UUIDv7 (`max:36`) |
| `provider` | string | No | `gemini`, `openai`, `anthropic` |
| `model` | string | No | Optional model override |

```bash
curl --no-buffer --request POST "{{base_url}}/api/v1/agent/chat/stream" \
  --header "Accept: text/event-stream" \
  --header "Authorization: Bearer {{token}}" \
  --header "Content-Type: application/json" \
  --data '{
    "conversation_id": "{{conversation_id}}",
    "message": "ما هي إحصائيات الأقسام والمستخدمين؟"
  }'
```

---

## 3. List AI Conversations
`GET {{base_url}}/api/v1/agent/conversations`

- **Auth:** `Bearer {{token}}` (`auth:sanctum`, `user.active`, `password.changed`)
- **Query Parameters:**

| Param | Type | Required | Rules / Notes |
|---|---|---|---|
| `per_page` | integer | No | `1..50` (default `15`) |

```bash
curl --request GET "{{base_url}}/api/v1/agent/conversations?per_page=15" \
  --header "Accept: application/json" \
  --header "Authorization: Bearer {{token}}"
```

---

## 4. Create AI Conversation
`POST {{base_url}}/api/v1/agent/conversations`

- **Auth:** `Bearer {{token}}` (`auth:sanctum`, `user.active`, `password.changed`)
- **Body (`application/json`):**

| Field | Type | Required | Rules / Notes |
|---|---|---|---|
| `title` | string | No | Nullable (`max:120`) |
| `provider` | string | No | `gemini`, `openai`, `anthropic` |
| `model` | string | No | Nullable (`max:120`) |

```bash
curl --request POST "{{base_url}}/api/v1/agent/conversations" \
  --header "Accept: application/json" \
  --header "Authorization: Bearer {{token}}" \
  --header "Content-Type: application/json" \
  --data '{
    "title": "تحليل إحصائيات النظام",
    "provider": "gemini",
    "model": "gemini-3.8-flash"
  }'
```

---

## 5. Show AI Conversation & Messages
`GET {{base_url}}/api/v1/agent/conversations/{{conversation_id}}`

- **Auth:** `Bearer {{token}}` (`auth:sanctum`, `user.active`, `password.changed`)
- **Path Variable:** `conversation_id` (UUIDv7 string)
- **Query Parameters:**

| Param | Type | Required | Rules / Notes |
|---|---|---|---|
| `limit` | integer | No | `1..200` (default `100`) |

```bash
curl --request GET "{{base_url}}/api/v1/agent/conversations/{{conversation_id}}?limit=100" \
  --header "Accept: application/json" \
  --header "Authorization: Bearer {{token}}"
```

---

## 6. Delete AI Conversation
`DELETE {{base_url}}/api/v1/agent/conversations/{{conversation_id}}`

- **Auth:** `Bearer {{token}}` (`auth:sanctum`, `user.active`, `password.changed`)
- **Path Variable:** `conversation_id` (UUIDv7 string)

```bash
curl --request DELETE "{{base_url}}/api/v1/agent/conversations/{{conversation_id}}" \
  --header "Accept: application/json" \
  --header "Authorization: Bearer {{token}}"
```

---

## 7. Get AI Agent Settings
`GET {{base_url}}/api/v1/agent/settings`

- **Auth:** `Bearer {{token}}` (`auth:sanctum`, `user.active`, `password.changed`)

```bash
curl --request GET "{{base_url}}/api/v1/agent/settings" \
  --header "Accept: application/json" \
  --header "Authorization: Bearer {{token}}"
```
