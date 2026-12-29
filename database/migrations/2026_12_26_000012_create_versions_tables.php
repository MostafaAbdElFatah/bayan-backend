<?php

use App\Features\Versioning\Enums\VersionCommentType;
use App\Shared\Enums\VersionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('versions', function (Blueprint $table): void {
            $table->id();
            $table->string('versionable_type', 64);
            $table->unsignedBigInteger('versionable_id');
            $table->unsignedInteger('version_number');
            $table->foreignId('base_version_id')->nullable()->constrained('versions')->restrictOnDelete();
            $table->jsonb('snapshot');
            $table->unsignedTinyInteger('status')->default(VersionStatus::Pending->value);
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['versionable_type', 'versionable_id', 'version_number'], 'versions_versionable_number_unique');
            $table->index(['versionable_type', 'versionable_id', 'status'], 'versions_versionable_status_index');
            $table->index(['status', 'created_at'], 'versions_status_created_at_index');
            $table->index(['submitted_by', 'status'], 'versions_submitted_by_status_index');
            $table->index('base_version_id');
        });

        Schema::create('version_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('version_id')->constrained('versions')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('comment_type')->default(VersionCommentType::General->value);
            $table->text('body');
            $table->timestamps();

            $table->index(['version_id', 'comment_type', 'created_at'], 'version_comments_version_type_created_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('version_comments');
        Schema::dropIfExists('versions');
    }
};
