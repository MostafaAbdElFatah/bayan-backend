<?php

use App\Shared\Enums\ContentStatus;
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
        Schema::create('answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('status')->default(ContentStatus::Pending->value);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['question_id', 'status', 'deleted_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('answer_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('answer_id')->constrained('answers')->restrictOnDelete();
            $table->foreignId('language_id')->constrained('languages')->restrictOnDelete();
            $table->text('short_answer');
            $table->text('detailed_answer');
            $table->unsignedTinyInteger('status')->default(ContentStatus::Pending->value);
            $table->foreignId('translated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['answer_id', 'language_id']);
            $table->index(['language_id', 'status', 'answer_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('answer_translations');
        Schema::dropIfExists('answers');
    }
};
