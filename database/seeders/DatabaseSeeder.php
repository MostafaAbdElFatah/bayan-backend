<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with baseline fixtures and the comprehensive knowledge dataset.
     */
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            LanguageSeeder::class,
            TaxonomySeeder::class,
            DemoKnowledgeSeeder::class,
            RichCommunityUsersSeeder::class,
            ExtendedTaxonomySeeder::class,
            MassiveKnowledgeCatalogSeeder::class,
            EngagementAndModerationSeeder::class,
        ]);

        $testUser = User::withTrashed()->where('email', 'test@example.com')->first();

        if ($testUser === null) {
            $testUser = User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        }

        if (! $testUser->hasRole(RoleName::User->value)) {
            $testUser->assignRole(RoleName::User->value);
        }
    }
}
