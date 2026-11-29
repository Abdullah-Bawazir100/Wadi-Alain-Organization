# Wadi Alain Organization — Backend API

نظام خلفي (**RESTful API**) لمؤسسة **وادي العين** مبني باستخدام **Laravel 12** ومصمّم بمعمارية **Modular Monolith (Clean Architecture)** لتحقيق أعلى درجات التنظيم، الأمان، قابلية الاختبار، وسهولة التوسع لإضافة موديولات وإصدارات API جديدة (`v1`, `v2`).

---

## التقنيات والحزم الرئيسية

- **PHP:** `^8.2`
- **Framework:** Laravel `^12.0`
- **Authentication:** Laravel Sanctum `^4.0`
- **Audit Trail / Activity Logs:** `spatie/laravel-activitylog` `^5.0`
- **Roles & Permissions *(جاهزة للمرحلة القادمة)*:** `spatie/laravel-permission` `^8.3`
- **HTTP Response Caching:** `spatie/laravel-responsecache` `^8.4`
- **Testing & Code Style:** PHPUnit `^11.5`, Mockery, Laravel Pint

---

## المعمارية وهيكل المشروع

يعتمد المشروع على فصل كل ميزة في **Module مستقل** مقسّم إلى 4 طبقات واضحة، مع طبقة مشتركة **`app/Shared`** تمنع الترابط المباشر بين الموديولات:

```text
app/
├── Models/                                  # Eloquent Models (Department, User)
├── Shared/
│   ├── ActivityLog/                         # طبقة الربط السريع لمراقبة أي Module جديد
│   │   ├── Contracts/ActivityLoggerInterface.php
│   │   ├── DTOs/RecordActivityDTO.php
│   │   ├── Enums/ActivityEvent.php
│   │   └── Traits/HasActivityLog.php
│   ├── Cache/                               # ApiCacheProfile + ResponseCacheInvalidatorInterface
│   ├── Exceptions/DomainException.php       # الاستثناء الأساسي لكل استثناءات الدومين
│   └── Traits/ApiResponseTrait.php          # توحيد استجابات JSON (success, paginated, error)
└── Modules/
    ├── Auth/                                # المصادقة، إقفال الدخول، تغيير كلمة المرور الإجباري
    ├── Departments/                         # إدارة الأقسام والإحصائيات
    ├── Users/                               # إدارة المستخدمين وربطهم بالأقسام
    ├── ActivityLogs/                        # استعراض ومراقبة سجلات النشاط والإحصائيات الأسبوعية
    ├── Archive/                             # (مخطط له لاحقاً)
    └── Identity/                            # (مخطط له لاحقاً)
```

كل Module يتبع نفس الطبقات الأربع:
- **`Domain/`:** واجهات الـ Repositories (`Interfaces`)، خدمات الدومين، واستثناءات الأعمال (`Exceptions`).
- **`Application/`:** حالات الاستخدام (`Actions`)، كائنات نقل البيانات (`DTOs`)، وخدمات التطبيق (`Services`).
- **`Infrastructure/`:** التنفيذ الفعلي للـ Repositories، الخدمات المرتبطة بالبنية التحتية، و `ServiceProvider` الخاص بالموديول.
- **`Presentation/API/`:** `Controllers`، `Requests` (التحقق برسائل عربية)، `Resources`، `Middleware`، وملف مسارات الموديول `Routes/v1.php`.

> **تنظيم المسارات للإصدارات (`Versioning`):**
> لكل موديول ملف `Presentation/API/Routes/v1.php` يتم تجميعها بوضوح في `routes/api/v1.php` تحت البادئة `/api/v1`. وعند الحاجة لإصدار `v2` مستقبلاً، يكفي إنشاء `v2.php` فقط في الموديول المتغيّر وتضمينه في `routes/api/v2.php`.

---

## الموديولات والميزات المُنجَزة حالياً

### 1. موديول المصادقة (`Auth`)
- تسجيل الدخول باستخدام **اسم المستخدم (`user_name`) أو رقم الهاتف (`phone`) أو البريد الإلكتروني (`email`)**.
- **تغيير كلمة المرور الإجباري عند أول دخول:**
  - عند تسجيل دخول مستخدم جديد (`must_change_password = true`) يُمنح **توكن مقيّد** بصلاحية `auth:change-password` فقط.
  - الـ Middleware المخصّص `password.changed` (`EnsurePasswordChanged`) يمنع الدخول لأي مسار محمي بالنظام (`403 Forbidden` مع كود `PASSWORD_CHANGE_REQUIRED`) حتى يغيّر كلمة المرور.
  - عند تغيير كلمة المرور بنجاح: تُلغى التوكنات القديمة ويُصدر توكن جديد بصلاحية كاملة (`*`)، مع منع إعادة استخدام نفس كلمة المرور.
- **إقفال تسجيل الدخول المؤقت (Login Lockout):**
  - بعد **5 محاولات خاطئة** (قابلة للتعديل من `.env`) يُقفل تسجيل الدخول للمعرّف والـ IP لمدة **15 دقيقة** (`429 Too Many Requests` + Header `Retry-After`) مع تسجيل حدث `login_locked` في سجل النشاط.
  - تصفير العدّاد تلقائياً عند تسجيل الدخول بنجاح.
- **تسجيل الخروج (`Logout`):**
  - خروج من الجهاز الحالي فقط (الافتراضي) أو من جميع الأجهزة (`all_devices: true`).

### 2. موديول الأقسام (`Departments`)
- إنشاء وتحديث وعرض الأقسام مع التحقق من عدم تكرار الاسم (مع استثناء السجل الحالي عند التحديث).
- دعم تمرير `is_active` اختيارياً عند الإنشاء والتحديث.
- إيقاف القسم (`deactivate` / `DELETE`) وإعادة تفعيله (`activate`) مع منع تكرار العملية (`409 Conflict`).
- عرض الأقسام النشطة، غير النشطة (`/inactive`)، أو الكل (`?status=all`) مع البحث (`search`) والترقيم (`per_page`).
- إحصائيات الأقسام في استعلام SQL واحد (`/departments/stats`).
- علاقة `1-M` مع المستخدمين (`nullOnDelete` لحماية المستخدمين عند حذف قسم).

### 3. موديول المستخدمين (`Users`)
- إنشاء مستخدم جديد وربطه بقسم نشط (اختيارياً).
- **اشتقاق `user_name` تلقائياً من `phone`** عند الإنشاء.
- **توليد كلمة مرور مؤقتة آمنة** (`DefaultPasswordGenerator`) وإرجاعها لمرة واحدة مع تفعيل `must_change_password = true`.
- جلب جميع المستخدمين مع Eager Loading للقسم، الترقيم، البحث (بالاسم، الهاتف، `user_name`، البريد)، والفلترة بالحالة والقسم (`status`, `department_id`).

### 4. موديول سجل النشاط (`ActivityLogs`)
- **ربط مرن لأي Module جديد:**
  - إضافة `use HasActivityLog;` في أي Model لتسجيل عمليات `created` / `updated` / `deleted` تلقائياً مع استثناء الحقول الحساسة (`password`, `remember_token`).
  - حقن `ActivityLoggerInterface` في أي `Action` لتسجيل أحداث مخصصة (`activated`, `deactivated`, `logged_in`, `logged_out`, `password_changed`, `login_locked`, ...).
- عرض جميع السجلات مع فلترة شاملة (`module`, `event`, `subject_id`, `causer_id`, `from_date`, `to_date`, `search`, `per_page`) وإرجاع الوقت النسبي بالعربية (`time_ago` مثل: `منذ ثانية`، `منذ ساعة`، `منذ يومين`).
- عرض السجل التاريخي الكامل لأي عنصر محدد (`subject/{module}/{subjectId}`).
- الإحصائيات العامة والإحصائيات الأسبوعية **(السبت → الجمعة)** بتفصيل يومي لعمليات الإنشاء والتعديل والحذف والتفعيل والإيقاف وأي عمليات مخصصة أخرى، مع إمكانية التنقل بين الأسابيع (`week_offset` أو `date`) ومراجعة سجلات أي أسبوع.

### 5. طبقة التخزين المؤقت (`Response Cache`)
- تفعيل `spatie/laravel-responsecache` v8 عبر **`ApiCacheProfile`** مخصّص يدعم طلبات `AJAX / Axios` ويعزل الكاش لكل مستخدم مسجّل.
- تخزين في مخزن كاش معزول (`responsecache` داخل `storage/framework/cache/responsecache`) حتى لا يتأثر `RateLimiter` عند مسح كاش الاستجابات.
- **مسح تلقائي للكاش (Auto Invalidation)** عبر Model Events عند أي تغيير في `Department` أو `User` أو تسجيل `Activity` جديد.

---

## خريطة مسارات الـ API (`Base URL: /api/v1`)

جميع المسارات المحمية تتطلب Header: `Authorization: Bearer <token>` و `Accept: application/json`.

### Auth (`4` مسارات)
| Method | Endpoint | Middleware | الوصف |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/login` | `throttle:30,1` | تسجيل الدخول (باسم المستخدم / الهاتف / البريد) |
| `POST` | `/api/v1/auth/change-password` | `auth:sanctum` | تغيير كلمة المرور وإصدار توكن كامل الصلاحية |
| `POST` | `/api/v1/auth/logout` | `auth:sanctum` | تسجيل الخروج (الجهاز الحالي أو `all_devices: true`) |
| `GET` | `/api/v1/auth/me` | `auth:sanctum`, `password.changed` | جلب بيانات المستخدم المسجّل حالياً |

### Departments (`10` مسارات)
| Method | Endpoint | Middleware & Cache | الوصف |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/departments` | `sanctum`, `password.changed`, Cache `300s` | جلب الأقسام (فلاتر: `status`, `search`, `per_page`) |
| `GET` | `/api/v1/departments/inactive` | `sanctum`, `password.changed`, Cache `300s` | جلب الأقسام غير النشطة فقط |
| `GET` | `/api/v1/departments/stats` | `sanctum`, `password.changed`, Cache `300s` | إحصائيات الأقسام (الكل، النشط، غير النشط) |
| `GET` | `/api/v1/departments/stats/users` | `sanctum`, `password.changed`, Cache `300s` | إحصائيات كل قسم (الاسم، عدد المستخدمين، الحالة) |
| `GET` | `/api/v1/departments/{department}` | `sanctum`, `password.changed`, Cache `300s` | عرض بيانات قسم محدد |
| `POST` | `/api/v1/departments` | `sanctum`, `password.changed` | إنشاء قسم جديد |
| `PUT/PATCH` | `/api/v1/departments/{department}` | `sanctum`, `password.changed` | تحديث بيانات قسم |
| `DELETE` | `/api/v1/departments/{department}` | `sanctum`, `password.changed` | إيقاف القسم |
| `PATCH` | `/api/v1/departments/{department}/deactivate` | `sanctum`, `password.changed` | إيقاف القسم بشكل صريح |
| `PATCH` | `/api/v1/departments/{department}/activate` | `sanctum`, `password.changed` | إعادة تفعيل القسم |

### Users (`16` مساراً)
| Method | Endpoint | Middleware & Cache | الوصف |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/users` | `sanctum`, `password.changed`, Cache `120s` | جلب جميع المستخدمين (`status`, `department_id`, `search`, `per_page`) |
| `GET` | `/api/v1/users/active` | `sanctum`, `password.changed`, Cache `120s` | جلب المستخدمين النشطين فقط (`department_id`, `search`, `per_page`) |
| `GET` | `/api/v1/users/inactive` | `sanctum`, `password.changed`, Cache `120s` | جلب المستخدمين الموقفين فقط (`department_id`, `search`, `per_page`) |
| `GET` | `/api/v1/users/stats` | `sanctum`, `password.changed`, Cache `120s` | إحصائيات المستخدمين (الكل، النشطين، الموقفين) |
| `GET` | `/api/v1/users/attachments` | `sanctum`, `password.changed`, Cache `120s` | عرض مرفقات جميع المستخدمين (`user_id`, `search`, `per_page`) |
| `GET` | `/api/v1/users/{user}` | `sanctum`, `password.changed`, Cache `120s` | عرض بيانات مستخدم محدد مع قسمه |
| `POST` | `/api/v1/users` | `sanctum`, `password.changed` | إنشاء مستخدم (`user_name` من `phone` + كلمة مرور مؤقتة) |
| `PUT/PATCH` | `/api/v1/users/{user}` | `sanctum`, `password.changed` | تحديث بيانات مستخدم (مع تحديث `user_name` تلقائياً عند تغيير `phone`) |
| `PATCH` | `/api/v1/users/{user}/deactivate` | `sanctum`, `password.changed` | إيقاف مستخدم وإلغاء جميع توكناته |
| `PATCH` | `/api/v1/users/{user}/activate` | `sanctum`, `password.changed` | إعادة تفعيل مستخدم |
| `GET` | `/api/v1/users/{user}/attachments` | `sanctum`, `password.changed`, Cache `120s` | عرض مرفقات المستخدم مع بحث اختياري (`search`, `per_page`) |
| `POST` | `/api/v1/users/{user}/attachments` | `sanctum`, `password.changed` | رفع مرفق جديد (ملف أو صورة) للمستخدم |
| `GET` | `/api/v1/users/{user}/attachments/{attachment}` | `sanctum`, `password.changed`, Cache `120s` | عرض تفاصيل مرفق واحد |
| `GET` | `/api/v1/users/{user}/attachments/{attachment}/file` | `signed:download` | رابط موقّع دائم يعمل مباشرة في المتصفح للعرض (`inline`) أو التحميل (`&download=1`) |
| `PUT/PATCH` | `/api/v1/users/{user}/attachments/{attachment}` | `sanctum`, `password.changed` | تحديث اسم المرفق و/أو استبدال الملف |
| `DELETE` | `/api/v1/users/{user}/attachments/{attachment}` | `sanctum`, `password.changed` | حذف المرفق والملف من وحدة التخزين |

### Activity Logs (`6` مسارات)
| Method | Endpoint | Middleware & Cache | الوصف |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/activity-logs` | `sanctum`, `password.changed`, Cache `30s` | عرض السجلات مع فلترة زمنية (`period=all\|week\|month`) ونوع العملية (`event` حدث واحد بالعربية أو الإنجليزية أو `all`) والبحث باسم المستخدم أو العملية + إرجاع قائمة الأحداث في `meta.events` |
| `GET` | `/api/v1/activity-logs/{activityLog}` | `sanctum`, `password.changed`, Cache `600s` | عرض تفاصيل سجل نشاط واحد |
| `GET` | `/api/v1/activity-logs/subject/{module}/{subjectId}` | `sanctum`, `password.changed`, Cache `30s` | السجل التاريخي الكامل لعنصر محدد |
| `GET` | `/api/v1/activity-logs/stats` | `sanctum`, `password.changed`, Cache `120s` | إحصائيات عامة أو لموديول محدد (`?module=...`) |
| `GET` | `/api/v1/activity-logs/stats/weekly` | `sanctum`, `password.changed`, Cache `120s` | إحصائيات الأسبوع (السبت→الجمعة) مع `week_offset` أو `date` |
| `GET` | `/api/v1/activity-logs/weeks/{week}` | `sanctum`, `password.changed`, Cache `120s` | جلب سجلات أسبوع محدد (تاريخ `YYYY-MM-DD` أو `YYYY-Www`) |

---

## هيكل الاستجابات الموحد (JSON UTF-8)

جميع الاستجابات مُرمّزة بـ `JSON_UNESCAPED_UNICODE` لتظهر العربية واضحة مباشرةً:

**استجابة نجاح:**
```json
{
  "success": true,
  "message": "تمت العملية بنجاح.",
  "data": {}
}
```

**استجابة مع ترقيم (`Pagination`):**
```json
{
  "success": true,
  "message": "تم جلب البيانات بنجاح.",
  "data": [],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 42,
    "last_page": 3
  }
}
```

**استجابة خطأ (`401` / `403` / `404` / `409` / `422` / `429`):**
```json
{
  "success": false,
  "message": "رسالة الخطأ بالعربية.",
  "errors": null
}
```

---

## التثبيت والتشغيل المحلي

```bash
# 1. تثبيت الاعتماديات
composer install

# 2. تهيئة ملف البيئة وتوليد مفتاح التطبيق
cp .env.example .env
php artisan key:generate

# 3. تشغيل الهجرات وزرع حساب المدير الافتراضي
php artisan migrate --seed

# 4. تشغيل السيرفر المحلي
php artisan serve
```

### بيانات حساب المدير الافتراضي (`AdminUserSeeder`)
| الحقل | القيمة |
| :--- | :--- |
| `user_name` | `admin` *(أو الهاتف `770000000` أو البريد `admin@wadialain.org`)* |
| `password` | `Admin@12345` |

> **تنبيه أمني:** يُنصح بتغيير كلمة مرور المدير الافتراضية فور النشر على بيئة الإنتاج.

---

## متغيرات البيئة الاختيارية (`.env`)

```env
# إعدادات إقفال تسجيل الدخول
AUTH_LOGIN_MAX_ATTEMPTS=5
AUTH_LOGIN_LOCKOUT_MINUTES=15

# إعدادات كاش الاستجابات
RESPONSE_CACHE_ENABLED=true
RESPONSE_CACHE_DRIVER=file

# وحدة تخزين المرفقات (local حالياً، ويمكن تبديلها إلى s3 مستقبلاً بدون تعديل الكود)
ATTACHMENTS_DISK=local
```

---

## الاختبارات وفحص جودة الكود

يحتوي المشروع حالياً على **83 اختباراً آلياً (537 assertion)** مقسّمة بين **Unit Tests** (سريعة ومعزولة باستخدام Mockery) و **Feature Tests** (تعمل على `SQLite :memory:` دون المساس بقاعدة البيانات الحقيقية):

```bash
# تشغيل جميع الاختبارات
php artisan test

# تشغيل Unit Tests فقط
php artisan test --testsuite=Unit

# تشغيل Feature Tests فقط
php artisan test --testsuite=Feature

# تشغيل ملف اختبار محدد
php artisan test tests/Feature/Auth/AuthApiTest.php

# فحص وتنسيق الكود باستخدام Laravel Pint
php vendor/bin/pint --test
```

---

## الميزات القادمة (Roadmap)

- [ ] استكمال باقي عمليات موديول **Users** (عرض مستخدم، تحديث، تفعيل/إيقاف، إحصائيات).
- [ ] بناء نظام **الأدوار والصلاحيات** باستخدام `spatie/laravel-permission` و Policies.
- [ ] إضافة جدول وموديول **وثائق المستخدمين (`user_documents`)** بالتخزين الخاص الآمن.
- [ ] بناء موديول **إعدادات النظام (`Settings`)** للتحكم الديناميكي من الواجهة الأمامية.
- [ ] بناء موديول **الأرشيف (`Archive`)**.



## Docker Development Environment

This project uses Docker Compose to provide a consistent development environment for all developers.

### Prerequisites

Make sure the following tools are installed:

- Docker Engine
- Docker Compose (v2 or later)

### 1. Build and Start Containers

Build the Docker images and start all services:

```bash
docker compose -f docker-compose.dev.yml up -d --build
```

### 2. Check Running Containers

```bash
docker compose -f docker-compose.dev.yml ps
```

### 3. View Application Logs

View logs from all services:

```bash
docker compose -f docker-compose.dev.yml logs -f
```

View logs for the Laravel application:

```bash
docker compose -f docker-compose.dev.yml logs -f app
```

### 4. Access Laravel Container

Open a shell inside the application container:

```bash
docker compose -f docker-compose.dev.yml exec app sh
```

### 5. Run Laravel Artisan Commands

Run Laravel Artisan commands inside the application container:

```bash
docker compose -f docker-compose.dev.yml exec app php artisan migrate
```

```bash
docker compose -f docker-compose.dev.yml exec app php artisan db:seed
```

Clear Laravel caches:

```bash
docker compose -f docker-compose.dev.yml exec app php artisan optimize:clear
```

### 6. Access Development Services

| Service | URL |
|---|---|
| Laravel Application | http://localhost:8080 |
| phpMyAdmin | http://localhost:8081 |

### 7. Stop Containers

Stop and remove containers and the Compose network:

```bash
docker compose -f docker-compose.dev.yml down
```

### 8. Rebuild Containers

Rebuild images after Dockerfile or dependency changes:

```bash
docker compose -f docker-compose.dev.yml up -d --build
```
### 9. Create Shared Docker Network

To enable communication between the Frontend and Backend containers running in separate repositories, create a shared Docker network named `wadialain`:

```bash
docker network create wadialain

**Note:** The `down` command does not remove named volumes by default, so database data is preserved.
