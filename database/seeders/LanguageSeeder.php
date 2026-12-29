<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Features\Languages\Models\Language;
use App\Shared\Enums\TextDirection;
use App\Shared\Localization\AvailableLanguageProvider;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    /**
     * Seed the initial active platform languages.
     * Arabic is the default language.
     */
    public function run(): void
    {
        $languages = [
            // Middle East
            [
                'code' => 'ar',
                'name' => 'العربية',
                'direction' => TextDirection::Rtl,
                'is_active' => true,
                'is_default' => true,
            ],
            [
                'code' => 'en',
                'name' => 'English',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'fa',
                'name' => 'فارسی',
                'direction' => TextDirection::Rtl,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'ur',
                'name' => 'اردو',
                'direction' => TextDirection::Rtl,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'he',
                'name' => 'עברית',
                'direction' => TextDirection::Rtl,
                'is_active' => true,
                'is_default' => false,
            ],

            // European
            [
                'code' => 'fr',
                'name' => 'Français',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'es',
                'name' => 'Español',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'de',
                'name' => 'Deutsch',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'it',
                'name' => 'Italiano',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'pt',
                'name' => 'Português',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'ru',
                'name' => 'Русский',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'nl',
                'name' => 'Nederlands',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'pl',
                'name' => 'Polski',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'uk',
                'name' => 'Українська',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'tr',
                'name' => 'Türkçe',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'el',
                'name' => 'Ελληνικά',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],

            // Asian
            [
                'code' => 'zh',
                'name' => '中文',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'ja',
                'name' => '日本語',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'ko',
                'name' => '한국어',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'hi',
                'name' => 'हिन्दी',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'id',
                'name' => 'Bahasa Indonesia',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'ms',
                'name' => 'Bahasa Melayu',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'th',
                'name' => 'ไทย',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
            [
                'code' => 'vi',
                'name' => 'Tiếng Việt',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],

            // African
            [
                'code' => 'sw',
                'name' => 'Kiswahili',
                'direction' => TextDirection::Ltr,
                'is_active' => true,
                'is_default' => false,
            ],
        ];

        foreach ($languages as $language) {
            Language::query()->updateOrCreate(
                ['code' => $language['code']],
                $language,
            );
        }

        app(AvailableLanguageProvider::class)->clearCache();
    }
}
