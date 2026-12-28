<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Shared\Enums\TextDirection;
use App\Shared\Localization\AvailableLanguageProvider;
use Illuminate\Support\Facades\DB;

afterEach(function (): void {
    DB::disableQueryLog();
});

it('loads only active languages ordered by default first then code ascending with the expected payload shape', function (): void {
    Language::factory()->inactive()->create(['code' => 'de', 'name' => 'Deutsch']);
    $french = Language::factory()->create(['code' => 'fr', 'name' => 'Français', 'direction' => TextDirection::Ltr]);
    $arabic = Language::factory()->arabic()->create();
    $english = Language::factory()->english()->create();

    $languages = app(AvailableLanguageProvider::class)->getAvailableLanguages();

    expect($languages)->toBe([
        [
            'id' => $arabic->id,
            'code' => 'ar',
            'name' => 'العربية',
            'direction' => 'rtl',
            'is_default' => true,
        ],
        [
            'id' => $english->id,
            'code' => 'en',
            'name' => 'English',
            'direction' => 'ltr',
            'is_default' => false,
        ],
        [
            'id' => $french->id,
            'code' => 'fr',
            'name' => 'Français',
            'direction' => 'ltr',
            'is_default' => false,
        ],
    ]);
});

it('serves subsequent reads from cache without querying the database', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    $provider = app(AvailableLanguageProvider::class);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $firstRead = $provider->getAvailableLanguages();
    $initialQueryCount = count(DB::getQueryLog());

    DB::flushQueryLog();
    $secondRead = $provider->getAvailableLanguages();
    $thirdRead = $provider->getAvailableLanguages();

    expect($initialQueryCount)->toBe(1)
        ->and($secondRead)->toBe($firstRead)
        ->and($thirdRead)->toBe($firstRead)
        ->and(DB::getQueryLog())->toBe([]);
});

it('caches empty active language results without querying the database on subsequent calls', function (): void {
    Language::factory()->inactive()->create(['code' => 'eo', 'name' => 'Esperanto']);
    $provider = app(AvailableLanguageProvider::class);

    $firstRead = $provider->getAvailableLanguages();

    DB::enableQueryLog();
    DB::flushQueryLog();
    $secondRead = $provider->getAvailableLanguages();

    expect($firstRead)->toBe([])
        ->and($secondRead)->toBe([])
        ->and(DB::getQueryLog())->toBe([]);
});

it('reloads active languages from the database after clearCache is called', function (): void {
    $arabic = Language::factory()->arabic()->create();
    $provider = app(AvailableLanguageProvider::class);
    $provider->getAvailableLanguages();

    DB::table('languages')->where('id', $arabic->id)->update(['name' => 'Arabic Classic']);
    $staleRead = $provider->getAvailableLanguages();
    $provider->clearCache();
    $freshRead = $provider->getAvailableLanguages();

    expect($staleRead[0]['name'])->toBe('العربية')
        ->and($freshRead[0]['name'])->toBe('Arabic Classic');
});

it('invalidates cached empty results automatically when the first active language is created', function (): void {
    $provider = app(AvailableLanguageProvider::class);
    $emptyRead = $provider->getAvailableLanguages();

    $arabic = Language::factory()->arabic()->create();
    $reloadedRead = $provider->getAvailableLanguages();

    expect($emptyRead)->toBe([])
        ->and($reloadedRead)->toHaveCount(1)
        ->and($reloadedRead[0]['id'])->toBe($arabic->id)
        ->and($reloadedRead[0]['code'])->toBe('ar');
});

it('exposes newly created active languages after automatic cache invalidation', function (): void {
    Language::factory()->arabic()->create();
    $provider = app(AvailableLanguageProvider::class);
    $provider->getAvailableLanguages();

    Language::factory()->english()->create();
    $codes = array_column($provider->getAvailableLanguages(), 'code');

    expect($codes)->toBe(['ar', 'en']);
});

it('reflects updated language attributes after automatic cache invalidation', function (): void {
    $english = Language::factory()->english()->create();
    $provider = app(AvailableLanguageProvider::class);
    $provider->getAvailableLanguages();

    $english->update([
        'name' => 'British English',
        'code' => 'en-gb',
    ]);
    $reloaded = $provider->getAvailableLanguages();

    expect($reloaded)->toHaveCount(1)
        ->and($reloaded[0]['code'])->toBe('en-gb')
        ->and($reloaded[0]['name'])->toBe('British English');
});

it('excludes deactivated languages and includes reactivated languages after automatic cache invalidation', function (): void {
    Language::factory()->arabic()->create();
    $english = Language::factory()->english()->create();
    $provider = app(AvailableLanguageProvider::class);
    $provider->getAvailableLanguages();

    $english->update(['is_active' => false]);
    $codesAfterDeactivation = array_column($provider->getAvailableLanguages(), 'code');

    $english->update(['is_active' => true]);
    $codesAfterReactivation = array_column($provider->getAvailableLanguages(), 'code');

    expect($codesAfterDeactivation)->toBe(['ar'])
        ->and($codesAfterReactivation)->toBe(['ar', 'en']);
});

it('removes deleted languages after automatic cache invalidation', function (): void {
    Language::factory()->arabic()->create();
    $english = Language::factory()->english()->create();
    $provider = app(AvailableLanguageProvider::class);
    $provider->getAvailableLanguages();

    $english->delete();
    $codes = array_column($provider->getAvailableLanguages(), 'code');

    expect($codes)->toBe(['ar']);
});

it('reorders languages when the default language changes inside a committed transaction', function (): void {
    $arabic = Language::factory()->arabic()->create();
    $english = Language::factory()->english()->create();
    $provider = app(AvailableLanguageProvider::class);
    $provider->getAvailableLanguages();

    DB::transaction(function () use ($arabic, $english): void {
        $arabic->update(['is_default' => false]);
        $english->update(['is_default' => true]);
    });
    $reloaded = $provider->getAvailableLanguages();

    expect(array_column($reloaded, 'code'))->toBe(['en', 'ar'])
        ->and($reloaded[0]['is_default'])->toBeTrue()
        ->and($reloaded[1]['is_default'])->toBeFalse();
});

it('preserves valid cached languages without database reload when a transaction rolls back', function (): void {
    Language::factory()->arabic()->create();
    $provider = app(AvailableLanguageProvider::class);
    $provider->getAvailableLanguages();

    try {
        DB::transaction(function (): void {
            Language::factory()->english()->create();

            throw new RuntimeException('Simulated transaction failure.');
        });
    } catch (RuntimeException) {
        // Expected rollback path under test.
    }

    DB::enableQueryLog();
    DB::flushQueryLog();
    $cachedAfterRollback = $provider->getAvailableLanguages();

    expect(array_column($cachedAfterRollback, 'code'))->toBe(['ar'])
        ->and(DB::getQueryLog())->toBe([]);
});
