<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RichCommunityUsersSeeder extends Seeder
{
    /**
     * Seed 65 realistic platform personas across all 5 RBAC roles and lifecycle states.
     */
    public function run(): void
    {
        if (Role::query()->where('guard_name', 'web')->count() < count(RoleName::cases())) {
            $this->call(RoleAndPermissionSeeder::class);
        }

        $passwordHash = Hash::make('password');
        $now = now();
        $personas = $this->buildPersonas($now, $passwordHash);

        $rows = array_map(
            static fn (array $persona): array => $persona['attributes'],
            $personas,
        );

        DB::transaction(function () use ($rows, $personas): void {
            DB::table('users')->upsert(
                $rows,
                ['email'],
                [
                    'name',
                    'email_verified_at',
                    'is_active',
                    'deleted_at',
                    'two_factor_secret',
                    'two_factor_recovery_codes',
                    'two_factor_confirmed_at',
                    'updated_at',
                ],
            );

            $this->syncPersonaRoles($personas);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Synchronize Spatie roles in bulk for all seeded personas.
     *
     * @param  list<array{role: RoleName, attributes: array<string, mixed>}>  $personas
     */
    private function syncPersonaRoles(array $personas): void
    {
        /** @var array<string, int> $roleIds */
        $roleIds = Role::query()
            ->where('guard_name', 'web')
            ->pluck('id', 'name')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $emails = array_map(
            static fn (array $persona): string => (string) $persona['attributes']['email'],
            $personas,
        );

        /** @var array<string, int> $userIdsByEmail */
        $userIdsByEmail = User::withTrashed()
            ->whereIn('email', $emails)
            ->pluck('id', 'email')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $morphAlias = (new User)->getMorphClass();
        $pivotRows = [];

        foreach ($personas as $persona) {
            $email = (string) $persona['attributes']['email'];
            $roleValue = $persona['role']->value;

            if (! isset($userIdsByEmail[$email], $roleIds[$roleValue])) {
                continue;
            }

            $pivotRows[] = [
                'role_id' => $roleIds[$roleValue],
                'model_type' => $morphAlias,
                'model_id' => $userIdsByEmail[$email],
            ];
        }

        if ($pivotRows !== []) {
            DB::table('model_has_roles')->insertOrIgnore($pivotRows);
        }
    }

    /**
     * Build the full 65-user persona roster with deterministic emails and chronological timestamps.
     *
     * @return list<array{role: RoleName, attributes: array<string, mixed>}>
     */
    private function buildPersonas(\DateTimeInterface $now, string $passwordHash): array
    {
        $baseNow = CarbonImmutable::instance($now);
        $twoFactorSecret = encrypt('JBSWY3DPEHPK3PXP');
        $twoFactorCodes = encrypt((string) json_encode([
            'bayan-recovery-1001',
            'bayan-recovery-1002',
            'bayan-recovery-1003',
            'bayan-recovery-1004',
        ]));

        /** @var list<array{email: string, name: string, role: RoleName, state?: string, days_ago: int}> $roster */
        $roster = [
            // Super Admins (2)
            ['email' => 'superadmin@bayan.local', 'name' => 'د. عبد الرحمن المنصوري', 'role' => RoleName::SuperAdmin, 'state' => '2fa', 'days_ago' => 210],
            ['email' => 'architect@bayan.local', 'name' => 'م. طارق الشافعي', 'role' => RoleName::SuperAdmin, 'days_ago' => 205],

            // Admins (3)
            ['email' => 'admin@bayan.local', 'name' => 'د. سلمى الكيلاني', 'role' => RoleName::Admin, 'state' => '2fa', 'days_ago' => 200],
            ['email' => 'editorial.director@bayan.local', 'name' => 'أ. خالد السعدي', 'role' => RoleName::Admin, 'days_ago' => 195],
            ['email' => 'operations.admin@bayan.local', 'name' => 'أ. مريم الحسن', 'role' => RoleName::Admin, 'days_ago' => 190],

            // Reviewers / Specialized Scholars (10)
            ['email' => 'reviewer@bayan.local', 'name' => 'BAYAN Reviewer', 'role' => RoleName::Reviewer, 'days_ago' => 188],
            ['email' => 'scholar.creed@bayan.local', 'name' => 'أ.د. محمود الغزالي', 'role' => RoleName::Reviewer, 'days_ago' => 185],
            ['email' => 'scholar.epistemology@bayan.local', 'name' => 'د. يحيى الرازي', 'role' => RoleName::Reviewer, 'days_ago' => 182],
            ['email' => 'scholar.hadith@bayan.local', 'name' => 'د. عبد الله المقدسي', 'role' => RoleName::Reviewer, 'days_ago' => 180],
            ['email' => 'scholar.science@bayan.local', 'name' => 'Dr. Omar Al-Biruni', 'role' => RoleName::Reviewer, 'days_ago' => 176],
            ['email' => 'scholar.ethics@bayan.local', 'name' => 'د. هند الشاطبي', 'role' => RoleName::Reviewer, 'days_ago' => 173],
            ['email' => 'scholar.history@bayan.local', 'name' => 'د. زياد الخلدوني', 'role' => RoleName::Reviewer, 'days_ago' => 170],
            ['email' => 'scholar.quran@bayan.local', 'name' => 'أ.د. صفوان الجرجاني', 'role' => RoleName::Reviewer, 'days_ago' => 168],
            ['email' => 'scholar.comparative@bayan.local', 'name' => 'Dr. Ibrahim Al-Andalusi', 'role' => RoleName::Reviewer, 'days_ago' => 165],
            ['email' => 'scholar.logic@bayan.local', 'name' => 'د. سفيان الآمدي', 'role' => RoleName::Reviewer, 'days_ago' => 162],

            // Translators across 10 languages (10)
            ['email' => 'translator@bayan.local', 'name' => 'أ. ليلى المترجمة', 'role' => RoleName::Translator, 'days_ago' => 160],
            ['email' => 'translator.en@bayan.local', 'name' => 'Adam Hawthorne', 'role' => RoleName::Translator, 'days_ago' => 158],
            ['email' => 'translator.fr@bayan.local', 'name' => 'Claire Beaumont', 'role' => RoleName::Translator, 'days_ago' => 155],
            ['email' => 'translator.tr@bayan.local', 'name' => 'Emre Yılmaz', 'role' => RoleName::Translator, 'days_ago' => 152],
            ['email' => 'translator.ur@bayan.local', 'name' => 'حسان ندوي', 'role' => RoleName::Translator, 'days_ago' => 150],
            ['email' => 'translator.id@bayan.local', 'name' => 'Rizky Pratama', 'role' => RoleName::Translator, 'days_ago' => 148],
            ['email' => 'translator.es@bayan.local', 'name' => 'Mateo Mendoza', 'role' => RoleName::Translator, 'days_ago' => 145],
            ['email' => 'translator.de@bayan.local', 'name' => 'Hannah Weber', 'role' => RoleName::Translator, 'days_ago' => 142],
            ['email' => 'translator.fa@bayan.local', 'name' => 'سعيد شيرازي', 'role' => RoleName::Translator, 'days_ago' => 140],
            ['email' => 'translator.ru@bayan.local', 'name' => 'Timur Akhmetov', 'role' => RoleName::Translator, 'days_ago' => 138],

            // Active Contributors & Readers (33)
            ['email' => 'editor@bayan.local', 'name' => 'BAYAN Scholar', 'role' => RoleName::User, 'days_ago' => 189],
            ['email' => 'reader@bayan.local', 'name' => 'أحمد الباحث', 'role' => RoleName::User, 'days_ago' => 135],
            ['email' => 'contributor.01@bayan.local', 'name' => 'أنس الدمشقي', 'role' => RoleName::User, 'days_ago' => 132],
            ['email' => 'contributor.02@bayan.local', 'name' => 'فاطمة الزهراء العلوي', 'role' => RoleName::User, 'days_ago' => 130],
            ['email' => 'contributor.03@bayan.local', 'name' => 'يوسف القيرواني', 'role' => RoleName::User, 'days_ago' => 128],
            ['email' => 'contributor.04@bayan.local', 'name' => 'نور الهدى التميمي', 'role' => RoleName::User, 'days_ago' => 125],
            ['email' => 'contributor.05@bayan.local', 'name' => 'حمزة الموصلي', 'role' => RoleName::User, 'days_ago' => 122],
            ['email' => 'contributor.06@bayan.local', 'name' => 'آية عبد العزيز', 'role' => RoleName::User, 'days_ago' => 120],
            ['email' => 'contributor.07@bayan.local', 'name' => 'بلال الصنعاني', 'role' => RoleName::User, 'days_ago' => 118],
            ['email' => 'contributor.08@bayan.local', 'name' => 'رنا الحسيني', 'role' => RoleName::User, 'days_ago' => 115],
            ['email' => 'contributor.09@bayan.local', 'name' => 'عمران الفاسي', 'role' => RoleName::User, 'days_ago' => 112],
            ['email' => 'contributor.10@bayan.local', 'name' => 'سمية البغدادي', 'role' => RoleName::User, 'days_ago' => 110],
            ['email' => 'contributor.11@bayan.local', 'name' => 'كريم الأزهري', 'role' => RoleName::User, 'days_ago' => 108],
            ['email' => 'contributor.12@bayan.local', 'name' => 'هدى النابلسي', 'role' => RoleName::User, 'days_ago' => 105],
            ['email' => 'contributor.13@bayan.local', 'name' => 'ماجد الحنبلي', 'role' => RoleName::User, 'days_ago' => 102],
            ['email' => 'contributor.14@bayan.local', 'name' => 'دعاء المكي', 'role' => RoleName::User, 'days_ago' => 98],
            ['email' => 'contributor.15@bayan.local', 'name' => 'وليد القرطبي', 'role' => RoleName::User, 'days_ago' => 95],
            ['email' => 'contributor.16@bayan.local', 'name' => 'زينب المدني', 'role' => RoleName::User, 'days_ago' => 92],
            ['email' => 'contributor.17@bayan.local', 'name' => 'سلمان النجدي', 'role' => RoleName::User, 'days_ago' => 88],
            ['email' => 'contributor.18@bayan.local', 'name' => 'تسنيم الشامي', 'role' => RoleName::User, 'days_ago' => 85],
            ['email' => 'contributor.19@bayan.local', 'name' => 'Daniel Sterling', 'role' => RoleName::User, 'days_ago' => 82],
            ['email' => 'contributor.20@bayan.local', 'name' => 'Sophia Laurent', 'role' => RoleName::User, 'days_ago' => 78],
            ['email' => 'contributor.21@bayan.local', 'name' => 'Kerem Aydın', 'role' => RoleName::User, 'days_ago' => 74],
            ['email' => 'contributor.22@bayan.local', 'name' => 'Aisha Siddiqui', 'role' => RoleName::User, 'days_ago' => 70],
            ['email' => 'contributor.23@bayan.local', 'name' => 'Farhan Nugroho', 'role' => RoleName::User, 'days_ago' => 66],
            ['email' => 'contributor.24@bayan.local', 'name' => 'معاذ الجزائري', 'role' => RoleName::User, 'days_ago' => 62],
            ['email' => 'contributor.25@bayan.local', 'name' => 'إيمان التونسي', 'role' => RoleName::User, 'days_ago' => 58],
            ['email' => 'contributor.26@bayan.local', 'name' => 'حذيفة الشنقيطي', 'role' => RoleName::User, 'days_ago' => 54],
            ['email' => 'contributor.27@bayan.local', 'name' => 'أسماء المرادي', 'role' => RoleName::User, 'days_ago' => 50],
            ['email' => 'contributor.28@bayan.local', 'name' => 'باسل الحلبي', 'role' => RoleName::User, 'days_ago' => 45],
            ['email' => 'contributor.29@bayan.local', 'name' => 'لبنى السليماني', 'role' => RoleName::User, 'days_ago' => 40],
            ['email' => 'contributor.30@bayan.local', 'name' => 'صهيب الكردي', 'role' => RoleName::User, 'days_ago' => 35],
            ['email' => 'contributor.31@bayan.local', 'name' => 'ندى العسقلاني', 'role' => RoleName::User, 'days_ago' => 30],

            // Lifecycle Edge-Case Accounts (7: 3 unverified, 2 inactive, 2 anonymized)
            ['email' => 'unverified.01@bayan.local', 'name' => 'رامي قيد التفعيل', 'role' => RoleName::User, 'state' => 'unverified', 'days_ago' => 14],
            ['email' => 'unverified.02@bayan.local', 'name' => 'Lucas Pending', 'role' => RoleName::User, 'state' => 'unverified', 'days_ago' => 10],
            ['email' => 'unverified.03@bayan.local', 'name' => 'سارة غير المؤكدة', 'role' => RoleName::User, 'state' => 'unverified', 'days_ago' => 5],
            ['email' => 'inactive.01@bayan.local', 'name' => 'حساب معطل إدارياً', 'role' => RoleName::User, 'state' => 'inactive', 'days_ago' => 90],
            ['email' => 'inactive.02@bayan.local', 'name' => 'Suspended Contributor', 'role' => RoleName::User, 'state' => 'inactive', 'days_ago' => 60],
            ['email' => 'anonymized-seed-0001@anonymized.local', 'name' => 'Anonymized User', 'role' => RoleName::User, 'state' => 'anonymized', 'days_ago' => 120],
            ['email' => 'anonymized-seed-0002@anonymized.local', 'name' => 'Anonymized User', 'role' => RoleName::User, 'state' => 'anonymized', 'days_ago' => 80],
        ];

        $personas = [];

        foreach ($roster as $item) {
            $state = $item['state'] ?? 'active';
            $createdAt = $baseNow->subDays($item['days_ago']);

            $personas[] = [
                'role' => $item['role'],
                'attributes' => [
                    'name' => $item['name'],
                    'email' => $item['email'],
                    'email_verified_at' => in_array($state, ['unverified', 'anonymized'], true) ? null : $createdAt,
                    'password' => $passwordHash,
                    'is_active' => ! in_array($state, ['inactive', 'anonymized'], true),
                    'deleted_at' => $state === 'anonymized' ? $createdAt->addDays(20) : null,
                    'two_factor_secret' => $state === '2fa' ? $twoFactorSecret : null,
                    'two_factor_recovery_codes' => $state === '2fa' ? $twoFactorCodes : null,
                    'two_factor_confirmed_at' => $state === '2fa' ? $createdAt->addHour() : null,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ],
            ];
        }

        return $personas;
    }
}
