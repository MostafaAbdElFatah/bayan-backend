# خارطة الطريق الرئيسية (`project_roadmap.md`) — منصة بيان (`BAYAN`)

## مراحل التنفيذ المعتمدة

- [x] **حزمة الـ `PRD` الإنجليزية (`v1.0`):** `BAYAN-PRD-Presentation.figcraft` + `.pdf` و`BAYAN-PRD-Document.docx` + `.pdf` في `docs/prd/`.
- [x] **المرحلة ١ — العرض التقديمي العربي (`FigCraft RTL Deck`):** بناء ١٢ شريحة (`1920×1080`) بتخطيط `RTL` هيكلي كامل وتصدير `BAYAN-PRD-Presentation.ar.figcraft` و`BAYAN-PRD-Presentation.ar.pdf`.
- [x] **المرحلة ٢ — الوثيقة الهندسية العربية (`WordCraft RTL PRD`):** بناء الفصول العشرة وجداول الـ `Schema` والـ `FRs` باتجاه `RTL` وتصدير `BAYAN-PRD-Document.ar.docx` و`BAYAN-PRD-Document.ar.pdf`.
- [x] **المرحلة ٣ — نظام التوطين المركزي (`Centralized Application Localization`):** بناء `lang/{en,ar}/{auth,users,questions,answers,comments,common,validation}.php`، وتطوير `EnsureUserIsActive` والمنظومة الخلفية والاختبارات والتوثيق.
- [x] **المرحلة ٤ — معمارية الواجهة الأمامية المبنية على الميزات (`Frontend Feature-Based Architecture`):** عزل `resources/js/shared/`، وفرض حدود `features/{auth,dashboard,users}` والاستيراد النسبي، واستعادة اتفاقية `Inertia Page Resolution` النظيفة، وحراسة القواعد التسع آلياً وتوثيقها في `docs/architecture/frontend-architecture.md`.
  - [x] **المرحلة ٤.١ — تصنيف طبقة المكونات المشتركة (`Shared Components Categorization`):** تنظيم `resources/js/shared/components/` في ٥ فئات (`ui/` بـ ٢٢ مجلداً فرعياً، `feedback/`، `navigation/`، `layout/`، `branding/`) وتحديث الاستيرادات والحراسة المعمارية.
- [x] **المرحلة ٥ — معمارية التوطين المركزي للواجهة الأمامية و`API` (`Centralized Frontend & API Localization`):** تهيئة `i18next` + `react-i18next` بالتحميل الكسول عبر `Vite Chunks` في `resources/js/shared/lib/localization/`، وترحيل قارئ الأسئلة ومكوِّنات التنقل، وربط `MethodologyType` بمعرِّفاته النصية، ومزامنة `Accept-Language` على `/api/v1/*`.
- [x] **المرحلة ٦ — منظومة التغذية المعرفية الضخمة (`Massive Dataset Seeding Suite`):** ضخ `8,400` سجل مترابط عبر ٢٢ جدولاً (`RichCommunityUsersSeeder`, `ExtendedTaxonomySeeder`, `ScholarlyKnowledgeBlueprint`, `MassiveKnowledgeCatalogSeeder`, `EngagementAndModerationSeeder`) مع اختبار قابلية التكرار (`MassiveDatasetSeederTest`) في `< 0.4s`.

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
| `ADR-08` | عزل الوحدات المشتركة تحت `resources/js/shared/{components,constants,hooks,layouts,lib,types,utils}` مع الإبقاء على `@/* -> ./resources/js/*` | منع أي تضارب مع مجلدات `Wayfinder` (`@/actions`، `@/routes`) وضمان خلو `shared/` من أي اعتماد على `features/` | معتمد ومنفَّذ |
| `ADR-09` | فرض الاستيراد النسبي داخل نفس الـ `Feature` والوصول العابر للميزات حصرياً عبر `features/<name>/index.ts` | تغليف تفاصيل التنفيذ الداخلية ومنع الدورات الاعتمادية (`Circular Dependencies`) | معتمد ومنفَّذ |
| `ADR-10` | حلّ صفحات `Inertia` ثنائي الجانب (`resolve-inertia-page.ts` + `FeaturePageViewFinder.php`) مع بقاء `createInertiaApp` في جذر `app.tsx` | الحفاظ على اتفاقية `Inertia::render('auth/login')` و`('dashboard')` النظيفة مع دعم `@vite` `Preloading` و`assertInertia` و`@inertiajs/vite` `SSR` | معتمد ومنفَّذ |
| `ADR-11` | تصنيف كامل لملفات `shared/components/` الـ ٤٦ ضمن ٥ فئات (`ui`, `feedback`, `navigation`, `layout`, `branding`) دون ترك أي ملف `.tsx` شارد في الجذر | فصل واضح للمسؤوليات البصرية ومنع تراكم المكونات العشوائية وضمان مخطط اعتماديات `DAG` خالٍ من الدورات | معتمد ومنفَّذ |
| `ADR-12` | اعتماد مسارات الملفات الصريحة (`ui/<dir>/<file>`) بدون ملفات `index.ts` مع تثبيت `"ui": "@/shared/components/ui"` في `components.json` و`ui/**` في `vite.config.ts` | الامتثال لعدم إضافة `Barrel Exports` غير ضرورية مع الحفاظ على مسار توليد `shadcn/ui CLI` وتجاهل `oxlint`/`oxfmt` لمكونات `shadcn` | معتمد ومنفَّذ |
| `ADR-13` | وضع نواة التوطين في `resources/js/shared/lib/localization/` والمزوِّد في `resources/js/app/providers/localization-provider.tsx` | الامتثال الصارم لحواجز `FrontendArchitectureTest.php` ومبدأ اتجاه الاعتماديات التنازلي (`DAG`) | معتمد ومنفَّذ |
| `ADR-14` | اعتماد `i18next-resources-to-backend` مع `import.meta.glob('./locales/*/*.json')` للتحميل الكسول | توليد `Vite Content-Hashed Chunks` مستقلة لكل زوج `(locale, namespace)` مع توافق `SSR` و`Vitest` وسقوط احتياطي سلس لـ ٢٥ لغة نشطة | معتمد ومنفَّذ |
| `ADR-15` | ربط ترجمات المنهجيات بمعرِّفات `MethodologyType` النصية المستقرة (`DESCRIPTIVE`/`Descriptive` ← `descriptive`) | فك الارتباط بأرقام قاعدة البيانات مع الحفاظ الكامل على عقد استجابة `MethodologyStepResource` | معتمد ومنفَّذ |
| `ADR-16` | تفعيل تحليل `Accept-Language` الموزون لكل طلب حصرياً على مسارات `api/*` واستثناء كوكي `locale` من التشفير | مزامنة طلبات `API` بدون تسريب حالة بين الطلبات المتزامنة، مع الحفاظ على تجاهل `Accept-Language` التلقائي للمتصفح على مسارات `web` | معتمد ومنفَّذ |
| `ADR-17` | فصل حزمة البيانات الضخمة في `Seeders` توسعية مستقلة دون تعديل `TaxonomySeeder` و`RoleAndPermissionSeeder` | حماية تأكيدات العدد الصارمة في `FactoriesAndSeedersTest` مع تمكين `Idempotent Batch Upsert` لأكثر من `8,400` سجل | معتمد ومنفَّذ |

- [ ] **المرحلة ٧ — خطة الإصلاح المعماري والأمني والأدائي الشاملة (`Comprehensive Audit Remediation`):**
  - [x] **٧.١** عزل `DbmlStudio` حصرياً في بيئة `local` وتعقيم `PDO DSN` ودمج استعلامات الفحص وتأمين حقول `Telescope` (`SEC-01`, `SEC-04`, `PERF-03`).
  - [x] **٧.٢** تصفير أخطاء `PHPStan Level 7` وتفعيل `strict_types` على المزودين (`PHP-001`, `PHP-002`).
  - [x] **٧.٣** توحيد استثناءات النطاق تحت `DomainHttpException` لدعم `Inertia` والويب بدون انهيارات `500` (`LAR-002`, `DRY-005`).
  - [x] **٧.٤** إصلاح عقد `LocalizedJsonResource` و`ResolvesApprovedTranslations` مع التراجع التلقائي لسمة الطلب (`LAR-001`).
  - [ ] **٧.٥** نقل خدمات `Cache` التصنيفات والوسوم إلى ميزتَي `Categories` و`Tags` (`SOLID-002`, `PERF-008`).
  - [x] **٧.٦** تركيب `AnswerResource` و`CommentResource` و`TagResource` داخل `QuestionDetailResource` (`DRY-002`).
  - [x] **٧.٧** تأسيس مصادقة `Laravel Sanctum` (`statefulApi` + `auth:sanctum`) مع `'verified'` على مسارات `/api/v1` المحمية وإغلاق `AB-BA Deadlock` وإبطال الرموز عند الحذف (`SEC-001`, `SEC-002`, `LAR-007`).
  - [ ] **٧.٨** استكمال إجراءات ومسارات `Answers` و`Moderation` وإخراج إرسال الإشعارات لما بعد التزام المعاملة (`LAR-01`, `PERF-04`, `SOLID-02`, `TEST-01`).
  - [ ] **٧.٩** تهجير فهارس أداء PostgreSQL الإضافية وتحسين `DeactivateOrAnonymizeUser` والبحث والتحقق (`PERF-01`, `PERF-02`, `PERF-05`, `VAL-01`, `DRY-06`, `DRY-07`).

| `ADR-18` | حصر مسارات `/dbml` بالكامل في البيئة المحلية `local` فقط مع تعقيم `PDO DSN` | إغلاق ثغرة `SSRF` وكشف ملفات النظام ومخطط الإنتاج نهائياً | معتمد ومنفَّذ |
| `ADR-19` | اعتماد `Laravel Sanctum` (`statefulApi` + `HasApiTokens`) وشرط `verified` على `/api/v1` | دعم واجهة المتصفح الحالية وتطبيقات الجوال والعملاء الخارجيين مستقبلاً | معتمد ومنفَّذ |
| `ADR-20` | تركيب `AnswerResource` و`CommentResource` و`TagResource` في `QuestionDetailResource` | إلغاء تكرار تحويل `JSON` مع بقاء عدد الاستعلامات الإضافية صفراً | معتمد ومنفَّذ |
| `ADR-21` | توحيد استثناءات النطاق تحت `DomainHttpException` لمعالجة `JSON` و`Inertia` معاً | منع انهيار `HTTP 500` في المتصفح وتوحيد قالب الاستثناءات الستة | معتمد ومنفَّذ |
| `ADR-22` | بناء منظومة `bayan:benchmark` بقاعدة بيانات مؤقتة معزولة `bayan_benchmark` وتوليد حتمي عبر `setseed` و`generate_series` ثم `DROP DATABASE WITH (FORCE)` | اختبار زمن الاستجابة على `12.61` مليون صف عبر البحث الرباعي والإشراف في ثوانٍ مع استرداد `100%` من مساحة القرص وعدم تلويث `bayan` أو مخالفة حدود `LayerArchitectureTest` | معتمد وقيد التنفيذ |
| `ADR-23` | فصل مرحلة استكمال الـ Answer لدى الكاتب عن الـ Moderation Queue عبر عمود `submitted_for_review_at` مع بقاء `ContentStatus::Pending` | تمكين حفظ الـ Answer مع أو بدون خطوات منهجية الاستدلال وتعديلها بحرية في صفحة السؤال وصفحة `My Submissions` حتى اعتمادها من الـ Admin ثم قفلها على مقترحات الـ Version | قيد التنفيذ (أُنجزت المرحلة ٨.١) |

- [ ] **المرحلة ٨ — دورة حياة استكمال الـ Answer وإرسالها إلى الـ Moderation Queue (`Unapproved Answer Completion & Review Submission`):**
  - [x] **٨.١** إضافة عمود `submitted_for_review_at` والفهرس المركب على `answers` وتحديث `Answer` و`AnswerFactory` و`AnswerPolicy` وإضافة `ApprovedAnswerImmutableException`.
  - [ ] **٨.٢** تحديث `SubmitAnswer` و`PublishOfficialAnswer` وبناء `UpdateUnapprovedAnswer` و`SubmitAnswerForReview` وحصر الـ Moderation Queue على الـ Answers المرسَلة للمراجعة.
  - [ ] **٨.٣** بناء `UpdateUnapprovedAnswerRequest` و`OwnAnswerSubmissionResource` وتحديث الـ Controllers والـ Read Services ومسارات `web.php` و`api.php` وتوليد `Wayfinder`.
  - [ ] **٨.٤** بناء واجهة تعديل وإكمال الرد وButton الإرسال للمراجعة في كلٍّ من صفحة السؤال وصفحة `My Submissions`.
  - [ ] **٨.٥** استكمال حزمة الـ Feature Tests واختبارات `Vitest` واجتياز كافة فحوص الجودة والمعمارية.
