<?php

declare(strict_types=1);

use App\Shared\Middleware\ResolveActiveLanguage;
use App\Shared\Services\ActiveLanguageResolver;
use Illuminate\Http\Request;

it('returns a valid positive integer active language ID from request attributes', function (): void {
    $request = Request::create('/api/v1/categories');
    $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
        'id' => 7,
        'code' => 'en',
        'name' => 'English',
        'direction' => 'ltr',
        'is_default' => false,
    ]);

    $resolver = new ActiveLanguageResolver;

    expect($resolver->resolve($request))->toBe(7);
});

it('returns null when the active language attribute is missing', function (): void {
    $request = Request::create('/api/v1/categories');
    $resolver = new ActiveLanguageResolver;

    expect($resolver->resolve($request))->toBeNull();
});

it('returns null for invalid active language attribute values', function (mixed $attributeValue): void {
    $request = Request::create('/api/v1/categories');
    $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, $attributeValue);

    $resolver = new ActiveLanguageResolver;

    expect($resolver->resolve($request))->toBeNull();
})->with([
    'non-array string' => ['en'],
    'missing id key' => [['code' => 'en']],
    'zero id' => [['id' => 0]],
    'negative id' => [['id' => -3]],
    'string numeric id' => [['id' => '5']],
    'float id' => [['id' => 2.5]],
    'null id' => [['id' => null]],
]);

it('resolves a valid full active language payload and returns null when invalid', function (): void {
    $payload = [
        'id' => 2,
        'code' => 'ar',
        'name' => 'العربية',
        'direction' => 'rtl',
        'is_default' => true,
    ];

    $validRequest = Request::create('/api/v1/questions/1');
    $validRequest->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, $payload);

    $invalidRequest = Request::create('/api/v1/questions/1');
    $invalidRequest->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
        'id' => 0,
        'code' => 'en',
        'name' => 'EN',
        'direction' => 'ltr',
        'is_default' => true,
    ]);

    $resolver = new ActiveLanguageResolver;

    expect($resolver->resolvePayload($validRequest))->toBe($payload)
        ->and($resolver->resolvePayload($invalidRequest))->toBeNull();
});
