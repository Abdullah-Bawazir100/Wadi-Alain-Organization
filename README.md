# منظومة مؤسسة وادي العين لإدارة الأرشيف والتنمية المجتمعية — الواجهة الخلفية (Backend API)

<div align="center">

![Laravel 12](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B%20%2F%208.4%20Docker-777BB4?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?style=for-the-badge&logo=mysql&logoColor=white)
![Redis](https://img.shields.io/badge/Redis-7--alpine-DC382D?style=for-the-badge&logo=redis&logoColor=white)
![AWS S3](https://img.shields.io/badge/AWS%20S3-Private%20Archive-232F3E?style=for-the-badge&logo=amazonaws&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Compose%20v2-2496ED?style=for-the-badge&logo=docker&logoColor=white)

**واجهة برمجية مؤسسية (RESTful API)** مبنية بـ **Laravel 12** وفق معمارية **Modular Clean Architecture** لصالح **مؤسسة وادي العين للتنمية الاجتماعية** (حضرموت — وادي العين، الجمهورية اليمنية).

</div>

---

## جدول المحتويات

- [نظرة عامة على المشروع](#نظرة-عامة-على-المشروع)
- [الوحدات والقدرات المتوفرة](#الوحدات-والقدرات-المتوفرة)
- [التقنيات الأساسية ودورها](#التقنيات-الأساسية-ودورها)
- [المعمارية وتنظيم المشروع](#المعمارية-وتنظيم-المشروع)
- [فصل المسؤوليات ومسار تدفق البيانات](#فصل-المسؤوليات-ومسار-تدفق-البيانات)
- [منظومة الأمان والتحصين](#منظومة-الأمان-والتحصين)
- [خدمات البريد الإلكتروني المعزولة](#خدمات-البريد-الإلكتروني-المعزولة)
- [مرجع نقاط النهاية (API & Web Routes)](#مرجع-نقاط-النهاية-api--web-routes)
- [بيئة التطوير عبر Docker (Docker Development Environment)](#بيئة-التطوير-عبر-docker-docker-development-environment)
- [الإعداد المحلي بدون Docker](#الإعداد-المحلي-بدون-docker)
- [متغيرات البيئة والخدمات الخارجية](#متغيرات-البيئة-والخدمات-الخارجية)
- [الاختبارات وجودة الشيفرة](#الاختبارات-وجودة-الشيفرة)
- [بنية المجلدات](#بنية-المجلدات)
- [ملاحظات الإنتاج والقيود الحالية](#ملاحظات-الإنتاج-والقيود-الحالية)

---

## نظرة عامة على المشروع

يمثّل هذا المستودع **الخادم الخلفي (Backend API)** لمنظومة **مؤسسة وادي العين للتنمية الاجتماعية**، ويخدم تطبيق الواجهة الأمامية المبني بـ **React** بالإضافة إلى بوابة ويب عامة لمشاركة الملفات والمجلدات عبر روابط مشفّرة ومؤقتة.

يعالج النظام دورة العمل المؤسسية الكاملة:

1. **إدارة الهيكل التنظيمي والصلاحيات:** بناء الأقسام الإدارية، ربطها تلقائياً بمجلداتها في الأرشيف، وضبط الوصول عبر **39 صلاحية نظامية** بنظام القوالب والأدوار المخصصة.
2. **الأرشفة السحابية عالية الأداء:** رفع الملفات مباشرة من العميل إلى **AWS S3 Private Bucket** عبر روابط موقّعة مؤقتة (**Pre-Signed URLs**)، مع حفظ بيانات المجلدات والملفات وعلاقاتها في MySQL باستخدام مفاتيح كائنات ثابتة (**Immutable UUID Keys**).
3. **المشاركة الخارجية الآمنة:** إنشاء روابط مشاركة مؤقتة لملف أو مجلد كامل (مع دعم حماية بكلمة مرور، والتحكم بالعرض والتنزيل، وتحديث مباشر للبيانات) دون فتح الـ Bucket للعموم.
4. **إدارة دورة حياة الموظفين:** إنشاء الحسابات بكلمة مرور مؤقتة تُرسل عبر البريد الإلكتروني، إلزام تغيير كلمة المرور عند الدخول الأول، استعادة كلمة المرور عبر رمز **OTP**، وإدارة الملف الشخصي والمرفقات الموقّعة.
5. **الرقابة والذكاء الاصطناعي:** تسجيل كل العمليات الإدارية والحساسة في سجل تدقيق مركزي (**Activity Log**)، وتوفير مساعد ذكي مؤسسي يدعم المحادثة والبث المباشر (**SSE Streaming**).

### أرقام سريعة عن النظام
| المؤشر | القيمة الفعلية |
| :--- | :--- |
| عدد الوحدات المعمارية (`app/Modules`) | **11 وحدة** مستقلة |
| عدد المكونات المشتركة (`app/Shared`) | **10 مكونات** قابلة لإعادة الاستخدام |
| عدد نقاط النهاية (`api/v1`) | **89 مساراً** |
| مسارات بوابة المشاركة العامة (`share/*`) | **6 مسارات** (Blade Portal مع Live Polling) |
| الصلاحيات النظامية (`SystemPermission`) | **39 صلاحية** + دور النظام `super_admin` |
| ملفات الاختبارات (`tests/`) | **46 ملفاً** (`19 Feature` + `27 Unit`) |

---

## الوحدات والقدرات المتوفرة

### 1. المصادقة والملف الشخصي (`Auth`)
- تسجيل الدخول باسم المستخدم أو البريد الإلكتروني أو رقم الهاتف، مع حظر الحسابات الموقفة وحماية ثنائية المفتاح (**Dual-Key Lockout**) ضد هجمات التخمين.
- إجبار المستخدم الجديد (`must_change_password = true`) على تغيير كلمة المرور المؤقتة وتوثيق بريد إلكتروني موثوق قبل دخول مسارات النظام.
- استعادة كلمة المرور عبر **OTP** مكوّن من 6 أرقام (مخزّن كـ Hash، مع مهلة إعادة إرسال 60 ثانية، وحد محاولات، ورمز إعادة تعيين مؤقت).
- **عدم كشف الأسرار في الاستجابات:** لا يُعاد رمز OTP (`code`) ولا كلمة المرور المؤقتة (`temporary_password`) ضمن استجابات JSON.
- Endpoint مستقلة للملف الشخصي (**`GET / PUT / PATCH /api/v1/auth/me`**) تتيح لأي مستخدم نشط مسجّل دخول تحديث `name`، `phone`، `user_name`، `email` (دون السماح بتفريغه)، ورفع/حذف صورته الشخصية دون الحاجة لصلاحية `users.update`.

### 2. الأدوار والصلاحيات (`Identity`)
- مبنية فوق **Spatie Laravel Permission v8** مع **39 صلاحية** نظامية ودور `super_admin`.
- دعم **القوالب القابلة لإعادة الاستخدام (Template Roles)** و**الأدوار المخصصة للمستخدمين (Custom Roles)**، مع إحصائيات الأدوار وإسناد جماعي للقوالب.
- حمايات أمنية صارمة: **`SuperAdminGuard`** (حماية حساب ودور المدير الأعلى ومنع إزالة آخر مدير نشط) و**`PermissionEscalationGuard`** (منع غير الـ `super_admin` من استخدام `*` أو منح صلاحيات لا يملكها أو تعديل/حذف دوره الحالي).

### 3. إدارة الأقسام (`Departments`)
- استعراض الأقسام النشطة والمعطّلة، إحصائيات الأقسام ومستخدميها، وعرض الأقسام مع الموظفين التابعين لها.
- **مزامنة الأرشيف عند إنشاء/تعديل القسم:** إنشاء مجلد القسم تلقائياً على قاعدة البيانات و**AWS S3**، وتحديث اسم مجلد القسم عند تعديل اسم القسم.
- فصل كامل لصلاحيات التفعيل والتعطيل: تم حذف `is_active` من مسار تعديل القسم (`PUT/PATCH /departments/{id}`) حتى لا يُعطَّل أي قسم إلا عبر مسارات `activate` / `deactivate` / `DELETE` المخصصة.

### 4. إدارة المستخدمين والمرفقات (`Users`)
- إنشاء المستخدمين مع جعل **`email` إلزامياً**، وتوليد كلمة مرور مؤقتة تُرسل تلقائياً إلى البريد الإلكتروني عبر طابور **Queue** (`SendUserCredentialsEmailJob`).
- تحديث بيانات المستخدمين، تفعيل/إيقاف الحساب، وإدارة حالة المستخدم داخل قسم محدد (`department-status`).
- إدارة **صور المستخدمين الشخصية ومرفقاتهم** محلياً (`ATTACHMENTS_DISK=local`) مع تقديمها عبر **روابط موقّعة (`Signed URLs`)** أو توكن `Bearer`.

### 5. الأرشيف المؤسسي السحابي (`Archive`)
- شجرة مجلدات هرمية (مجلد جذر + مجلدات أقسام + مجلدات عامة + مجلدات فرعية متداخلة) مع بحث بالمسار الكامل.
- **الرفع المباشر إلى AWS S3:** إصدار روابط رفع مؤقتة (`presign`) محلياً دون اتصال شبكي زائد بـ S3، مع إصدار **تذكرة تحقق مؤقتة في الكاش (`ArchivePresignTicketStore`)** تُستهلك عند التأكيد (`confirm`).
- **مفاتيح S3 ثابتة (Immutable UUID Keys):** الملفات الجديدة تُحفظ تحت `{root}/objects/{YYYY}/{MM}/{uuid}.{ext}` والمصغّرات تحت `{root}/thumbnails/{YYYY}/{MM}/{stem}.webp`؛ مما يجعل إنشاء/تعديل/نقل المجلدات والملفات العادية واستعادتها فورياً داخل MySQL دون أي نقل شبكي على AWS S3 (مع استمرار عمل الملفات القديمة وتزامن إنشاء/تعديل القسم فقط حسب تصميم المؤسسة).
- **تأمين الرفع والعرض:** قائمة سماح صريحة (**Allowlist**) للامتدادات، الاعتماد على `mime_type` القادم من S3، حذف الملفات المتجاوزة للحد الأقصى (50MB) تلقائياً من S3، وإجبار الأنواع غير الآمنة للعرض المباشر على `attachment`.

### 6. سلة المحذوفات (`RecycleBin`)
- حذف ناعم (**Soft Delete**) للملفات والمجلدات مع الاحتفاظ ببنية المسار الأصلي وإمكانية الاستعادة (مع خيارات معالجة تعارض الأسماء والاستعادة التلقائية للمجلدات الأب المحذوفة).
- إحصائيات تفصيلية للمحذوفات: إجمالي المجلدات والملفات، المساحة القابلة للاسترداد، تصنيف الأنواع (PDF / Word / Excel / صور وأخرى)، والتفصيل حسب كل قسم.
- الحذف النهائي (`Force Delete`) يحذف الكائنات والمصغّرات فعلياً من AWS S3 أولاً ثم يزيل سجلات قاعدة البيانات لضمان تحرير المساحة.

### 7. مشاركة الملفات والمجلدات (`SharedLinks`)
- إنشاء وتعديل وإلغاء روابط مشاركة مؤقتة لملف منفرد أو مجلد كامل (بصلاحيات مستقلة للعرض والتنزيل، مدة صلاحية مرنة، وحماية اختيارية بكلمة مرور).
- حفظ **Hash** للرمز فقط (`token_hash`) دون تخزين الرمز الأصلي في قاعدة البيانات، وفصل مدة رابط المشاركة عن مدة رابط تنزيل S3 المؤقت.
- **بوابة ويب مستقلة (`/share/{token}`)** بهوية المؤسسة (الشعار، الألوان، خط `Almarai`، الوضع الفاتح والداكن، وتحديث مباشر `Real-Time` عبر `/live`) مع Rate Limiting مخصص لمنع التخمين وIDOR وPath Traversal.

### 8. سجل النشاط والتدقيق (`ActivityLogs`)
- مبني على **Spatie Activitylog v5** لتوثيق عمليات الإنشاء والتعديل والحذف والتفعيل والتعطيل والدخول والأرشفة والمشاركة.
- إحصائيات عامة وأسبوعية (مرتبة حسب أيام الأسبوع وتُصفَّر بداية كل أسبوع)، واستعراض السجل التاريخي الكامل لأي عنصر حسب الوحدة والمعرّف.

### 9. الإحصائيات والصفحة الرئيسية (`Home`)
- نقطة نهاية موحدة **`GET /api/v1/home/stats`** تعرض: إجمالي الملفات المؤرشفة، المجلدات، الأقسام النشطة، المستخدمين النشطين، تصنيف الملفات (`files_in_archive`)، إحصائيات النشاط الأسبوعي، مقارنة المستخدمين النشطين وغير النشطين، ملخص الأقسام، إحصائيات الأدوار والصلاحيات، وآخر 3 عمليات مسجلة.

### 10. إعدادات النظام (`Settings`)
- إدارة الإعدادات المؤسسية الديناميكية عبر **`GET / PUT / PATCH /api/v1/settings`** (مثل مدد المشاركة، مدة رابط تنزيل S3، وسياسات الأمان).

### 11. المساعد الذكي (`AI`)
- مبني فوق **`laravel/ai`** مع دعم متعدد للمزودين (**Groq** افتراضياً، **Gemini**، **OpenAI**، **Anthropic**).
- يدعم المحادثات المتعددة، حفظ السياق، الرد المباشر، والبث المتدفق (**SSE Streaming**)، مع تحديد معدل الاستخدام (`ai-chat` rate limiter).

---

## التقنيات الأساسية ودورها

| التقنية / الحزمة | الإصدار (`composer.json`) | الدور في النظام |
| :--- | :--- | :--- |
| **PHP** | `^8.2` *(Docker: `8.4-fpm-alpine`)* | بيئة تشغيل الخادم الخلفي |
| **Laravel Framework** | `^12.0` | إطار العمل الأساسي، التوجيه، التشفير، الطوابير، والبريد |
| **Laravel Sanctum** | `^4.0` | مصادقة `Bearer Tokens` مع صلاحية محددة (**24 ساعة**) |
| **League Flysystem AWS S3** | `^3.0` | التكامل مع AWS S3 وإصدار الروابط الموقّعة (`Presigned URLs`) |
| **Spatie Laravel Permission** | `^8.3` | إدارة الأدوار (قوالب + مخصصة) والصلاحيات (`39` صلاحية) |
| **Spatie Laravel Activitylog** | `^5.0` | سجل التدقيق المركزي وتتبع التغييرات |
| **Spatie Laravel ResponseCache** | `^8.4` | تخزين مؤقت لاستجابات GET لتقليل الحمل على قاعدة البيانات |
| **Laravel AI SDK** | `^1.6` | تشغيل المساعد الذكي وإدارة المزودين والأدوات |
| **MySQL** | `8.0` *(Docker)* | قاعدة البيانات العلائقية الأساسية |
| **Redis** | `7-alpine` *(Docker)* | مخزن الكاش السريع (يمنع أقفال قاعدة البيانات) |
| **Nginx** | `alpine` *(Docker)* | خادم الويب العكسي أمام `php-fpm` |
| **PHPUnit** + **Mockery** | `^11.5.50` / `^1.6` | اختبارات الوحدة والتكامل (`Unit` & `Feature`) |
| **Laravel Pint** | `^1.24` | ضبط تنسيق الشيفرة وفق معايير Laravel/PSR |

---

## المعمارية وتنظيم المشروع

يعتمد المشروع على **Modular Clean Architecture**، حيث تنقسم كل وحدة داخل `app/Modules/<Module>/` إلى أربع طبقات واضحة:

| الطبقة | المسؤولية |
| :--- | :--- |
| **`Domain/`** | الكيانات/القيم (`ValueObjects`)، العقود (`Contracts`/`Repositories`)، التعدادات (`Enums`)، الاستثناءات (`Exceptions`)، والحراس الأمنية (`Services/*Guard`). |
| **`Application/`** | حالات الاستخدام (`Actions`)، كائنات نقل البيانات (`DTOs`)، مهام الخلفية (`Jobs`)، وخدمات التطبيق المساعدة. |
| **`Infrastructure/`** | تنفيذ المستودعات (`Repositories`)، مزودي الخدمة (`Providers`)، التكامل مع AWS S3، والخدمات الخارجية. |
| **`Presentation/`** | المتحكمات (`Controllers`)، طلبات التحقق (`FormRequests`)، موارد الاستجابة (`API Resources`)، الوسائط (`Middleware`)، والمسارات (`Routes/v1.php`). |

كما تُجمع الخدمات المشتركة بين الوحدات داخل `app/Shared/` (`ActivityLog`, `Archive`, `Cache`, `Exceptions`, `Mail`, `Rules`, `Settings`, `Storage`, `Support`, `Traits`) لمنع التكرار وفك الترابط بين الوحدات.

---

## فصل المسؤوليات ومسار تدفق البيانات

```mermaid
flowchart LR
    Client["React SPA / Public Browser"] --> Nginx["Nginx :8080"]
    Nginx --> MW["Middleware (Sanctum / CORS / Throttle / Permission)"]
    MW --> Ctrl["Controller + FormRequest"]
    Ctrl --> DTO["DTO (Immutable)"]
    DTO --> Act["Application Action"]
    Act --> Guard["Domain Guards & Rules"]
    Act --> Repo["Repository Interface"]
    Repo --> DB[("MySQL 8.0")]
    Act --> Cache[("Redis Cache / Presign Tickets")]
    Act --> S3[("AWS S3 Private Bucket")]
    Act --> Queue["Queue Worker (laravel_queue)"]
    Queue --> Mail["Email Gateway (Gmail SMTP / Resend)"]
    Act --> Res["API Resource (JSON)"]
```

### مثال فعلي: رفع ملف إلى الأرشيف وتأكيده
1. **`POST /api/v1/archive/files/presign`:** يتحقق من الصلاحيات وامتداد الملف (**Allowlist**)، ثم يولّد مفتاحاً ثابتاً `{root}/objects/{Y}/{m}/{uuid}.{ext}`، ويحفظ **تذكرة مؤقتة** في الكاش (`ArchivePresignTicketStore`) تربط `storage_key` بـ `folder_id`، ويعيد رابط `PUT` موقّعاً محلياً دون أي اتصال شبكي بـ S3.
2. **الرفع المباشر:** يرفع المتصفح الملف مباشرةً إلى **AWS S3** دون تحميله عبر خادم Laravel.
3. **`POST /api/v1/archive/files/confirm`:** يتحقق من صلاحية التذكرة للمجلد، ويفحص وجود الكائن وحجمه ونوعه الحقيقي من S3 (ويحذفه فوراً إن تجاوز `50MB`)، ثم يحفظ السجل في MySQL ويستهلك التذكرة ويمسح كاش الاستجابة ويسجّل الحدث في `activity_log`.

---

## منظومة الأمان والتحصين

| الطبقة الأمنية | الآلية المطبقة |
| :--- | :--- |
| **حماية الأسرار** | تنظيف `.env.example` وإخراجه من صورة Docker في `.dockerignore`، وفك تثبيت إعدادات AWS من `docker-compose.dev.yml`. |
| **المصادقة والجلسات** | `Sanctum` بصلاحية افتراضية **24 ساعة** (`SANCTUM_TOKEN_EXPIRATION_MINUTES=1440`)، وإيقاف كشف `code` (OTP) و`temporary_password` في الاستجابات. |
| **مقاومة التخمين (Brute Force)** | قفل دخول ثنائي المفتاح (**Dual-Key Lockout**) على كلٍّ من `identifier` و`identifier\|ip` + Rate Limiters منفصلة (`api`, `auth-otp`, `auth-password`, `uploads`, `ai-chat`, `public-shares`, `public-share-password`, `public-share-live`). |
| **منع تصعيد الصلاحيات** | `PermissionEscalationGuard` + `SuperAdminGuard` (بما فيها تفعيل المستخدمين) + حظر اسم `super_admin` بأي حالة أحرف + إزالة `is_active` من تعديل القسم. |
| **منع Stored XSS** | Allowlist صريحة تمنع `html`, `htm`, `xhtml`, `svg`, `xml`, `js`, `php*`, `exe`, `sh`, `ps1`, `jar` + قائمة `INLINE_SAFE_MIMES` وإجبار الأنواع الأخرى على `attachment`. |
| **حماية الروابط والشبكة** | `config/cors.php` مقيّد في الإنتاج عبر `CORS_ALLOWED_ORIGINS`، وتقييد `trustProxies` في الإنتاج عبر `TRUSTED_PROXIES`. |
| **عزل التخزين السحابي** | S3 Bucket خاص (**Private**)، مرفقات وصور المستخدمين مخزّنة محلياً وتُعرض بروابط موقّعة (`Signed URLs`) أو `Bearer Token`. |
| **روابط المشاركة** | Token عشوائي مشفّر يُحفظ كـ Hash فقط، مع حماية اختيارية بكلمة مرور وتقييد التصفح داخل نطاق المورد المشارك. |

---

## خدمات البريد الإلكتروني المعزولة

يعتمد النظام على طبقة تجريد مستقلة (`App\Shared\Mail\Contracts\EmailGatewayInterface`) تسمح بالتبديل الفوري بين مزودي البريد دون تعديل أي منطق أعمال عبر متغير `EMAIL_SERVICE_DRIVER`:

| المشغّل (`EMAIL_SERVICE_DRIVER`) | البوابة | الاستخدام |
| :--- | :--- | :--- |
| **`gmail_smtp`** | `GmailSmtpEmailGateway` | إرسال عبر Gmail SMTP باستخدام **App Password** وبمتغيرات `GMAIL_SMTP_*` **معزولة تماماً** عن إعدادات Resend. |
| **`resend`** *(افتراضي)* | `ResendEmailGateway` | إرسال عبر HTTP API لمنصة Resend باستخدام متغيرات `RESEND_*`. |
| **`laravel_mail`** | `LaravelMailEmailGateway` | استخدام إعداد `MAIL_MAILER` الافتراضي في Laravel (`smtp`, `log`, إلخ). |

- **بيانات الحساب الجديد** (`SendUserCredentialsEmailJob`) تُرسل في الخلفية عبر الـ **Queue Worker**.
- **رمز استعادة كلمة المرور (OTP)** يُرسل متزامناً لإرجاع حالة التوصيل الفورية للمستخدم.
- للعودة من `gmail_smtp` إلى `resend` مستقبلاً يكفي تغيير سطر واحد فقط في `.env`: `EMAIL_SERVICE_DRIVER=resend` وإعادة تشغيل حاويتي `app` و`queue`.

---

## مرجع نقاط النهاية (API & Web Routes)

جميع مسارات الـ API تبدأ بالبادئة `/api/v1` (عدا فحص الصحة `/up`):

| الوحدة | عدد المسارات | أبرز نقاط النهاية |
| :--- | :---: | :--- |
| **Auth** | `9` | `POST /auth/login` · `POST /auth/logout` · `POST /auth/change-password` · `POST /auth/forgot-password` · `.../resend` · `.../verify` · `GET\|PUT\|PATCH /auth/me` · `PUT\|PATCH /auth/me/password` |
| **Home** | `1` | `GET /home/stats` |
| **Departments** | `11` | `GET\|POST /departments` · `GET /departments/inactive` · `GET /departments/with-users` · `GET /departments/stats` · `GET /departments/stats/users` · `GET\|PUT\|PATCH\|DELETE /departments/{department}` · `PATCH .../activate` · `PATCH .../deactivate` |
| **Users & Attachments** | `18` | `GET\|POST /users` · `GET /users/active` · `GET /users/inactive` · `GET /users/stats` · `GET\|PUT\|PATCH /users/{user}` · `PATCH .../activate` · `PATCH .../deactivate` · `PATCH\|POST /users/department-status` · `GET /users/{user}/image` · `GET\|POST\|PUT\|PATCH\|DELETE /users/{user}/attachments*` |
| **Identity (Roles)** | `10` | `GET /permissions` · `GET /roles` · `GET /roles/stats` · `POST /roles/create-template` · `POST /roles/assign-template` · `POST /roles/assign-custom` · `GET\|PUT\|PATCH\|DELETE /roles/{role}` · `PUT /users/{user}/roles` |
| **Archive** | `13` | `GET\|POST\|DELETE /archive/folders` · `GET\|PUT\|PATCH /archive/folders/{folder}` · `PUT\|PATCH .../move` · `GET\|DELETE /archive/files` · `POST /archive/files/presign` · `POST /archive/files/confirm` · `PUT\|PATCH /archive/files/move` · `GET\|PUT\|PATCH /archive/files/{file}` |
| **RecycleBin** | `8` | `GET /recycle-bin` · `GET /recycle-bin/stats` · `GET /recycle-bin/folders/{folder}` · `POST .../folders/restore` · `DELETE .../folders` · `POST .../files/restore` · `DELETE .../files` · `DELETE /recycle-bin/empty` |
| **SharedLinks (API)** | `4` | `GET\|POST /shares` · `PUT\|PATCH /shares/{share}` · `DELETE /shares/{share}` |
| **ActivityLogs** | `6` | `GET /activity-logs` · `GET /activity-logs/stats` · `GET /activity-logs/stats/weekly` · `GET /activity-logs/weeks/{week}` · `GET /activity-logs/subject/{module}/{subjectId}` · `GET /activity-logs/{activityLog}` |
| **Settings** | `2` | `GET\|PUT\|PATCH /settings` |
| **AI Agent** | `7` | `POST /agent/chat` · `POST /agent/chat/stream` · `GET\|POST /agent/conversations` · `GET\|DELETE /agent/conversations/{conversation}` · `GET /agent/settings` |
| **بوابة المشاركة (Web)** | `6` | `GET /share/{token}` · `GET /share/{token}/live` · `POST /share/{token}/verify-password` · `GET /share/{token}/folders/{folder}` · `GET /share/{token}/files/{file}/view` · `GET /share/{token}/files/{file}/download` |

لعرض القائمة الكاملة مع الـ Middleware في أي وقت:
```bash
php artisan route:list --path=api/v1
```

---

## بيئة التطوير عبر Docker (Docker Development Environment)

يعتمد المشروع على **Docker Compose** لتوفير بيئة تطوير موحدة ومتكاملة تشمل: **`app`** (PHP-FPM)، **`queue`** (Laravel Queue Worker)، **`nginx`**، **`mysql`**، **`redis`**، و**`phpmyadmin`**.

### المتطلبات الأساسية
- **Docker Engine**
- **Docker Compose** (الإصدار `v2` فأحدث)

### 1. إنشاء الشبكة المشتركة مع الواجهة الأمامية
لتمكين التواصل بين حاويتي الواجهة الأمامية (React) والواجهة الخلفية (Laravel) في مستودعين منفصلين، أنشئ الشبكة الخارجية `wadialain` مرة واحدة قبل التشغيل *(تُربط خدمة `nginx` بهذه الشبكة تحت الاسم المستعار `backend-nginx`)*:

```bash
docker network create wadialain
```

### 2. إعداد ملف البيئة `.env`
```bash
cp .env.example .env
```
*(في Windows PowerShell: `Copy-Item .env.example .env`)* ثم أضف `APP_KEY` ومفاتيح AWS S3 ومزود البريد المطلوب (`gmail_smtp` أو `resend`).

### 3. بناء وتشغيل الحاويات
```bash
docker compose -f docker-compose.dev.yml up -d --build
```

### 4. التحقق من حالة الحاويات
```bash
docker compose -f docker-compose.dev.yml ps
```

### 5. تشغيل الترحيلات والبيانات الأولية (Migrations & Seeders)
```bash
docker compose -f docker-compose.dev.yml exec app php artisan migrate
docker compose -f docker-compose.dev.yml exec app php artisan db:seed
```

تُشغّل البذور الأساسية (`DatabaseSeeder`):
- `RolesAndPermissionsSeeder` (39 صلاحية ودور `super_admin`)
- `AdminUserSeeder` (حساب المدير الأولي)
- `SystemSettingsSeeder` (الإعدادات الافتراضية للنظام والمشاركة)
- `ArchiveRootFolderSeeder` (المجلد الجذري للأرشيف)

### 6. متابعة السجلات (Logs)
```bash
# جميع الخدمات
docker compose -f docker-compose.dev.yml logs -f

# تطبيق Laravel أو عامل الطابور (Queue Worker)
docker compose -f docker-compose.dev.yml logs -f app
docker compose -f docker-compose.dev.yml logs -f queue
```

### 7. الدخول إلى الحاوية وتنفيذ أوامر Artisan الشائعة
```bash
# فتح الطرفية داخل حاوية التطبيق
docker compose -f docker-compose.dev.yml exec app sh

# مسح جميع الكاشات بعد تعديل الإعدادات أو المسارات
docker compose -f docker-compose.dev.yml exec app php artisan optimize:clear

# إعادة تشغيل عامل الطابور ليأخذ الكود الجديد في الذاكرة
docker compose -f docker-compose.dev.yml restart queue

# إعادة محاولة المهام الفاشلة (مثل رسائل البريد الإلكتروني)
docker compose -f docker-compose.dev.yml exec app php artisan queue:retry all
```

### 8. الوصول إلى خدمات التطوير
| الخدمة | الرابط المحلي |
| :--- | :--- |
| **Laravel API & Share Portal** | `http://localhost:8080` *(أو `http://backend-nginx` داخل شبكة `wadialain`)* |
| **Health Check** | `http://localhost:8080/up` |
| **phpMyAdmin** | `http://localhost:8081` |

### 9. إيقاف وإعادة بناء الحاويات
```bash
# إيقاف وإزالة الحاويات والشبكة الداخلية (تحافظ الـ Named Volumes على بيانات MySQL وRedis)
docker compose -f docker-compose.dev.yml down

# إعادة بناء الصور بعد تعديل Dockerfile أو composer.json
docker compose -f docker-compose.dev.yml up -d --build

# إعادة إنشاء حاويتي app و queue بعد تعديل متغيرات .env فقط (دون إعادة بناء)
docker compose -f docker-compose.dev.yml up -d --force-recreate app queue
```

> **ملاحظة:** الأمر `down` لا يحذف الـ Volumes المسماة (`mysql_data` و`redis_data`) افتراضياً، فتبقى بيانات قاعدة البيانات محفوظة.

---

## الإعداد المحلي بدون Docker

في حال رغبتك بالتشغيل المباشر على جهازك (`PHP >= 8.2`، `Composer`، `Node.js`):

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
composer run dev
```

*(يتكفل الأمر `composer run dev` بتشغيل خادم Laravel و`queue:listen` و`pail` و`vite` معاً عبر `concurrently`).*

---

## متغيرات البيئة والخدمات الخارجية

يوضح الجدول التالي أبرز المتغيرات المعرّفة في `.env.example` (دون أي قيم سرية):

| المجموعة | المتغيرات الأساسية | الوظيفة |
| :--- | :--- | :--- |
| **التطبيق والروابط** | `APP_ENV`, `APP_DEBUG`, `APP_URL`, `FRONTEND_URL`, `APP_KEY` | هوية التطبيق وعنوان الواجهة الأمامية |
| **قاعدة البيانات والكاش** | `DB_*`, `CACHE_STORE`, `REDIS_HOST`, `REDIS_PORT`, `QUEUE_CONNECTION` | MySQL 8 وRedis (`DOCKER_CACHE_STORE=redis`) وطابور المهام |
| **التخزين (AWS S3 & Local)** | `ATTACHMENTS_DISK=local`, `ARCHIVE_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_S3_TIMEOUT`, `AWS_S3_FORCE_IPV4` | فصل المرفقات المحلية عن الأرشيف السحابي على AWS S3 |
| **مشاركة الملفات والهوية** | `SHARE_PUBLIC_PATH_PREFIX`, `SHARE_WEB_PREVIEW_ENABLED`, `SHARE_DEFAULT_DURATION_HOURS`, `SHARE_DOWNLOAD_URL_TTL_MINUTES`, `ORGANIZATION_NAME`, `ORGANIZATION_NAME_EN`, `ORGANIZATION_LOGO_URL` | بوابة المشاركة العامة والهوية البصرية |
| **البريد الإلكتروني** | `EMAIL_SERVICE_DRIVER` (`gmail_smtp` / `resend` / `laravel_mail`), `GMAIL_SMTP_*`, `RESEND_*`, `MAIL_*` | التبديل المعزول بين مزودي البريد |
| **الأمان والشبكة (إنتاج)** | `CORS_ALLOWED_ORIGINS`, `CORS_SUPPORTS_CREDENTIALS`, `TRUSTED_PROXIES`, `SANCTUM_TOKEN_EXPIRATION_MINUTES` | تقييد المصادر والـ Proxies وصلاحية التوكن (`1440` دقيقة) |
| **المساعد الذكي (AI)** | `AI_PROVIDER`, `AI_MODEL`, `GROQ_API_KEY`, `GEMINI_API_KEY`, `OPENAI_API_KEY`, `ANTHROPIC_API_KEY`, `AI_RATE_LIMIT_PER_MINUTE` | إعدادات مزود الذكاء الاصطناعي وحدود الاستخدام |

> **تحذير أمني:** لا تُضف أبداً مفاتيح حقيقية أو كلمات مرور إلى `.env.example` أو إلى مستودع Git.

---

## الاختبارات وجودة الشيفرة

يحتوي المستودع على **46 ملف اختبار** تغطي جميع الوحدات الـ 11 (Unit & Feature Tests):

```bash
# تشغيل كامل حزمة الاختبارات
php artisan test --compact

# أو عبر أمر Composer
composer test

# فحص تنسيق الشيفرة باستخدام Laravel Pint
php vendor/bin/pint --test

# اختبار صلاحية كاش الإعدادات قبل النشر
php artisan config:cache && php artisan config:clear
```

> آخر تحقق كامل تم تشغيله بعد التعديلات الأمنية الأخيرة: **`291 passed (3908 assertions)`** و**`Pint: passed`**.

---

## بنية المجلدات

```text
Wadi-Alain-Organization/
├── app/
│   ├── Models/                  # نماذج Eloquent الأساسية (User, Department, Folder, File, SharedLink, ...)
│   ├── Modules/                 # 11 وحدة معمارية بنمط Clean Architecture
│   │   ├── ActivityLogs/        # سجل التدقيق والإحصائيات الأسبوعية
│   │   ├── AI/                  # المساعد الذكي والمحادثات وبث SSE
│   │   ├── Archive/             # المجلدات والملفات وتكامل AWS S3 وتذاكر الرفع
│   │   ├── Auth/                # المصادقة، OTP، تغيير كلمة المرور، وتحديث الملف الشخصي
│   │   ├── Departments/         # إدارة الأقسام ومزامنة مجلداتها
│   │   ├── Home/                # إحصائيات الصفحة الرئيسية
│   │   ├── Identity/            # الأدوار، الصلاحيات، والحراس الأمنية
│   │   ├── RecycleBin/          # سلة المحذوفات والاستعادة والحذف النهائي
│   │   ├── Settings/            # إعدادات النظام الديناميكية
│   │   ├── SharedLinks/         # روابط المشاركة وبوابة العرض العامة (Web & API)
│   │   └── Users/               # إدارة المستخدمين والمرفقات والصور الشخصية
│   ├── Providers/               # تسجيل الروابط الديناميكية ومحددات المعدل (Rate Limiters)
│   └── Shared/                  # 10 مكونات مشتركة (Mail, Storage, Cache, ActivityLog, Rules, ...)
├── bootstrap/                   # تهيئة التطبيق والوسائط (trustProxies) ومعالج الاستثناءات
├── config/                      # إعدادات Laravel، Sanctum، CORS، Mail، Email Service، Sharing، AI
├── database/
│   ├── factories/               # مصانع البيانات للاختبارات
│   ├── migrations/              # مخططات قاعدة البيانات
│   └── seeders/                 # البذور الأساسية (Roles, Admin, Settings, ArchiveRoot)
├── docker/                      # إعدادات Nginx وPHP-FPM
├── resources/
│   └── views/                   # قوالب Blade لبوابة المشاركة العامة ورسائل البريد الإلكتروني
├── routes/
│   ├── api/v1.php               # تجميع مسارات الوحدات الـ 11 تحت /api/v1
│   ├── web.php                  # مسارات بوابة المشاركة العامة /share/{token}
│   └── console.php              # الأوامر المجدولة
├── tests/
│   ├── Feature/                 # 19 ملف اختبار تكامل (API & Security)
│   └── Unit/                    # 27 ملف اختبار وحدة (Actions, DTOs, Guards, Mail)
├── .dockerignore                # يستبعد .env و.env.* وvendor وnode_modules من صورة Docker
├── .env.example                 # قالب متغيرات البيئة (بدون أسرار)
├── Dockerfile.MultiStage        # بناء صورة PHP 8.4 متعددة المراحل للتطوير والإنتاج
├── docker-compose.dev.yml       # بيئة التطوير الكاملة (6 خدمات + شبكة wadialain)
└── composer.json                # الاعتماديات وأوامر التشغيل والاختبار
```

---

## ملاحظات الإنتاج والقيود الحالية

قبل النشر في بيئة **Production**، يجب مراعاة النقاط التالية بشفافية:

1. **خطوات يدوية خارج الشيفرة:**
   - **تدوير المفاتيح القديمة** (Groq / Gemini / OpenAI) وتنظيف تاريخ Git في حال كانت قد رُفعت سابقاً ضمن نسخ قديمة من `.env.example`.
   - ضبط `APP_ENV=production` و`APP_DEBUG=false` وتفعيل **HTTPS** وإضافة `CORS_ALLOWED_ORIGINS` و`TRUSTED_PROXIES` في `.env` الإنتاج.
   - في بيئة التطوير المحلية على Windows، قد يعترض **Avast Mail Shield** اتصالات `smtp.gmail.com:587` (`certificate verify failed`)؛ بينما يعمل الاتصال مباشرةً على سيرفرات Linux الإنتاجية.
2. **نقاط جاهزية إنتاجية ما زالت معلّقة:**
   - **`AdminUserSeeder`:** لا يزال يحتوي قيماً افتراضية للتطوير — يجب تغيير بيانات المدير الأعلى فوراً بعد البذر في الإنتاج.
   - **إعدادات `Dockerfile` و`Nginx` و`routes/console.php`:** إضافة `libwebp` لـ GD، رفع `client_max_body_size`، تفعيل `gzip` و`server_tokens off` ورؤوس الأمان (`HSTS`, `Referrer-Policy`)، وجدولة تنظيف التوكنات والسجلات.
   - **النسخ الاحتياطي الآلي:** لم يُفعَّل بعد نظام نسخ احتياطي مجدول لقاعدة البيانات ومرفقات المستخدمين المحلية (`storage/app`).
   - **عزل أقسام الأرشيف (`ListFoldersAction` / `GetFolderDetailsAction`) وصلاحية `ai.use`:** تُركا على سلوكهما الحالي وفق قرار الفريق الحالي.
   - **تزامن تعديل اسم القسم مع AWS S3:** يجري حالياً داخل `DB::transaction()` في `UpdateDepartmentAction` لضمان التطابق؛ يُنصح مستقبلاً بفصله خارج الـ transaction عند نمو حجم الملفات القديمة.
   - **ملف OpenAPI / Swagger:** لا يوجد حالياً ملف توثيق OpenAPI تلقائي داخل المستودع؛ المرجع المعتمد لنقاط النهاية هو ملفات `Routes/v1.php` و`FormRequests` و`Resources` داخل كل وحدة.

---

<div align="center">

**مؤسسة وادي العين للتنمية الاجتماعية** — جميع الحقوق محفوظة © 2026

</div>
