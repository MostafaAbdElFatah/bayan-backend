<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ExtendedTaxonomySeeder extends Seeder
{
    /**
     * Seed 32 hierarchical categories (Question & Answer trees) and 45 tags across 6 active languages.
     *
     * Preserves TaxonomySeeder's standalone output so existing foundation assertions remain intact.
     */
    public function run(): void
    {
        if (! Language::query()->where('code', 'ar')->exists()) {
            $this->call(LanguageSeeder::class);
        }

        if (! Category::query()->where('slug', 'creed-and-faith')->exists()) {
            $this->call(TaxonomySeeder::class);
        }

        /** @var array<string, int> $languageIds */
        $languageIds = Language::query()
            ->whereIn('code', ['ar', 'en', 'fr', 'tr', 'ur', 'id'])
            ->pluck('id', 'code')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $translatorId = (int) (User::query()->where('email', 'translator@bayan.local')->value('id')
            ?? User::query()->where('is_active', true)->orderBy('id')->value('id'));

        $reviewerId = (int) (User::query()->where('email', 'reviewer@bayan.local')->value('id')
            ?? $translatorId);

        DB::transaction(function () use ($languageIds, $translatorId, $reviewerId): void {
            $this->seedCategories($languageIds, $translatorId, $reviewerId);
            $this->seedTags($languageIds, $translatorId, $reviewerId);
        });
    }

    /**
     * @param  array<string, int>  $languageIds
     */
    private function seedCategories(array $languageIds, int $translatorId, int $reviewerId): void
    {
        $definitions = $this->categoryDefinitions();
        $now = now();

        $roots = array_values(array_filter(
            $definitions,
            static fn (array $item): bool => $item['parent'] === null,
        ));

        foreach ($roots as $root) {
            Category::query()->updateOrCreate(
                ['slug' => $root['slug']],
                [
                    'parent_id' => null,
                    'type' => $root['type'],
                ],
            );
        }

        /** @var array<string, int> $slugIds */
        $slugIds = Category::query()
            ->pluck('id', 'slug')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $children = array_values(array_filter(
            $definitions,
            static fn (array $item): bool => $item['parent'] !== null,
        ));

        foreach ($children as $child) {
            $parentSlug = (string) $child['parent'];
            $category = Category::query()->updateOrCreate(
                ['slug' => $child['slug']],
                [
                    'parent_id' => $slugIds[$parentSlug] ?? null,
                    'type' => $child['type'],
                ],
            );
            $slugIds[$child['slug']] = $category->id;
        }

        $translationRows = [];

        foreach ($definitions as $index => $definition) {
            $categoryId = $slugIds[$definition['slug']] ?? null;

            if ($categoryId === null) {
                continue;
            }

            foreach ($definition['translations'] as $code => $translation) {
                if (! isset($languageIds[$code])) {
                    continue;
                }

                $isPendingSample = $code === 'id' && $index % 11 === 10;
                $status = $isPendingSample ? ContentStatus::Pending->value : ContentStatus::Approved->value;

                $translationRows[] = [
                    'category_id' => $categoryId,
                    'language_id' => $languageIds[$code],
                    'name' => $translation['name'],
                    'description' => $translation['description'],
                    'status' => $status,
                    'translated_by' => $translatorId,
                    'reviewed_by' => $isPendingSample ? null : $reviewerId,
                    'reviewed_at' => $isPendingSample ? null : $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($translationRows !== []) {
            DB::table('category_translations')->upsert(
                $translationRows,
                ['category_id', 'language_id'],
                ['name', 'description', 'status', 'translated_by', 'reviewed_by', 'reviewed_at', 'updated_at'],
            );
        }
    }

    /**
     * @param  array<string, int>  $languageIds
     */
    private function seedTags(array $languageIds, int $translatorId, int $reviewerId): void
    {
        $definitions = $this->tagDefinitions();
        $now = now();

        $tagRows = array_map(
            static fn (array $definition): array => [
                'slug' => $definition['slug'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $definitions,
        );

        DB::table('tags')->upsert($tagRows, ['slug'], ['updated_at']);

        /** @var array<string, int> $tagIdsBySlug */
        $tagIdsBySlug = Tag::query()
            ->pluck('id', 'slug')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $translationRows = [];

        foreach ($definitions as $index => $definition) {
            $tagId = $tagIdsBySlug[$definition['slug']] ?? null;

            if ($tagId === null) {
                continue;
            }

            foreach ($definition['translations'] as $code => $name) {
                if (! isset($languageIds[$code])) {
                    continue;
                }

                $isPendingSample = $code === 'id' && $index % 15 === 14;
                $isRejectedSample = $code === 'fr' && $index === 43;

                $status = match (true) {
                    $isPendingSample => ContentStatus::Pending->value,
                    $isRejectedSample => ContentStatus::Rejected->value,
                    default => ContentStatus::Approved->value,
                };

                $translationRows[] = [
                    'tag_id' => $tagId,
                    'language_id' => $languageIds[$code],
                    'name' => $name,
                    'status' => $status,
                    'translated_by' => $translatorId,
                    'reviewed_by' => $isPendingSample ? null : $reviewerId,
                    'reviewed_at' => $isPendingSample ? null : $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($translationRows !== []) {
            DB::table('tag_translations')->upsert(
                $translationRows,
                ['tag_id', 'language_id'],
                ['name', 'status', 'translated_by', 'reviewed_by', 'reviewed_at', 'updated_at'],
            );
        }
    }

    /**
     * @return list<array{
     *     slug: string,
     *     parent: string|null,
     *     type: CategoryType,
     *     translations: array<string, array{name: string, description: string}>
     * }>
     */
    private function categoryDefinitions(): array
    {
        return [
            // === QUESTION CATEGORIES (24: 6 roots + 18 children) ===
            [
                'slug' => 'creed-and-faith',
                'parent' => null,
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'العقيدة والإيمان', 'description' => 'الأسئلة المتعلقة بأصول الإيمان والتوحيد وبراهين العقيدة.'],
                    'en' => ['name' => 'Creed & Faith', 'description' => 'Questions concerning foundational beliefs and monotheism.'],
                    'fr' => ['name' => 'Dogme et Foi', 'description' => 'Questions relatives aux fondements de la foi et du monothéisme.'],
                    'tr' => ['name' => 'Akide ve İman', 'description' => 'İman esasları ve tevhid delilleriyle ilgili temel sorular.'],
                    'ur' => ['name' => 'عقیدہ اور ایمان', 'description' => 'اصولِ ایمان اور توحید سے متعلق بنیادی سوالات۔'],
                    'id' => ['name' => 'Akidah & Keimanan', 'description' => 'Pertanyaan seputar dasar-dasar keimanan dan tauhid.'],
                ],
            ],
            [
                'slug' => 'existence-of-god',
                'parent' => 'creed-and-faith',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'وجود الله', 'description' => 'شبهات وأدلة وجود الخالق واجب الوجود وصفاته.'],
                    'en' => ['name' => 'Existence of God', 'description' => 'Doubts and arguments regarding the existence and attributes of God.'],
                    'fr' => ['name' => 'Existence de Dieu', 'description' => 'Preuves rationnelles et objections sur l’existence du Créateur.'],
                    'tr' => ['name' => 'Allah’ın Varlığı', 'description' => 'Yaratıcının varlığına dair aklî deliller ve şüphelerin tahlili.'],
                    'ur' => ['name' => 'وجودِ باری تعالیٰ', 'description' => 'خالق کے وجود اور صفات سے متعلق دلائل اور شبہات۔'],
                    'id' => ['name' => 'Eksistensi Tuhan', 'description' => 'Dalil rasional dan keraguan terkait keberadaan Sang Pencipta.'],
                ],
            ],
            [
                'slug' => 'divine-attributes',
                'parent' => 'creed-and-faith',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'الصفات الإلهية والتنزيه', 'description' => 'مباحث الكمال الإلهي والعلم والقدرة والحكمة وتنزيه الخالق عن النقص.'],
                    'en' => ['name' => 'Divine Attributes & Transcendence', 'description' => 'Inquiries into divine omniscience, omnipotence, wisdom, and transcendence.'],
                    'fr' => ['name' => 'Attributs Divins', 'description' => 'Études sur la perfection divine, la sagesse et la transcendance.'],
                    'tr' => ['name' => 'İlahî Sıfatlar ve Tenzih', 'description' => 'İlahî ilim, kudret, hikmet ve tenzih meseleleri.'],
                    'ur' => ['name' => 'صفاتِ الٰہیہ اور تنزیہ', 'description' => 'علم، قدرت، حکمتِ الٰہی اور کمالِ ذات کے مباحث۔'],
                    'id' => ['name' => 'Sifat-Sifat Ilahi', 'description' => 'Kajian kesempurnaan ilmu, kuasa, dan hikmah Tuhan.'],
                ],
            ],
            [
                'slug' => 'prophethood-and-revelation',
                'parent' => 'creed-and-faith',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'النبوات والوحي', 'description' => 'إمكان الوحي العقلي ودلائل صدق النبوة ومعايير تمييز الرسالة الإلهية.'],
                    'en' => ['name' => 'Prophethood & Revelation', 'description' => 'Rational possibility of revelation and criteria verifying prophetic claims.'],
                    'fr' => ['name' => 'Prophétie et Révélation', 'description' => 'Possibilité rationnelle de la révélation et preuves de véracité prophétique.'],
                    'tr' => ['name' => 'Nübüvvet ve Vahiy', 'description' => 'Vahyin imkânı ve peygamberliğin doğruluk delilleri.'],
                    'ur' => ['name' => 'نبوت اور وحی', 'description' => 'وحی کا عقلی امکان اور دلائلِ نبوت کا تحقیقی جائزہ۔'],
                    'id' => ['name' => 'Kenabian & Wahyu', 'description' => 'Kemungkinan rasional wahyu dan bukti kebenaran kenabian.'],
                ],
            ],
            [
                'slug' => 'destiny-and-human-agency',
                'parent' => 'creed-and-faith',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'القضاء والقدر وحرية الإرادة', 'description' => 'العلاقة بين العلم الإلهي المسبق واختيار الإنسان ومسؤوليته الأخلاقية.'],
                    'en' => ['name' => 'Divine Decree & Human Agency', 'description' => 'Reconciling divine foreknowledge with human choice and moral accountability.'],
                    'fr' => ['name' => 'Destin et Libre Arbitre', 'description' => 'Articulation entre prescience divine et responsabilité morale humaine.'],
                    'tr' => ['name' => 'Kader ve İnsan İradesi', 'description' => 'İlahî ilim ile insanın cüz’î iradesi ve sorumluluğu arasındaki denge.'],
                    'ur' => ['name' => 'قضا و قدر اور انسانی ارادہ', 'description' => 'علمِ الٰہی اور انسانی اختیار و اخلاقی ذمہ داری کا تعلق۔'],
                    'id' => ['name' => 'Takdir & Kehendak Bebas', 'description' => 'Hubungan ilmu Tuhan dengan pilihan serta tanggung jawab manusia.'],
                ],
            ],
            [
                'slug' => 'philosophy-and-epistemology',
                'parent' => null,
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'الفلسفة والمعرفة', 'description' => 'قضايا المنطق ونظرية المعرفة وفلسفة العلوم ومصادر اليقين.'],
                    'en' => ['name' => 'Philosophy & Epistemology', 'description' => 'Topics on logic, epistemology, and scientific reasoning.'],
                    'fr' => ['name' => 'Philosophie et Épistémologie', 'description' => 'Logique, théorie de la connaissance et philosophie des sciences.'],
                    'tr' => ['name' => 'Felsefe ve Bilgi Teorisi', 'description' => 'Mantık, epistemoloji ve bilimsel akıl yürütme konuları.'],
                    'ur' => ['name' => 'فلسفہ اور نظریۂ علم', 'description' => 'منطق، مصادرِ علم اور فلسفۂ سائنس کے مباحث۔'],
                    'id' => ['name' => 'Filsafat & Epistemologi', 'description' => 'Topik logika, teori pengetahuan, dan penalaran ilmiah.'],
                ],
            ],
            [
                'slug' => 'sources-of-knowledge',
                'parent' => 'philosophy-and-epistemology',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'مصادر المعرفة واليقين', 'description' => 'تكامل الحس والعقل والخبر الصادق في بناء المعرفة اليقينية.'],
                    'en' => ['name' => 'Sources of Knowledge & Certainty', 'description' => 'Integrating sense perception, reason, and reliable testimony.'],
                    'fr' => ['name' => 'Sources de la Connaissance', 'description' => 'Complémentarité des sens, de la raison et du témoignage fiable.'],
                    'tr' => ['name' => 'Bilgi Kaynakları ve Yakîn', 'description' => 'Duyu, akıl ve sadık haberin kesin bilgi inşasındaki rolü.'],
                    'ur' => ['name' => 'مصادرِ علم اور یقین', 'description' => 'حواس، عقل اور خبرِ صادق کا علمی تکامل۔'],
                    'id' => ['name' => 'Sumber Pengetahuan', 'description' => 'Integrasi pancaindra, akal sehat, dan kesaksian tepercaya.'],
                ],
            ],
            [
                'slug' => 'philosophy-of-science',
                'parent' => 'philosophy-and-epistemology',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'فلسفة العلوم وحدود التجربة', 'description' => 'طبيعة النظريات العلمية وقابلية التخطئة والفرق بين العلم والنزعة العلمية.'],
                    'en' => ['name' => 'Philosophy of Science', 'description' => 'Scientific models, falsifiability, and distinguishing science from scientism.'],
                    'fr' => ['name' => 'Philosophie des Sciences', 'description' => 'Modèles scientifiques, réfutabilité et critique du scientisme.'],
                    'tr' => ['name' => 'Bilim Felsefesi', 'description' => 'Bilimsel kuramların doğası, yanlışlanabilirlik ve bilimcilik eleştirisi.'],
                    'ur' => ['name' => 'فلسفۂ سائنس', 'description' => 'سائنسی نظریات کی حدود اور سائنٹزم کا تنقیدی مطالعہ۔'],
                    'id' => ['name' => 'Filsafat Sains', 'description' => 'Batas metode empiris, falsifiabilitas, dan kritik saintisme.'],
                ],
            ],
            [
                'slug' => 'formal-logic-and-fallacies',
                'parent' => 'philosophy-and-epistemology',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'المنطق والمغالطات الاستدلالية', 'description' => 'قواعد الاستنباط الصحيح وكشف المغالطات الصورية والموضوعية في الجدل المعاصر.'],
                    'en' => ['name' => 'Formal Logic & Logical Fallacies', 'description' => 'Principles of valid inference and diagnosing contemporary logical fallacies.'],
                    'fr' => ['name' => 'Logique et Sophismes', 'description' => 'Règles de déduction valide et détection des sophismes argumentatifs.'],
                    'tr' => ['name' => 'Mantık ve Safsatalar', 'description' => 'Doğru çıkarım kuralları ve çağdaş tartışmalardaki mantık hataları.'],
                    'ur' => ['name' => 'منطق اور استدلالی مغالطے', 'description' => 'صحیح استنباط کے اصول اور معاصر مغالطوں کی نشاندہی۔'],
                    'id' => ['name' => 'Logika & Sesat Pikir', 'description' => 'Kaidah deduksi valid dan analisis kesesatan berpikir.'],
                ],
            ],
            [
                'slug' => 'mind-and-consciousness',
                'parent' => 'philosophy-and-epistemology',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'فلسفة العقل والوعي الإنساني', 'description' => 'معضلة الوعي الصعبة وحدود التفسير المادي الاختزالي للإدراك والقصدية.'],
                    'en' => ['name' => 'Mind & Human Consciousness', 'description' => 'The hard problem of consciousness and limits of reductive physicalism.'],
                    'fr' => ['name' => 'Esprit et Conscience', 'description' => 'Le problème difficile de la conscience face au réductionnisme matériel.'],
                    'tr' => ['name' => 'Zihin ve Bilinç Felsefesi', 'description' => 'Bilincin zor problemi ve indirgemeci materyalizmin sınırları.'],
                    'ur' => ['name' => 'فلسفۂ ذہن اور انسانی شعور', 'description' => 'شعور کی ماہیت اور مادی تقلیل پسندی کی حدود۔'],
                    'id' => ['name' => 'Filsafat Pikiran & Kesadaran', 'description' => 'Masalah kesadaran manusia dan batas materialisme reduktif.'],
                ],
            ],
            [
                'slug' => 'quranic-and-hadith-sciences',
                'parent' => null,
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'علوم الوحيين وتوثيق النصوص', 'description' => 'دراسات حفظ القرآن الكريم وإعجازه ومناهج المحدثين في نقد الأسانيد والمتون.'],
                    'en' => ['name' => 'Quranic & Hadith Sciences', 'description' => 'Textual preservation, Quranic inimitability, and Hadith verification methodologies.'],
                    'fr' => ['name' => 'Sciences du Coran et du Hadith', 'description' => 'Préservation textuelle, inimitabilité coranique et critique des chaînes de transmission.'],
                    'tr' => ['name' => 'Kur’ân ve Hadis İlimleri', 'description' => 'Metin muhafazası, i’câzü’l-Kur’ân ve isnad-metin tenkidi usulleri.'],
                    'ur' => ['name' => 'علومِ قرآن و حدیث', 'description' => 'حفظِ متن، اعجازِ قرآن اور نقدِ اسناد و متون کے مناہج۔'],
                    'id' => ['name' => 'Ulumul Quran & Hadis', 'description' => 'Preservasi teks wahyu, kemukjizatan Al-Quran, dan kritik sanad.'],
                ],
            ],
            [
                'slug' => 'quranic-inimitability',
                'parent' => 'quranic-and-hadith-sciences',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'إعجاز القرآن البياني والتشريعي', 'description' => 'دلائل النظم القرآني الفريد واتساق التشريع ومخاطبة الفطرة والعقل.'],
                    'en' => ['name' => 'Quranic Linguistic & Legislative Inimitability', 'description' => 'Rhetorical coherence, structural uniqueness, and legislative harmony of the Quran.'],
                    'fr' => ['name' => 'Inimitabilité du Coran', 'description' => 'Cohérence rhétorique, structure unique et harmonie législative coranique.'],
                    'tr' => ['name' => 'Kur’ân’ın Beyânî ve Teşriî İ’câzı', 'description' => 'Kur’ân nazmının eşsizliği ve teşriî bütünlüğü.'],
                    'ur' => ['name' => 'اعجازِ قرآن: بیانی و تشریعی', 'description' => 'نظمِ قرآنی کی انفرادیت اور تشریعی ہم آہنگی کے دلائل۔'],
                    'id' => ['name' => 'Kemukjizatan Bahasa & Syariat Quran', 'description' => 'Keindahan susunan bahasa dan keselarasan hukum Al-Quran.'],
                ],
            ],
            [
                'slug' => 'textual-preservation',
                'parent' => 'quranic-and-hadith-sciences',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'التواتر والمخطوطات وحفظ النص', 'description' => 'تاريخ الجمع العثماني والمخطوطات المبكرة وتواتر القراءات السبع والعشر.'],
                    'en' => ['name' => 'Mass Transmission & Early Manuscripts', 'description' => 'Oral tawatur, Uthmanic codices, and radiocarbon-dated early manuscripts.'],
                    'fr' => ['name' => 'Transmission Mutawatir et Manuscrits', 'description' => 'Transmission orale de masse et étude des manuscrits anciens.'],
                    'tr' => ['name' => 'Tevâtür ve Erken Dönem Yazmaları', 'description' => 'Şifahî tevâtür, Mushaf tarihi ve erken dönem el yazmaları.'],
                    'ur' => ['name' => 'تواتر اور قدیم مخطوطات', 'description' => 'شفوی تواتر، مصحفِ عثمانی اور قدیم قرآنی مخطوطات کی تحقیق۔'],
                    'id' => ['name' => 'Mutawatir & Manuskrip Awal', 'description' => 'Transmisi mutawatir lisan dan kajian manuskrip kuno.'],
                ],
            ],
            [
                'slug' => 'hadith-criticism-methodology',
                'parent' => 'quranic-and-hadith-sciences',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'منهج النقد الحديثي وعلم العلل', 'description' => 'شروط الحديث الصحيح وعلوم الجرح والتعديل وكشف العلل الخفية والمقارنة بين الروايات.'],
                    'en' => ['name' => 'Hadith Criticism & Ilal Methodology', 'description' => 'Narrator reliability, chain continuity, cross-corroboration, and hidden defect detection.'],
                    'fr' => ['name' => 'Méthodologie Critique du Hadith', 'description' => 'Fiabilité des transmetteurs, continuité de l’isnad et détection des défauts subtils.'],
                    'tr' => ['name' => 'Hadis Tenkidi ve İlel İlmi', 'description' => 'Râvi güvenilirliği, sened muttasıllığı ve gizli illetlerin tespiti.'],
                    'ur' => ['name' => 'منہجِ نقدِ حدیث اور علمِ علل', 'description' => 'شرائطِ صحت، جرح و تعدیل اور عللِ خفیہ کی معرفت۔'],
                    'id' => ['name' => 'Metodologi Kritik Hadis', 'description' => 'Verifikasi perawi, kesinambungan sanad, dan deteksi ilat hadis.'],
                ],
            ],
            [
                'slug' => 'hermeneutics-and-contextual-exegesis',
                'parent' => 'quranic-and-hadith-sciences',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'أصول التفسير وفهم السياق', 'description' => 'ضوابط التأويل اللغوي والأصولي ومخاطر القراءة التجزيئية خارج السياق.'],
                    'en' => ['name' => 'Principles of Exegesis & Contextual Reading', 'description' => 'Linguistic canons of interpretation and avoiding decontextualized readings.'],
                    'fr' => ['name' => 'Principes d’Exégèse et Contexte', 'description' => 'Règles linguistiques d’interprétation et prévention des lectures hors contexte.'],
                    'tr' => ['name' => 'Tefsir Usulü ve Bağlamsal Okuma', 'description' => 'Dilbilimsel yorum kaideleri ve bağlam dışı okumaların reddi.'],
                    'ur' => ['name' => 'اصولِ تفسیر اور سیاق و سباق', 'description' => 'لغوی و اصولی ضوابط اور سیاق سے ہٹ کر تشریح کا رد۔'],
                    'id' => ['name' => 'Ushul Tafsir & Pemahaman Konteks', 'description' => 'Kaidah penafsiran bahasa dan bahaya pembacaan parsial.'],
                ],
            ],
            [
                'slug' => 'ethics-and-social-thought',
                'parent' => null,
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'الأخلاق ومقاصد التشريع', 'description' => 'الأساس الفلسفي والديني للقيم الأخلاقية والعدل وكرامة الإنسان ومشكلة الشر.'],
                    'en' => ['name' => 'Ethics, Theodicy & Maqasid', 'description' => 'Foundations of moral values, human dignity, higher legislative objectives, and theodicy.'],
                    'fr' => ['name' => 'Éthique, Théodicée et Maqasid', 'description' => 'Fondements des valeurs morales, dignité humaine et finalités de la loi.'],
                    'tr' => ['name' => 'Ahlâk, Teodise ve Makâsıd', 'description' => 'Ahlâkî değerlerin temeli, insan onuru ve şeriatın yüksek gayeleri.'],
                    'ur' => ['name' => 'اخلاقیات اور مقاصدِ شریعت', 'description' => 'اخلاقی اقدار کی بنیاد، انسانی تکریم اور مسئلۂ شر کا حل۔'],
                    'id' => ['name' => 'Etika & Maqashid Syariah', 'description' => 'Landasan moralitas objektif, martabat manusia, dan tujuan syariat.'],
                ],
            ],
            [
                'slug' => 'moral-foundations',
                'parent' => 'ethics-and-social-thought',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'تأسيس الأخلاق الموضوعية', 'description' => 'لماذا تفتقر النسبية المادية إلى معيار أخلاقي ملزم خارج الوحي والفطرة؟'],
                    'en' => ['name' => 'Foundations of Objective Morality', 'description' => 'Why secular relativism struggles to ground binding universal moral obligations.'],
                    'fr' => ['name' => 'Fondements de la Morale Objective', 'description' => 'Limites du relativisme face aux obligations morales universelles.'],
                    'tr' => ['name' => 'Objektif Ahlâkın Temelleri', 'description' => 'Ahlâkî bağlayıcılığın temellendirilmesinde vahiy ve fıtratın rolü.'],
                    'ur' => ['name' => 'معروضی اخلاقیات کی بنیاد', 'description' => 'اخلاقی پابندی اور عالمگیر اقدار کی عقلی و دینی اساس۔'],
                    'id' => ['name' => 'Fondasi Moralitas Objektif', 'description' => 'Mengapa nilai moral universal membutuhkan landasan transenden.'],
                ],
            ],
            [
                'slug' => 'problem-of-evil-and-suffering',
                'parent' => 'ethics-and-social-thought',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'مشكلة الشر وحكمة الابتلاء', 'description' => 'تحليل شبهة وجود الألم والشر في العالم في ضوء الحكمة الإلهية ودار الاختبار.'],
                    'en' => ['name' => 'Problem of Evil & Divine Wisdom', 'description' => 'Analyzing suffering and moral evil through divine wisdom and moral testing.'],
                    'fr' => ['name' => 'Problème du Mal et Sagesse Divine', 'description' => 'Analyse de la souffrance à la lumière de la sagesse divine et de l’épreuve.'],
                    'tr' => ['name' => 'Kötülük Problemi ve İmtihan Hikmeti', 'description' => 'Acı ve kötülük meselesinin ilahî hikmet ışığında tahlili.'],
                    'ur' => ['name' => 'مسئلۂ شر اور حکمتِ ابتلا', 'description' => 'کائنات میں دکھ اور آزمائش کی حکمتِ الٰہی کی روشنی میں توجیہ۔'],
                    'id' => ['name' => 'Masalah Kejahatan & Hikmah Ujian', 'description' => 'Analisis penderitaan dunia dalam terang hikmah Ilahi.'],
                ],
            ],
            [
                'slug' => 'bioethics-and-modern-medicine',
                'parent' => 'ethics-and-social-thought',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'الأخلاقيات الحيوية والطبية المعاصرة', 'description' => 'ضوابط الهندسة الوراثية وحفظ النفس والكرامة الإنسانية في التطبيقات الطبية الحديثة.'],
                    'en' => ['name' => 'Contemporary Bioethics & Medicine', 'description' => 'Ethical frameworks for genetic engineering, preservation of life, and medical dignity.'],
                    'fr' => ['name' => 'Bioéthique et Médecine Moderne', 'description' => 'Cadres éthiques pour la génétique, la préservation de la vie et la dignité médicale.'],
                    'tr' => ['name' => 'Biyoetik ve Çağdaş Tıp', 'description' => 'Genetik mühendisliği ve canın korunması ilkeleri çerçevesinde tıp etiği.'],
                    'ur' => ['name' => 'جدید طبی اخلاقیات', 'description' => 'جینیاتی تحقیق اور حفظِ نفس کے مقاصدی ضوابط۔'],
                    'id' => ['name' => 'Bioetika & Kedokteran Modern', 'description' => 'Prinsip etika rekayasa genetika dan penjagaan jiwa manusia.'],
                ],
            ],
            [
                'slug' => 'history-and-civilization',
                'parent' => null,
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'التاريخ والحضارة ونقد الاستشراق', 'description' => 'فلسفة العمران والإسهام العلمي للحضارة الإسلامية وتمحيص السرديات الاستشراقية.'],
                    'en' => ['name' => 'History, Civilization & Orientalism Critique', 'description' => 'Islamic scientific heritage, historiography, and critical review of Orientalist narratives.'],
                    'fr' => ['name' => 'Histoire, Civilisation et Critique de l’Orientalisme', 'description' => 'Héritage scientifique islamique et examen critique des récits orientalistes.'],
                    'tr' => ['name' => 'Tarih, Medeniyet ve Oryantalizm Eleştirisi', 'description' => 'İslâm bilim mirası, tarih metodolojisi ve şarkiyatçılık tenkidi.'],
                    'ur' => ['name' => 'تاریخ، تہذیب اور نقدِ استشراق', 'description' => 'اسلامی سائنسی ورثہ، فلسفۂ تاریخ اور استشراقی بیانیوں کا جائزہ۔'],
                    'id' => ['name' => 'Sejarah, Peradaban & Kritik Orientalisme', 'description' => 'Warisan sains Islam dan tinjauan kritis narasi orientalis.'],
                ],
            ],
            [
                'slug' => 'islamic-scientific-heritage',
                'parent' => 'history-and-civilization',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'الإسهام العلمي والمنهج التجريبي التراثي', 'description' => 'تأسيس المنهج التجريبي في البصريات والطب والفلك والرياضيات لدى علماء الحضارة الإسلامية.'],
                    'en' => ['name' => 'Islamic Scientific & Empirical Heritage', 'description' => 'Pioneering empirical methods in optics, medicine, astronomy, and algebra.'],
                    'fr' => ['name' => 'Héritage Scientifique et Empirique', 'description' => 'Contributions pionnières en optique, médecine, astronomie et algèbre.'],
                    'tr' => ['name' => 'İslâm Bilim ve Deneysel Mirası', 'description' => 'Optik, tıp, astronomi ve cebirde deneysel yöntemin öncüleri.'],
                    'ur' => ['name' => 'اسلامی سائنسی و تجرباتی ورثہ', 'description' => 'بصریات، طب، فلکیات اور الجبرا میں تجرباتی منہج کی تاسیس۔'],
                    'id' => ['name' => 'Warisan Sains & Metode Empiris Islam', 'description' => 'Kontribusi perintis dalam optik, kedokteran, astronomi, dan aljabar.'],
                ],
            ],
            [
                'slug' => 'orientalism-and-historical-narratives',
                'parent' => 'history-and-civilization',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'نقد المناهج الاستشراقية في التاريخ', 'description' => 'تفكيك التحيزات المنهجية والإسقاطات الأيديولوجية في قراءة التاريخ الإسلامي المبكر.'],
                    'en' => ['name' => 'Critique of Orientalist Historiography', 'description' => 'Deconstructing methodological biases in revisionist accounts of early Islamic history.'],
                    'fr' => ['name' => 'Critique de l’Historiographie Orientaliste', 'description' => 'Analyse des biais méthodologiques dans les lectures révisionnistes.'],
                    'tr' => ['name' => 'Oryantalist Tarihyazımı Eleştirisi', 'description' => 'Erken dönem İslâm tarihi okumalarındaki metodolojik önyargıların tahlili.'],
                    'ur' => ['name' => 'استشراقی تاریخ نویسی کا تنقیدی جائزہ', 'description' => 'ابتدائی اسلامی تاریخ کے مطالعے میں منہجی تعصبات کی تحلیل۔'],
                    'id' => ['name' => 'Kritik Historiografi Orientalis', 'description' => 'Membongkar bias metodologis dalam kajian sejarah Islam awal.'],
                ],
            ],
            [
                'slug' => 'contemporary-doubts-and-worldviews',
                'parent' => null,
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'الرؤى الكونية والشبهات المعاصرة', 'description' => 'تحليل المادية والعلمانية والعدمية وتحديات الذكاء الاصطناعي للإنسان والمعنى.'],
                    'en' => ['name' => 'Contemporary Worldviews & Doubts', 'description' => 'Examining materialism, secularism, nihilism, and AI challenges to human meaning.'],
                    'fr' => ['name' => 'Visions du Monde Contemporaines', 'description' => 'Analyse du matérialisme, du nihilisme et des défis de l’intelligence artificielle.'],
                    'tr' => ['name' => 'Çağdaş Dünya Görüşleri ve Şüpheler', 'description' => 'Materyalizm, nihilizm ve yapay zekâ çağında anlam arayışı.'],
                    'ur' => ['name' => 'معاصر افکار اور شبہات', 'description' => 'مادیت، عدمیت اور مصنوعی ذہانت کے فکری چیلنجز کا تجزیہ۔'],
                    'id' => ['name' => 'Pandangan Dunia & Keraguan Kontemporer', 'description' => 'Telaah materialisme, nihilisme, dan tantangan kecerdasan buatan.'],
                ],
            ],
            [
                'slug' => 'artificial-intelligence-and-humanism',
                'parent' => 'contemporary-doubts-and-worldviews',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'الذكاء الاصطناعي وفرادة الإنسان', 'description' => 'الفرق الجوهري بين المعالجة الحسابية الرمزية والوعي الإنساني والتكليف الأخلاقي.'],
                    'en' => ['name' => 'Artificial Intelligence & Human Uniqueness', 'description' => 'Distinguishing statistical computation from genuine intentionality and moral agency.'],
                    'fr' => ['name' => 'Intelligence Artificielle et Singularité Humaine', 'description' => 'Différence entre calcul statistique, conscience réelle et responsabilité morale.'],
                    'tr' => ['name' => 'Yapay Zekâ ve İnsanın Özgünlüğü', 'description' => 'İstatistiksel hesaplama ile gerçek bilinç ve ahlâkî sorumluluk arasındaki fark.'],
                    'ur' => ['name' => 'مصنوعی ذہانت اور انسانی انفرادیت', 'description' => 'حسابی عمل اور حقیقی انسانی شعور و اخلاقی مکلفیت کا فرق۔'],
                    'id' => ['name' => 'Kecerdasan Buatan & Keunikan Manusia', 'description' => 'Perbedaan komputasi statistik dengan kesadaran dan agensi moral manusia.'],
                ],
            ],

            // === ANSWER CATEGORIES (8: 4 roots + 4 children) ===
            [
                'slug' => 'rational-arguments',
                'parent' => null,
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'الأدلة العقلية', 'description' => 'إجابات مبنية على الاستدلال العقلي والبرهان المنطقي الصارم.'],
                    'en' => ['name' => 'Rational Arguments', 'description' => 'Responses grounded in rational and logical inference.'],
                    'fr' => ['name' => 'Arguments Rationnels', 'description' => 'Réponses fondées sur la démonstration logique et rationnelle.'],
                    'tr' => ['name' => 'Aklî Deliller', 'description' => 'Aklî ve mantıkî çıkarıma dayalı sistematik cevaplar.'],
                    'ur' => ['name' => 'عقلی دلائل', 'description' => 'عقلی استدلال اور منطقی برہان پر مبنی جوابات۔'],
                    'id' => ['name' => 'Argumen Rasional', 'description' => 'Jawaban berbasis penalaran akal dan inferensi logis.'],
                ],
            ],
            [
                'slug' => 'cosmological-and-modal-proofs',
                'parent' => 'rational-arguments',
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'البراهين الكونية وبراهين الإمكان', 'description' => 'براهين الحدوث والإمكان والغائية والضبط الدقيق للكون.'],
                    'en' => ['name' => 'Cosmological & Modal Proofs', 'description' => 'Contingency, origination, teleological, and cosmic fine-tuning proofs.'],
                    'fr' => ['name' => 'Preuves Cosmologiques et Modales', 'description' => 'Preuves par la contingence, l’origine et le réglage fin cosmique.'],
                    'tr' => ['name' => 'Kozmolojik ve İmkân Delilleri', 'description' => 'Hudûs, imkân ve hassas ayar delillerine dayalı cevaplar.'],
                    'ur' => ['name' => 'کونیاتی اور امکانی براہین', 'description' => 'حدوث، امکان اور کائناتی نظمِ دقیق کے عقلی براہین۔'],
                    'id' => ['name' => 'Bukti Kosmologis & Modal', 'description' => 'Argumen kontingensi, keteraturan kosmik, dan teleologi.'],
                ],
            ],
            [
                'slug' => 'epistemic-refutations',
                'parent' => 'rational-arguments',
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'النقوض المعرفية وكشف التناقض الذاتي', 'description' => 'ردود تكشف التناقض الداخلي والمصادرة على المطلوب في الدعاوى التشكيكية.'],
                    'en' => ['name' => 'Epistemic Refutations & Self-Defeat Analysis', 'description' => 'Responses exposing internal incoherence and circularity in skeptical claims.'],
                    'fr' => ['name' => 'Réfutations Épistémiques', 'description' => 'Démonstrations d’incohérence interne des thèses sceptiques radicales.'],
                    'tr' => ['name' => 'Epistemik Reddiyeler', 'description' => 'Şüpheci iddialardaki iç çelişki ve kısır döngülerin tespiti.'],
                    'ur' => ['name' => 'معرفی نقوض اور داخلی تضاد کی تحلیل', 'description' => 'تشکیکی دعاوی کے داخلی تضاد کو واضح کرنے والے جوابات۔'],
                    'id' => ['name' => 'Refutasi Epistemik', 'description' => 'Analisis kontradiksi internal pada klaim skeptisisme radikal.'],
                ],
            ],
            [
                'slug' => 'textual-evidence',
                'parent' => null,
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'الأدلة النصية', 'description' => 'إجابات موثقة بالنصوص والمصادر المعتمدة والتحليل اللغوي.'],
                    'en' => ['name' => 'Textual Evidence', 'description' => 'Responses documented with primary textual sources.'],
                    'fr' => ['name' => 'Preuves Textuelles', 'description' => 'Réponses appuyées par les textes sources authentifiés.'],
                    'tr' => ['name' => 'Naklî ve Metinsel Deliller', 'description' => 'Temel kaynak metinlerle belgelendirilmiş cevaplar.'],
                    'ur' => ['name' => 'نصی و نقلی دلائل', 'description' => 'معتمد نصوص اور بنیادی مصادر سے مدلل جوابات۔'],
                    'id' => ['name' => 'Bukti Tekstual', 'description' => 'Jawaban terdokumentasi dengan rujukan teks primer otoritatif.'],
                ],
            ],
            [
                'slug' => 'canonical-scriptural-analysis',
                'parent' => 'textual-evidence',
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'التحليل البياني والأصولي للنصوص', 'description' => 'ردود تجمع موارد النص الواحد وتحلل دلالات الألفاظ في سياقها الأصولي.'],
                    'en' => ['name' => 'Canonical Linguistic & Usuli Analysis', 'description' => 'Holistic textual synthesis grounded in classical Arabic semantics and Usul.'],
                    'fr' => ['name' => 'Analyse Linguistique et Usuli', 'description' => 'Synthèse textuelle fondée sur la sémantique arabe et les principes d’Usul.'],
                    'tr' => ['name' => 'Beyânî ve Usûlî Metin Tahlili', 'description' => 'Klasik Arap dili belâgatı ve fıkıh usulü çerçevesinde metin analizi.'],
                    'ur' => ['name' => 'بیانی و اصولی تحلیلِ نصوص', 'description' => 'دلالاتِ الفاظ اور اصولی سیاق کی روشنی میں جامع تجزیہ۔'],
                    'id' => ['name' => 'Analisis Linguistik & Ushuli', 'description' => 'Sintesis teks berlandaskan semantik bahasa Arab dan kaidah ushul.'],
                ],
            ],
            [
                'slug' => 'isnad-and-manuscript-verification',
                'parent' => 'textual-evidence',
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'تحقيق الأسانيد والشواهد المخطوطة', 'description' => 'توثيق الروايات عبر شجرة الأسانيد ومقابلة النسخ الخطية المبكرة.'],
                    'en' => ['name' => 'Isnad & Manuscript Verification', 'description' => 'Authenticating reports via transmission chains and manuscript collation.'],
                    'fr' => ['name' => 'Vérification des Isnads et Manuscrits', 'description' => 'Authentification par chaînes de transmission et collation de manuscrits.'],
                    'tr' => ['name' => 'İsnad ve Yazma Eser Tahkiki', 'description' => 'Rivayet zincirleri ve erken nüsha karşılaştırmalarıyla tahkik.'],
                    'ur' => ['name' => 'تحقیقِ اسناد و مخطوطات', 'description' => 'سلاسلِ اسناد اور قدیم قلمی نسخوں کے تقابل پر مبنی تحقیق۔'],
                    'id' => ['name' => 'Verifikasi Sanad & Manuskrip', 'description' => 'Autentikasi riwayat melalui rantai sanad dan kolasi naskah.'],
                ],
            ],
            [
                'slug' => 'empirical-and-scientific-analysis',
                'parent' => null,
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'التحليل العلمي والتجريبي', 'description' => 'إجابات توظف المعطيات الفيزيائية والبيولوجية والإحصائية الموثقة بدقة منهجية.'],
                    'en' => ['name' => 'Empirical & Scientific Analysis', 'description' => 'Responses integrating peer-reviewed physical, biological, and statistical findings.'],
                    'fr' => ['name' => 'Analyse Empirique et Scientifique', 'description' => 'Réponses intégrant les données physiques, biologiques et statistiques vérifiées.'],
                    'tr' => ['name' => 'Deneysel ve Bilimsel Tahlil', 'description' => 'Fiziksel, biyolojik ve istatistiksel bulguları metodolojik titizlikle işleyen cevaplar.'],
                    'ur' => ['name' => 'سائنسی و تجرباتی تجزیہ', 'description' => 'طبیعیاتی، حیاتیاتی اور شماریاتی حقائق پر مشتمل منہجی جوابات۔'],
                    'id' => ['name' => 'Analisis Empiris & Ilmiah', 'description' => 'Jawaban berbasis temuan fisika, biologi, dan statistik terverifikasi.'],
                ],
            ],
            [
                'slug' => 'comparative-and-historical-synthesis',
                'parent' => null,
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'المقارنة الفكرية والتركيب التاريخي', 'description' => 'موازنات منهجية بين المدارس الفلسفية والحضارية مع التوثيق التاريخي المقارن.'],
                    'en' => ['name' => 'Comparative & Historical Synthesis', 'description' => 'Cross-tradition philosophical comparisons backed by primary historical records.'],
                    'fr' => ['name' => 'Synthèse Comparative et Historique', 'description' => 'Comparaisons philosophiques appuyées par les sources historiques primaires.'],
                    'tr' => ['name' => 'Mukayeseli ve Tarihsel Sentez', 'description' => 'Felsefî ekoller ve medeniyetler arası birincil kaynaklara dayalı mukayese.'],
                    'ur' => ['name' => 'تقابلی و تاریخی ترکیب', 'description' => 'فکری مکاتب اور تاریخی شواہد کا منہجی تقابلی مطالعہ۔'],
                    'id' => ['name' => 'Sintesis Komparatif & Historis', 'description' => 'Perbandingan lintas tradisi filsafat dengan bukti sejarah primer.'],
                ],
            ],
        ];
    }

    /**
     * @return list<array{slug: string, translations: array<string, string>}>
     */
    private function tagDefinitions(): array
    {
        return [
            ['slug' => 'causality', 'translations' => ['ar' => 'السببية', 'en' => 'Causality', 'fr' => 'Causalité', 'tr' => 'Nedensellik', 'ur' => 'سببیت', 'id' => 'Kausalitas']],
            ['slug' => 'epistemology', 'translations' => ['ar' => 'نظرية المعرفة', 'en' => 'Epistemology', 'fr' => 'Épistémologie', 'tr' => 'Epistemoloji', 'ur' => 'نظریۂ علم', 'id' => 'Epistemologi']],
            ['slug' => 'history', 'translations' => ['ar' => 'التاريخ', 'en' => 'History', 'fr' => 'Histoire', 'tr' => 'Tarih', 'ur' => 'تاریخ', 'id' => 'Sejarah']],
            ['slug' => 'ethics', 'translations' => ['ar' => 'الأخلاق', 'en' => 'Ethics', 'fr' => 'Éthique', 'tr' => 'Ahlâk', 'ur' => 'اخلاقیات', 'id' => 'Etika']],
            ['slug' => 'science', 'translations' => ['ar' => 'العلم', 'en' => 'Science', 'fr' => 'Science', 'tr' => 'Bilim', 'ur' => 'سائنس', 'id' => 'Sains']],
            ['slug' => 'contingency', 'translations' => ['ar' => 'الإمكان والوجوب', 'en' => 'Contingency', 'fr' => 'Contingence', 'tr' => 'İmkân ve Vücûb', 'ur' => 'امکان و وجوب', 'id' => 'Kontingensi']],
            ['slug' => 'fine-tuning', 'translations' => ['ar' => 'الضبط الدقيق', 'en' => 'Fine-Tuning', 'fr' => 'Réglage Fin', 'tr' => 'Hassas Ayar', 'ur' => 'نظمِ دقیق', 'id' => 'Penalaan Halus']],
            ['slug' => 'cosmology', 'translations' => ['ar' => 'علم الكونيات', 'en' => 'Cosmology', 'fr' => 'Cosmologie', 'tr' => 'Kozmoloji', 'ur' => 'علمِ کائنات', 'id' => 'Kosmologi']],
            ['slug' => 'free-will', 'translations' => ['ar' => 'حرية الإرادة', 'en' => 'Free Will', 'fr' => 'Libre Arbitre', 'tr' => 'Özgür İrade', 'ur' => 'آزادیٔ ارادہ', 'id' => 'Kehendak Bebas']],
            ['slug' => 'theodicy', 'translations' => ['ar' => 'الحكمة الإلهية', 'en' => 'Theodicy', 'fr' => 'Théodicée', 'tr' => 'İlahî Hikmet', 'ur' => 'حکمتِ الٰہی', 'id' => 'Hikmah Ilahi']],
            ['slug' => 'revelation', 'translations' => ['ar' => 'الوحي', 'en' => 'Revelation', 'fr' => 'Révélation', 'tr' => 'Vahiy', 'ur' => 'وحی', 'id' => 'Wahyu']],
            ['slug' => 'prophethood', 'translations' => ['ar' => 'النبوة', 'en' => 'Prophethood', 'fr' => 'Prophétie', 'tr' => 'Nübüvvet', 'ur' => 'نبوت', 'id' => 'Kenabian']],
            ['slug' => 'tawatur', 'translations' => ['ar' => 'التواتر', 'en' => 'Mass Transmission', 'fr' => 'Tawatur', 'tr' => 'Tevâtür', 'ur' => 'تواتر', 'id' => 'Mutawatir']],
            ['slug' => 'isnad', 'translations' => ['ar' => 'الإسناد', 'en' => 'Isnad Chains', 'fr' => 'Chaînes d’Isnad', 'tr' => 'İsnad Sistemi', 'ur' => 'اسناد', 'id' => 'Sanad']],
            ['slug' => 'manuscripts', 'translations' => ['ar' => 'المخطوطات', 'en' => 'Manuscripts', 'fr' => 'Manuscrits', 'tr' => 'El Yazmaları', 'ur' => 'مخطوطات', 'id' => 'Manuskrip']],
            ['slug' => 'maqasid', 'translations' => ['ar' => 'مقاصد الشريعة', 'en' => 'Maqasid al-Sharia', 'fr' => 'Maqasid', 'tr' => 'Makâsıdü’ş-Şerîa', 'ur' => 'مقاصدِ شریعت', 'id' => 'Maqashid Syariah']],
            ['slug' => 'scientism', 'translations' => ['ar' => 'النزعة العلموية', 'en' => 'Scientism', 'fr' => 'Scientisme', 'tr' => 'Bilimcilik', 'ur' => 'سائنٹزم', 'id' => 'Saintisme']],
            ['slug' => 'empiricism', 'translations' => ['ar' => 'التجريبية', 'en' => 'Empiricism', 'fr' => 'Empirisme', 'tr' => 'Deneycilik', 'ur' => 'تجربیت', 'id' => 'Empirisme']],
            ['slug' => 'rationalism', 'translations' => ['ar' => 'العقلانية', 'en' => 'Rationalism', 'fr' => 'Rationalisme', 'tr' => 'Akılcılık', 'ur' => 'عقلیت', 'id' => 'Rasionalisme']],
            ['slug' => 'logical-fallacies', 'translations' => ['ar' => 'المغالطات المنطقية', 'en' => 'Logical Fallacies', 'fr' => 'Sophismes Logiques', 'tr' => 'Mantık Hataları', 'ur' => 'منطقی مغالطے', 'id' => 'Sesat Pikir']],
            ['slug' => 'consciousness', 'translations' => ['ar' => 'الوعي الإنساني', 'en' => 'Consciousness', 'fr' => 'Conscience', 'tr' => 'Bilinç', 'ur' => 'انسانی شعور', 'id' => 'Kesadaran']],
            ['slug' => 'objective-morality', 'translations' => ['ar' => 'الأخلاق الموضوعية', 'en' => 'Objective Morality', 'fr' => 'Morale Objective', 'tr' => 'Objektif Ahlâk', 'ur' => 'معروضی اخلاقیات', 'id' => 'Moralitas Objektif']],
            ['slug' => 'relativism', 'translations' => ['ar' => 'النسبية الأخلاقية', 'en' => 'Moral Relativism', 'fr' => 'Relativisme', 'tr' => 'Görecelik', 'ur' => 'اضافیت پسندی', 'id' => 'Relativisme']],
            ['slug' => 'nihilism', 'translations' => ['ar' => 'العدمية', 'en' => 'Nihilism', 'fr' => 'Nihilisme', 'tr' => 'Nihilizm', 'ur' => 'عدمیت', 'id' => 'Nihilisme']],
            ['slug' => 'materialism', 'translations' => ['ar' => 'المادية الاختزالية', 'en' => 'Materialism', 'fr' => 'Matérialisme', 'tr' => 'Materyalizm', 'ur' => 'مادیت', 'id' => 'Materialisme']],
            ['slug' => 'secularism', 'translations' => ['ar' => 'العلمانية', 'en' => 'Secularism', 'fr' => 'Sécularisme', 'tr' => 'Sekülerizm', 'ur' => 'سیکولرازم', 'id' => 'Sekularisme']],
            ['slug' => 'orientalism', 'translations' => ['ar' => 'الاستشراق', 'en' => 'Orientalism', 'fr' => 'Orientalisme', 'tr' => 'Oryantalizm', 'ur' => 'استشراق', 'id' => 'Orientalisme']],
            ['slug' => 'linguistics', 'translations' => ['ar' => 'اللسانيات والبلاغة', 'en' => 'Linguistics & Rhetoric', 'fr' => 'Linguistique', 'tr' => 'Dilbilim ve Belâgat', 'ur' => 'لسانیات و بلاغت', 'id' => 'Linguistik']],
            ['slug' => 'hermeneutics', 'translations' => ['ar' => 'التأويل والسياق', 'en' => 'Hermeneutics', 'fr' => 'Herméneutique', 'tr' => 'Yorumbilim', 'ur' => 'اصولِ تاویل', 'id' => 'Hermeneutika']],
            ['slug' => 'bioethics', 'translations' => ['ar' => 'الأخلاقيات الحيوية', 'en' => 'Bioethics', 'fr' => 'Bioéthique', 'tr' => 'Biyoetik', 'ur' => 'حیاتیاتی اخلاقیات', 'id' => 'Bioetika']],
            ['slug' => 'ai-ethics', 'translations' => ['ar' => 'أخلاقيات الذكاء الاصطناعي', 'en' => 'AI Ethics', 'fr' => 'Éthique de l’IA', 'tr' => 'Yapay Zekâ Etiği', 'ur' => 'مصنوعی ذہانت کی اخلاقیات', 'id' => 'Etika AI']],
            ['slug' => 'civilization', 'translations' => ['ar' => 'فلسفة العمران', 'en' => 'Civilization Studies', 'fr' => 'Civilisation', 'tr' => 'Medeniyet Tasavvuru', 'ur' => 'فلسفۂ عمران', 'id' => 'Peradaban']],
            ['slug' => 'quantum-physics', 'translations' => ['ar' => 'فيزياء الكم والسببية', 'en' => 'Quantum Causality', 'fr' => 'Physique Quantique', 'tr' => 'Kuantum Nedenselliği', 'ur' => 'کوانٹم سببیت', 'id' => 'Fisika Kuantum']],
            ['slug' => 'philosophy-of-biology', 'translations' => ['ar' => 'فلسفة الأحياء', 'en' => 'Philosophy of Biology', 'fr' => 'Philosophie de la Biologie', 'tr' => 'Biyoloji Felsefesi', 'ur' => 'فلسفۂ حیاتیات', 'id' => 'Filsafat Biologi']],
            ['slug' => 'falsifiability', 'translations' => ['ar' => 'قابلية التخطئة', 'en' => 'Falsifiability', 'fr' => 'Réfutabilité', 'tr' => 'Yanlışlanabilirlik', 'ur' => 'قابلیتِ تردید', 'id' => 'Falsifiabilitas']],
            ['slug' => 'fitrah', 'translations' => ['ar' => 'الفطرة الإنسانية', 'en' => 'Innate Fitrah', 'fr' => 'Fitrah Innée', 'tr' => 'Fıtrat', 'ur' => 'فطرتِ انسانی', 'id' => 'Fitrah Manusia']],
            ['slug' => 'infinite-regress', 'translations' => ['ar' => 'امتناع التسلسل', 'en' => 'Infinite Regress', 'fr' => 'Régression Infinie', 'tr' => 'Teselsülün İبطالi', 'ur' => 'امتناعِ تسلسل', 'id' => 'Regresi Tak Hingga']],
            ['slug' => 'textual-criticism', 'translations' => ['ar' => 'النقد النصي', 'en' => 'Textual Criticism', 'fr' => 'Critique Textuelle', 'tr' => 'Metin Tenkidi', 'ur' => 'نقدِ متن', 'id' => 'Kritik Teks']],
            ['slug' => 'usul-al-fiqh', 'translations' => ['ar' => 'أصول الفقه', 'en' => 'Usul al-Fiqh', 'fr' => 'Usul al-Fiqh', 'tr' => 'Fıkıh Usulü', 'ur' => 'اصولِ فقہ', 'id' => 'Ushul Fikih']],
            ['slug' => 'human-dignity', 'translations' => ['ar' => 'الكرامة الإنسانية', 'en' => 'Human Dignity', 'fr' => 'Dignité Humaine', 'tr' => 'İnsan Onuru', 'ur' => 'تکریمِ انسان', 'id' => 'Martabat Manusia']],
            ['slug' => 'historiography', 'translations' => ['ar' => 'فلسفة التاريخ', 'en' => 'Historiography', 'fr' => 'Historiographie', 'tr' => 'Tarih Metodolojisi', 'ur' => 'فلسفۂ تاریخ', 'id' => 'Historiografi']],
            ['slug' => 'inimitability', 'translations' => ['ar' => 'الإعجاز البياني', 'en' => 'Quranic Inimitability', 'fr' => 'Inimitabilité', 'tr' => 'İ’câz', 'ur' => 'اعجازِ بیانی', 'id' => 'Kemukjizatan']],
            ['slug' => 'teleology', 'translations' => ['ar' => 'البرهان الغائي', 'en' => 'Teleology', 'fr' => 'Téléologie', 'tr' => 'Gâî Delil', 'ur' => 'غائی برہان', 'id' => 'Teleologi']],
            ['slug' => 'skepticism-critique', 'translations' => ['ar' => 'نقد السفسطة والتشكيك', 'en' => 'Skepticism Critique', 'fr' => 'Critique du Scepticisme', 'tr' => 'Şüphecilik Eleştirisi', 'ur' => 'نقدِ تشکیک', 'id' => 'Kritik Skeptisisme']],
            ['slug' => 'arabic-rhetoric', 'translations' => ['ar' => 'علم البيان والمعاني', 'en' => 'Arabic Rhetoric', 'fr' => 'Rhétorique Arabe', 'tr' => 'Arap Belâgatı', 'ur' => 'علمِ بیان و معانی', 'id' => 'Balaghah Arab']],
        ];
    }
}
