<?php

declare(strict_types=1);

namespace App\Features\Users\Models;

use App\Features\Answers\Models\Answer;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Shared\Authorization\Contracts\AuthorizableUser;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements AuthorizableUser, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    protected string $guard_name = 'web';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Determine whether the account is currently active.
     */
    public function isActive(): bool
    {
        return $this->is_active && ! $this->trashed();
    }

    /**
     * Determine whether the account has been anonymized (soft-deleted while retaining FK lineage).
     */
    public function isAnonymized(): bool
    {
        return $this->trashed();
    }

    /**
     * @return HasMany<Question, $this>
     */
    public function authoredQuestions(): HasMany
    {
        return $this->hasMany(Question::class, 'user_id');
    }

    /**
     * @return HasMany<Question, $this>
     */
    public function reviewedQuestions(): HasMany
    {
        return $this->hasMany(Question::class, 'reviewed_by');
    }

    /**
     * @return HasMany<Answer, $this>
     */
    public function authoredAnswers(): HasMany
    {
        return $this->hasMany(Answer::class, 'user_id');
    }

    /**
     * @return HasMany<Answer, $this>
     */
    public function reviewedAnswers(): HasMany
    {
        return $this->hasMany(Answer::class, 'reviewed_by');
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'user_id');
    }

    /**
     * @return HasMany<Version, $this>
     */
    public function submittedVersions(): HasMany
    {
        return $this->hasMany(Version::class, 'submitted_by');
    }

    /**
     * @return HasMany<Version, $this>
     */
    public function reviewedVersions(): HasMany
    {
        return $this->hasMany(Version::class, 'reviewed_by');
    }

    /**
     * @return HasMany<VersionComment, $this>
     */
    public function versionComments(): HasMany
    {
        return $this->hasMany(VersionComment::class, 'user_id');
    }
}
