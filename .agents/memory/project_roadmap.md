# خارطة الطريق الرئيسية (`project_roadmap.md`) — منصة بيان (`BAYAN`)

## مراحل التنفيذ المعتمدة

- [x] **حزمة الـ `PRD` الإنجليزية (`v1.0`):** `BAYAN-PRD-Presentation.figcraft` + `.pdf` و`BAYAN-PRD-Document.docx` + `.pdf` في `docs/prd/`.
- [x] **المرحلة ١ — العرض التقديمي العربي (`FigCraft RTL Deck`):** بناء ١٢ شريحة (`1920×1080`) بتخطيط `RTL` هيكلي كامل وتصدير `BAYAN-PRD-Presentation.ar.figcraft` و`BAYAN-PRD-Presentation.ar.pdf`.
- [x] **المرحلة ٢ — الوثيقة الهندسية العربية (`WordCraft RTL PRD`):** بناء الفصول العشرة وجداول الـ `Schema` والـ `FRs` باتجاه `RTL` وتصدير `BAYAN-PRD-Document.ar.docx` و`BAYAN-PRD-Document.ar.pdf`.
- [x] **المرحلة ٣ — نظام التوطين المركزي (`Centralized Application Localization`):** بناء `lang/{en,ar}/{auth,users,questions,answers,comments,common,validation}.php`، وتطوير `EnsureUserIsActive` والمنظومة الخلفية والاختبارات والتوثيق.

---

## سجل القرارات المعمارية (`ADR Decisions Mini-Table`)

| المعرِّف | القرار المعتمد | المبرر الهندسي | الحالة |
| :--- | :--- | :--- | :--- |
| `ADR-01` | اعتماد `FigCraft` و`WordCraft` بدلاً من `HTML` | ملفات تصميم ووثائق أصلية مع مخرجات `Vector PDF` قابلة للعرض والطباعة | معتمد ومنفَّذ |
| `ADR-02` | دمج الرؤية الموسوعية ذات الأركان الستة مع معمارية `Phase 1 MVP` | ربط الرؤية الكلية في `README.ar.md` بمخططات `Diagram/*.mmd` | معتمد ومنفَّذ |
| `ADR-03` | إبقاء جميع المصطلحات التقنية والمعمارية بالإنجليزية وسط عربية فصحى | دقة هندسية كاملة ومنع الترجمة الحرفية المشوِّهة للمفاهيم البرمجية | معتمد ومنفَّذ |
| `ADR-04` | تخطيط `RTL` بصري كامل مع لاحقة `.ar` بجانب الملفات الإنجليزية | تجربة عرض عربية أصيلة دون استبدال أو كسر ملفات النسخة الإنجليزية | معتمد ومنفَّذ |
| `ADR-05` | التكامل مع `ResolveActiveLanguage` و`ActiveLanguageResolver` دون `Middleware` مكررة | خط الأنابيب الحالي يضبط `app()->setLocale(...)` قبل `EnsureUserIsActive` على مسارات `web` و`api` | معتمد ومنفَّذ |
| `ADR-06` | تنظيم ملفات `lang/{locale}/*.php` السبعة حسب النطاق مع استقلال `ERROR_CODE` عن النصوص | قابلية التوسع إلى `+20` لغة مع ثبات عقود `API` المقروءة آلياً | معتمد ومنفَّذ |
| `ADR-07` | استخدام `Auth::logout()` وتضييق `Model` و`is_string()` في `EnsureUserIsActive` | توافق صارم مع `Intelephense` و`Larastan Level 7` وحماية عزل `App\Shared` | معتمد ومنفَّذ |
